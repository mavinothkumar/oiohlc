/**
 * ORDER FLOW 30-DEPTH HEADLESS DAEMON
 * 
 * Streams live 30-depth order book and trade prints from Upstox Market Data Feed V3 directly,
 * computes Flow Intelligence, CVD, Whales, FOMO cascades, and S/R anchors,
 * and persists real-time snapshots and trades to MySQL database without needing any browser open!
 */

import WebSocket from 'ws';
import https from 'https';
import fs from 'fs';
import path from 'path';
import protobuf from 'protobufjs';
import mysql from 'mysql2/promise';
import dotenv from 'dotenv';
import { fileURLToPath } from 'url';
import { createMicrostructureTracker } from './lib/microstructure-tracker.js';

const microTracker = createMicrostructureTracker({ symbol: 'BANKNIFTY' });

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

// Load environment variables
dotenv.config({ path: path.join(rootDir, '.env') });

// Configuration — Isolated BANKNIFTY 30-Depth Profile
const CONFIG = {
    symbol: 'BANKNIFTY',
    indexKey: 'NSE_INDEX|Nifty Bank',
    lotSize: 30,
    tickSize: 0.20,
    minTradeQty: 30,
    maxTradeQty: 18000,
    minWhaleQty: 3600,
    minFomoQty: 840,
    spoofMinWallQty: 1350,
    spoofNearLtpPts: 15.0,
    icebergMinTraded: 1200,
    icebergMaxBook: 150,
    fomoClusterBandPts: 7.0,
    whaleRidePts: 6.0,
    whaleTrapPts: 3.5,
    target1FallbackPts: 60.0,
    target2StepPts: 50.0,
    slBufferPts: 35.0,
    anchorSlPadPts: 12.0,
    dominanceThreshold: 2.5,
    snapshotIntervalMs: 60000, // 60s periodic snapshot
    tradeBatchFlushMs: 3000,   // Flush trades every 3s
    reconnectDelayMs: 5000,
    logFile: path.join(rootDir, 'storage/logs/banknifty-depth-daemon.log'),
};

function logBnf(level, msg) {
    const line = `[${new Date().toLocaleString('en-IN', { timeZone: 'Asia/Kolkata' })}] [${level}] ${msg}`;
    if (level === 'ERROR') console.error(line);
    else if (level === 'WARN') console.warn(line);
    else console.log(line);
    try {
        fs.mkdirSync(path.dirname(CONFIG.logFile), { recursive: true });
        fs.appendFileSync(CONFIG.logFile, line + '\n');
    } catch (_) {}
}

// Database Connection Pool
const pool = mysql.createPool({
    host: process.env.DB_HOST || '127.0.0.1',
    port: parseInt(process.env.DB_PORT || '3306'),
    user: process.env.DB_USERNAME || 'oiohlc',
    password: process.env.DB_PASSWORD || 'oiohlc',
    database: process.env.DB_DATABASE || 'oiohlc',
    waitForConnections: true,
    connectionLimit: 10,
    queueLimit: 0,
});

// Running State
const state = {
    activeInstrumentKey: null,
    activeTradingSymbol: null,
    protobufRoot: null,
    FeedResponse: null,
    ws: null,
    wsUrl: null,
    reconnectTimer: null,
    isReconnecting: false,
    
    // Market Data
    ltp: null,
    prevLtp: null,
    indexLtp: null,
    atp: null,
    vtt: 0,
    prevVtt: 0,
    tbq: 0,
    tsq: 0,
    oi: 0,
    prevSnapshotOi: null,
    bestBid: null,
    bestAsk: null,
    bids: [],
    asks: [],
    microPrice: null,

    // Cumulative Clusters & CVD
    cvd: 0,
    allAskClusters: new Map(), // price -> qty
    allBidClusters: new Map(), // price -> qty
    recentTrades: [],          // Last 100 trades for Whale & FOMO detection

    // Institutional Anchors
    tdSup: null,
    tdRes: null,
    ydSup: null,
    ydRes: null,

    // Intelligence Metrics
    bias: 'BALANCED',
    dominanceRatio: 1.0,
    netVolume: 0,
    convictionScore: 50,
    regime: 'EQUILIBRIUM_CHOP',
    target1: null,
    target2: null,
    concreteSl: null,
    tradeStatus: 'FRESH',
    whaleStatus: null,
    fomoStatus: null,
    lastTriggerPrice: null,

    // Narrative & Playbook
    pastStory: '',
    presentStory: '',
    futureStory: '',
    playbook: '',

    // Batch buffers
    pendingTrades: [],

    // Headless Liquidity Radar (Iceberg Reload & Spoof Wall Pulled)
    radarPriceVol: new Map(),   // priceStr -> { buyVol, sellVol, lastTs }
    radarWatchedWalls: {},      // `${side}_${priceStr}` -> { side, price, qty, orders, seenAt, tradedAtSpawn }
    radarCooldowns: new Map(),  // `${type}_${side}_${priceStr}` -> lastAlertTs
    lastSnapshotAt: 0,
    lastLoggedBias: null,

    // 1-Minute DOM Consolidation Bucket for Backtesting
    dom1m: {
        minuteKey: null,
        open: null,
        high: null,
        low: null,
        close: null,
        buyQty: 0,
        sellQty: 0,
        buyTrades: 0,
        sellTrades: 0,
        bigBuyQty: 0,
        bigSellQty: 0,
        bigBuyCount: 0,
        bigSellCount: 0,
        whaleBuyQty: 0,
        whaleSellQty: 0,
        icebergCount: 0,
        spoofCount: 0,
        lastFlushedMinute: null,
    },
};

// Utility Helpers
function getTodayDateStr() {
    const d = new Date();
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

function getTimeStr(d = new Date()) {
    return d.toTimeString().split(' ')[0]; // HH:MM:SS
}

function formatQtyAbbr(val) {
    const n = Math.abs(Number(val) || 0);
    if (n >= 10000000) return (n / 10000000).toFixed(1) + 'Cr';
    if (n >= 100000) return (n / 100000).toFixed(1) + 'L';
    if (n >= 1000) return (n / 1000).toFixed(1) + 'k';
    return String(Math.round(n));
}

// 1. Fetch Upstox Analytics Token
function getUpstoxToken() {
    if (process.env.UPSTOX_ANALYTICS_TOKEN) {
        return process.env.UPSTOX_ANALYTICS_TOKEN;
    }
    try {
        const configStr = fs.readFileSync(path.join(rootDir, 'config/services.php'), 'utf8');
        const match = configStr.match(/'analytics_token'\s*=>\s*'([^']+)'/);
        if (match && match[1]) return match[1];
    } catch (e) {
        console.warn('⚠️ Could not read config/services.php for Upstox token:', e.message);
    }
    return null;
}

// 2. Authorize WebSocket with Upstox API
async function getAuthorizedWsUrl(token) {
    return new Promise((resolve, reject) => {
        const req = https.request('https://api.upstox.com/v3/feed/market-data-feed/authorize', {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'Authorization': `Bearer ${token}`
            },
            timeout: 8000
        }, (res) => {
            let body = '';
            res.on('data', chunk => body += chunk);
            res.on('end', () => {
                try {
                    const json = JSON.parse(body);
                    const uri = json?.data?.authorizedRedirectUri || json?.authorizedRedirectUri;
                    if (uri) resolve(uri);
                    else reject(new Error('No authorizedRedirectUri returned: ' + body));
                } catch (err) {
                    reject(err);
                }
            });
        });

        req.on('error', reject);
        req.on('timeout', () => {
            req.destroy();
            reject(new Error('Upstox WebSocket authorize timeout'));
        });
        req.end();
    });
}

