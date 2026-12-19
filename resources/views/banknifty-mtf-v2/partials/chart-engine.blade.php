<script>
(() => {
    let chartPayload = null;
    let hoverIdx = -1;
    let pollTimer = null;
    let soundOn = true;
    let modalTimer = null;
    const seenAlerts = new Set();
    let seeded = false;
    let alarmSettings = {
        opt_flow_pct: 70, stock_weight_pct: 80, strike_skew_pct: 80, confluence_min: 80,
        enable_a_plus: true, enable_a_grade: true, enable_bull_abs: true, enable_bear_abs: true,
        enable_bull_trap: true, enable_bear_trap: true, enable_exhaustion: true,
        enable_opt_flow: true, enable_stock_wt: true, enable_oi_skew: true,
        sound_enabled: true, popup_enabled: true, auto_close_sec: 12, chime_style: 'chime',
    };

    // Load saved alarm settings from server API (with localStorage mirror)
    fetch('/api/banknifty-alarm-settings').then(r => r.json()).then(j => {
        if (j.success && j.settings) {
            alarmSettings = { ...alarmSettings, ...j.settings };
            soundOn = !!alarmSettings.sound_enabled;
            const btn = document.getElementById('btn-v2-sound');
            if (btn) btn.textContent = soundOn ? '🔊' : '🔇';
        }
    }).catch(() => {});

    function isAlertEnabled(al) {
        if (al.grade === 'A+' && !alarmSettings.enable_a_plus) return false;
        if (al.grade === 'A' && !alarmSettings.enable_a_grade) return false;
        if (al.badge === 'BULL_ABS' && !alarmSettings.enable_bull_abs) return false;
        if (al.badge === 'BEAR_ABS' && !alarmSettings.enable_bear_abs) return false;
        if (al.badge === 'BULL_TRAP' && !alarmSettings.enable_bull_trap) return false;
        if (al.badge === 'BEAR_TRAP' && !alarmSettings.enable_bear_trap) return false;
        if (al.grade === 'EXH' && !alarmSettings.enable_exhaustion) return false;
        return true;
    }

    // Interactive Zoom & Pan viewport (indices into chartPayload.candles)
    let viewStart = 0;
    let viewCount = 0; // 0 = fit all
    let isDragging = false;
    let dragStartX = 0;
    let dragStartView = 0;
    let dragMoved = false;

    // Nifty V2-style Candle-by-Candle Backtest Replay State
    let selectedIdx = -1; // -1 = live / all candles
    let replayTimer = null;
    let panelSyncTimer = null;

    const canvas = document.getElementById('bnfv2-canvas');
    const ctx = canvas.getContext('2d');

    function playChime() {
        if (!soundOn) return;
        try {
            const ac = new (window.AudioContext || window.webkitAudioContext)();
            [523.25, 659.25].forEach((f, i) => {
                const o = ac.createOscillator(), g = ac.createGain();
                o.frequency.value = f;
                g.gain.setValueAtTime(0.001, ac.currentTime + i * 0.12);
                g.gain.exponentialRampToValueAtTime(0.15, ac.currentTime + i * 0.12 + 0.03);
                g.gain.exponentialRampToValueAtTime(0.001, ac.currentTime + i * 0.12 + 0.3);
                o.connect(g); g.connect(ac.destination);
                o.start(ac.currentTime + i * 0.12); o.stop(ac.currentTime + i * 0.12 + 0.32);
            });
        } catch (_) {}
    }

    window.toggleV2Sound = () => {
        soundOn = !soundOn;
        document.getElementById('btn-v2-sound').textContent = soundOn ? '🔊' : '🔇';
    };

    window.closeBnfV2Modal = () => {
        if (modalTimer) { clearInterval(modalTimer); modalTimer = null; }
        const m = document.getElementById('bnfv2-modal');
        m.classList.add('hidden'); m.classList.remove('flex');
    };

    function openAlertModal(al) {
        if (!alarmSettings.popup_enabled) return;
        document.getElementById('bnfv2-modal-tag').textContent = `${al.grade} · ${al.time} · ${chartPayload?.symbol || 'BANKNIFTY'}`;
        document.getElementById('bnfv2-modal-title').textContent = `${al.badge} @ ₹${al.price}`;
        document.getElementById('bnfv2-modal-reason').textContent = al.reason;
        const m = document.getElementById('bnfv2-modal');
        m.classList.remove('hidden'); m.classList.add('flex');
        playChime();
        if (modalTimer) clearInterval(modalTimer);
        let s = parseInt(alarmSettings.auto_close_sec ?? 12, 10);
        const cd = document.getElementById('bnfv2-modal-cd');
        if (s > 0) {
            cd.textContent = `Auto-closing in ${s}s...`;
            modalTimer = setInterval(() => {
                s--;
                if (s <= 0) window.closeBnfV2Modal();
                else cd.textContent = `Auto-closing in ${s}s...`;
            }, 1000);
        } else {
            cd.textContent = '';
        }
    }

    window.switchV2Symbol = (sym) => {
        document.getElementById('sel-v2-symbol').value = sym;
        if (sym === 'NIFTY') {
            const latestNifty = @json($niftyDates->first() ?? $todayDate);
            document.getElementById('sel-v2-date').value = latestNifty;
        }
        seeded = false;
        viewStart = 0;
        viewCount = 0;
        seenAlerts.clear();
        window.loadChartData();
    };

    window.setV2Polling = (ms) => {
        if (pollTimer) clearInterval(pollTimer);
        const n = parseInt(ms || '0', 10);
        if (n > 0) pollTimer = setInterval(window.loadChartData, n);
    };

    window.loadChartData = async () => {
        const sym = document.getElementById('sel-v2-symbol').value;
        const date = document.getElementById('sel-v2-date').value;
        const tf = document.getElementById('sel-v2-tf').value;
        const step = document.getElementById('sel-v2-step').value;
        try {
            const res = await fetch(`/api/banknifty-mtf-v2/chart-data?symbol=${sym}&date=${date}&tf=${tf}&step=${step}`);
            const json = await res.json();
            if (!json.success) return;
            chartPayload = json.data;

            document.getElementById('sum-aplus').textContent = chartPayload.summary.a_plus;
            document.getElementById('sum-traps').textContent = chartPayload.summary.traps;
            document.getElementById('sum-cvd').textContent = Number(chartPayload.summary.cvd).toLocaleString();
            const srcBadge = document.getElementById('src-badge');
            if (srcBadge) {
                if (chartPayload.data_source === 'LIVE_ORDER_FLOW') {
                    srcBadge.textContent = 'LIVE FLOW';
                    srcBadge.className = 'px-1.5 py-0.5 rounded bg-emerald-950/60 border border-emerald-500/50 text-emerald-300 font-bold';
                } else {
                    srcBadge.textContent = 'OHLC EST Δ';
                    srcBadge.title = 'Historical OHLC mode: Buy/Sell delta is estimated from candle close position in range. True tick-level delta activates Monday 09:15 IST.';
                    srcBadge.className = 'px-1.5 py-0.5 rounded bg-amber-950/50 border border-amber-500/40 text-amber-300 font-bold';
                }
            }

            const lastTime = chartPayload.oi?.latest?.time || (chartPayload.candles?.length ? chartPayload.candles[chartPayload.candles.length - 1].time : '--');
            const strikesTime = chartPayload.top_strikes_time || lastTime;
            setPanelTimeTags(lastTime, strikesTime);

            // VP Shape Badge
            const vp = chartPayload.vp_shape || {};
            const vpEl = document.getElementById('vp-shape-badge');
            if (vpEl) vpEl.textContent = vp.shape ? `VP: ${vp.shape} ${vp.confidence || 0}%` : 'VP: --';
            const vpHint = document.getElementById('vp-hint-mini');
            if (vpHint) vpHint.textContent = vp.hint || '';

            renderTop5Delta(chartPayload.top5_pos || [], chartPayload.top5_neg || []);
            renderStockBreadth(chartPayload.stock_breadth);
            renderOptBreadth(chartPayload.opt_breadth, chartPayload.oi?.latest?.atm_strike);
            renderOiPanels(chartPayload.oi || {});
            renderTop8Activity(chartPayload.top_strikes || []);
            renderAlertSidebar(chartPayload.alerts || []);

            (chartPayload.alerts || []).filter(isAlertEnabled).forEach(al => {
                const k = `${al.time}|${al.badge}`;
                if (!seenAlerts.has(k)) {
                    seenAlerts.add(k);
                    if (seeded) openAlertModal(al);
                }
            });

            // Also check live percentage threshold alarms (Option Flow, Stock Weightage, OI Skew)
            if (seeded) {
                const t = chartPayload.oi?.latest?.time || '';
                const optBuy = chartPayload.opt_breadth?.buy_wt ?? 0;
                const optSell = chartPayload.opt_breadth?.sell_wt ?? 0;
                if (alarmSettings.enable_opt_flow && Math.max(optBuy, optSell) >= alarmSettings.opt_flow_pct) {
                    const side = optBuy >= optSell ? 'BUY' : 'SELL';
                    const key = `OPTFLOW|${side}|${t}`;
                    if (!seenAlerts.has(key)) {
                        seenAlerts.add(key);
                        openAlertModal({ grade: 'OPT', time: t, badge: `OPT FLOW ${Math.max(optBuy, optSell)}% ${side}`, price: chartPayload.summary?.last || 0, reason: `ATM ±8 Option Flow reached ${Math.max(optBuy, optSell)}% ${side} (threshold ≥ ${alarmSettings.opt_flow_pct}%).` });
                    }
                }
                const stkUp = chartPayload.stock_breadth?.up_wt ?? 0;
                const stkDn = chartPayload.stock_breadth?.dn_wt ?? 0;
                if (alarmSettings.enable_stock_wt && Math.max(stkUp, stkDn) >= alarmSettings.stock_weight_pct) {
                    const side = stkUp >= stkDn ? 'UP' : 'DOWN';
                    const key = `STKWT|${side}|${t}`;
                    if (!seenAlerts.has(key)) {
                        seenAlerts.add(key);
                        openAlertModal({ grade: 'WT', time: t, badge: `BNF WEIGHT ${Math.max(stkUp, stkDn)}% ${side}`, price: chartPayload.summary?.last || 0, reason: `Bank Nifty 12-Stock Weightage reached ${Math.max(stkUp, stkDn)}% ${side} (threshold ≥ ${alarmSettings.stock_weight_pct}%).` });
                    }
                }
                const skew = Math.abs(chartPayload.oi?.latest?.skew_pct ?? 0);
                if (alarmSettings.enable_oi_skew && skew >= alarmSettings.strike_skew_pct) {
                    const side = (chartPayload.oi?.latest?.skew_pct ?? 0) >= 0 ? 'BULL' : 'BEAR';
                    const key = `SKEW|${side}|${t}`;
                    if (!seenAlerts.has(key)) {
                        seenAlerts.add(key);
                        openAlertModal({ grade: 'OI', time: t, badge: `OI SKEW ${skew}% ${side}`, price: chartPayload.summary?.last || 0, reason: `Net OI Skew reached ${skew}% ${side} (threshold ≥ ${alarmSettings.strike_skew_pct}%).` });
                    }
                }
            }
            seeded = true;
            window.renderChart();
        } catch (e) {
            console.error('Chart load error', e);
        }
    };

    function setPanelTimeTags(t, strikesTime = null) {
        const tag = t && t !== '--' ? `@ ${t}` : '';
        ['top5-time-tag', 'bnf-stk-time-tag', 'bnf-opt-time-tag', 'bnf-oi-slots-time-tag', 'bnf-oi-trend-time-tag'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.textContent = tag;
        });
        const stEl = document.getElementById('bnf-strikes-time-tag');
        if (stEl) stEl.textContent = (strikesTime || t) ? `@ ${strikesTime || t}` : 'ATM ±8';
    }

    function fmtLakh(n) {
        const num = Number(n || 0);
        const abs = Math.abs(num);
        if (abs >= 100000) return `${num >= 0 ? '+' : ''}${(num / 100000).toFixed(1)}L`;
        if (abs >= 1000) return `${num >= 0 ? '+' : ''}${(num / 1000).toFixed(1)}k`;
        return `${num >= 0 ? '+' : ''}${Math.round(num)}`;
    }

    function renderTop5Delta(pos, neg) {
        const pEl = document.getElementById('top5-pos-list');
        const nEl = document.getElementById('top5-neg-list');
        if (pEl) pEl.innerHTML = pos.length
            ? pos.map((x, i) => `<div class="flex justify-between"><span>#${i + 1} ${x.time}</span><span class="text-emerald-400 font-bold">${fmtLakh(x.delta)}</span></div>`).join('')
            : '<div class="text-slate-600">--</div>';
        if (nEl) nEl.innerHTML = neg.length
            ? neg.map((x, i) => `<div class="flex justify-between"><span>#${i + 1} ${x.time}</span><span class="text-rose-400 font-bold">${fmtLakh(x.delta)}</span></div>`).join('')
            : '<div class="text-slate-600">--</div>';
    }

    function renderStockBreadth(sb) {
        const sumEl = document.getElementById('bnf-stk-summary');
        const upWtEl = document.getElementById('bnf-stk-up-wt');
        const dnWtEl = document.getElementById('bnf-stk-dn-wt');
        const upCntEl = document.getElementById('bnf-stk-up-cnt');
        const dnCntEl = document.getElementById('bnf-stk-dn-cnt');
        const listEl = document.getElementById('bnf-stk-list');
        if (!sb || !sb.total) {
            if (sumEl) sumEl.textContent = 'No stock bars';
            if (listEl) listEl.innerHTML = '<span class="text-slate-500 text-[10px]">Waiting for live/synced Bank Nifty constituent candles</span>';
            return;
        }
        if (sumEl) sumEl.textContent = `${sb.up_cnt} Up / ${sb.dn_cnt} Dn`;
        if (upWtEl) upWtEl.textContent = `${sb.up_wt}%`;
        if (dnWtEl) dnWtEl.textContent = `${sb.dn_wt}%`;
        if (upCntEl) upCntEl.textContent = `${sb.up_cnt} stocks`;
        if (dnCntEl) dnCntEl.textContent = `${sb.dn_cnt} stocks`;
        if (listEl) listEl.innerHTML = (sb.items || []).map(x =>
            `<span class="px-1.5 py-0.5 rounded border ${x.chg_pct >= 0 ? 'bg-emerald-950/40 border-emerald-500/40 text-emerald-300' : 'bg-rose-950/40 border-rose-500/40 text-rose-300'}">${x.symbol} ${x.chg_pct >= 0 ? '+' : ''}${x.chg_pct}%</span>`
        ).join('');
    }

    function renderOptBreadth(ob, atm) {
        document.getElementById('bnf-opt-atm').textContent = `ATM: ${atm ? Math.round(atm) : '--'}`;
        document.getElementById('bnf-opt-buy-wt').textContent = `${ob?.buy_wt ?? 0}%`;
        document.getElementById('bnf-opt-sell-wt').textContent = `${ob?.sell_wt ?? 0}%`;
        document.getElementById('bnf-opt-buy-bar').style.width = `${ob?.buy_wt ?? 50}%`;
        document.getElementById('bnf-opt-sell-bar').style.width = `${ob?.sell_wt ?? 50}%`;
    }

    function renderTop8Activity(acts) {
        const el = document.getElementById('bnf-top8-activity');
        if (!el) return;
        if (!acts.length) {
            el.innerHTML = '<div class="text-slate-500 text-center py-4">No strike OI activity for this date</div>';
            return;
        }
        const maxAbs = Math.max(1, ...acts.map(a => Math.abs(a.diff)));
        el.innerHTML = acts.map(a => {
            const pct = Math.max(6, (Math.abs(a.diff) / maxAbs) * 100);
            const isPe = a.side === 'PE';
            return `<div class="space-y-0.5">
                <div class="flex justify-between text-[9.5px]">
                    <span class="font-bold ${isPe ? 'text-emerald-300' : 'text-amber-300'}">${a.label}</span>
                    <span class="text-slate-300">${fmtLakh(a.diff)}</span>
                </div>
                <div class="h-2.5 bg-slate-950 rounded overflow-hidden">
                    <div class="h-full ${isPe ? 'bg-indigo-500' : 'bg-amber-500'}" style="width:${pct}%"></div>
                </div>
            </div>`;
        }).join('');
    }

    function renderOiPanels(oi) {
        const latest = oi.latest;
        if (latest) {
            const netEl = document.getElementById('bnf-oi-net-diff');
            netEl.textContent = fmtLakh(latest.net_diff);
            netEl.className = `text-lg font-black font-mono ${latest.net_diff >= 0 ? 'text-emerald-400' : 'text-rose-400'}`;
            const sk = document.getElementById('bnf-oi-skew-badge');
            sk.textContent = `${latest.skew_pct >= 0 ? '+' : ''}${latest.skew_pct}%`;
            sk.className = `px-2 py-0.5 rounded border text-[10px] font-black ${latest.skew_pct >= 0 ? 'bg-emerald-950/40 border-emerald-500/50 text-emerald-300' : 'bg-rose-950/40 border-rose-500/50 text-rose-300'}`;
            document.getElementById('bnf-oi-put').textContent = fmtLakh(latest.pe_oi);
            document.getElementById('bnf-oi-call').textContent = fmtLakh(latest.ce_oi);
            document.getElementById('bnf-oi-pcr').textContent = Number(latest.pcr || 0).toFixed(2);
            document.getElementById('bnf-oi-spot').textContent = Number(latest.spot || 0).toLocaleString('en-IN');
        }

        const t3El = document.getElementById('bnf-oi-day-top3');
        if (t3El) t3El.innerHTML = (oi.day_top3 || []).map((s, i) =>
            `<div class="flex justify-between"><span class="text-slate-300">${i + 1}. ${s.time} · ${Math.round(s.spot)}</span><span class="${s.net_diff >= 0 ? 'text-emerald-400' : 'text-rose-400'} font-bold">${fmtLakh(s.net_diff)}</span></div>`
        ).join('') || '<div class="text-slate-600">--</div>';

        const s8El = document.getElementById('bnf-oi-top8-slots');
        if (s8El) s8El.innerHTML = (oi.top8_slots || []).map(s =>
            `<div class="p-1.5 rounded bg-slate-950 border ${s.bias === 'BULL' ? 'border-emerald-500/30' : (s.bias === 'BEAR' ? 'border-rose-500/30' : 'border-slate-800')}">
                <div class="flex justify-between font-bold"><span class="text-cyan-300">${s.time}</span><span class="${s.bias === 'BULL' ? 'text-emerald-400' : 'text-rose-400'}">${fmtLakh(s.net_diff)} (${s.bias})</span></div>
                <div class="flex justify-between text-[9px] text-slate-400 mt-0.5"><span>CE:${s.ce_buildup}</span><span>PE:${s.pe_buildup}</span><span>PCR:${s.pcr}</span></div>
            </div>`
        ).join('') || '<div class="text-slate-600 text-center py-2">No OI slots for this date</div>';

        // Draw Trending OI & Sentiment Chart on Canvas
        const c = document.getElementById('bnf-oi-canvas');
        const series = oi.series || [];
        if (!c || !series.length) return;
        const dpr = window.devicePixelRatio || 1;
        const rect = c.getBoundingClientRect();
        c.width = rect.width * dpr; c.height = rect.height * dpr;
        const g = c.getContext('2d');
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        const W = rect.width, H = rect.height, pad = 16;
        g.fillStyle = '#090d16'; g.fillRect(0, 0, W, H);

        let minV = Infinity, maxV = -Infinity;
        series.forEach(pt => {
            minV = Math.min(minV, pt.pe_diff, pt.ce_diff);
            maxV = Math.max(maxV, pt.pe_diff, pt.ce_diff);
        });
        if (minV === maxV) { minV -= 1; maxV += 1; }
        const xOf = i => pad + (i / Math.max(1, series.length - 1)) * (W - pad * 2);
        const yOf = v => pad + ((maxV - v) / (maxV - minV)) * (H - pad * 2);

        const drawLine = (key, color) => {
            g.strokeStyle = color; g.lineWidth = 1.6; g.beginPath();
            series.forEach((pt, i) => {
                const x = xOf(i), y = yOf(pt[key]);
                if (i === 0) g.moveTo(x, y); else g.lineTo(x, y);
            });
            g.stroke();
        };
        drawLine('pe_diff', '#10b981');
        drawLine('ce_diff', '#f43f5e');
    }

    function renderAlertSidebar(alerts) {
        document.getElementById('bnfv2-alert-count').textContent = alerts.length;
        const el = document.getElementById('bnfv2-alert-list');
        if (!alerts.length) {
            el.innerHTML = `<div class="py-8 text-center text-slate-500 text-xs">No A+ / Trap / Exh events on this session yet.</div>`;
            return;
        }
        el.innerHTML = alerts.map(al => {
            const cls = al.grade === 'A+'
                ? 'border-amber-400/60 bg-amber-950/25'
                : (al.grade === 'TRAP' ? 'border-rose-500/60 bg-rose-950/25' : 'border-cyan-500/50 bg-cyan-950/20');
            return `<div class="p-2 rounded-lg border ${cls}">
                <div class="flex justify-between font-mono text-[10px]">
                    <span class="font-black text-white">${al.grade} · ${al.badge}</span>
                    <span class="text-slate-400">${al.time}</span>
                </div>
                <div class="text-[10.5px] text-slate-300 mt-0.5">${al.reason}</div>
            </div>`;
        }).join('');
    }

    function getVisibleRange(total) {
        if (!total) return { start: 0, count: 0 };
        const count = viewCount > 0 ? Math.max(12, Math.min(total, viewCount)) : total;
        const maxStart = Math.max(0, total - count);
        const start = Math.max(0, Math.min(maxStart, viewStart));
        return { start, count };
    }

    window.renderChart = () => {
        const emptyEl = document.getElementById('bnfv2-empty');
        const allCandles = chartPayload?.candles || [];
        if (!allCandles.length) {
            emptyEl.classList.remove('hidden');
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            return;
        }
        emptyEl.classList.add('hidden');

        const { start: vStart, count: vCount } = getVisibleRange(allCandles.length);
        viewStart = vStart;
        const candles = allCandles.slice(vStart, vStart + vCount);

        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width = rect.width * dpr;
        canvas.height = rect.height * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const W = rect.width, H = rect.height;
        const padL = 12, padR = 66, padT = 22, padB = 56;
        const plotW = W - padL - padR, plotH = H - padT - padB;
        const mode = document.getElementById('sel-v2-type').value;
        const showVwap = document.getElementById('chk-vwap').checked;
        const showWalls = document.getElementById('chk-walls').checked;
        const showBadges = document.getElementById('chk-badges').checked;

        let minP = Infinity, maxP = -Infinity;
        candles.forEach(c => {
            const hi = mode === 'heikin_ashi' ? c.ha_high : c.high;
            const lo = mode === 'heikin_ashi' ? c.ha_low : c.low;
            if (hi > maxP) maxP = hi;
            if (lo < minP) minP = lo;
        });
        const pPad = Math.max(5, (maxP - minP) * 0.1);
        minP -= pPad; maxP += pPad;
        const yOf = p => padT + ((maxP - p) / (maxP - minP)) * plotH;

        ctx.fillStyle = '#0d111a';
        ctx.fillRect(0, 0, W, H);

        // Horizontal grid + price axis
        ctx.strokeStyle = 'rgba(51,65,85,0.4)';
        ctx.lineWidth = 1;
        ctx.font = '10px monospace';
        ctx.fillStyle = '#94a3b8';
        for (let i = 0; i <= 5; i++) {
            const p = minP + ((maxP - minP) * i) / 5;
            const y = yOf(p);
            ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(W - padR, y); ctx.stroke();
            ctx.fillText(p.toFixed(1), W - padR + 6, y + 3);
        }

        // Volume Profile S/R Walls
        if (showWalls && chartPayload.walls) {
            chartPayload.walls.forEach((w, idx) => {
                if (w.price < minP || w.price > maxP) return;
                const y = yOf(w.price);
                ctx.save();
                ctx.setLineDash([4, 4]);
                ctx.strokeStyle = idx === 0 ? 'rgba(251,191,36,0.75)' : 'rgba(56,189,248,0.45)';
                ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(W - padR, y); ctx.stroke();
                ctx.fillStyle = idx === 0 ? '#fbbf24' : '#38bdf8';
                ctx.fillText(`POC#${idx + 1}`, W - padR + 6, y - 3);
                ctx.restore();
            });
        }

        const stepX = plotW / candles.length;
        const bodyW = Math.max(3, Math.min(mode === 'footprint' ? 46 : 16, stepX * 0.72));

        // Draw vertical day separator whenever date changes across the 2-day chart
        let prevDate = null;
        candles.forEach((c, i) => {
            const cx = padL + i * stepX + stepX / 2;
            if (c.date && prevDate && c.date !== prevDate) {
                ctx.save();
                ctx.setLineDash([4, 4]);
                ctx.strokeStyle = 'rgba(56,189,248,0.65)';
                ctx.beginPath(); ctx.moveTo(cx - stepX / 2, padT); ctx.lineTo(cx - stepX / 2, H - padB); ctx.stroke();
                ctx.fillStyle = '#38bdf8';
                ctx.font = 'bold 10px monospace';
                ctx.fillText(c.date, cx - stepX / 2 + 4, padT + 10);
                ctx.restore();
            }
            prevDate = c.date || prevDate;
        });

        // Draw candles by selected mode
        candles.forEach((c, i) => {
            const cx = padL + i * stepX + stepX / 2;
            const o = mode === 'heikin_ashi' ? c.ha_open : c.open;
            const h = mode === 'heikin_ashi' ? c.ha_high : c.high;
            const l = mode === 'heikin_ashi' ? c.ha_low : c.low;
            const cl = mode === 'heikin_ashi' ? c.ha_close : c.close;
            const bull = cl >= o;

            const yO = yOf(o), yC = yOf(cl), yH = yOf(h), yL = yOf(l);
            const top = Math.min(yO, yC), bh = Math.max(2, Math.abs(yC - yO));

            if (mode === 'footprint' && c.footprint && c.footprint.length) {
                ctx.strokeStyle = '#334155';
                ctx.beginPath(); ctx.moveTo(cx, yH); ctx.lineTo(cx, yL); ctx.stroke();
                c.footprint.forEach(fp => {
                    const fy = yOf(fp.p);
                    const total = fp.b + fp.s;
                    const ratio = total > 0 ? fp.b / total : 0.5;
                    ctx.fillStyle = ratio >= 0.55 ? 'rgba(16,185,129,0.55)' : (ratio <= 0.45 ? 'rgba(244,63,94,0.55)' : 'rgba(100,116,139,0.45)');
                    ctx.fillRect(cx - bodyW / 2, fy - 4, bodyW, 8);
                });
            } else if (mode === 'split_intent') {
                ctx.strokeStyle = bull ? '#10b981' : '#f43f5e';
                ctx.beginPath(); ctx.moveTo(cx, yH); ctx.lineTo(cx, yL); ctx.stroke();
                const buyW = bodyW * c.buy_ratio;
                ctx.fillStyle = '#10b981';
                ctx.fillRect(cx - bodyW / 2, top, buyW, bh);
                ctx.fillStyle = '#f43f5e';
                ctx.fillRect(cx - bodyW / 2 + buyW, top, bodyW - buyW, bh);
            } else if (mode === 'heat') {
                const alpha = 0.25 + c.heat * 0.75;
                ctx.strokeStyle = c.delta >= 0 ? `rgba(16,185,129,${alpha})` : `rgba(244,63,94,${alpha})`;
                ctx.beginPath(); ctx.moveTo(cx, yH); ctx.lineTo(cx, yL); ctx.stroke();
                ctx.fillStyle = c.delta >= 0 ? `rgba(16,185,129,${alpha})` : `rgba(244,63,94,${alpha})`;
                ctx.fillRect(cx - bodyW / 2, top, bodyW, bh);
            } else {
                ctx.strokeStyle = bull ? '#10b981' : '#f43f5e';
                ctx.beginPath(); ctx.moveTo(cx, yH); ctx.lineTo(cx, yL); ctx.stroke();
                ctx.fillStyle = bull ? '#10b981' : '#f43f5e';
                ctx.fillRect(cx - bodyW / 2, top, bodyW, bh);
            }

            // A+ / TRAP / EXH Overlay Badges
            if (showBadges && c.grade) {
                const isTop = c.badge === 'BEAR_ABS' || c.badge === 'BULL_TRAP' || c.badge === 'BUY_EXH';
                const by = isTop ? Math.max(padT + 10, yH - 12) : Math.min(H - padB - 8, yL + 14);
                ctx.fillStyle = c.grade === 'A+' ? '#f59e0b' : (c.grade === 'TRAP' ? '#f43f5e' : '#06b6d4');
                ctx.beginPath(); ctx.arc(cx, by, c.grade === 'A+' ? 8 : 6, 0, Math.PI * 2); ctx.fill();
                ctx.fillStyle = '#090d16';
                ctx.font = 'bold 8px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(c.grade === 'A+' ? 'A+' : (c.grade === 'TRAP' ? 'T' : 'E'), cx, by + 3);
                ctx.textAlign = 'left';
            }

            // Time axis labels
            if (i % Math.max(1, Math.floor(candles.length / 10)) === 0) {
                ctx.fillStyle = '#64748b';
                ctx.font = '9.5px monospace';
                ctx.fillText(c.time, cx - 14, H - 10);
            }

            // Highlight active replay candle (bright cyan dashed vertical bar)
            if (selectedIdx >= 0 && (vStart + i) === selectedIdx) {
                ctx.save();
                ctx.fillStyle = 'rgba(56,189,248,0.14)';
                ctx.fillRect(cx - stepX / 2, padT, stepX, H - padT - padB);
                ctx.strokeStyle = '#38bdf8';
                ctx.lineWidth = 1.5;
                ctx.setLineDash([3, 3]);
                ctx.beginPath(); ctx.moveTo(cx, padT); ctx.lineTo(cx, H - padB); ctx.stroke();
                ctx.restore();
            }

            // Hover highlight
            if (i === hoverIdx) {
                ctx.strokeStyle = 'rgba(255,255,255,0.28)';
                ctx.beginPath(); ctx.moveTo(cx, padT); ctx.lineTo(cx, H - padB); ctx.stroke();
            }
        });

        // VWAP Line
        if (showVwap) {
            ctx.strokeStyle = '#e879f9';
            ctx.lineWidth = 1.6;
            ctx.beginPath();
            candles.forEach((c, i) => {
                const cx = padL + i * stepX + stepX / 2;
                const y = yOf(c.vwap);
                if (i === 0) ctx.moveTo(cx, y); else ctx.lineTo(cx, y);
            });
            ctx.stroke();
            ctx.lineWidth = 1;
        }

        // Draw floating X-axis time pill & Y-axis price pill for SELECTED replay candle and HOVERED candle
        const drawAxisPill = (localIdx, bgColor, textColor) => {
            if (localIdx < 0 || localIdx >= candles.length) return;
            const c = candles[localIdx];
            const cx = padL + localIdx * stepX + stepX / 2;
            const lbl = `${c.date ? c.date.slice(5) + ' ' : ''}${c.time}`;
            ctx.font = 'bold 10px monospace';
            const tw = ctx.measureText(lbl).width + 10;
            const bx = Math.max(padL, Math.min(W - padR - tw, cx - tw / 2));
            ctx.fillStyle = bgColor;
            ctx.fillRect(bx, H - 22, tw, 17);
            ctx.fillStyle = textColor;
            ctx.fillText(lbl, bx + 5, H - 10);

            const py = yOf(mode === 'heikin_ashi' ? c.ha_close : c.close);
            ctx.fillStyle = bgColor;
            ctx.fillRect(W - padR + 2, py - 8, padR - 4, 16);
            ctx.fillStyle = textColor;
            ctx.fillText(Number(c.close).toFixed(0), W - padR + 6, py + 3);
        };

        if (selectedIdx >= vStart && selectedIdx < vStart + vCount) {
            drawAxisPill(selectedIdx - vStart, '#0284c7', '#ffffff');
        }
        if (hoverIdx >= 0 && hoverIdx < candles.length) {
            drawAxisPill(hoverIdx, '#f59e0b', '#090d16');
        }
    };

    // Interactive Zoom (Mouse Wheel) & Pan (Click-Drag) + Double-Click Fit Reset
    canvas.addEventListener('wheel', (e) => {
        const allCandles = chartPayload?.candles || [];
        if (!allCandles.length) return;
        e.preventDefault();

        const rect = canvas.getBoundingClientRect();
        const padL = 12, padR = 66;
        const plotW = Math.max(1, rect.width - padL - padR);
        const relX = Math.max(0, Math.min(1, (e.clientX - rect.left - padL) / plotW));

        const cur = getVisibleRange(allCandles.length);
        const zoomFactor = e.deltaY > 0 ? 1.18 : 0.85;
        const nextCount = Math.max(12, Math.min(allCandles.length, Math.round(cur.count * zoomFactor)));
        const anchorIdx = cur.start + relX * cur.count;

        viewCount = nextCount;
        viewStart = Math.round(anchorIdx - relX * nextCount);
        window.renderChart();
    }, { passive: false });

    function updateReplayBadge() {
        const el = document.getElementById('replay-time-badge');
        const all = chartPayload?.candles || [];
        if (!el) return;
        if (selectedIdx >= 0 && selectedIdx < all.length) {
            const c = all[selectedIdx];
            el.textContent = `REPLAY: ${c.date ? c.date.slice(5) + ' ' : ''}${c.time}`;
            el.className = 'px-2 py-0.5 rounded bg-amber-950/70 border border-amber-400/60 text-amber-300 font-black';
        } else {
            el.textContent = 'LIVE / ALL';
            el.className = 'px-2 py-0.5 rounded bg-cyan-950/60 border border-cyan-500/50 text-cyan-300 font-black';
        }
    }

    // Instant client-side sync for Top-5 Δ, OI Chart, Top-8 Slots + debounced server sync for 12-Stock Weightage & Option Flow
    function syncPanelsToSelectedCandle(c) {
        if (!c || !chartPayload) return;
        const t = c.time;

        // Instant Top-5 Δ slice up to selected candle
        const allC = chartPayload.candles || [];
        const slice = allC.slice(0, selectedIdx + 1).filter(x => !c.date || x.date === c.date);
        const pos = slice.filter(x => x.delta > 0).sort((a, b) => b.delta - a.delta).slice(0, 5);
        const neg = slice.filter(x => x.delta < 0).sort((a, b) => a.delta - b.delta).slice(0, 5);
        renderTop5Delta(pos, neg);

        // Instant OI series slice up to selected candle time
        const fullOi = chartPayload.oi || {};
        if (Array.isArray(fullOi.series) && fullOi.series.length) {
            const sCut = fullOi.series.filter(pt => pt.time <= t);
            const lastPt = sCut[sCut.length - 1] || null;
            const slotsCut = (fullOi.series || []).filter(pt => pt.time <= t).reverse().slice(0, 8).map(pt => ({
                time: pt.time, spot: pt.spot, net_diff: pt.net_diff, skew_pct: pt.skew_pct,
                ce_buildup: '-', pe_buildup: '-', pcr: pt.pcr,
                bias: pt.net_diff > 0 ? 'BULL' : (pt.net_diff < 0 ? 'BEAR' : 'NEUTRAL'),
            }));
            renderOiPanels({
                series: sCut,
                day_top3: fullOi.day_top3 || [],
                top8_slots: slotsCut,
                latest: lastPt ? { ...fullOi.latest, ...lastPt } : fullOi.latest,
            });
        }

        // Update hover readout & every panel's @ HH:MM badge immediately
        setPanelTimeTags(t, t);
        document.getElementById('bnfv2-hover-readout').innerHTML =
            `<span class="text-amber-300 font-black">▶ ${c.date ? c.date.slice(5) + ' ' : ''}${c.time}</span> · O:${c.open} H:${c.high} L:${c.low} C:<span class="text-white font-bold">${c.close}</span> · ` +
            `B:<span class="text-emerald-400">${c.buy_qty.toLocaleString()}</span> S:<span class="text-rose-400">${c.sell_qty.toLocaleString()}</span> · ` +
            `Δ:<span class="${c.delta >= 0 ? 'text-emerald-400' : 'text-rose-400'} font-bold">${c.delta.toLocaleString()}</span> · ` +
            `VWAP:${c.vwap} ${c.grade ? `· <span class="text-amber-300 font-black">${c.grade} ${c.badge}</span>` : ''}`;

        // Debounced server fetch for exact point-in-time Bank Nifty 12-Stock Weightage & ATM ±8 Options Flow
        if (panelSyncTimer) clearTimeout(panelSyncTimer);
        panelSyncTimer = setTimeout(async () => {
            try {
                const sym = document.getElementById('sel-v2-symbol').value;
                const d = c.date || document.getElementById('sel-v2-date').value;
                const tf = document.getElementById('sel-v2-tf').value;
                const res = await fetch(`/api/banknifty-mtf-v2/chart-data?symbol=${sym}&date=${d}&tf=${tf}&up_to=${encodeURIComponent(t)}`);
                const j = await res.json();
                if (j.success && j.data) {
                    renderStockBreadth(j.data.stock_breadth);
                    renderOptBreadth(j.data.opt_breadth, j.data.oi?.latest?.atm_strike);
                    renderTop8Activity(j.data.top_strikes || []);
                    setPanelTimeTags(j.data.oi?.latest?.time || t, j.data.top_strikes_time || t);
                    if (j.data.oi?.top8_slots) renderOiPanels(j.data.oi);
                }
            } catch (_) {}
        }, 160);
    }

    window.stepReplay = (dir) => {
        const all = chartPayload?.candles || [];
        if (!all.length) return;
        if (selectedIdx < 0) selectedIdx = dir < 0 ? all.length - 1 : 0;
        else selectedIdx = Math.max(0, Math.min(all.length - 1, selectedIdx + dir));

        // Keep selected candle inside visible zoom viewport
        const cur = getVisibleRange(all.length);
        if (viewCount > 0) {
            if (selectedIdx < cur.start) viewStart = selectedIdx;
            else if (selectedIdx >= cur.start + cur.count) viewStart = Math.max(0, selectedIdx - cur.count + 1);
        }

        updateReplayBadge();
        window.renderChart();
        syncPanelsToSelectedCandle(all[selectedIdx]);
    };

    window.toggleReplayPlay = () => {
        const btn = document.getElementById('btn-replay-play');
        if (replayTimer) {
            clearInterval(replayTimer);
            replayTimer = null;
            if (btn) btn.textContent = '▶ Play';
            return;
        }
        const all = chartPayload?.candles || [];
        if (!all.length) return;
        if (selectedIdx < 0 || selectedIdx >= all.length - 1) selectedIdx = Math.max(0, all.length - 75);
        if (btn) btn.textContent = '⏸ Pause';
        replayTimer = setInterval(() => {
            if (selectedIdx >= all.length - 1) {
                clearInterval(replayTimer);
                replayTimer = null;
                if (btn) btn.textContent = '▶ Play';
                return;
            }
            window.stepReplay(1);
        }, 800);
    };

    window.resetReplayToLive = () => {
        if (replayTimer) { clearInterval(replayTimer); replayTimer = null; }
        const btn = document.getElementById('btn-replay-play');
        if (btn) btn.textContent = '▶ Play';
        selectedIdx = -1;
        updateReplayBadge();
        window.loadChartData();
    };

    // Keyboard Shortcuts: ArrowLeft = Prev, ArrowRight = Next, Space = Play/Pause
    document.addEventListener('keydown', (e) => {
        if (['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target?.tagName)) return;
        if (e.key === 'ArrowLeft') { e.preventDefault(); window.stepReplay(-1); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); window.stepReplay(1); }
        else if (e.key === ' ') { e.preventDefault(); window.toggleReplayPlay(); }
    });

    canvas.addEventListener('mousedown', (e) => {
        if (e.button !== 0) return;
        const allCandles = chartPayload?.candles || [];
        if (!allCandles.length) return;
        isDragging = true;
        dragMoved = false;
        dragStartX = e.clientX;
        dragStartView = getVisibleRange(allCandles.length).start;
        canvas.style.cursor = 'grabbing';
    });

    window.addEventListener('mouseup', (e) => {
        if (isDragging) {
            isDragging = false;
            canvas.style.cursor = 'crosshair';
            // If user clicked (didn't drag), jump replay cursor straight to that candle!
            if (!dragMoved) {
                const all = chartPayload?.candles || [];
                const rect = canvas.getBoundingClientRect();
                const padL = 12, padR = 66;
                const plotW = Math.max(1, rect.width - padL - padR);
                const cur = getVisibleRange(all.length);
                const idx = cur.start + Math.floor(((e.clientX - rect.left - padL) / plotW) * cur.count);
                if (idx >= 0 && idx < all.length) {
                    selectedIdx = idx;
                    updateReplayBadge();
                    window.renderChart();
                    syncPanelsToSelectedCandle(all[selectedIdx]);
                }
            }
        }
    });

    canvas.addEventListener('dblclick', () => {
        viewStart = 0;
        viewCount = 0;
        window.renderChart();
    });

    canvas.addEventListener('mousemove', (e) => {
        const allCandles = chartPayload?.candles || [];
        if (!allCandles.length) return;
        const rect = canvas.getBoundingClientRect();
        const padL = 12, padR = 66;
        const plotW = Math.max(1, rect.width - padL - padR);
        const cur = getVisibleRange(allCandles.length);

        if (isDragging) {
            const dx = e.clientX - dragStartX;
            if (Math.abs(dx) > 4) dragMoved = true;
            const stepX = plotW / cur.count;
            const shiftBars = Math.round(-dx / Math.max(1, stepX));
            viewStart = Math.max(0, Math.min(Math.max(0, allCandles.length - cur.count), dragStartView + shiftBars));
            window.renderChart();
            return;
        }

        const x = e.clientX - rect.left;
        const idx = Math.floor(((x - padL) / plotW) * cur.count);
        if (idx >= 0 && idx < cur.count) {
            hoverIdx = idx;
            const c = allCandles[cur.start + idx];
            document.getElementById('bnfv2-hover-readout').innerHTML =
                `<span class="text-cyan-300 font-bold">${c.date ? c.date.slice(5) + ' ' : ''}${c.time}</span> · O:${c.open} H:${c.high} L:${c.low} C:<span class="text-white font-bold">${c.close}</span> · ` +
                `B:<span class="text-emerald-400">${c.buy_qty.toLocaleString()}</span> S:<span class="text-rose-400">${c.sell_qty.toLocaleString()}</span> · ` +
                `Δ:<span class="${c.delta >= 0 ? 'text-emerald-400' : 'text-rose-400'} font-bold">${c.delta.toLocaleString()}</span> · ` +
                `VWAP:${c.vwap} ${c.grade ? `· <span class="text-amber-300 font-black">${c.grade} ${c.badge}</span>` : ''}`;
            window.renderChart();
        }
    });

    canvas.addEventListener('mouseleave', () => { hoverIdx = -1; window.renderChart(); });
    window.addEventListener('resize', () => window.renderChart());
    window.loadChartData();

    // ── Live Upstox WebSocket V3 Tick Stream (Active on Today's Date) ──
    const TODAY_DATE = @json($todayDate);
    const ACTIVE_FUT_KEY = @json($activeFutKey);
    const INDEX_KEY = @json($indexKey);
    let wsFeed = null;
    let FeedResponse = null;
    let wsPrevVtt = 0;
    let wsPrevLtp = 0;
    let wsBestBid = 0;
    let wsBestAsk = 0;
    let rafPending = false;

    function setWsBadge(text, cls) {
        const el = document.getElementById('bnfv2-ws-badge');
        if (!el) return;
        el.textContent = text;
        el.className = `px-1.5 py-0.5 rounded border font-bold ${cls}`;
    }

    function scheduleLiveRedraw() {
        if (rafPending) return;
        rafPending = true;
        requestAnimationFrame(() => {
            rafPending = false;
            window.renderChart();
        });
    }

    function currentBucketTime(tf) {
        const now = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Kolkata' }));
        const tfMin = tf === '1m' ? 1 : (tf === '15m' ? 15 : 5);
        const mins = now.getHours() * 60 + now.getMinutes();
        const b = Math.floor(mins / tfMin) * tfMin;
        return `${String(Math.floor(b / 60)).padStart(2, '0')}:${String(b % 60).padStart(2, '0')}`;
    }

    function applyLiveTick(ltp, vtt, bids, asks) {
        if (!ltp || ltp <= 0 || !chartPayload || selectedIdx >= 0) return;
        const dateVal = document.getElementById('sel-v2-date').value;
        if (dateVal !== TODAY_DATE) return;

        const tf = document.getElementById('sel-v2-tf').value;
        const bk = currentBucketTime(tf);
        const candles = chartPayload.candles || [];
        let c = candles[candles.length - 1];

        if (!c || c.date !== TODAY_DATE || c.time !== bk) {
            const prevHaO = c ? c.ha_open : ltp;
            const prevHaC = c ? c.ha_close : ltp;
            const haO = (prevHaO + prevHaC) / 2;
            c = {
                date: TODAY_DATE, time: bk,
                open: ltp, high: ltp, low: ltp, close: ltp,
                ha_open: haO, ha_high: ltp, ha_low: ltp, ha_close: ltp,
                vwap: c ? c.vwap : ltp,
                buy_qty: 0, sell_qty: 0, vol: 0, delta: 0, cvd: c ? c.cvd : 0,
                buy_ratio: 0.5, heat: 0.3, avg_obi: 1.0,
                big_buy_cnt: 0, big_sell_cnt: 0, whale_buy_qty: 0, whale_sell_qty: 0,
                iceberg: 0, spoof: 0, grade: null, badge: null, reason: null, footprint: [],
            };
            candles.push(c);
            chartPayload.candles = candles;
        }

        c.high = Math.max(c.high, ltp);
        c.low = Math.min(c.low, ltp);
        c.close = ltp;
        c.ha_close = (c.open + c.high + c.low + c.close) / 4;
        c.ha_high = Math.max(c.high, c.ha_open, c.ha_close);
        c.ha_low = Math.min(c.low, c.ha_open, c.ha_close);

        // Real tick-level delta from VTT jump
        const deltaV = wsPrevVtt > 0 ? (vtt - wsPrevVtt) : 0;
        if (deltaV > 0 && deltaV < 25000) {
            let isBuy = true;
            if (wsBestAsk > 0 && ltp >= wsBestAsk) isBuy = true;
            else if (wsBestBid > 0 && ltp <= wsBestBid) isBuy = false;
            else if (wsPrevLtp > 0) isBuy = ltp >= wsPrevLtp;

            if (isBuy) { c.buy_qty += deltaV; c.delta += deltaV; c.cvd += deltaV; }
            else { c.sell_qty += deltaV; c.delta -= deltaV; c.cvd -= deltaV; }
            c.vol = c.buy_qty + c.sell_qty;
            c.buy_ratio = c.vol > 0 ? (c.buy_qty / c.vol) : 0.5;
            document.getElementById('sum-cvd').textContent = Number(c.cvd).toLocaleString();
        }

        if (bids.length) wsBestBid = bids[0].price;
        if (asks.length) wsBestAsk = asks[0].price;
        wsPrevVtt = vtt;
        wsPrevLtp = ltp;

        const srcBadge = document.getElementById('src-badge');
        if (srcBadge) {
            srcBadge.textContent = 'LIVE WS';
            srcBadge.className = 'px-1.5 py-0.5 rounded bg-emerald-950/60 border border-emerald-500/50 text-emerald-300 font-bold';
        }
        scheduleLiveRedraw();
    }

    async function connectBnfV2WebSocket() {
        const dateVal = document.getElementById('sel-v2-date').value;
        if (dateVal !== TODAY_DATE || typeof protobuf === 'undefined') {
            setWsBadge('WS: HIST', 'bg-slate-900 border-slate-700 text-slate-400');
            return;
        }
        try {
            setWsBadge('WS: ...', 'bg-amber-950/60 border-amber-500/50 text-amber-300');
            if (!FeedResponse) {
                const root = await protobuf.load('/MarketDataFeed_v3.proto');
                FeedResponse = root.lookupType('com.upstox.marketdatafeederv3udapi.rpc.proto.FeedResponse');
            }
            const res = await fetch('/api/order-flow/ws-url');
            const json = await res.json();
            if (!json.ws_url) {
                setWsBadge('WS: NO URL', 'bg-rose-950/60 border-rose-500/50 text-rose-300');
                return;
            }
            const ws = new WebSocket(json.ws_url);
            ws.binaryType = 'arraybuffer';
            ws.onopen = () => {
                setWsBadge('● WS LIVE', 'bg-emerald-950/70 border-emerald-400/60 text-emerald-300');
                ws.send(new TextEncoder().encode(JSON.stringify({
                    guid: 'bnfv2-' + Date.now(),
                    method: 'sub',
                    data: { mode: 'full_d30', instrumentKeys: [ACTIVE_FUT_KEY, INDEX_KEY] },
                })));
            };
            ws.onmessage = (evt) => {
                const bytes = new Uint8Array(evt.data);
                if (!bytes.length || bytes[0] === 123) return;
                const decoded = FeedResponse.decode(bytes);
                const obj = FeedResponse.toObject(decoded, { enums: String, bytes: String });
                const f = obj?.feeds?.[ACTIVE_FUT_KEY]?.fullFeed?.marketFF;
                if (!f) return;
                const ltp = f.ltpc?.ltp ? parseFloat(f.ltpc.ltp) : 0;
                const vtt = f.vtt ? parseInt(f.vtt) : wsPrevVtt;
                const q = f.marketLevel?.bidAskQuote || [];
                const bids = q.filter(x => x.bidP > 0).map(x => ({ price: parseFloat(x.bidP), qty: parseInt(x.bidQ || 0) }));
                const asks = q.filter(x => x.askP > 0).map(x => ({ price: parseFloat(x.askP), qty: parseInt(x.askQ || 0) }));
                applyLiveTick(ltp, vtt, bids, asks);
            };
            ws.onclose = () => {
                setWsBadge('WS: RETRY', 'bg-amber-950/60 border-amber-500/50 text-amber-300');
                setTimeout(connectBnfV2WebSocket, 5000);
            };
            ws.onerror = () => setWsBadge('WS: ERR', 'bg-rose-950/60 border-rose-500/50 text-rose-300');
            wsFeed = ws;
        } catch (_) {
            setWsBadge('WS: ERR', 'bg-rose-950/60 border-rose-500/50 text-rose-300');
        }
    }

    window.connectBnfV2Manual = connectBnfV2WebSocket;

    // Persist ALL toolbar settings to database table (bnf_v2_ui_settings) + localStorage fallback
    const UI_CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const SAVED_UI = @json($uiSettings ?? []);
    soundOn = SAVED_UI.sound_on !== undefined ? !!SAVED_UI.sound_on : soundOn;

    window.persistUiSettings = function () {
        const payload = {
            symbol: document.getElementById('sel-v2-symbol')?.value || 'BANKNIFTY',
            tf: document.getElementById('sel-v2-tf')?.value || '5m',
            date: document.getElementById('sel-v2-date')?.value || null,
            chart_type: document.getElementById('sel-v2-type')?.value || 'split_intent',
            fp_step: parseInt(document.getElementById('sel-v2-step')?.value || '0', 10),
            poll_ms: parseInt(document.getElementById('sel-v2-poll')?.value || '5000', 10),
            show_vwap: !!document.getElementById('chk-vwap')?.checked,
            show_walls: !!document.getElementById('chk-walls')?.checked,
            show_badges: !!document.getElementById('chk-badges')?.checked,
            sound_on: !!soundOn,
        };
        try { localStorage.setItem('bnf_v2_ui_settings', JSON.stringify(payload)); } catch (_) {}
        fetch('/api/banknifty-mtf-v2/ui-settings', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': UI_CSRF },
            body: JSON.stringify(payload),
        }).catch(() => {});
    };

    // Apply saved polling interval immediately (never resets to OFF on reload!)
    const initialPollMs = parseInt(document.getElementById('sel-v2-poll')?.value || String(SAVED_UI.poll_ms ?? 5000), 10);
    if (initialPollMs > 0) {
        window.setV2Polling(initialPollMs);
    }

    if (document.getElementById('sel-v2-date').value === TODAY_DATE) {
        setWsBadge(`WS: OFF (${initialPollMs > 0 ? (initialPollMs / 1000) + 's Poll' : 'Manual'})`, 'bg-emerald-950/50 border-emerald-500/40 text-emerald-300');
    } else {
        setWsBadge('WS: HIST', 'bg-slate-900 border-slate-700 text-slate-400');
    }
})();
</script>
