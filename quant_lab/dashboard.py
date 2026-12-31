"""Self-contained visual dashboard HTML for OIOHLC Local Quant Lab (zero external CDN deps)."""

DASHBOARD_HTML = """<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>OIOHLC Quant Lab — Visual Dashboard</title>
<style>
  :root {
    --bg: #0f172a;
    --card: #1e293b;
    --card2: #162032;
    --border: #334155;
    --text: #e2e8f0;
    --muted: #94a3b8;
    --accent: #38bdf8;
    --green: #22c55e;
    --red: #ef4444;
    --amber: #f59e0b;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    background: var(--bg);
    color: var(--text);
    line-height: 1.5;
    padding: 20px;
  }
  .container { max-width: 1200px; margin: 0 auto; }
  header {
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center;
    gap: 12px; margin-bottom: 20px; padding-bottom: 14px; border-bottom: 1px solid var(--border);
  }
  header h1 { font-size: 20px; font-weight: 700; display: flex; align-items: center; gap: 10px; }
  .badge {
    font-size: 12px; padding: 3px 10px; border-radius: 999px;
    background: rgba(34, 197, 94, 0.15); color: var(--green); border: 1px solid rgba(34, 197, 94, 0.35);
    font-weight: 600;
  }
  .badge-blue {
    background: rgba(56, 189, 248, 0.15); color: var(--accent); border-color: rgba(56, 189, 248, 0.35);
  }
  .tabs { display: flex; gap: 8px; }
  .tab {
    background: var(--card); color: var(--muted); border: 1px solid var(--border);
    padding: 8px 14px; border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 600;
  }
  .tab.active { background: var(--accent); color: #0f172a; border-color: var(--accent); }
  .grid { display: grid; gap: 16px; }
  .grid-2 { grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); }
  .grid-4 { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
  .card {
    background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 16px;
  }
  .card h2 { font-size: 14px; text-transform: uppercase; letter-spacing: 0.04em; color: var(--muted); margin-bottom: 12px; }
  .kpi-label { font-size: 12px; color: var(--muted); }
  .kpi-value { font-size: 24px; font-weight: 700; margin-top: 2px; }
  .kpi-sub { font-size: 11px; color: var(--muted); margin-top: 2px; }
  .green { color: var(--green); }
  .red { color: var(--red); }
  .amber { color: var(--amber); }
  .blue { color: var(--accent); }
  .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; margin-bottom: 12px; }
  label { display: block; font-size: 11px; color: var(--muted); margin-bottom: 4px; font-weight: 600; }
  input, select {
    width: 100%; background: var(--card2); color: var(--text); border: 1px solid var(--border);
    border-radius: 6px; padding: 7px 10px; font-size: 13px;
  }
  button.primary {
    background: var(--accent); color: #0f172a; border: none; border-radius: 8px;
    padding: 9px 18px; font-size: 13px; font-weight: 700; cursor: pointer;
  }
  button.primary:hover { filter: brightness(1.08); }
  button.secondary {
    background: transparent; color: var(--text); border: 1px solid var(--border); border-radius: 8px;
    padding: 7px 12px; font-size: 12px; cursor: pointer;
  }
  .leg-row {
    display: grid; grid-template-columns: 75px 75px 1fr 1fr 60px 36px; gap: 8px;
    align-items: end; margin-bottom: 8px;
  }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th, td { padding: 8px 10px; border-bottom: 1px solid var(--border); text-align: left; white-space: nowrap; }
  th { color: var(--muted); font-size: 11px; text-transform: uppercase; }
  .chart-box { background: var(--card2); border: 1px solid var(--border); border-radius: 8px; padding: 12px; }
  .flow {
    display: flex; flex-wrap: wrap; gap: 10px; align-items: center; font-size: 13px; margin-top: 8px;
  }
  .flow-step {
    background: var(--card2); border: 1px solid var(--border); border-radius: 8px; padding: 8px 12px;
  }
  .muted { color: var(--muted); font-size: 12px; }
  .hidden { display: none; }
  a.doc-link { color: var(--accent); text-decoration: none; font-size: 12px; }
  .err { background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); color: #fecaca; padding: 10px; border-radius: 8px; font-size: 13px; margin-top: 10px; }
</style>
</head>
<body>
<div class="container">
  <header>
    <div>
      <h1>OIOHLC Quant Lab <span class="badge" id="statusBadge">Checking...</span> <span class="badge badge-blue">Read-Only Advisory</span></h1>
      <div class="muted">Zero impact on live oiohlc, 1-min MySQL ingestion, WebSockets, or Flattrade execution &middot; <a class="doc-link" href="/docs" target="_blank">Swagger API Docs</a></div>
    </div>
    <div class="tabs">
      <button class="tab active" onclick="showTab('mc', this)">Monte Carlo Lab</button>
      <button class="tab" onclick="showTab('bt', this)">Backtest &amp; Data Cache</button>
    </div>
  </header>

  <div class="card" style="margin-bottom:16px;">
    <div class="flow">
      <div class="flow-step"><strong>1. Export (After Market)</strong><br><span class="muted">SELECT-only → local <code>.parquet</code></span></div>
      <span class="muted">➜</span>
      <div class="flow-step"><strong>2. Analyze Offline</strong><br><span class="muted">Backtest + IV Regimes (zero DB load)</span></div>
      <span class="muted">➜</span>
      <div class="flow-step"><strong>3. Simulate Live/Test</strong><br><span class="muted">50k Monte Carlo paths in ~50 ms</span></div>
    </div>
  </div>

  <!-- TAB 1: MONTE CARLO -->
  <section id="tab-mc">
    <div class="card" style="margin-bottom:16px;">
      <h2>Load Real Market Snapshot (From Your Cached Parquet Days)</h2>
      <div class="form-row" style="align-items:end;margin-bottom:0;">
        <div><label>Exported Day</label><select id="snapFile"><option value="">Loading...</option></select></div>
        <div><label>Entry Time (IST)</label><input id="snapEntry" type="text" value="09:45:00"></div>
        <div>
          <label>Strategy Preset</label>
          <select id="snapStrategy">
            <option value="BULL_PUT">Bull Put Spread</option>
            <option value="BEAR_CALL">Bear Call Spread</option>
            <option value="IRON_CONDOR">Iron Condor</option>
          </select>
        </div>
        <div><label>OTM Offset (pts)</label><input id="snapOffset" type="number" step="50" value="150"></div>
        <div><label>Wing Width (pts)</label><input id="snapWing" type="number" step="50" value="100"></div>
        <div><button class="primary" style="width:100%;" onclick="loadRealSnapshot()">Load &amp; Simulate</button></div>
      </div>
      <div id="snapMeta" class="muted" style="margin-top:8px;">Pick any exported day to replace the default numbers below with that day's real Spot, IV, DTE, Strikes, and Option Premiums.</div>
    </div>

    <div class="card" style="margin-bottom:16px;">
      <h2>Strategy Inputs (NIFTY Options)</h2>
      <div class="form-row">
        <div><label>Spot Price</label><input id="mcSpot" type="number" step="1" value="24450"></div>
        <div><label>IV (%)</label><input id="mcIv" type="number" step="0.1" value="13.5"></div>
        <div><label>DTE (Days)</label><input id="mcDte" type="number" step="0.1" value="1.0"></div>
        <div><label>Drift Bias (%)</label><input id="mcDrift" type="number" step="0.5" value="0"></div>
        <div><label>Simulated Paths</label><input id="mcPaths" type="number" step="5000" value="50000"></div>
        <div><label>Charges / Leg-Lot (₹)</label><input id="mcCharges" type="number" step="5" value="65"></div>
      </div>
      <label style="margin-bottom:6px;">Option Legs (default: Bull Put Spread)</label>
      <div id="legsContainer"></div>
      <div style="display:flex; gap:10px; margin-top:12px; flex-wrap:wrap;">
        <button class="primary" onclick="runMonteCarlo()">Run Monte Carlo Simulation</button>
        <button class="secondary" onclick="addLeg('PE','BUY',24200,28,1)">+ Add Leg</button>
        <button class="secondary" onclick="loadPreset('iron_condor')">Preset: Iron Condor</button>
        <button class="secondary" onclick="loadPreset('bull_put')">Preset: Bull Put Spread</button>
      </div>
      <div id="mcError" class="err hidden"></div>
    </div>

    <div class="grid grid-4" style="margin-bottom:16px;">
      <div class="card"><div class="kpi-label">Probability of Profit (Expiry)</div><div class="kpi-value green" id="kPop">—</div><div class="kpi-sub" id="kElapsed">—</div></div>
      <div class="card"><div class="kpi-label">Short Strike Touch Risk</div><div class="kpi-value amber" id="kTouch">—</div><div class="kpi-sub">Intraday path touch rate</div></div>
      <div class="card"><div class="kpi-label">Expected PnL (Net)</div><div class="kpi-value blue" id="kEv">—</div><div class="kpi-sub" id="kPf">Profit Factor: —</div></div>
      <div class="card"><div class="kpi-label">VaR 95% / Max Loss</div><div class="kpi-value red" id="kVar">—</div><div class="kpi-sub" id="kWinLoss">Avg W/L: —</div></div>
    </div>

    <div class="grid grid-2">
      <div class="card">
        <h2>Simulated Expiry Spot Range (Percentiles)</h2>
        <div class="chart-box" id="rangeChart"><span class="muted">Click "Run Monte Carlo Simulation" to visualize.</span></div>
      </div>
      <div class="card">
        <h2>Expiry PnL Summary Breakdown</h2>
        <div class="chart-box" id="pnlSummary"><span class="muted">Run a simulation to inspect risk vs reward.</span></div>
      </div>
    </div>
  </section>

  <!-- TAB 2: BACKTEST & DATA CACHE -->
  <section id="tab-bt" class="hidden">
    <div class="card" style="margin-bottom:16px;">
      <h2>Local Parquet Data Cache</h2>
      <div id="cacheInfo" class="muted" style="margin-bottom:12px;">Loading cache status...</div>
      <div class="form-row" style="align-items:end;margin-bottom:0;">
        <div><label>Last N Calendar Days</label><input id="expDays" type="number" min="1" max="365" value="15"></div>
        <div><label>Or Start Date (optional)</label><input id="expStart" type="date"></div>
        <div><label>End Date (optional)</label><input id="expEnd" type="date"></div>
        <div style="display:flex;gap:8px;align-items:center;">
          <button class="primary" id="btnExport" onclick="runExport()">Export Data (Read-Only)</button>
        </div>
      </div>
      <div class="muted" style="margin-top:6px;">Tip: Best clicked after market hours (4:00 PM+). Existing days are skipped automatically so it only downloads missing days.</div>
      <pre id="expLog" class="hidden" style="margin-top:10px;background:#0f172a;border:1px solid #334155;border-radius:8px;padding:10px;font-size:12px;max-height:160px;overflow-y:auto;color:#cbd5e1;white-space:pre-wrap;"></pre>
      <div id="expError" class="err hidden"></div>
    </div>

    <div class="card" style="margin-bottom:16px;">
      <h2>Run Offline Backtest (Reads Parquet Files Only — Zero MySQL Queries)</h2>
      <div class="form-row">
        <div>
          <label>Direction</label>
          <select id="btSide">
            <option value="BULL_PUT">BULL_PUT (Sell OTM PE)</option>
            <option value="BEAR_CALL">BEAR_CALL (Sell OTM CE)</option>
          </select>
        </div>
        <div><label>Entry Time (IST)</label><input id="btEntry" type="text" value="09:45:00"></div>
        <div><label>Exit Time (IST)</label><input id="btExit" type="text" value="15:15:00"></div>
        <div><label>OTM Offset (pts)</label><input id="btOffset" type="number" step="50" value="150"></div>
        <div><label>Wing Width (pts)</label><input id="btWing" type="number" step="50" value="100"></div>
        <div><label>Charges / Spread (₹)</label><input id="btCharges" type="number" step="10" value="130"></div>
      </div>
      <button class="primary" onclick="runBacktest()">Run Offline Backtest</button>
      <div id="btError" class="err hidden"></div>
    </div>

    <div class="grid grid-4" style="margin-bottom:16px;">
      <div class="card"><div class="kpi-label">Days Analyzed</div><div class="kpi-value" id="btDays">—</div><div class="kpi-sub" id="btWr">Win Rate: —</div></div>
      <div class="card"><div class="kpi-label">Actual Touch Rate</div><div class="kpi-value amber" id="btTouch">—</div><div class="kpi-sub">From real option history</div></div>
      <div class="card"><div class="kpi-label">Total Net PnL</div><div class="kpi-value" id="btPnl">—</div><div class="kpi-sub" id="btExp">Expectancy: —</div></div>
      <div class="card"><div class="kpi-label">Profit Factor / Max DD</div><div class="kpi-value" id="btPf">—</div><div class="kpi-sub" id="btDd">Max DD: —</div></div>
    </div>

    <div class="card" style="margin-bottom:16px;">
      <h2>Cumulative Equity Curve</h2>
      <div class="chart-box" id="eqChart"><span class="muted">Export daily Parquet files with <code>python export_history.py --days 5</code>, then run backtest.</span></div>
    </div>

    <div class="card">
      <h2>Daily Trade Results</h2>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Date</th><th>Spot In → Out</th><th>IV</th><th>PCR</th><th>Short / Long</th><th>Credit In</th><th>Debit Out</th><th>Touched?</th><th>Net PnL (₹)</th></tr></thead>
          <tbody id="btRows"><tr><td colspan="9" class="muted">No backtest run yet.</td></tr></tbody>
        </table>
      </div>
    </div>
  </section>
</div>

<script>
const legsEl = document.getElementById('legsContainer');
let legs = [];

function showTab(id, btn) {
  document.getElementById('tab-mc').classList.toggle('hidden', id !== 'mc');
  document.getElementById('tab-bt').classList.toggle('hidden', id !== 'bt');
  document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
  if (id === 'bt') loadCache();
}

function renderLegs() {
  legsEl.innerHTML = legs.map((l, i) => `
    <div class="leg-row">
      <div><label>Type</label><select onchange="legs[${i}].option_type=this.value">
        <option ${l.option_type==='CE'?'selected':''}>CE</option>
        <option ${l.option_type==='PE'?'selected':''}>PE</option>
      </select></div>
      <div><label>Side</label><select onchange="legs[${i}].side=this.value">
        <option ${l.side==='SELL'?'selected':''}>SELL</option>
        <option ${l.side==='BUY'?'selected':''}>BUY</option>
      </select></div>
      <div><label>Strike</label><input type="number" step="50" value="${l.strike}" onchange="legs[${i}].strike=+this.value"></div>
      <div><label>Premium (₹)</label><input type="number" step="0.5" value="${l.premium}" onchange="legs[${i}].premium=+this.value"></div>
      <div><label>Lots</label><input type="number" min="1" value="${l.lots}" onchange="legs[${i}].lots=+this.value"></div>
      <button class="secondary" onclick="legs.splice(${i},1);renderLegs()" title="Remove">✕</button>
    </div>
  `).join('');
}

function addLeg(option_type, side, strike, premium, lots) {
  legs.push({option_type, side, strike, premium, lots});
  renderLegs();
}

function loadPreset(name) {
  if (name === 'bull_put') {
    legs = [
      {option_type:'PE', side:'SELL', strike:24300, premium:52, lots:1},
      {option_type:'PE', side:'BUY', strike:24200, premium:28, lots:1},
    ];
  } else {
    legs = [
      {option_type:'PE', side:'SELL', strike:24300, premium:52, lots:1},
      {option_type:'PE', side:'BUY', strike:24200, premium:28, lots:1},
      {option_type:'CE', side:'SELL', strike:24600, premium:48, lots:1},
      {option_type:'CE', side:'BUY', strike:24700, premium:25, lots:1},
    ];
  }
  renderLegs();
}

function fmtInr(v) {
  return '₹' + Number(v).toLocaleString('en-IN', {maximumFractionDigits: 2});
}

async function loadHealth() {
  try {
    const r = await fetch('/health');
    const d = await r.json();
    document.getElementById('statusBadge').textContent =
      d.status === 'ok' ? (d.numpy_enabled ? 'Online · NumPy Fast' : 'Online · Stdlib') : 'Issue';
  } catch (e) {
    document.getElementById('statusBadge').textContent = 'Offline';
  }
}

async function runMonteCarlo() {
  const errBox = document.getElementById('mcError');
  errBox.classList.add('hidden');
  try {
    const body = {
      spot: +document.getElementById('mcSpot').value,
      iv_pct: +document.getElementById('mcIv').value,
      dte: +document.getElementById('mcDte').value,
      drift_pct: +document.getElementById('mcDrift').value,
      paths: +document.getElementById('mcPaths').value,
      charges_per_lot: +document.getElementById('mcCharges').value,
      legs,
    };
    const r = await fetch('/monte-carlo/evaluate', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(body)
    });
    if (!r.ok) throw new Error(await r.text());
    const d = await r.json();

    document.getElementById('kPop').textContent = d.prob_profit_pct + '%';
    document.getElementById('kElapsed').textContent = `${d.paths.toLocaleString()} paths in ${d.elapsed_ms} ms (${d.engine})`;

    const touches = Object.entries(d.short_strike_touch_pct || {});
    document.getElementById('kTouch').textContent = touches.length
      ? touches.map(([k, v]) => v + '%').join(' / ')
      : 'No short leg';

    const evEl = document.getElementById('kEv');
    evEl.textContent = fmtInr(d.expected_pnl);
    evEl.className = 'kpi-value ' + (d.expected_pnl >= 0 ? 'green' : 'red');
    document.getElementById('kPf').textContent = 'Profit Factor: ' + (d.profit_factor ?? '∞');

    document.getElementById('kVar').textContent = fmtInr(d.var_95);
    document.getElementById('kWinLoss').textContent = `Avg W: ${fmtInr(d.avg_win)} | L: ${fmtInr(d.avg_loss)}`;

    // Visual spot range bar
    const p = d.spot_percentiles;
    const min = p.p5, max = p.p95, span = Math.max(max - min, 1);
    const pct = v => ((v - min) / span) * 100;
    const spotPct = Math.max(0, Math.min(100, pct(d.inputs.spot)));

    document.getElementById('rangeChart').innerHTML = `
      <div style="position:relative;height:44px;margin:14px 0 8px;">
        <div style="position:absolute;top:18px;left:0;right:0;height:8px;background:#334155;border-radius:4px;"></div>
        <div style="position:absolute;top:14px;left:${pct(p.p25)}%;width:${pct(p.p75)-pct(p.p25)}%;height:16px;background:rgba(56,189,248,0.45);border:1px solid #38bdf8;border-radius:4px;"></div>
        <div style="position:absolute;top:6px;left:${spotPct}%;width:2px;height:32px;background:#f59e0b;" title="Current Spot ${d.inputs.spot}"></div>
      </div>
      <div style="display:flex;justify-content:space-between;font-size:12px;color:#94a3b8;">
        <span>P5: <strong style="color:#e2e8f0">${p.p5}</strong></span>
        <span>P25: <strong style="color:#e2e8f0">${p.p25}</strong></span>
        <span>Spot: <strong style="color:#f59e0b">${d.inputs.spot}</strong></span>
        <span>P75: <strong style="color:#e2e8f0">${p.p75}</strong></span>
        <span>P95: <strong style="color:#e2e8f0">${p.p95}</strong></span>
      </div>
      <div class="muted" style="margin-top:8px;">Blue band = 50% most likely expiry range (P25–P75). Full bar = 90% range (P5–P95).</div>
    `;

    document.getElementById('pnlSummary').innerHTML = `
      <table>
        <tr><td>Median PnL</td><td style="text-align:right"><strong>${fmtInr(d.median_pnl)}</strong></td></tr>
        <tr><td>Best Simulated Outcome</td><td style="text-align:right" class="green"><strong>${fmtInr(d.max_sim_profit)}</strong></td></tr>
        <tr><td>Worst Simulated Outcome</td><td style="text-align:right" class="red"><strong>${fmtInr(d.max_sim_loss)}</strong></td></tr>
        <tr><td>CVaR 95% (Avg Tail Loss)</td><td style="text-align:right" class="red"><strong>${fmtInr(d.cvar_95)}</strong></td></tr>
        <tr><td>Est. Round-Trip Charges</td><td style="text-align:right">${fmtInr(d.estimated_charges)}</td></tr>
        ${touches.map(([k,v]) => `<tr><td>Touch Prob (${k.replace(/_/g,' ')})</td><td style="text-align:right" class="amber"><strong>${v}%</strong></td></tr>`).join('')}
      </table>
    `;
  } catch (e) {
    errBox.textContent = e.message;
    errBox.classList.remove('hidden');
  }
}

async function loadCache() {
  try {
    const r = await fetch('/api/cache-status');
    const d = await r.json();
    const sel = document.getElementById('snapFile');
    if (sel) {
      if (d.file_count === 0) {
        sel.innerHTML = '<option value="">No exported days yet</option>';
      } else {
        sel.innerHTML = [...d.files].reverse().map(f => `<option value="${f}">${f.replace('.parquet','')}</option>`).join('');
      }
    }
    if (d.file_count === 0) {
      document.getElementById('cacheInfo').innerHTML =
        `No <code>.parquet</code> files exported yet in <code>${d.parquet_dir}</code>.<br>` +
        `Copy <code>.env.example</code> to <code>.env</code> with your <strong>oiohlc_readonly</strong> password, then run:<br>` +
        `<code style="color:#38bdf8;">python export_history.py --days 5</code>`;
    } else {
      document.getElementById('cacheInfo').innerHTML =
        `<strong>${d.file_count}</strong> day(s) cached (${d.total_mb} MB total) in <code>${d.parquet_dir}</code>: ` +
        d.files.slice(-10).join(', ');
    }
  } catch (e) {
    document.getElementById('cacheInfo').textContent = 'Error reading cache status.';
  }
}

async function loadRealSnapshot() {
  const filename = document.getElementById('snapFile').value;
  const meta = document.getElementById('snapMeta');
  if (!filename) {
    meta.textContent = 'No Parquet day exported yet. Go to Backtest & Data Cache to export first.';
    return;
  }
  meta.textContent = 'Loading real snapshot...';
  try {
    const body = {
      filename,
      entry: document.getElementById('snapEntry').value,
      strategy: document.getElementById('snapStrategy').value,
      otm_offset: +document.getElementById('snapOffset').value,
      wing_width: +document.getElementById('snapWing').value,
    };
    const r = await fetch('/api/snapshot', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(body)
    });
    if (!r.ok) throw new Error(await r.text());
    const d = await r.json();
    if (!d.ok) throw new Error(d.message || 'Failed to load snapshot.');

    document.getElementById('mcSpot').value = d.spot;
    document.getElementById('mcIv').value = d.iv_pct;
    document.getElementById('mcDte').value = d.dte;
    legs = d.legs;
    renderLegs();
    meta.innerHTML = `Loaded <strong>${d.captured_at}</strong> (Expiry: <strong>${d.expiry}</strong>) &middot; Real Spot <strong>${d.spot}</strong> &middot; ATM <strong>${d.atm}</strong> &middot; Real IV <strong>${d.iv_pct}%</strong> &middot; DTE <strong>${d.dte}d</strong>`;
    await runMonteCarlo();
  } catch (e) {
    meta.textContent = 'Error: ' + e.message;
  }
}

async function runExport() {
  const btn = document.getElementById('btnExport');
  const logEl = document.getElementById('expLog');
  const errEl = document.getElementById('expError');
  errEl.classList.add('hidden');
  logEl.classList.remove('hidden');
  logEl.textContent = 'Exporting read-only slices from MySQL... please wait.';
  btn.disabled = true;
  btn.textContent = 'Exporting...';
  try {
    const start = document.getElementById('expStart').value || null;
    const end = document.getElementById('expEnd').value || null;
    const days = +document.getElementById('expDays').value || 15;
    const r = await fetch('/api/export', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({days, start, end, overwrite: false})
    });
    if (!r.ok) throw new Error(await r.text());
    const d = await r.json();
    if (!d.ok) throw new Error(d.message || 'Export failed.');
    logEl.textContent = d.logs.length ? d.logs.join('\\n') : 'No new rows found.';
    await loadCache();
  } catch (e) {
    errEl.textContent = e.message;
    errEl.classList.remove('hidden');
    logEl.classList.add('hidden');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Export Data (Read-Only)';
  }
}

async function runBacktest() {
  const errBox = document.getElementById('btError');
  errBox.classList.add('hidden');
  try {
    const body = {
      side: document.getElementById('btSide').value,
      entry: document.getElementById('btEntry').value,
      exit: document.getElementById('btExit').value,
      otm_offset: +document.getElementById('btOffset').value,
      wing_width: +document.getElementById('btWing').value,
      charges: +document.getElementById('btCharges').value,
    };
    const r = await fetch('/api/backtest', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(body)
    });
    if (!r.ok) throw new Error(await r.text());
    const d = await r.json();
    const s = d.summary;

    document.getElementById('btDays').textContent = s.trades ?? 0;
    if (!s.trades) {
      document.getElementById('btWr').textContent = 'Export data first';
      document.getElementById('eqChart').innerHTML = `<span class="muted">${s.message || 'No trades found.'}</span>`;
      document.getElementById('btRows').innerHTML = '<tr><td colspan="9" class="muted">No Parquet data available yet.</td></tr>';
      return;
    }
    document.getElementById('btWr').textContent = `Win Rate: ${s.win_rate_pct}% (${s.wins}W/${s.losses}L)`;
    document.getElementById('btTouch').textContent = s.short_touch_rate_pct + '%';
    const pnlEl = document.getElementById('btPnl');
    pnlEl.textContent = fmtInr(s.total_net_pnl);
    pnlEl.className = 'kpi-value ' + (s.total_net_pnl >= 0 ? 'green' : 'red');
    document.getElementById('btExp').textContent = `Expectancy: ${fmtInr(s.expectancy_per_trade)} / trade`;
    document.getElementById('btPf').textContent = s.profit_factor ?? '∞';
    document.getElementById('btDd').textContent = `Max DD: ${fmtInr(s.max_drawdown)}`;

    // Simple SVG Equity Curve
    let eq = 0;
    const pts = [0];
    d.daily_trades.forEach(t => { eq += t.net_pnl; pts.push(eq); });
    const minY = Math.min(...pts, 0), maxY = Math.max(...pts, 1), spanY = Math.max(maxY - minY, 1);
    const W = 700, H = 140;
    const poly = pts.map((y, i) => {
      const px = (i / Math.max(pts.length - 1, 1)) * (W - 20) + 10;
      const py = H - 10 - ((y - minY) / spanY) * (H - 20);
      return `${px.toFixed(1)},${py.toFixed(1)}`;
    }).join(' ');
    const zeroY = H - 10 - ((0 - minY) / spanY) * (H - 20);
    document.getElementById('eqChart').innerHTML = `
      <svg viewBox="0 0 ${W} ${H}" style="width:100%;height:150px;">
        <line x1="10" y1="${zeroY}" x2="${W-10}" y2="${zeroY}" stroke="#475569" stroke-dasharray="4,4"/>
        <polyline fill="none" stroke="${eq >= 0 ? '#22c55e' : '#ef4444'}" stroke-width="2.5" points="${poly}"/>
      </svg>
    `;

    document.getElementById('btRows').innerHTML = d.daily_trades.map(t => `
      <tr>
        <td>${t.date}</td>
        <td>${t.entry_spot} → ${t.exit_spot}</td>
        <td>${t.atm_iv ?? '—'}</td>
        <td>${t.pcr ?? '—'}</td>
        <td>${t.short_strike} / ${t.long_strike}</td>
        <td>${t.credit_in}</td>
        <td>${t.debit_out}</td>
        <td class="${t.short_touched ? 'amber' : 'muted'}">${t.short_touched ? 'YES' : 'No'}</td>
        <td class="${t.net_pnl >= 0 ? 'green' : 'red'}"><strong>${fmtInr(t.net_pnl)}</strong></td>
      </tr>
    `).join('');
  } catch (e) {
    errBox.textContent = e.message;
    errBox.classList.remove('hidden');
  }
}

loadPreset('bull_put');
loadHealth();
loadCache();
runMonteCarlo();
</script>
</body>
</html>
"""