// 3. Resolve Current Active BANKNIFTY Future Contract from MySQL (auto-rollover + safe against mid-sync instruments table)
async function resolveActiveInstrument({ isRecheck = false } = {}) {
    const maxAttempts = isRecheck ? 1 : 4;
    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
        try {
            const [rows] = await pool.execute(
                `SELECT instrument_key, trading_symbol, expiry FROM instruments 
                 WHERE name = ? AND instrument_type = 'FUT'
                   AND expiry >= (UNIX_TIMESTAMP(CURDATE()) * 1000)
                 ORDER BY expiry ASC LIMIT 5`,
                [CONFIG.symbol]
            );

            if (rows && rows.length > 0) {
                const candidate = rows[0];
                const expiryMs = Number(candidate.expiry);
                const daysToExpiry = Math.round((expiryMs - Date.now()) / 86400000);
                const looksIncomplete = !isRecheck && attempt < maxAttempts && (rows.length < 2 || daysToExpiry > 35);

                if (looksIncomplete) {
                    logBnf('WARN', `[${attempt}/${maxAttempts}] instruments looks mid-sync for ${CONFIG.symbol} (found ${rows.length} FUT row(s), nearest=${candidate.trading_symbol}, ${daysToExpiry}d away). Retrying in 5s...`);
                    await new Promise(r => setTimeout(r, 5000));
                    continue;
                }

                const prevKey = state.activeInstrumentKey;
                const prevExpiry = state.activeInstrumentExpiry ? Number(state.activeInstrumentExpiry) : null;

                if (isRecheck && prevKey) {
                    if (candidate.instrument_key === prevKey) {
                        return false;
                    }
                    if (prevExpiry !== null && expiryMs >= prevExpiry) {
                        return false;
                    }
                    logBnf('WARN', `AUTO-CORRECTING CONTRACT: ${state.activeTradingSymbol} (${prevKey}) -> EARLIER EXPIRY ${candidate.trading_symbol} (${candidate.instrument_key}, ${daysToExpiry}d away)! Reconnecting feed...`);
                }

                state.activeInstrumentKey = candidate.instrument_key;
                state.activeTradingSymbol = candidate.trading_symbol;
                state.activeInstrumentExpiry = expiryMs;
                logBnf('INFO', `Active Future Contract: ${state.activeTradingSymbol} (${state.activeInstrumentKey}) | expiry_ms=${expiryMs} | days=${daysToExpiry} | candidates=${rows.length}`);
                return true;
            } else if (!isRecheck && attempt < maxAttempts) {
                logBnf('WARN', `[${attempt}/${maxAttempts}] No active BANKNIFTY FUT found yet. Retrying in 5s...`);
                await new Promise(r => setTimeout(r, 5000));
                continue;
            } else if (!isRecheck) {
                // Bank Nifty fallback (never fall back to Nifty!)
                state.activeInstrumentKey = 'NSE_FO|58872';
                state.activeTradingSymbol = 'BANKNIFTY FUT';
                state.activeInstrumentExpiry = null;
                logBnf('WARN', `No active BANKNIFTY FUT found in instruments table. Using fallback: ${state.activeInstrumentKey}`);
                return true;
            }
        } catch (e) {
            logBnf('ERROR', `Error resolving active BANKNIFTY contract: ${e.message}`);
            if (!isRecheck && !state.activeInstrumentKey) {
                state.activeInstrumentKey = 'NSE_FO|58872';
                state.activeTradingSymbol = 'BANKNIFTY FUT';
            }
        }
    }
    return false;
}

// 4. Fetch Yesterday's Anchors (Top Ask / Demand & Top Bid / Supply) from MySQL
async function fetchYesterdayAnchors() {
    try {
        const today = getTodayDateStr();
        // Top Ask (Demand)
        const [askRows] = await pool.execute(
            `SELECT price, quantity FROM order_flow_traded_volumes 
             WHERE trade_date < ? AND symbol = ? AND side = 'ASK' AND trade_time > '09:30:00'
             ORDER BY quantity DESC LIMIT 1`,
            [today, CONFIG.symbol]
        );
        if (askRows && askRows.length > 0) {
            state.ydSup = { price: Number(askRows[0].price), qty: Number(askRows[0].quantity) };
        }

        // Top Bid (Supply)
        const [bidRows] = await pool.execute(
            `SELECT price, quantity FROM order_flow_traded_volumes 
             WHERE trade_date < ? AND symbol = ? AND side = 'BID' AND trade_time > '09:30:00'
             ORDER BY quantity DESC LIMIT 1`,
            [today, CONFIG.symbol]
        );
        if (bidRows && bidRows.length > 0) {
            state.ydRes = { price: Number(bidRows[0].price), qty: Number(bidRows[0].quantity) };
        }

        console.log(`⚓ Institutional Anchors Loaded: YD SUP = ${state.ydSup?.price ?? '--'}, YD RES = ${state.ydRes?.price ?? '--'}`);
    } catch (e) {
        console.warn('Could not load yesterday anchors:', e.message);
    }
}

// 4b. Fetch Today's Existing Trades from MySQL to initialize Clusters and CVD on startup
async function fetchTodayExistingTrades() {
    try {
        const today = getTodayDateStr();
        const [rows] = await pool.execute(
            `SELECT side, price, quantity FROM order_flow_traded_volumes 
             WHERE trade_date = ? AND symbol = ? AND quantity <= 35000`,
            [today, CONFIG.symbol]
        );

        if (rows && rows.length > 0) {
            rows.forEach(r => {
                const roundP = Math.round(Number(r.price) * 10) / 10;
                const qty = Number(r.quantity) || 0;
                if (r.side === 'ASK') {
                    state.allAskClusters.set(roundP, (state.allAskClusters.get(roundP) || 0) + qty);
                    state.cvd += qty;
                } else {
                    state.allBidClusters.set(roundP, (state.allBidClusters.get(roundP) || 0) + qty);
                    state.cvd -= qty;
                }
            });
            console.log(`📊 Initialized today's session clusters: ${rows.length} trades loaded from database (CVD: ${state.cvd}).`);
        } else {
            console.log("ℹ️ No previous trades found for today in database yet.");
        }
    } catch (e) {
        console.warn('Could not load today existing trades:', e.message);
    }
}

// 5. Initialize Protobuf
async function initProtobuf() {
    const protoPath = path.join(rootDir, 'public/MarketDataFeed_v3.proto');
    state.protobufRoot = await protobuf.load(protoPath);
    state.FeedResponse = state.protobufRoot.lookupType('com.upstox.marketdatafeederv3udapi.rpc.proto.FeedResponse');
    console.log('✅ Protobuf schema loaded successfully.');
}

// 6. Connect to Upstox WebSocket Feed
async function connectFeed() {
    if (state.reconnectTimer) {
        clearTimeout(state.reconnectTimer);
        state.reconnectTimer = null;
    }

    try {
        const token = getUpstoxToken();
        if (!token) {
            throw new Error('Upstox analytics token not found');
        }

        console.log('🔄 Authorizing Upstox 30-depth WebSocket...');
        state.wsUrl = await getAuthorizedWsUrl(token);
        console.log('🔗 WebSocket URL obtained.');

        state.ws = new WebSocket(state.wsUrl);
        state.isReconnecting = true;

        state.ws.on('open', () => {
            console.log('🚀 WebSocket Connected to Upstox 30-depth feed!');
            state.isReconnecting = true;
            state.lastMessageAt = Date.now();
            state.lastVttChangeAt = Date.now();
            state.lastPongAt = Date.now();
            subscribeStream();
        });

        state.ws.on('pong', () => {
            state.lastPongAt = Date.now();
        });

        state.ws.on('message', (data) => {
            state.lastMessageAt = Date.now();
            handleBinaryFeed(data);
        });

        state.ws.on('close', (code, reason) => {
            console.warn(`⚠️ WebSocket closed (code ${code}: ${reason || 'no reason'}). Reconnecting in ${CONFIG.reconnectDelayMs / 1000}s...`);
            scheduleReconnect();
        });

        state.ws.on('error', (err) => {
            console.error('❌ WebSocket error:', err.message);
            // close event will trigger reconnect
        });

    } catch (err) {
        console.error('Failed to establish feed:', err.message);
        scheduleReconnect();
    }
}

function scheduleReconnect() {
    if (state.reconnectTimer) return;
    state.reconnectTimer = setTimeout(() => {
        state.reconnectTimer = null;
        connectFeed();
    }, CONFIG.reconnectDelayMs);
}

