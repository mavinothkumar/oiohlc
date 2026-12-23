export function createMicrostructureTracker(opts = {}) {
    const symbol = String(opts.symbol || 'NIFTY').toUpperCase();
    const isBnf = symbol === 'BANKNIFTY';
    const scale = opts.scale || (isBnf ? 2.0 : 1.0);
    const zoneStep = opts.zoneStep || (isBnf ? 10 : 5);
    const minReloadQty = opts.minReloadQty || (isBnf ? 300 : 600);
    const minSweepQty = opts.minSweepQty || (isBnf ? 750 : 1500);
    const minSweepDisp = opts.minSweepDisp || (isBnf ? 3.0 : 1.5);
    const minZoneQty = opts.minZoneQty || (isBnf ? 800 : 1500);
    const minIcebergExec = opts.minIcebergExec || (isBnf ? 300 : 600);

    const bookState = new Map();
    const eventCooldowns = new Map();
    const dynamicZones = new Map();
    const minuteBuckets = {};
    const pendingEvents = [];
    const tradeWindow = [];
    const rolling1mBars = [];

    function getIstDateTimeStr(dateObj = new Date()) {
        const ist = new Date(dateObj.toLocaleString('en-US', { timeZone: 'Asia/Kolkata' }));
        const pad = (n) => String(n).padStart(2, '0');
        return `${ist.getFullYear()}-${pad(ist.getMonth() + 1)}-${pad(ist.getDate())} ${pad(ist.getHours())}:${pad(ist.getMinutes())}:${pad(ist.getSeconds())}`;
    }

    function inSessionWindow(minuteTime) {
        return minuteTime >= '09:00' && minuteTime <= '15:45';
    }

    function ensureMinBucket(minKey) {
        if (!minuteBuckets[minKey]) {
            minuteBuckets[minKey] = {
                reloadCount: 0,
                sweepCount: 0,
                icebergMaxScore: 0,
                reloadedLevels: {},
            };
        }
        const keys = Object.keys(minuteBuckets).sort();
        if (keys.length > 10) {
            for (let i = 0; i < keys.length - 10; i++) delete minuteBuckets[keys[i]];
        }
        return minuteBuckets[minKey];
    }

    function shouldLogEvent(key, cooldownMs) {
        const now = Date.now();
        const prev = eventCooldowns.get(key) || 0;
        if ((now - prev) < cooldownMs) return false;
        eventCooldowns.set(key, now);
        return true;
    }

    function bucketZone(price) {
        return Math.round(Number(price || 0) / zoneStep) * zoneStep;
    }

    function queueEvent(tradeDate, minuteTime, instrument, evt) {
        if (!inSessionWindow(minuteTime)) return;
        pendingEvents.push({
            symbol,
            instrument: instrument || null,
            trade_date: tradeDate,
            minute_time: minuteTime,
            event_ts: getIstDateTimeStr(),
            event_ms: Date.now(),
            event_type: evt.event_type,
            side: evt.side,
            price: Number(evt.price || 0),
            qty: Math.max(0, parseInt(evt.qty || 0, 10)),
            levels_cleared: Math.max(0, Math.min(255, parseInt(evt.levels_cleared || 0, 10))),
            score: Math.max(0, Math.min(100, parseInt(evt.score || 0, 10))),
            price_displacement: evt.price_displacement !== undefined ? Number(evt.price_displacement) : null,
            details_json: evt.details_json ? JSON.stringify(evt.details_json) : null,
        });
        if (pendingEvents.length > 200) pendingEvents.shift();
    }

    function computeIcebergScore(entry, ltp, price) {
        if (!entry || !entry.lastQty || entry.lastQty <= 0) return 0;
        const exec = entry.execWindowQty || 0;
        if (exec < minIcebergExec) return 0;

        const ratio = exec / Math.max(1, entry.lastQty);
        let ratioPts = 0;
        if (ratio >= 8) ratioPts = 30;
        else if (ratio >= 5) ratioPts = 24;
        else if (ratio >= 3) ratioPts = 16;
        else if (ratio >= 1.8) ratioPts = 8;

        const rc = entry.reloadCount || 0;
        let reloadPts = Math.min(18, rc * 6);
        if (rc >= 1 && entry.avgReloadMs > 0 && entry.avgReloadMs <= 8000) reloadPts += 7;
        else if (rc >= 1 && entry.avgReloadMs <= 18000) reloadPts += 4;
        reloadPts = Math.min(25, reloadPts);

        const dist = ltp ? Math.abs(ltp - price) : 99;
        let stallPts = 0;
        if (dist <= 0.6 * scale && exec >= minIcebergExec * 2) stallPts = 20;
        else if (dist <= 1.2 * scale && exec >= minIcebergExec * 1.3) stallPts = 14;
        else if (dist <= 2.0 * scale) stallPts = 8;

        let consistPts = 0;
        const samples = entry.qtySamples || [];
        if (samples.length >= 3) {
            const avg = samples.reduce((a, b) => a + b, 0) / samples.length;
            if (avg > 0) {
                const variance = samples.reduce((s, v) => s + Math.pow(v - avg, 2), 0) / samples.length;
                const cv = Math.sqrt(variance) / avg;
                if (cv <= 0.15) consistPts = 15;
                else if (cv <= 0.30) consistPts = 10;
                else if (cv <= 0.50) consistPts = 5;
            }
        }
        return Math.min(100, Math.round(ratioPts + reloadPts + stallPts + consistPts));
    }

    function processSide(levels, side, now, ltp, tradeDate, minuteTime, instrument, minBucket, activeKeys) {
        const zoneTotals = {};
        (levels || []).forEach(lv => {
            if (!lv || !lv.price) return;
            const price = Number(lv.price);
            const qty = parseInt(lv.qty || 0, 10);
            if (price <= 0 || qty < 0) return;

            const z = bucketZone(price);
            zoneTotals[z] = (zoneTotals[z] || 0) + qty;

            const key = `${side}_${price.toFixed(2)}`;
            activeKeys.add(key);

            let entry = bookState.get(key);
            if (!entry) {
                bookState.set(key, {
                    side,
                    price,
                    lastChangeTs: now,
                    lastQty: qty,
                    peakQty: qty,
                    execSinceLast: 0,
                    execWindowQty: 0,
                    lastExecTs: 0,
                    reloadCount: 0,
                    totalRefilledQty: 0,
                    avgReloadMs: 0,
                    lastDropTs: 0,
                    lastDropPeakQty: 0,
                    qtySamples: qty > 0 ? [qty] : [],
                    icebergScore: 0,
                });
                return;
            }

            if ((now - entry.lastExecTs) > 120000) {
                entry.execWindowQty = 0;
                entry.reloadCount = 0;
                entry.avgReloadMs = 0;
            }

            const deltaRaw = qty - entry.lastQty;
            if (deltaRaw !== 0) {
                entry.lastChangeTs = now;
                // Detect drop -> refill reload cycle (>=70% refill within 30s)
                if (qty < entry.lastQty && (entry.lastQty - qty) >= Math.round(minReloadQty * 0.35)) {
                    if (entry.peakQty >= Math.round(minReloadQty * 0.5) && qty <= entry.peakQty * 0.55) {
                        entry.lastDropTs = now;
                        entry.lastDropPeakQty = entry.peakQty;
                    }
                } else if (
                    entry.lastDropTs > 0 &&
                    (now - entry.lastDropTs) <= 30000 &&
                    qty >= entry.lastDropPeakQty * 0.70 &&
                    (qty - entry.lastQty) >= Math.round(minReloadQty * 0.25)
                ) {
                    const reloadMs = now - entry.lastDropTs;
                    const refillQty = qty - entry.lastQty;
                    entry.reloadCount += 1;
                    entry.totalRefilledQty += refillQty;
                    entry.avgReloadMs = entry.avgReloadMs > 0
                        ? Math.round((entry.avgReloadMs * 0.6) + (reloadMs * 0.4))
                        : reloadMs;
                    entry.lastDropTs = 0;

                    minBucket.reloadCount += 1;
                    minBucket.reloadedLevels[key] = { price, side, count: entry.reloadCount };

                    // High-conviction reload logging only (prevents DB bloat)
                    if (entry.reloadCount >= 2 && refillQty >= minReloadQty && shouldLogEvent(`RELOAD_${key}`, 30000)) {
                        queueEvent(tradeDate, minuteTime, instrument, {
                            event_type: 'RELOAD',
                            side,
                            price,
                            qty: refillQty,
                            score: Math.min(100, 40 + (entry.reloadCount * 15)),
                            details_json: {
                                reload_count: entry.reloadCount,
                                visible_qty: qty,
                                prev_peak_qty: entry.lastDropPeakQty,
                                reload_ms: reloadMs,
                            },
                        });
                    }
                }

                if (qty > entry.peakQty) entry.peakQty = qty;
                entry.execSinceLast = 0;
                entry.lastQty = qty;
                if (qty > 0) {
                    entry.qtySamples.push(qty);
                    if (entry.qtySamples.length > 8) entry.qtySamples.shift();
                }
            }

            const score = computeIcebergScore(entry, ltp, price);
            entry.icebergScore = score;
            if (score > minBucket.icebergMaxScore) {
                minBucket.icebergMaxScore = score;
            }
            if (score >= 60 && shouldLogEvent(`ICEBERG_${key}`, 20000)) {
                queueEvent(tradeDate, minuteTime, instrument, {
                    event_type: 'ICEBERG',
                    side,
                    price,
                    qty: entry.execWindowQty,
                    score,
                    details_json: {
                        visible_qty: qty,
                        exec_window_qty: entry.execWindowQty,
                        ratio: qty > 0 ? Number((entry.execWindowQty / qty).toFixed(2)) : 0,
                        reload_count: entry.reloadCount,
                    },
                });
            }
        });

        // Update Dynamic S/R zones
        const zoneSide = side === 'BID' ? 'SUPPORT' : 'RESISTANCE';
        Object.entries(zoneTotals).forEach(([zStr, qty]) => {
            if (qty < minZoneQty) return;
            const pz = Number(zStr);
            const zKey = pz.toFixed(2);
            let z = dynamicZones.get(zKey);
            if (!z) {
                z = {
                    price_zone: pz,
                    side: zoneSide,
                    status: 'ACTIVE',
                    score: 20,
                    touches: 0,
                    absorptions: 0,
                    reloads: 0,
                    spoof_pulls: 0,
                    peak_resting_qty: qty,
                    last_touch_ms: 0,
                    last_event_ms: now,
                };
                dynamicZones.set(zKey, z);
            }
            z.last_event_ms = now;
            if (qty > z.peak_resting_qty) z.peak_resting_qty = qty;
            if (ltp > 0 && Math.abs(ltp - pz) <= (2.5 * scale) && (now - z.last_touch_ms) > 15000) {
                z.touches += 1;
                z.last_touch_ms = now;
            }
        });
    }

    function onDepth(bids, asks, ltp, tradeDate, minuteTime, instrument) {
        if (!inSessionWindow(minuteTime)) return;
        const now = Date.now();
        const minBucket = ensureMinBucket(minuteTime);
        const activeKeys = new Set();

        processSide(bids, 'BID', now, Number(ltp || 0), tradeDate, minuteTime, instrument, minBucket, activeKeys);
        processSide(asks, 'ASK', now, Number(ltp || 0), tradeDate, minuteTime, instrument, minBucket, activeKeys);

        // Apply reload counts & lifecycle scoring to dynamic zones
        Object.values(minBucket.reloadedLevels).forEach(rl => {
            const z = dynamicZones.get(bucketZone(rl.price).toFixed(2));
            if (z && rl.count > z.reloads) z.reloads = rl.count;
        });

        for (const [k, z] of dynamicZones.entries()) {
            const ageMin = (now - z.last_event_ms) / 60000;
            if (ageMin > 45) z.status = 'EXPIRED';
            else if (z.side === 'SUPPORT' && ltp > 0 && ltp < z.price_zone - (6 * scale) && z.touches >= 1) {
                z.side = 'RESISTANCE';
                z.status = 'FLIPPED';
            } else if (z.side === 'RESISTANCE' && ltp > 0 && ltp > z.price_zone + (6 * scale) && z.touches >= 1) {
                z.side = 'SUPPORT';
                z.status = 'FLIPPED';
            }
            const sizePts = Math.min(30, Math.round((z.peak_resting_qty / (minZoneQty * 3.3)) * 18));
            const touchPts = Math.min(25, z.touches * 5);
            const reloadPts = Math.min(20, z.reloads * 6);
            const flipBonus = z.status === 'FLIPPED' ? 10 : 0;
            const penalty = Math.min(20, Math.floor(ageMin / 3));
            z.score = Math.max(5, Math.min(100, sizePts + touchPts + reloadPts + flipBonus - penalty));
            if (z.status === 'EXPIRED' && dynamicZones.size > 40) dynamicZones.delete(k);
        }

        // Prune stale book levels
        for (const [k, v] of bookState.entries()) {
            if (!activeKeys.has(k) && (now - v.lastChangeTs) > 180000) bookState.delete(k);
        }
    }

    function onTrade(side, price, qty, tradeDate, minuteTime, instrument) {
        if (!inSessionWindow(minuteTime)) return;
        const p = Number(price || 0);
        const q = parseInt(qty || 0, 10);
        if (p <= 0 || q <= 0) return;

        const now = Date.now();
        const normSide = (side === 'ASK' || side === 'BUY') ? 'ASK' : 'BID';
        const key = `${normSide}_${p.toFixed(2)}`;
        let entry = bookState.get(key);
        if (!entry) {
            for (const v of bookState.values()) {
                if (v.side === normSide && Math.abs(v.price - p) <= 0.1 * scale) {
                    entry = v;
                    break;
                }
            }
        }
        if (entry) {
            entry.execSinceLast += q;
            entry.execWindowQty += q;
            entry.lastExecTs = now;
        }

        tradeWindow.push({ ts: now, side: normSide, price: p, qty: q });
        while (tradeWindow.length > 0 && (now - tradeWindow[0].ts) > 2500) tradeWindow.shift();

        const sameSide = tradeWindow.filter(t => t.side === normSide);
        if (sameSide.length >= 2) {
            const prices = sameSide.map(t => t.price);
            const minP = Math.min(...prices);
            const maxP = Math.max(...prices);
            const distinctLevels = new Set(prices.map(x => x.toFixed(2))).size;
            const displacement = maxP - minP;
            const totalQty = sameSide.reduce((s, t) => s + t.qty, 0);

            if (distinctLevels >= 3 && displacement >= minSweepDisp && totalQty >= minSweepQty) {
                const sweepSide = normSide === 'ASK' ? 'BUY' : 'SELL';
                if (shouldLogEvent(`SWEEP_${sweepSide}`, 5000)) {
                    const mb = ensureMinBucket(minuteTime);
                    mb.sweepCount += 1;
                    const score = Math.min(100, Math.round(45 + distinctLevels * 10 + Math.min(25, displacement * 4)));
                    queueEvent(tradeDate, minuteTime, instrument, {
                        event_type: 'LIQ_SWEEP',
                        side: sweepSide,
                        price: p,
                        qty: totalQty,
                        levels_cleared: distinctLevels,
                        score,
                        price_displacement: Number(displacement.toFixed(2)),
                        details_json: {
                            min_price: minP,
                            max_price: maxP,
                            prints_count: sameSide.length,
                            window_ms: 2500,
                        },
                    });
                }
            }
        }
    }

    function computeMinuteIntel(minuteTime, bar) {
        const idx = rolling1mBars.findIndex(x => x.minute_time === minuteTime);
        if (idx >= 0) rolling1mBars[idx] = { ...rolling1mBars[idx], ...bar };
        else rolling1mBars.push(bar);
        while (rolling1mBars.length > 20) rolling1mBars.shift();

        const list = rolling1mBars;
        const slice15 = list.slice(-15);
        const slice5 = list.slice(-5);
        const first = slice15[0] || bar;

        const priceDelta15 = Number(bar.close_price || bar.ltp) - Number(first.open_price || first.ltp);
        const cvdDelta15 = Number(bar.cvd || 0) - Number(first.cvd || 0);
        const highs = slice15.map(x => Number(x.high_price || x.ltp || 0)).filter(v => v > 0);
        const lows = slice15.map(x => Number(x.low_price || x.ltp || 0)).filter(v => v > 0);
        const range15 = (highs.length && lows.length) ? (Math.max(...highs) - Math.min(...lows)) : 0;
        const ranges = slice15.map(x => Math.max(0, Number(x.high_price || x.ltp) - Number(x.low_price || x.ltp)));
        const avgAtr = ranges.length ? (ranges.reduce((a, b) => a + b, 0) / ranges.length) : 0;
        const depths = slice15.map(x => Number(x.total_bid_depth || 0) + Number(x.total_ask_depth || 0)).filter(v => v > 0);
        const avgDepth = depths.length ? (depths.reduce((a, b) => a + b, 0) / depths.length) : 0;
        const curDepth = Number(bar.total_bid_depth || 0) + Number(bar.total_ask_depth || 0);

        let trendAxis = 'RANGE';
        if (priceDelta15 >= 12 * scale && cvdDelta15 > 0) trendAxis = 'TREND_UP';
        else if (priceDelta15 <= -12 * scale && cvdDelta15 < 0) trendAxis = 'TREND_DOWN';

        let volAxis = 'NORMAL_VOL';
        if (avgAtr > 0 && avgAtr <= 4.0 * scale) volAxis = 'LOW_VOL';
        else if (avgAtr >= 12.0 * scale) volAxis = 'HIGH_VOL';

        let bookAxis = 'NORMAL_BOOK';
        if (avgDepth > 0 && curDepth >= avgDepth * 1.25) bookAxis = 'THICK_BOOK';
        else if (avgDepth > 0 && curDepth <= avgDepth * 0.75) bookAxis = 'THIN_BOOK';

        const regimeLabel = `${trendAxis} | ${volAxis} | ${bookAxis}`;

        let adPhase = 'NEUTRAL';
        const tightRange = range15 > 0 && range15 <= 22 * scale;
        if (slice15.length >= 3) {
            if (tightRange && priceDelta15 <= 4 * scale && cvdDelta15 > 1000) adPhase = 'ACCUMULATION';
            else if (tightRange && priceDelta15 >= -4 * scale && cvdDelta15 < -1000) adPhase = 'DISTRIBUTION';
            else if (priceDelta15 >= 12 * scale && cvdDelta15 > 500) adPhase = 'MARKUP';
            else if (priceDelta15 <= -12 * scale && cvdDelta15 < -500) adPhase = 'MARKDOWN';
        }

        const tfs = {};
        let bullCnt = 0, bearCnt = 0;
        [1, 3, 5, 15].forEach(win => {
            const s = list.slice(-win);
            let buy = 0, sell = 0, obiSum = 0, obiN = 0;
            s.forEach(x => {
                buy += parseInt(x.min_buy_qty || 0, 10);
                sell += parseInt(x.min_sell_qty || 0, 10);
                if (x.obi_ratio !== null && x.obi_ratio !== undefined) {
                    obiSum += Number(x.obi_ratio || 1);
                    obiN++;
                }
            });
            const tot = buy + sell;
            const delta = buy - sell;
            const dr = tot > 0 ? Number((delta / tot).toFixed(3)) : 0;
            const cvdDiff = Number(s[s.length - 1]?.cvd || 0) - Number(s[0]?.cvd || 0);
            const cvdTrend = cvdDiff > 500 ? 'UP' : (cvdDiff < -500 ? 'DOWN' : 'FLAT');
            const bias = dr >= 0.12 ? 'BULL' : (dr <= -0.12 ? 'BEAR' : 'NEUTRAL');
            if (bias === 'BULL') bullCnt++;
            if (bias === 'BEAR') bearCnt++;
            tfs[`${win}m`] = { tf: `${win}m`, bars: s.length, buy, sell, delta, deltaRatio: dr, bias, cvdTrend, obi: obiN > 0 ? Number((obiSum / obiN).toFixed(2)) : 1.0 };
        });

        const alignment = bullCnt >= 3 ? `${bullCnt}/4 BULL` : (bearCnt >= 3 ? `${bearCnt}/4 BEAR` : (bullCnt > bearCnt ? `${bullCnt}/4 LEAN BULL` : (bearCnt > bullCnt ? `${bearCnt}/4 LEAN BEAR` : 'MIXED')));
        const mtfJson = { updated_at: minuteTime, alignment, bull_count: bullCnt, bear_count: bearCnt, timeframes: tfs };

        const mb = ensureMinBucket(minuteTime);
        let bullRev = 0, bearRev = 0;
        if (priceDelta15 <= -6 * scale && cvdDelta15 > 1000) bullRev += 25;
        if (priceDelta15 >= 6 * scale && cvdDelta15 < -1000) bearRev += 25;
        if (slice5.length >= 2) {
            const prev = slice5[slice5.length - 2];
            if ((prev.min_sell_qty || 0) > minSweepQty && (bar.min_sell_qty || 0) < (prev.min_sell_qty || 0) * 0.65 && priceDelta15 <= 0) bullRev += 20;
            if ((prev.min_buy_qty || 0) > minSweepQty && (bar.min_buy_qty || 0) < (prev.min_buy_qty || 0) * 0.65 && priceDelta15 >= 0) bearRev += 20;
        }
        if (mb.icebergMaxScore >= 60) {
            if (adPhase === 'ACCUMULATION') bullRev += 20;
            if (adPhase === 'DISTRIBUTION') bearRev += 20;
        }
        if (Number(bar.obi_ratio || 1) >= 1.35 && priceDelta15 < 0) bullRev += 15;
        if (Number(bar.obi_ratio || 1) <= 0.72 && priceDelta15 > 0) bearRev += 15;
        bullRev = Math.min(100, bullRev);
        bearRev = Math.min(100, bearRev);

        let marketState = 'CONSOLIDATION';
        if (bullRev >= 65 && bullRev >= bearRev + 10) marketState = 'REVERSAL_CANDIDATE_UP';
        else if (bearRev >= 65 && bearRev >= bullRev + 10) marketState = 'REVERSAL_CANDIDATE_DOWN';
        else if (volAxis === 'LOW_VOL' && range15 > 0 && range15 <= 12 * scale) marketState = 'VOL_COMPRESSION';
        else if (trendAxis === 'TREND_UP' || (bullCnt >= 3 && priceDelta15 > 5 * scale)) marketState = 'EXPANSION_UP';
        else if (trendAxis === 'TREND_DOWN' || (bearCnt >= 3 && priceDelta15 < -5 * scale)) marketState = 'EXPANSION_DOWN';

        return {
            iceberg_max_score: mb.icebergMaxScore || 0,
            reload_events_count: mb.reloadCount || 0,
            sweep_events_count: mb.sweepCount || 0,
            mtf_confluence_json: JSON.stringify(mtfJson),
            market_state: marketState,
            regime_label: regimeLabel,
            ad_phase: adPhase,
            bull_rev_prob: bullRev,
            bear_rev_prob: bearRev,
        };
    }

    async function flushEvents(pool) {
        if (!pendingEvents.length) return;
        const batch = pendingEvents.splice(0, 50);
        for (const e of batch) {
            try {
                await pool.execute(
                    `INSERT INTO order_flow_micro_events
                     (symbol, instrument, trade_date, minute_time, event_ts, event_ms, event_type, side, price, qty, levels_cleared, score, price_displacement, details_json, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())`,
                    [
                        e.symbol, e.instrument, e.trade_date, e.minute_time, e.event_ts, e.event_ms,
                        e.event_type, e.side, e.price, e.qty, e.levels_cleared, e.score,
                        e.price_displacement, e.details_json,
                    ]
                );
            } catch (err) {
                console.warn(`[${symbol}] micro event insert error:`, err.message);
            }
        }
    }

    async function syncDynamicLevels(pool, tradeDate, minuteTime) {
        if (!inSessionWindow(minuteTime) || dynamicZones.size === 0) return;
        const top = Array.from(dynamicZones.values())
            .sort((a, b) => b.score - a.score)
            .slice(0, 16);
        const nowIst = getIstDateTimeStr();
        for (const z of top) {
            try {
                await pool.execute(
                    `INSERT INTO order_flow_dynamic_levels
                     (symbol, trade_date, price_zone, side, status, score, touches, absorptions, reloads, spoof_pulls, peak_resting_qty, last_event_ts, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE
                      side = VALUES(side),
                      status = VALUES(status),
                      score = VALUES(score),
                      touches = GREATEST(touches, VALUES(touches)),
                      absorptions = GREATEST(absorptions, VALUES(absorptions)),
                      reloads = GREATEST(reloads, VALUES(reloads)),
                      spoof_pulls = GREATEST(spoof_pulls, VALUES(spoof_pulls)),
                      peak_resting_qty = GREATEST(peak_resting_qty, VALUES(peak_resting_qty)),
                      last_event_ts = VALUES(last_event_ts),
                      updated_at = NOW()`,
                    [
                        symbol, tradeDate, z.price_zone, z.side, z.status, z.score,
                        z.touches, z.absorptions, z.reloads, z.spoof_pulls, z.peak_resting_qty, nowIst,
                    ]
                );
            } catch (err) {
                console.warn(`[${symbol}] dynamic level upsert error:`, err.message);
            }
        }
    }

    return {
        onDepth,
        onTrade,
        computeMinuteIntel,
        flushEvents,
        syncDynamicLevels,
    };
}