// 7. Subscribe to full_d30
function subscribeStream() {
    if (!state.ws || state.ws.readyState !== WebSocket.OPEN) return;
    const subMsg = {
        guid: `headless_d30_${Date.now()}`,
        method: 'sub',
        data: {
            mode: 'full_d30',
            instrumentKeys: [state.activeInstrumentKey, CONFIG.indexKey]
        }
    };
    // Upstox v3 WebSocket requires binary frame (Buffer)
    state.ws.send(Buffer.from(JSON.stringify(subMsg)));
    console.log(`📡 Subscribed to [${state.activeInstrumentKey}, ${CONFIG.indexKey}] in full_d30 mode.`);
}

// 8. Process Binary Protobuf Frame
function handleBinaryFeed(buffer) {
    if (!buffer || buffer.length === 0) return;
    // Skip JSON ping/handshake frames (ASCII 123 = '{')
    if (buffer[0] === 123) return;

    try {
        const decoded = state.FeedResponse.decode(buffer);
        const obj = state.FeedResponse.toObject(decoded, { enums: String, bytes: String });
        if (!obj || !obj.feeds) return;

        // Process Index Feed (Spot LTP)
        if (obj.feeds[CONFIG.indexKey]) {
            const idxFeed = obj.feeds[CONFIG.indexKey];
            const idxLtp = idxFeed.fullFeed?.indexFF?.ltpc?.ltp ?? idxFeed.ltpc?.ltp;
            if (idxLtp) state.indexLtp = Number(idxLtp);
        }

        // Process Active Target Feed (NIFTY Future 30-depth)
        if (obj.feeds[state.activeInstrumentKey]) {
            const targetFeed = obj.feeds[state.activeInstrumentKey];
            parseTargetFeed(targetFeed);
        }

    } catch (e) {
        console.warn('Decode frame error:', e.message);
    }
}

// 9. Parse Market Feed & Extract 30-depth
function parseTargetFeed(feed) {
    const mff = feed.fullFeed?.marketFF;
    if (!mff) return;

    const ltp = mff.ltpc?.ltp ? parseFloat(mff.ltpc.ltp) : state.ltp;
    const atp = mff.atp ? parseFloat(mff.atp) : state.atp;
    const vtt = mff.vtt ? parseInt(mff.vtt) : state.vtt;
    const tbq = mff.tbq ? parseFloat(mff.tbq) : state.tbq;
    const tsq = mff.tsq ? parseFloat(mff.tsq) : state.tsq;
    const oi = mff.oi ? Math.round(parseFloat(mff.oi)) : state.oi;
    const prevOi = state.oi;
    if (oi > 0) {
        state.oi = oi;
        if (oi !== prevOi) {
            state.lastBookChangeAt = Date.now();
        }
    }

    const quotes = mff.marketLevel?.bidAskQuote || [];
    const bids = [];
    const asks = [];

    quotes.forEach(q => {
        if (q.bidP && q.bidP > 0) bids.push({ price: parseFloat(q.bidP), qty: parseInt(q.bidQ || 0) });
        if (q.askP && q.askP > 0) asks.push({ price: parseFloat(q.askP), qty: parseInt(q.askQ || 0) });
    });

    bids.sort((a, b) => b.price - a.price);
    asks.sort((a, b) => a.price - b.price);

    applyDepthUpdate(bids, asks, ltp, atp, vtt, tbq, tsq);
}

// 10. Core Order Flow Ingestion & Calculations
function applyDepthUpdate(bids, asks, ltp, atp, vtt, tbq, tsq) {
    state.bids = bids;
    state.asks = asks;
    state.prevLtp = state.ltp;
    state.ltp = ltp;
    microTracker.onDepth(bids, asks, ltp, getTodayDateStr(), getMinuteStr(), state.activeTradingSymbol);
    const prevTbq = state.tbq;
    const prevTsq = state.tsq;
    state.atp = atp;
    state.tbq = tbq;
    state.tsq = tsq;

    const prevBestBid = state.bestBid;
    const prevBestAsk = state.bestAsk;
    const bestBid = bids.length > 0 ? bids[0].price : (ltp ? ltp - 0.05 : null);
    const bestAsk = asks.length > 0 ? asks[0].price : (ltp ? ltp + 0.05 : null);
    state.bestBid = bestBid;
    state.bestAsk = bestAsk;

    if (
        tbq !== prevTbq ||
        tsq !== prevTsq ||
        bestBid !== prevBestBid ||
        bestAsk !== prevBestAsk
    ) {
        state.lastBookChangeAt = Date.now();
    }

    // Micro-price calculation
    if (bids.length > 0 && asks.length > 0) {
        const topBidQ = bids[0].qty || 1;
        const topAskQ = asks[0].qty || 1;
        state.microPrice = ((bestBid * topAskQ) + (bestAsk * topBidQ)) / (topBidQ + topAskQ);
    } else {
        state.microPrice = ltp;
    }

    // Baseline resync on reconnect to prevent ghost volume spikes
    if (state.isReconnecting) {
        state.prevVtt = vtt;
        state.vtt = vtt;
        state.isReconnecting = false;
        return;
    }

    // Trade derivation from volume traded today (VTT)
    const deltaV = vtt - state.vtt;
    if (deltaV !== 0 || (ltp && ltp !== state.prevLtp)) {
        state.lastVttChangeAt = Date.now();
    }
    state.prevVtt = state.vtt;
    state.vtt = vtt;

    if (deltaV >= CONFIG.minTradeQty && deltaV <= CONFIG.maxTradeQty && ltp) {
        let side = 'ASK';
        const refAsk = prevBestAsk || bestAsk;
        const refBid = prevBestBid || bestBid;
        if (refAsk && ltp >= refAsk) {
            side = 'ASK'; // Aggressive buyer lifting offer
            state.cvd += deltaV;
        } else if (refBid && ltp <= refBid) {
            side = 'BID'; // Aggressive seller hitting bid
            state.cvd -= deltaV;
        } else if (state.prevLtp && ltp > state.prevLtp) {
            side = 'ASK'; // Tick-rule uptick
            state.cvd += deltaV;
        } else if (state.prevLtp && ltp < state.prevLtp) {
            side = 'BID'; // Tick-rule downtick
            state.cvd -= deltaV;
        } else {
            // Inside spread with unchanged LTP: check micro-price drift
            const midPrice = (bestBid && bestAsk) ? (bestBid + bestAsk) / 2 : ltp;
            if (state.microPrice > midPrice) {
                side = 'ASK';
                state.cvd += Math.round(deltaV * 0.7);
            } else {
                side = 'BID';
                state.cvd -= Math.round(deltaV * 0.7);
            }
        }

        recordTradePrint(side, ltp, deltaV);
    }

    // Headless Spoof Wall Pulled detection (persisted to order_flow_liquidity_alerts)
    evaluateDaemonSpoofWalls(bids, asks, ltp);

    // Record 1-minute DOM OHLC tick
    recordDom1mTick(ltp);

    // Refresh Flow Intelligence state
    computeFlowIntelligence();
}

// 11. Record Trade Print & Cluster Tracking
function recordTradePrint(side, price, qty) {
    const timeStr = getTimeStr();
    const today = getTodayDateStr();
    const roundP = Math.round(price * 10) / 10;

    // Buffer for MySQL persistence
    state.pendingTrades.push({
        trade_date: today,
        trade_time: timeStr,
        symbol: CONFIG.symbol,
        instrument: state.activeTradingSymbol,
        side: side,
        price: roundP,
        quantity: qty,
        source: 'HEADLESS_DAEMON',
    });

    // In-memory cluster accumulation
    const clusterMap = (side === 'ASK') ? state.allAskClusters : state.allBidClusters;
    clusterMap.set(roundP, (clusterMap.get(roundP) || 0) + qty);

    // Keep circular buffer of recent trades for Whale & FOMO
    state.recentTrades.unshift({ time: timeStr, price: roundP, qty: qty, side: side });
    if (state.recentTrades.length > 100) state.recentTrades.pop();

    // Record 1-minute DOM trade/bubble/whale metrics
    recordDom1mTrade(side, roundP, qty);
    microTracker.onTrade(side, roundP, qty, getTodayDateStr(), getMinuteStr(), state.activeTradingSymbol);

    // Check Whale alert (>= 8000 qty)
    if (qty >= CONFIG.minWhaleQty) {
        handleWhaleAlert(side, roundP, qty, timeStr);
    }

    // Headless Iceberg Reload detection (persisted to order_flow_liquidity_alerts)
    evaluateDaemonIcebergReload(side, price, qty);
}

// 12b. Headless Liquidity Radar (Iceberg Reload & Spoof Wall Pulled -> order_flow_liquidity_alerts)
async function persistDaemonLiquidityAlert(type, side, price, title, detail) {
    try {
        const key = `${type}_${side}_${price !== null ? price.toFixed(2) : title}`;
        const now = Date.now();
        if (state.radarCooldowns.has(key) && (now - state.radarCooldowns.get(key)) < 45000) return;
        state.radarCooldowns.set(key, now);

        if (state.dom1m) {
            ensureDom1mBucket(getMinuteStr());
            if (type === 'ICEBERG') state.dom1m.icebergCount++;
            else if (type === 'SPOOF') state.dom1m.spoofCount++;
        }

        const today = getTodayDateStr();
        const alertTime = getTimeStr(); // HH:MM:SS
        const [hh, mm] = alertTime.split(':');
        const bucketMin = String(Math.floor(parseInt(mm || '0', 10) / 5) * 5).padStart(2, '0');
        const bucketTime = `${hh}:${bucketMin}`;

        await pool.execute(
            `INSERT INTO order_flow_liquidity_alerts
             (trade_date, symbol, bucket_time, alert_time, alert_type, side, price, title, detail, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())`,
            [today, CONFIG.symbol, bucketTime, alertTime, type, side, price !== null ? Number(price.toFixed(2)) : null, title.slice(0, 100), detail.slice(0, 255)]
        );
        logBnf('INFO', `LIQ_ALERT ${type} ${side} @ ${price} | ${title}`);
    } catch (e) {
        logBnf('WARN', `Error persisting ${type} alert: ${e.message}`);
    }
}

function evaluateDaemonIcebergReload(side, price, qty) {
    if (!price || !qty) return;
    const pKey = Number(price).toFixed(2);
    const now = Date.now();
    let pv = state.radarPriceVol.get(pKey);
    if (!pv || (now - pv.lastTs) > 120000) {
        pv = { buyVol: 0, sellVol: 0, lastTs: now };
        state.radarPriceVol.set(pKey, pv);
    }
    pv.lastTs = now;
    if (side === 'ASK') pv.buyVol += qty;
    else pv.sellVol += qty;

    const minTraded = CONFIG.icebergMinTraded;
    const maxBook = CONFIG.icebergMaxBook;
    const levels = side === 'ASK' ? (state.asks || []) : (state.bids || []);
    const match = levels.find(lv => Math.abs(lv.price - price) < 0.03);
    const tradedAtSide = side === 'ASK' ? pv.buyVol : pv.sellVol;

    if (match && match.qty > 0 && match.qty <= maxBook && tradedAtSide >= minTraded && tradedAtSide >= match.qty * 6) {
        const ratio = (tradedAtSide / match.qty).toFixed(1);
        persistDaemonLiquidityAlert(
            'ICEBERG',
            side,
            Number(price),
            '🧊 ICEBERG RELOAD',
            `₹${pKey} · ${tradedAtSide.toLocaleString()} traded vs ${match.qty.toLocaleString()} visible (${ratio}x hidden)`
        );
    }
}

function evaluateDaemonSpoofWalls(bids, asks, ltp) {
    if (!ltp) return;
    const minWall = CONFIG.spoofMinWallQty;
    const now = Date.now();
    const currentMap = {};

    const scanSide = (arr, side) => {
        (arr || []).slice(0, 12).forEach(lv => {
            if (!lv || !lv.price) return;
            const key = `${side}_${lv.price.toFixed(2)}`;
            currentMap[key] = lv;
            if (lv.qty >= minWall && !state.radarWatchedWalls[key]) {
                const pv = state.radarPriceVol.get(lv.price.toFixed(2));
                const tradedSnap = pv ? (side === 'ASK' ? pv.buyVol : pv.sellVol) : 0;
                state.radarWatchedWalls[key] = {
                    side,
                    price: lv.price,
                    qty: lv.qty,
                    orders: lv.orders || 1,
                    seenAt: now,
                    tradedAtSpawn: tradedSnap,
                };
            } else if (state.radarWatchedWalls[key] && lv.qty > state.radarWatchedWalls[key].qty) {
                state.radarWatchedWalls[key].qty = lv.qty;
            }
        });
    };
    scanSide(bids, 'BID');
    scanSide(asks, 'ASK');

    Object.keys(state.radarWatchedWalls).forEach(key => {
        const w = state.radarWatchedWalls[key];
        const cur = currentMap[key];
        const dropped = !cur || cur.qty < (w.qty * 0.2);
        if (!dropped) return;

        const ageMs = now - w.seenAt;
        const nearLtp = Math.abs(w.price - ltp) <= CONFIG.spoofNearLtpPts;
        const pv = state.radarPriceVol.get(w.price.toFixed(2));
        const curTraded = pv ? (w.side === 'ASK' ? pv.buyVol : pv.sellVol) : 0;
        const tradedDelta = Math.max(0, curTraded - (w.tradedAtSpawn || 0));

        if (ageMs >= 1500 && nearLtp && tradedDelta < (w.qty * 0.25)) {
            persistDaemonLiquidityAlert(
                'SPOOF',
                w.side,
                w.price,
                '👻 SPOOF WALL PULLED',
                `₹${w.price.toFixed(2)} · ${w.qty.toLocaleString()} qty (${w.orders} ord) pulled · only ${tradedDelta.toLocaleString()} traded`
            );
        }
        delete state.radarWatchedWalls[key];
    });
}

// 12. Handle Whale Alert & Persist to order_flow_alert_logs
async function handleWhaleAlert(side, price, qty, timeStr) {
    try {
        const today = getTodayDateStr();
        const title = `WHALE ${side === 'ASK' ? 'BUY' : 'SELL'}: ${formatQtyAbbr(qty)} at ₹${price.toFixed(1)}`;
        console.log(`🐳 ${title}`);

        await pool.execute(
            `INSERT INTO order_flow_alert_logs 
             (mode, trade_date, alert_time, symbol, instrument, alert_type, side, price, quantity, title, guidance, sound, created_at, updated_at)
             VALUES ('live', ?, ?, ?, ?, 'WHALE_RADAR', ?, ?, ?, ?, ?, 'whale_bell', NOW(), NOW())`,
            [today, timeStr, CONFIG.symbol, state.activeTradingSymbol, side, price, qty, title, 'Track absorption vs displacement']
        );
    } catch (e) {
        console.warn('Error inserting whale alert:', e.message);
    }
}

// 13. Compute Flow Intelligence, Conviction, Targets & Playbook
function computeFlowIntelligence() {
    const ltp = state.ltp;
    if (!ltp) return;

    // Sort clusters to find Top 1 anchors
    const askList = Array.from(state.allAskClusters.entries())
        .map(([price, totalQty]) => ({ price, totalQty }))
        .sort((a, b) => b.totalQty - a.totalQty);

    const bidList = Array.from(state.allBidClusters.entries())
        .map(([price, totalQty]) => ({ price, totalQty }))
        .sort((a, b) => b.totalQty - a.totalQty);

    state.tdSup = askList[0] || null; // Today Demand Anchor
    state.tdRes = bidList[0] || null; // Today Supply Anchor

    const totalAskVol = askList.reduce((sum, x) => sum + x.totalQty, 0);
    const totalBidVol = bidList.reduce((sum, x) => sum + x.totalQty, 0);
    const netVol = totalAskVol - totalBidVol;
    state.netVolume = netVol;

    // Dominance & Bias
    let ratioVal = 1.0;
    const isBullish = totalAskVol >= totalBidVol;
    if (isBullish) {
        ratioVal = totalBidVol > 0 ? (totalAskVol / totalBidVol) : (totalAskVol > 0 ? 99.0 : 1.0);
    } else {
        ratioVal = totalAskVol > 0 ? (totalBidVol / totalAskVol) : (totalBidVol > 0 ? 99.0 : 1.0);
    }
    state.dominanceRatio = Math.round(ratioVal * 100) / 100;

    const isDirectional = ratioVal >= CONFIG.dominanceThreshold;
    const currentBias = isDirectional ? (isBullish ? 'BUY' : 'SELL') : 'BALANCED';
    state.bias = currentBias;

    // Whale displacement bonus
    let whaleBonusScore = 0;
    state.whaleStatus = 'Orderly institutional flow';
    const latestWhale = state.recentTrades.find(t => t.qty >= CONFIG.minWhaleQty);
    if (latestWhale) {
        const diffWhale = ltp - latestWhale.price;
        const isWhaleBuy = (latestWhale.side === 'ASK');
        if (isWhaleBuy) {
            if (diffWhale >= CONFIG.whaleRidePts) {
                whaleBonusScore = +18;
                state.whaleStatus = `TAKING THE RIDE: ${formatQtyAbbr(latestWhale.qty)} Buy at ₹${latestWhale.price} (+${diffWhale.toFixed(1)} pts)`;
            } else if (diffWhale <= -CONFIG.whaleTrapPts) {
                whaleBonusScore = -15; // Bull Trap
                state.whaleStatus = `SUNK IN SHIP (BULL TRAP): ${formatQtyAbbr(latestWhale.qty)} Buy absorbed at ₹${latestWhale.price}`;
            }
        } else {
            if (diffWhale <= -CONFIG.whaleRidePts) {
                whaleBonusScore = +18;
                state.whaleStatus = `WATERFALL SELLING: ${formatQtyAbbr(latestWhale.qty)} Sell at ₹${latestWhale.price} (-${Math.abs(diffWhale).toFixed(1)} pts)`;
            } else if (diffWhale >= CONFIG.whaleTrapPts) {
                whaleBonusScore = +22; // Bear Trap = Short squeeze fuel!
                state.whaleStatus = `SUNK IN SHIP (BEAR TRAP): ${formatQtyAbbr(latestWhale.qty)} Sell absorbed at ₹${latestWhale.price}! Short squeeze primed!`;
            }
        }
    }

    // FOMO & Herd Radar
    let fomoBonusScore = 0;
    state.fomoStatus = 'Execution pace orderly';
    const recentBlocks = state.recentTrades.filter(t => t.qty >= CONFIG.minFomoQty).slice(0, 15);
    let fomoBuyCount = 0;
    let fomoSellCount = 0;
    recentBlocks.forEach(t => {
        if (Math.abs(t.price - ltp) <= CONFIG.fomoClusterBandPts) {
            if (t.side === 'ASK') fomoBuyCount++;
            else fomoSellCount++;
        }
    });

    if (fomoBuyCount >= 3) {
        fomoBonusScore = (currentBias === 'BUY') ? +15 : -8;
        state.fomoStatus = `FOMO BUY CASCADE: ${fomoBuyCount} block buys within 2.8 pts`;
    } else if (fomoSellCount >= 3) {
        fomoBonusScore = (currentBias === 'SELL') ? +15 : +12;
        state.fomoStatus = `PANIC CAPITULATION: ${fomoSellCount} block sells hitting Bid`;
    }

    // Session clock modifier
    const now = new Date();
    const hm = now.getHours() * 100 + now.getMinutes();
    let clockScoreMod = 0;
    if (hm >= 1145 && hm <= 1245) clockScoreMod = -12; // Lunch chop
    else if (hm >= 1315 && hm <= 1515) clockScoreMod = +8; // Afternoon squeeze

    // Conviction Score
    let baseScore = 40;
    if (ratioVal >= 3.5) baseScore += 28;
    else if (ratioVal >= 2.5) baseScore += 22;
    else if (ratioVal >= 1.8) baseScore += 14;
    else if (ratioVal >= 1.3) baseScore += 8;

    if (Math.abs(netVol) >= 1000000) baseScore += 18;
    else if (Math.abs(netVol) >= 500000) baseScore += 12;
    else if (Math.abs(netVol) >= 200000) baseScore += 8;

    state.convictionScore = Math.min(96, Math.max(35, Math.round(baseScore + whaleBonusScore + fomoBonusScore + clockScoreMod)));

    // Regime classification
    if (currentBias === 'BUY' && state.convictionScore >= 75) state.regime = 'BULLISH_SQUEEZE';
    else if (currentBias === 'SELL' && state.convictionScore >= 75) state.regime = 'BEARISH_EXPANSION';
    else state.regime = 'EQUILIBRIUM_CHOP';

    // Target Trajectory & Stop Loss
    const pTdSup = state.tdSup ? state.tdSup.price : null;
    const pTdRes = state.tdRes ? state.tdRes.price : null;

    if (currentBias === 'BUY') {
        state.target1 = (pTdRes !== null && pTdRes > ltp) ? pTdRes : (ltp + CONFIG.target1FallbackPts);
        state.target2 = state.target1 + CONFIG.target2StepPts;
        state.concreteSl = (pTdSup !== null && pTdSup <= ltp) ? (pTdSup - CONFIG.anchorSlPadPts) : (ltp - CONFIG.slBufferPts);
    } else if (currentBias === 'SELL') {
        state.target1 = (pTdSup !== null && pTdSup < ltp) ? pTdSup : (ltp - CONFIG.target1FallbackPts);
        state.target2 = state.target1 - CONFIG.target2StepPts;
        state.concreteSl = (pTdRes !== null && pTdRes >= ltp) ? (pTdRes + CONFIG.anchorSlPadPts) : (ltp + CONFIG.slBufferPts);
    } else {
        state.target1 = (pTdRes && pTdRes > ltp) ? pTdRes : (ltp + CONFIG.target1FallbackPts);
        state.target2 = (pTdSup && pTdSup < ltp) ? pTdSup : (ltp - CONFIG.target1FallbackPts);
        state.concreteSl = ltp - CONFIG.slBufferPts;
    }

    // Trade State Guard
    if (state.concreteSl && ((currentBias === 'BUY' && ltp < state.concreteSl) || (currentBias === 'SELL' && ltp > state.concreteSl))) {
        state.tradeStatus = 'INVALIDATED';
    } else if (state.target1 && ((currentBias === 'BUY' && ltp >= state.target1) || (currentBias === 'SELL' && ltp <= state.target1))) {
        state.tradeStatus = 'TARGET_HIT';
    } else if (state.lastTriggerPrice && Math.abs(ltp - state.lastTriggerPrice) >= 7.0) {
        state.tradeStatus = 'IN_FLIGHT';
    } else {
        state.tradeStatus = 'FRESH';
        state.lastTriggerPrice = ltp;
    }

    // 3-Timeline Story Narratives
    const supStr = pTdSup ? `₹${pTdSup.toFixed(0)}` : 'support';
    const resStr = pTdRes ? `₹${pTdRes.toFixed(0)}` : 'resistance';
    const t1Str = state.target1 ? `₹${state.target1.toFixed(0)}` : 'target';

    if (currentBias === 'BUY') {
        state.pastStory = `Institutional demand formed a major floor at ${supStr} (${formatQtyAbbr(state.tdSup?.totalQty)} Ask volume).`;
        state.presentStory = `Aggressive buyers hold ${state.dominanceRatio}x dominance with +${formatQtyAbbr(netVol)} net volume delta. Expanding above supply.`;
        state.futureStory = `Trajectory open toward Target 1 (${t1Str}). High probability short squeeze while price holds above ₹${state.concreteSl?.toFixed(0)}.`;
        state.playbook = `Bullish Momentum: Buy ATM/Slightly OTM Calls or deploy Bull Put Credit Spread below ${supStr}.`;
    } else if (currentBias === 'SELL') {
        state.pastStory = `Heavy supply ceiling verified at ${resStr} (${formatQtyAbbr(state.tdRes?.totalQty)} Bid volume).`;
        state.presentStory = `Aggressive sellers hold ${state.dominanceRatio}x dominance with ${formatQtyAbbr(netVol)} net volume. Downside running.`;
        state.futureStory = `Path of least resistance toward Target 1 (${t1Str}). Invalidation on 5M close above ₹${state.concreteSl?.toFixed(0)}.`;
        state.playbook = `Bearish Momentum: Buy ATM Put or deploy Bear Call Credit Spread above ${resStr}.`;
    } else {
        state.pastStory = `Order flow balanced between ${supStr} demand and ${resStr} supply.`;
        state.presentStory = `Neither buyers nor sellers hold ≥2.0x dominance. Range coiling.`;
        state.futureStory = `Wait for high-probability breakout above ${resStr} or breakdown below ${supStr}.`;
        state.playbook = `Non-Directional Range: Iron Fly / Short Strangle centered at ATM to harvest theta decay.`;
    }

    // Check if state changed significantly for instant snapshot
    const shouldSnapshotNow = (state.lastLoggedBias !== null && state.lastLoggedBias !== state.bias) ||
                              (Date.now() - state.lastSnapshotAt >= CONFIG.snapshotIntervalMs);

    if (shouldSnapshotNow) {
        persistIntelligenceSnapshot();
    }
}

// 14. Persist Intelligence Snapshot to MySQL
async function persistIntelligenceSnapshot() {
    if (!state.ltp) return;
    state.lastSnapshotAt = Date.now();
    state.lastLoggedBias = state.bias;

    const today = getTodayDateStr();
    const timeStr = getTimeStr();

    try {
        const [res] = await pool.execute(
            `INSERT INTO order_flow_intelligence_snapshots 
             (trade_date, snapshot_time, symbol, instrument, ltp, index_ltp, conviction_score, regime, bias, dominance_ratio, net_volume, total_ask_volume, total_bid_volume, td_sup, td_sup_qty, td_res, td_res_qty, yd_sup, yd_res, target1, target2, concrete_sl, trade_status, whale_status, fomo_status, past_story, present_story, future_story, playbook_suggestion, meta, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())`,
            [
                today,
                timeStr,
                CONFIG.symbol,
                state.activeTradingSymbol,
                state.ltp,
                state.indexLtp,
                state.convictionScore,
                state.regime,
                state.bias,
                state.dominanceRatio,
                state.netVolume,
                Array.from(state.allAskClusters.values()).reduce((a, b) => a + b, 0),
                Array.from(state.allBidClusters.values()).reduce((a, b) => a + b, 0),
                state.tdSup ? state.tdSup.price : null,
                state.tdSup ? state.tdSup.totalQty : null,
                state.tdRes ? state.tdRes.price : null,
                state.tdRes ? state.tdRes.totalQty : null,
                state.ydSup ? state.ydSup.price : null,
                state.ydRes ? state.ydRes.price : null,
                state.target1,
                state.target2,
                state.concreteSl,
                state.tradeStatus,
                state.whaleStatus,
                state.fomoStatus,
                state.pastStory,
                state.presentStory,
                state.futureStory,
                state.playbook,
                JSON.stringify({ cvd: state.cvd, top_ask: state.tdSup, top_bid: state.tdRes })
            ]
        );

        console.log(`💾 Snapshot logged at ${timeStr}: LTP ₹${state.ltp.toFixed(1)} | ${state.convictionScore}% ${state.regime} | ${state.bias} (${state.dominanceRatio}x)`);
    } catch (e) {
        console.warn('Error saving intelligence snapshot:', e.message);
    }
}

// 15. Periodic Batch Flush for Trades to order_flow_traded_volumes
async function flushTradeBatch() {
    if (state.pendingTrades.length === 0) return;
    const batch = state.pendingTrades.splice(0, 100);

    try {
        const values = batch.map(t => [
            t.trade_date,
            t.trade_time,
            t.symbol,
            t.instrument,
            t.side,
            t.price,
            t.quantity,
            t.source,
            null,
            new Date(),
            new Date(),
        ]);

        await pool.query(
            `INSERT IGNORE INTO order_flow_traded_volumes 
             (trade_date, trade_time, symbol, instrument, side, price, quantity, source, meta, created_at, updated_at)
             VALUES ?`,
            [values]
        );
        // console.log(`💾 Flushed ${batch.length} trades to order_flow_traded_volumes`);
    } catch (e) {
        console.warn('Error flushing trade batch:', e.message);
    }
}

function getMinuteStr(d = new Date()) {
    const parts = getTimeStr(d).split(':');
    return `${parts[0]}:${parts[1]}`; // HH:MM
}

function ensureDom1mBucket(minKey) {
    const b = state.dom1m;
    if (b.minuteKey !== minKey) {
        b.minuteKey = minKey;
        b.open = null;
        b.high = null;
        b.low = null;
        b.close = null;
        b.buyQty = 0;
        b.sellQty = 0;
        b.buyTrades = 0;
        b.sellTrades = 0;
        b.bigBuyQty = 0;
        b.bigSellQty = 0;
        b.bigBuyCount = 0;
        b.bigSellCount = 0;
        b.whaleBuyQty = 0;
        b.whaleSellQty = 0;
        b.icebergCount = 0;
        b.spoofCount = 0;
    }
}

function recordDom1mTick(ltp) {
    const p = Number(ltp || 0);
    if (!p || p <= 0) return;
    ensureDom1mBucket(getMinuteStr());
    const b = state.dom1m;
    if (b.open === null) b.open = p;
    if (b.high === null || p > b.high) b.high = p;
    if (b.low === null || p < b.low) b.low = p;
    b.close = p;
}

function recordDom1mTrade(side, price, qty) {
    const q = parseInt(qty || 0, 10);
    if (!q || q <= 0) return;
    ensureDom1mBucket(getMinuteStr());
    recordDom1mTick(price);
    const b = state.dom1m;
    if (side === 'ASK') {
        b.buyQty += q;
        b.buyTrades += 1;
        if (q >= CONFIG.minFomoQty) { b.bigBuyQty += q; b.bigBuyCount += 1; }
        if (q >= CONFIG.minWhaleQty) { b.whaleBuyQty += q; }
    } else {
        b.sellQty += q;
        b.sellTrades += 1;
        if (q >= CONFIG.minFomoQty) { b.bigSellQty += q; b.bigSellCount += 1; }
        if (q >= CONFIG.minWhaleQty) { b.whaleSellQty += q; }
    }
}

function calcDaemonObiRatio(bids, asks, n) {
    const bSum = (bids || []).slice(0, n).reduce((s, lv) => s + (parseInt(lv?.qty || 0, 10)), 0);
    const aSum = (asks || []).slice(0, n).reduce((s, lv) => s + (parseInt(lv?.qty || 0, 10)), 0);
    if (aSum <= 0) return bSum > 0 ? 99.0 : 1.0;
    return parseFloat((bSum / aSum).toFixed(3));
}

// 14b. Persist 1-minute consolidated 30-DOM Snapshot to MySQL
async function persistDomSnapshot1m() {
    if (!state.ltp || state.ltp <= 0) return;
    const today = getTodayDateStr();
    const minuteTime = getMinuteStr();
    // Skip pre-market and post-market writes outside 09:00 – 15:45 IST
    if (minuteTime < '09:00' || minuteTime > '15:45') return;
    ensureDom1mBucket(minuteTime);
    const b = state.dom1m;

    const cleanBids = (state.bids || []).slice(0, 30)
        .filter(lv => lv && lv.price > 0)
        .map(lv => ({ price: parseFloat(lv.price.toFixed(2)), qty: parseInt(lv.qty || 0, 10), orders: parseInt(lv.orders || 1, 10) }));
    const cleanAsks = (state.asks || []).slice(0, 30)
        .filter(lv => lv && lv.price > 0)
        .map(lv => ({ price: parseFloat(lv.price.toFixed(2)), qty: parseInt(lv.qty || 0, 10), orders: parseInt(lv.orders || 1, 10) }));

    const totalBidDepth = cleanBids.reduce((s, lv) => s + lv.qty, 0);
    const totalAskDepth = cleanAsks.reduce((s, lv) => s + lv.qty, 0);
    const bestBid = cleanBids.length > 0 ? cleanBids[0].price : state.bestBid;
    const bestAsk = cleanAsks.length > 0 ? cleanAsks[0].price : state.bestAsk;
    const spread = (bestBid && bestAsk) ? parseFloat(Math.max(0, bestAsk - bestBid).toFixed(2)) : 0;
    const midPrice = (bestBid && bestAsk) ? parseFloat(((bestBid + bestAsk) / 2).toFixed(2)) : state.ltp;
    const obiRatio = totalAskDepth > 0 ? parseFloat((totalBidDepth / totalAskDepth).toFixed(3)) : (totalBidDepth > 0 ? 99.0 : 1.0);

    const topBidWalls = [...cleanBids].sort((a, c) => c.qty - a.qty).slice(0, 5);
    const topAskWalls = [...cleanAsks].sort((a, c) => c.qty - a.qty).slice(0, 5);

    const cumBuy = Array.from(state.allAskClusters.values()).reduce((a, c) => a + c, 0);
    const cumSell = Array.from(state.allBidClusters.values()).reduce((a, c) => a + c, 0);
    const hasDepth = cleanBids.length > 0 && cleanAsks.length > 0;

    try {
        await pool.execute(
            `INSERT INTO order_flow_dom_snapshots_1m
             (symbol, source, instrument, trade_date, minute_time, ltp, index_ltp, atp, vtt, tbq, tsq,
              best_bid, best_ask, spread, micro_price, mid_price, open_price, high_price, low_price, close_price,
              cum_buy_qty, cum_sell_qty, cum_net_delta, min_buy_qty, min_sell_qty, min_net_delta,
              min_buy_trades, min_sell_trades, min_big_buy_qty, min_big_sell_qty, min_big_buy_count, min_big_sell_count,
              min_whale_buy_qty, min_whale_sell_qty, cvd, total_bid_depth, total_ask_depth, obi_ratio,
              obi_5, obi_10, obi_20, obi_30, bid_levels_count, ask_levels_count,
              top_bid_walls_json, top_ask_walls_json, bids_30_json, asks_30_json,
              iceberg_count, spoof_count, meta_json, created_at, updated_at)
             VALUES (?, 'HEADLESS_DAEMON', ?, ?, ?, ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?,
                     ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
              source = VALUES(source),
              instrument = COALESCE(VALUES(instrument), instrument),
              ltp = VALUES(ltp),
              index_ltp = COALESCE(VALUES(index_ltp), index_ltp),
              atp = COALESCE(VALUES(atp), atp),
              vtt = GREATEST(vtt, VALUES(vtt)),
              tbq = IF(VALUES(tbq) > 0, VALUES(tbq), tbq),
              tsq = IF(VALUES(tsq) > 0, VALUES(tsq), tsq),
              best_bid = IF(?, VALUES(best_bid), best_bid),
              best_ask = IF(?, VALUES(best_ask), best_ask),
              spread = IF(?, VALUES(spread), spread),
              micro_price = IF(?, VALUES(micro_price), micro_price),
              mid_price = IF(?, VALUES(mid_price), mid_price),
              high_price = GREATEST(COALESCE(high_price, 0), VALUES(high_price)),
              low_price = LEAST(COALESCE(low_price, VALUES(low_price)), VALUES(low_price)),
              close_price = VALUES(close_price),
              cum_buy_qty = GREATEST(cum_buy_qty, VALUES(cum_buy_qty)),
              cum_sell_qty = GREATEST(cum_sell_qty, VALUES(cum_sell_qty)),
              cum_net_delta = VALUES(cum_net_delta),
              min_buy_qty = GREATEST(min_buy_qty, VALUES(min_buy_qty)),
              min_sell_qty = GREATEST(min_sell_qty, VALUES(min_sell_qty)),
              min_net_delta = VALUES(min_net_delta),
              min_buy_trades = GREATEST(min_buy_trades, VALUES(min_buy_trades)),
              min_sell_trades = GREATEST(min_sell_trades, VALUES(min_sell_trades)),
              min_big_buy_qty = GREATEST(min_big_buy_qty, VALUES(min_big_buy_qty)),
              min_big_sell_qty = GREATEST(min_big_sell_qty, VALUES(min_big_sell_qty)),
              min_big_buy_count = GREATEST(min_big_buy_count, VALUES(min_big_buy_count)),
              min_big_sell_count = GREATEST(min_big_sell_count, VALUES(min_big_sell_count)),
              min_whale_buy_qty = GREATEST(min_whale_buy_qty, VALUES(min_whale_buy_qty)),
              min_whale_sell_qty = GREATEST(min_whale_sell_qty, VALUES(min_whale_sell_qty)),
              cvd = VALUES(cvd),
              total_bid_depth = IF(?, VALUES(total_bid_depth), total_bid_depth),
              total_ask_depth = IF(?, VALUES(total_ask_depth), total_ask_depth),
              obi_ratio = IF(?, VALUES(obi_ratio), obi_ratio),
              obi_5 = IF(?, VALUES(obi_5), obi_5),
              obi_10 = IF(?, VALUES(obi_10), obi_10),
              obi_20 = IF(?, VALUES(obi_20), obi_20),
              obi_30 = IF(?, VALUES(obi_30), obi_30),
              bid_levels_count = IF(?, VALUES(bid_levels_count), bid_levels_count),
              ask_levels_count = IF(?, VALUES(ask_levels_count), ask_levels_count),
              top_bid_walls_json = IF(?, VALUES(top_bid_walls_json), top_bid_walls_json),
              top_ask_walls_json = IF(?, VALUES(top_ask_walls_json), top_ask_walls_json),
              bids_30_json = IF(?, VALUES(bids_30_json), bids_30_json),
              asks_30_json = IF(?, VALUES(asks_30_json), asks_30_json),
              iceberg_count = GREATEST(iceberg_count, VALUES(iceberg_count)),
              spoof_count = GREATEST(spoof_count, VALUES(spoof_count)),
              meta_json = VALUES(meta_json),
              updated_at = NOW()`,
            [
                CONFIG.symbol,
                state.activeTradingSymbol,
                today,
                minuteTime,
                state.ltp,
                state.indexLtp,
                state.atp || null,
                state.vtt || 0,
                Math.round(state.tbq || 0),
                Math.round(state.tsq || 0),
                bestBid,
                bestAsk,
                spread,
                state.microPrice ? parseFloat(state.microPrice.toFixed(2)) : midPrice,
                midPrice,
                b.open ?? state.ltp,
                b.high ?? state.ltp,
                b.low ?? state.ltp,
                b.close ?? state.ltp,
                cumBuy,
                cumSell,
                cumBuy - cumSell,
                b.buyQty,
                b.sellQty,
                b.buyQty - b.sellQty,
                b.buyTrades,
                b.sellTrades,
                b.bigBuyQty,
                b.bigSellQty,
                b.bigBuyCount,
                b.bigSellCount,
                b.whaleBuyQty,
                b.whaleSellQty,
                state.cvd,
                totalBidDepth,
                totalAskDepth,
                obiRatio,
                calcDaemonObiRatio(cleanBids, cleanAsks, 5),
                calcDaemonObiRatio(cleanBids, cleanAsks, 10),
                calcDaemonObiRatio(cleanBids, cleanAsks, 20),
                calcDaemonObiRatio(cleanBids, cleanAsks, 30),
                cleanBids.length,
                cleanAsks.length,
                JSON.stringify(topBidWalls),
                JSON.stringify(topAskWalls),
                JSON.stringify(cleanBids),
                JSON.stringify(cleanAsks),
                b.icebergCount,
                b.spoofCount,
                JSON.stringify({
                    bias: state.bias,
                    regime: state.regime,
                    conviction_score: state.convictionScore,
                    dominance_ratio: state.dominanceRatio,
                    td_sup: state.tdSup,
                    td_res: state.tdRes,
                }),
                // 18 boolean flags for IF(?, ...)
                hasDepth ? 1 : 0, hasDepth ? 1 : 0, hasDepth ? 1 : 0, hasDepth ? 1 : 0, hasDepth ? 1 : 0,
                hasDepth ? 1 : 0, hasDepth ? 1 : 0, hasDepth ? 1 : 0,
                hasDepth ? 1 : 0, hasDepth ? 1 : 0, hasDepth ? 1 : 0, hasDepth ? 1 : 0,
                hasDepth ? 1 : 0, hasDepth ? 1 : 0,
                hasDepth ? 1 : 0, hasDepth ? 1 : 0,
                hasDepth ? 1 : 0, hasDepth ? 1 : 0,
            ]
        );
        b.lastFlushedMinute = minuteTime;

        // Compute & persist Phase 1/2 intelligence fields + micro-events + dynamic S/R headless
        const intel = microTracker.computeMinuteIntel(minuteTime, {
            minute_time: minuteTime,
            ltp: state.ltp,
            open_price: b.open ?? state.ltp,
            high_price: b.high ?? state.ltp,
            low_price: b.low ?? state.ltp,
            close_price: b.close ?? state.ltp,
            min_buy_qty: b.buyQty,
            min_sell_qty: b.sellQty,
            cvd: state.cvd,
            obi_ratio: obiRatio,
            total_bid_depth: totalBidDepth,
            total_ask_depth: totalAskDepth,
        });
        const minOiDelta = (state.oi > 0 && state.prevSnapshotOi !== null) ? (state.oi - state.prevSnapshotOi) : null;
        if (state.oi > 0) {
            state.prevSnapshotOi = state.oi;
        }
        await pool.execute(
            `UPDATE order_flow_dom_snapshots_1m
             SET oi = IF(? > 0, ?, oi),
                 min_oi_delta = COALESCE(?, min_oi_delta),
                 iceberg_max_score = GREATEST(COALESCE(iceberg_max_score, 0), ?),
                 reload_events_count = GREATEST(COALESCE(reload_events_count, 0), ?),
                 sweep_events_count = GREATEST(COALESCE(sweep_events_count, 0), ?),
                 mtf_confluence_json = ?,
                 market_state = ?,
                 regime_label = ?,
                 ad_phase = ?,
                 bull_rev_prob = GREATEST(COALESCE(bull_rev_prob, 0), ?),
                 bear_rev_prob = GREATEST(COALESCE(bear_rev_prob, 0), ?)
             WHERE symbol = ? AND trade_date = ? AND minute_time = ?`,
            [
                state.oi || 0, state.oi || 0, minOiDelta,
                intel.iceberg_max_score, intel.reload_events_count, intel.sweep_events_count,
                intel.mtf_confluence_json, intel.market_state, intel.regime_label,
                intel.ad_phase, intel.bull_rev_prob, intel.bear_rev_prob,
                CONFIG.symbol, today, minuteTime,
            ]
        );
        await microTracker.syncDynamicLevels(pool, today, minuteTime);
        await microTracker.flushEvents(pool);

        logBnf('INFO', `DOM_1M ${today} ${minuteTime} | ltp=${state.ltp} | oi=${state.oi || 0} dOi=${minOiDelta ?? 0} | depth=${totalBidDepth}/${totalAskDepth} | obi=${obiRatio} | minDelta=${b.buyQty - b.sellQty} | ice=${b.icebergCount}/${intel.iceberg_max_score}% spf=${b.spoofCount} rel=${intel.reload_events_count} swp=${intel.sweep_events_count} state=${intel.market_state}`);
    } catch (e) {
        logBnf('WARN', `Error saving 1m DOM snapshot: ${e.message}`);
    }
}

// Timer for 1m DOM snapshot consolidation
setInterval(persistDomSnapshot1m, 60000);
// Flush queued micro-events every 10s
setInterval(() => { if (pool) microTracker.flushEvents(pool); }, 10000);

// Timer for batch flush
setInterval(flushTradeBatch, CONFIG.tradeBatchFlushMs);

// Periodic contract sanity check every 3m (auto-switches if an earlier active expiry appears after morning instruments sync)
setInterval(async () => {
    const switched = await resolveActiveInstrument({ isRecheck: true });
    if (switched && state.ws) {
        try {
            state.ws.close(4001, 'Switching to earlier active future expiry');
        } catch (_) {}
    }
}, 180000);

// Periodic keepalive / status ticker every 15s + Active Stale-Feed Watchdog (prevents silent half-open freezes)
function isLiquidMarketHoursIST() {
    const now = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Kolkata' }));
    const day = now.getDay();
    if (day === 0 || day === 6) return false;
    const mins = now.getHours() * 60 + now.getMinutes();
    return mins >= (9 * 60 + 16) && mins <= (15 * 60 + 25);
}

setInterval(() => {
    const nowMs = Date.now();
    const isOpen = state.ws && state.ws.readyState === WebSocket.OPEN;
    if (isOpen) {
        try { state.ws.ping(); } catch (_) {}
    }

    const msgAgeSec = state.lastMessageAt ? Math.round((nowMs - state.lastMessageAt) / 1000) : null;
    const dataAgeSec = state.lastVttChangeAt ? Math.round((nowMs - state.lastVttChangeAt) / 1000) : null;
    const bookAgeSec = state.lastBookChangeAt ? Math.round((nowMs - state.lastBookChangeAt) / 1000) : null;

    if (isOpen && isLiquidMarketHoursIST()) {
        if (msgAgeSec !== null && msgAgeSec >= 45) {
            logBnf('ERROR', `WATCHDOG: No WebSocket message for ${msgAgeSec}s! Terminating stale socket and forcing reconnect...`);
            try { state.ws.terminate(); } catch (_) {}
            scheduleReconnect();
            return;
        }
        // BankNifty Futures can go 90-180s without a trade print during midday lulls while the order book stays live.
        // Only force-reconnect if BOTH trade VTT (240s+) AND book depth/OI (120s+) have stopped changing.
        if (dataAgeSec !== null && dataAgeSec >= 240 && (bookAgeSec === null || bookAgeSec >= 120)) {
            logBnf('ERROR', `WATCHDOG: No LTP/VTT (${dataAgeSec}s) or Book/OI (${bookAgeSec ?? '-'}s) change during market hours! Terminating frozen feed and forcing reconnect...`);
            try { state.ws.terminate(); } catch (_) {}
            scheduleReconnect();
            return;
        }
    }

    const timeStr = getTimeStr();
    const ltpStr = state.ltp ? `₹${state.ltp.toFixed(1)}` : 'Waiting for ticks';
    const statusLbl = !isOpen ? 'CONNECTING' : ((msgAgeSec !== null && msgAgeSec > 20) ? `STALE (${msgAgeSec}s)` : 'FEED ONLINE');
    logBnf('INFO', `Status: ${statusLbl} | LTP: ${ltpStr} | OI: ${state.oi || 0} | msgAge=${msgAgeSec ?? '-'}s dataAge=${dataAgeSec ?? '-'}s bookAge=${bookAgeSec ?? '-'}s | Bias: ${state.bias} (${state.dominanceRatio}x) | Pending Trades: ${state.pendingTrades.length}`);
}, 15000);

// Global Error Boundaries to ensure 100% daemon uptime
process.on('uncaughtException', (err) => {
    logBnf('ERROR', `Uncaught Exception: ${err.stack || err.message}`);
});

process.on('unhandledRejection', (reason, promise) => {
    logBnf('ERROR', `Unhandled Rejection: ${reason}`);
});

// Main Starter
async function main() {
    logBnf('INFO', '====================================================');
    logBnf('INFO', 'INITIALIZING ISOLATED BANKNIFTY 30-DEPTH DAEMON');
    logBnf('INFO', '====================================================');

    await resolveActiveInstrument();
    await fetchYesterdayAnchors();
    await fetchTodayExistingTrades();
    await initProtobuf();
    await connectFeed();
}

main().catch(err => {
    console.error('Fatal initialization error:', err);
    process.exit(1);
});
