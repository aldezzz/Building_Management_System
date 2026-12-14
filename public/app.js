// =====================================================================
// Oneject BMS - Industrial Grafana Dashboard Controller
// Dual POV: Executive/Director View vs IT/Engineering View vs QA View
// =====================================================================
const $ = (id) => document.getElementById(id);

const STATE = {
  currentView: 'overview',
  pov: 'director', // 'director' | 'admin' (IT/Engineering) | 'qa'
  theme: localStorage.getItem('bms_theme') || 'dark',
  me: { username: 'director', name: 'Management / Director', role: 'director' },
  overview: null,
  overviewZoneFilter: 'all',
  overviewChartData: null,
  inspectRoomId: null,
  cleanroomFilter: 'all',
  waterHours: 24,
  trendHours: 24,
  selectedTrendRooms: new Set([
    'Assembly_Syringe_Phase_1',
    'Assembly_Syringe_Phase_2',
    'Assembly_Needle',
    'IV_Catheter',
    'Dialyzer',
    'Blood_Bag',
  ]),
  alarmFilter: 'all',
  ackTargetId: null,
};

// Grafana Standard Series Palette
const PALETTE = [
  '#73bf69', '#5794f2', '#fade2a', '#ff9830', '#b877d9',
  '#f2495c', '#37872d', '#8ab8ff', '#f2cc0c', '#ca95e5',
];

const ALARM_LABELS = {
  TEMP_HIGH: 'High Temperature',
  TEMP_LOW: 'Low Temperature',
  RH_HIGH: 'High Humidity',
  RH_LOW: 'Low Humidity',
  OFFLINE: 'Sensor Offline',
  LOW_BATT: 'Low Battery',
};

const PAGE_TITLES = {
  overview: { director: 'Executive Overview', admin: 'Operations Overview (IT/OT)', qa: 'QA Compliance Overview' },
  ahu: { director: 'AHU Process Mimic (SCADA)', admin: 'AHU SCADA & BAS Control', qa: 'AHU Environmental Process' },
  cleanroom: { director: 'Cleanroom & Facility Map', admin: 'Cleanroom Telemetry', qa: 'Cleanroom Specification Check' },
  water: { director: 'City Water Utility', admin: 'City Water Meter & Pulse', qa: 'City Water Consumption Log' },
  trend: { director: 'Historical Trends & Compliance', admin: 'Multi-Series Historian', qa: 'Historical QA Trend Review' },
  alarms: { director: 'Deviation & CAPA Log', admin: 'Alarms & Alert Dispatch', qa: 'Deviation & CAPA Audit Log' },
  reports: { director: 'Compliance Reports', admin: 'Report Export Engine', qa: 'QA Compliance Report Export' },
  diagnostics: { director: 'OT Diagnostics', admin: 'MQTT Broker & Node Diagnostics', qa: 'OT Diagnostics' },
  settings: { director: 'Configuration', admin: 'Setpoints, Alerting & BOM', qa: 'Configuration' },
};

function toast(msg, type = 'info') {
  const box = $('toast-container');
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.textContent = msg;
  box.appendChild(el);
  setTimeout(() => el.remove(), 3500);
}

async function api(url, opts = {}) {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
    ...(opts.headers || {}),
  };
  const res = await fetch(url, {
    credentials: 'same-origin',
    ...opts,
    headers,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.error || data.message || `HTTP ${res.status}`);
  return data;
}

function fmtNum(v, d = 1) {
  if (v == null || Number.isNaN(Number(v))) return '--';
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
}

function fmtTime(ts) {
  if (!ts) return '--';
  return new Date(ts).toLocaleString('en-GB', {
    day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit',
  });
}

// ---------------------------------------------------------------- Clock
function updateClock() {
  const now = new Date();
  const s = now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
  $('live-clock').textContent = `${s} WIB`;
}
setInterval(updateClock, 1000);
updateClock();

// Mobile / Tablet Responsive Sidebar Drawer
const btnMobMenu = $('btn-mobile-menu');
const sbOverlay = $('sidebar-overlay');
if (btnMobMenu) btnMobMenu.addEventListener('click', () => document.body.classList.toggle('sidebar-open'));
if (sbOverlay) sbOverlay.addEventListener('click', () => document.body.classList.remove('sidebar-open'));

// ---------------------------------------------------------------- POV Switching (Director vs IT/Eng vs QA)
window.STATE = STATE;
window.toast = toast;
window.switchView = switchView;
window.loadOverviewCharts = loadOverviewCharts;
window.zoneTagHTML = zoneTagHTML;
window.statusTagHTML = statusTagHTML;

function applyTheme(theme) {
  STATE.theme = theme === 'light' ? 'light' : 'dark';
  localStorage.setItem('bms_theme', STATE.theme);
  document.body.classList.toggle('theme-light', STATE.theme === 'light');
  const isLight = STATE.theme === 'light';
  if ($('theme-icon-sun')) $('theme-icon-sun').style.display = isLight ? 'none' : 'inline';
  if ($('theme-icon-moon')) $('theme-icon-moon').style.display = isLight ? 'inline' : 'none';
  if ($('theme-btn-label')) $('theme-btn-label').textContent = isLight ? 'Dark' : 'Light';

  // Redraw active charts & multi-platform visuals with theme-aware colors
  if (STATE.overview && typeof window.renderMultiPlatformOverview === 'function') {
    window.renderMultiPlatformOverview(STATE.overview);
  }
  if (STATE.currentView === 'overview') loadOverviewCharts();
  if (STATE.currentView === 'water') loadWaterView();
  if (STATE.currentView === 'trend') loadTrendView();
}

$('btn-toggle-theme').addEventListener('click', () => {
  applyTheme(STATE.theme === 'dark' ? 'light' : 'dark');
});

function applyPOV(role) {
  const povKey = (role === 'admin' || role === 'engineer') ? 'it' : role === 'qa' ? 'qa' : 'director';
  STATE.pov = role;
  document.body.classList.remove('pov-director', 'pov-it', 'pov-qa');
  document.body.classList.add(`pov-${povKey}`);

  document.querySelectorAll('.pov-btn').forEach((btn) => {
    const active = (btn.dataset.pov === 'admin' && (role === 'admin' || role === 'engineer')) || btn.dataset.pov === role;
    btn.classList.toggle('active', active);
  });

  const subMap = {
    director: 'Executive View',
    admin: 'IT & OT Operations',
    engineer: 'Facility Engineering',
    qa: 'QA & Compliance View',
  };
  $('sidebar-pov-label').textContent = subMap[role] || 'Executive View';
  $('nav-alarms-label').textContent = povKey === 'it' ? 'Alarms & Alerts' : 'Deviation Log';

  // Hide simulator drawer automatically when leaving IT POV
  if (povKey !== 'it') {
    $('sim-drawer').classList.add('hidden');
    if (STATE.currentView === 'diagnostics' || STATE.currentView === 'settings') {
      switchView('overview');
    }
  }
  updateBreadcrumb();
  if (STATE.overview) renderOverviewTables(STATE.overview);
  if (STATE.currentView === 'cleanroom' && STATE.overview) renderCleanroomView(STATE.overview);
  if (STATE.currentView === 'alarms') loadAlarmsView();
}

function updateBreadcrumb() {
  const titleObj = PAGE_TITLES[STATE.currentView] || {};
  const roleKey = STATE.pov === 'engineer' ? 'admin' : STATE.pov;
  $('topbar-page-name').textContent = titleObj[roleKey] || STATE.currentView;
}

document.querySelectorAll('.pov-btn').forEach((btn) => {
  btn.addEventListener('click', async () => {
    try {
      const targetRole = btn.dataset.pov;
      const u = await api('/api/switch-role', {
        method: 'POST',
        body: JSON.stringify({ role: targetRole }),
      });
      STATE.me = u;
      applyPOV(u.role);
      toast(`Switched view to: ${u.name}`, 'ok');
    } catch (err) {
      toast(err.message, 'bad');
    }
  });
});

$('btn-toggle-sim').addEventListener('click', async () => {
  const drawer = $('sim-drawer');
  const opening = drawer.classList.contains('hidden');
  if (opening && STATE.pov !== 'admin' && STATE.pov !== 'engineer') {
    try {
      const u = await api('/api/switch-role', { method: 'POST', body: JSON.stringify({ role: 'admin' }) });
      STATE.me = u;
      applyPOV(u.role);
      toast('Fault Simulator opened (IT/OT privileges enabled for live test)', 'info');
    } catch (e) { console.warn(e); }
  }
  drawer.classList.toggle('hidden');
});

// ---------------------------------------------------------------- Navigation
function switchView(view) {
  STATE.currentView = view;
  document.body.classList.remove('sidebar-open');
  document.querySelectorAll('#sidebar-nav .nav-item').forEach((li) => {
    li.classList.toggle('active', li.dataset.view === view);
  });
  document.querySelectorAll('.view-section').forEach((sec) => {
    sec.classList.toggle('active', sec.id === `view-${view}`);
  });
  updateBreadcrumb();

  if (view === 'overview') {
    setTimeout(loadOverviewCharts, 60);
  }
  if (view === 'ahu' && STATE.overview && typeof window.renderAhuMimic === 'function') {
    window.renderAhuMimic(STATE.overview);
  }
  if (view === 'cleanroom' && STATE.overview) renderCleanroomView(STATE.overview);
  if (view === 'water') loadWaterView();
  if (view === 'trend') loadTrendView();
  if (view === 'alarms') loadAlarmsView();
  if (view === 'reports') loadReportPreview();
  if (view === 'diagnostics' && STATE.overview) renderDiagnostics(STATE.overview);
  if (view === 'settings') loadSettingsView();
}

document.querySelectorAll('#sidebar-nav .nav-item').forEach((li) => {
  li.addEventListener('click', () => switchView(li.dataset.view));
});
const btnGotoFp = $('btn-goto-floorplan');
if (btnGotoFp) btnGotoFp.addEventListener('click', () => switchView('cleanroom'));
const btnGotoW = $('btn-goto-water');
if (btnGotoW) btnGotoW.addEventListener('click', () => switchView('water'));
const btnBannerAl = $('btn-banner-goto-alarms');
if (btnBannerAl) btnBannerAl.addEventListener('click', () => switchView('alarms'));

// ---------------------------------------------------------------- Simulation Controls (IT/Eng Only)
async function triggerSim(scenario, room, instant) {
  try {
    await api('/api/sim', {
      method: 'POST',
      body: JSON.stringify({ scenario, room, instant }),
    });
    toast(`Simulation "${scenario}" dispatched to ${room === 'all' ? 'All Zones' : room.replaceAll('_', ' ')}`, scenario === 'normal' || scenario === 'water_normal' ? 'ok' : 'info');
    setTimeout(pollOverview, 250);
    if (STATE.currentView === 'alarms') setTimeout(loadAlarmsView, 400);
  } catch (e) {
    toast(e.message, 'bad');
  }
}
window.triggerSim = triggerSim;

document.querySelectorAll('[data-sim]').forEach((btn) => {
  btn.addEventListener('click', () => {
    triggerSim(btn.dataset.sim, $('sim-room-select').value, $('sim-instant-chk').checked);
  });
});

document.querySelectorAll('[data-watersim]').forEach((btn) => {
  btn.addEventListener('click', () => {
    triggerSim(btn.dataset.watersim, 'Water_Meter', true);
  });
});

$('btn-banner-recover').addEventListener('click', () => triggerSim('normal', 'all', true));

// ---------------------------------------------------------------- Login Modal
$('btn-open-login').addEventListener('click', () => $('modal-login').classList.remove('hidden'));
$('btn-close-login').addEventListener('click', () => $('modal-login').classList.add('hidden'));
document.querySelectorAll('.login-quick').forEach((b) => {
  b.addEventListener('click', () => {
    $('login-user').value = b.dataset.u;
    $('login-pass').value = b.dataset.p;
  });
});
$('btn-submit-login').addEventListener('click', async () => {
  try {
    const u = await api('/api/login', {
      method: 'POST',
      body: JSON.stringify({
        username: $('login-user').value,
        password: $('login-pass').value,
      }),
    });
    STATE.me = u;
    $('modal-login').classList.add('hidden');
    applyPOV(u.role);
    toast(`Signed in as ${u.name} (${u.role.toUpperCase()})`, 'ok');
    pollOverview();
  } catch (err) {
    toast(err.message, 'bad');
  }
});

// ---------------------------------------------------------------- Status & Category Tag Helpers
function zoneTagHTML(area) {
  return area === 'cleanroom'
    ? '<span class="state-tag cat-cleanroom">Cleanroom</span>'
    : '<span class="state-tag cat-office">Office</span>';
}

function alarmTypeTagHTML(type) {
  const lbl = ALARM_LABELS[type] || type;
  if (type === 'TEMP_HIGH' || type === 'TEMP_LOW') return `<span class="state-tag cat-temp">${lbl}</span>`;
  if (type === 'RH_HIGH' || type === 'RH_LOW') return `<span class="state-tag cat-rh">${lbl}</span>`;
  if (type === 'LOW_BATT') return `<span class="state-tag cat-batt">${lbl}</span>`;
  if (type === 'OFFLINE') return `<span class="state-tag cat-offline">${lbl}</span>`;
  return `<span class="state-tag state-neutral">${lbl}</span>`;
}

function statusTagHTML(room) {
  if (room.status === 'OFFLINE') return '<span class="state-tag state-bad">OFFLINE</span>';
  if (room.status === 'ALARM') return `<span class="state-tag state-bad">OUT OF SPEC</span>`;
  if (room.status === 'WARNING') return '<span class="state-tag state-warn">LOW BATTERY</span>';
  if (room.pendingAlarms && room.pendingAlarms.length) {
    const p = room.pendingAlarms[0];
    return `<span class="state-tag state-warn">DRIFT (${p.elapsed_s}/${p.delay_s}s)</span>`;
  }
  const hi = room.temp_sp + room.temp_tol, lo = room.temp_sp - room.temp_tol;
  if (room.temp > hi || room.temp < lo || room.rh > room.rh_max || room.rh < room.rh_min) {
    return '<span class="state-tag state-warn">WARNING</span>';
  }
  return '<span class="state-tag state-ok">NORMAL</span>';
}

// ---------------------------------------------------------------- Poll Overview
function specMeterHTML(r) {
  const lo = r.temp_sp - r.temp_tol;
  const hi = r.temp_sp + r.temp_tol;
  const span = (hi - lo) || 4;
  // Map lo->22%, hi->78% so out-of-spec clearly moves into left/right edges
  const pct = r.temp == null ? 50 : Math.min(96, Math.max(4, 22 + ((r.temp - lo) / span) * 56));
  const out = r.temp != null && (r.temp > hi || r.temp < lo);
  return `<div class="spec-meter" title="Actual ${fmtNum(r.temp, 1)}°C | Spec ${lo}–${hi}°C">
    <div class="spec-meter-track">
      <div class="spec-meter-safe"></div>
      <div class="spec-meter-dot ${out ? 'out' : ''}" style="left:${pct}%;"></div>
    </div>
    <div class="spec-meter-labels mono"><span>${lo}°C</span><span>SP ${r.temp_sp}°</span><span>${hi}°C</span></div>
  </div>`;
}

function renderSparkline(svgId, values, color) {
  const el = $(svgId);
  if (!el || !values || values.length < 2) return;
  const min = Math.min(...values);
  const max = Math.max(...values);
  const span = (max - min) || 1;
  const pts = values.map((v, i) => {
    const x = (i / (values.length - 1)) * 74;
    const y = 23 - ((v - min) / span) * 19;
    return `${x.toFixed(1)},${y.toFixed(1)}`;
  }).join(' ');
  const areaPts = `0,26 ${pts} 74,26`;
  el.innerHTML = `<polygon points="${areaPts}" fill="${color}" fill-opacity="0.14" />
    <polyline points="${pts}" fill="none" stroke="${color}" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />`;
}

function renderOverviewTables(d) {
  const activeCount = d.active.length;
  const onlineCount = d.rooms.filter((r) => r.status !== 'OFFLINE').length;
  $('overview-room-summary').textContent = `${onlineCount}/10 Online · ${activeCount} Active`;

  const visibleRooms = d.rooms.filter((r) => STATE.overviewZoneFilter === 'all' || r.area === STATE.overviewZoneFilter);
  const focusedChartRoom = $('overview-chart-room') ? $('overview-chart-room').value : '';
  $('overview-rooms-tbody').innerHTML = visibleRooms.map((r) => {
    const hi = r.temp_sp + r.temp_tol, lo = r.temp_sp - r.temp_tol;
    const tempOut = r.temp > hi || r.temp < lo;
    const rhOut = r.rh > r.rh_max || r.rh < r.rh_min;
    const rowCls = (r.status === 'ALARM' || r.status === 'OFFLINE') ? 'is-alarm' : (r.status === 'WARNING' || tempOut || rhOut) ? 'is-warn' : '';
    const focusCls = focusedChartRoom === r.id ? 'gf-chart-focus' : '';
    const deltaCls = window.getDeltaClass ? window.getDeltaClass(r.id, r.temp) : '';
    const sparkCol = (r.status === 'ALARM' || r.status === 'OFFLINE') ? '#ef4444' : (r.area === 'cleanroom' ? '#0284c7' : '#9333ea');
    return `<tr class="clickable-row zone-${r.area} ${rowCls} ${focusCls}" onclick="openRoomInspector('${r.id}')">
      <td>
        <div style="font-weight:600;color:#f4f5f5;">${r.name}</div>
        <div class="mono" style="font-size:10px;color:var(--gf-text-dim);">${r.ahu || 'HVAC'} · Lim ${lo}–${hi}°C</div>
      </td>
      <td>${zoneTagHTML(r.area)}</td>
      <td>
        <div class="mono ${deltaCls}" style="font-weight:700;color:${tempOut ? '#f2495c' : '#f4f5f5'};">${fmtNum(r.temp, 1)} °C</div>
        <div class="mono" style="font-size:9.5px;color:var(--gf-text-dim);">MKT ${r.mkt24 ?? '--'}°</div>
      </td>
      <td>${specMeterHTML(r)}</td>
      <td style="width:92px;">${window.miniSparkSVG ? window.miniSparkSVG(r.spark24, lo, hi, sparkCol, 86, 22) : '--'}</td>
      <td class="mono" style="color:${rhOut ? '#f2495c' : '#5794f2'};">
        <div>${fmtNum(r.rh, 1)}%</div>
        <div style="font-size:9.5px;color:var(--gf-text-dim);">DP ${r.dewPoint ?? '--'}°</div>
      </td>
      <td class="it-only-cell mono" style="font-size:11px;color:${r.battery < 20 ? '#f2495c' : '#73bf69'};">${r.battery ?? '--'}%</td>
      <td>${statusTagHTML(r)}</td>
      <td class="it-only-cell" onclick="event.stopPropagation()">
        <div style="display:flex;gap:3px;">
          <button class="btn btn-xs btn-danger" onclick="triggerSim('drift','${r.id}',$('sim-instant-chk').checked)">+T</button>
          <button class="btn btn-xs btn-ok" onclick="triggerSim('normal','${r.id}',true)">Ok</button>
        </div>
      </td>
    </tr>`;
  }).join('');
}

document.querySelectorAll('#ov-zone-tabs .mini-tab').forEach((tab) => {
  tab.addEventListener('click', () => {
    document.querySelectorAll('#ov-zone-tabs .mini-tab').forEach((t) => t.classList.remove('active'));
    tab.classList.add('active');
    STATE.overviewZoneFilter = tab.dataset.zone;
    if (STATE.overview) renderOverviewTables(STATE.overview);
  });
});

// Quick Room Inspector Modal
window.openRoomInspector = async (roomId) => {
  if (!STATE.overview) return;
  const r = STATE.overview.rooms.find((x) => x.id === roomId);
  if (!r) return;
  STATE.inspectRoomId = roomId;
  const lo = r.temp_sp - r.temp_tol, hi = r.temp_sp + r.temp_tol;
  $('inspect-room-title').textContent = `Zone Telemetry Inspector — ${r.name}`;
  $('inspect-room-tags').innerHTML = `<div style="display:flex;gap:6px;align-items:center;">${zoneTagHTML(r.area)} ${statusTagHTML(r)}</div>
    <span class="mono" style="font-size:11px;color:var(--gf-text-muted);">Node ID: ${r.id}</span>`;
  $('inspect-temp').textContent = `${fmtNum(r.temp, 1)} °C`;
  $('inspect-temp-spec').textContent = `Setpoint: ${r.temp_sp} ± ${r.temp_tol} °C (${lo}–${hi} °C) · MKT: ${r.mkt24 ?? '--'}°C`;
  $('inspect-rh').textContent = `${fmtNum(r.rh, 1)} %RH`;
  $('inspect-rh-spec').textContent = `Spec: ${r.rh_min}–${r.rh_max} %RH · Dew Point: ${r.dewPoint ?? '--'}°C`;
  $('inspect-cal').textContent = r.calibrated_until || 'Non-GMP Area';
  $('inspect-age').textContent = r.age_s != null ? `${r.age_s}s ago` : 'Live';
  $('inspect-signal').textContent = r.status === 'OFFLINE' ? 'Connection: Offline' : `Guidance: ${r.recommendedAction}`;
  $('modal-room-inspect').classList.remove('hidden');

  try {
    const tr = await api(`/api/trend?hours=24&rooms=${roomId}`);
    const isLight = STATE.theme === 'light';
    drawDualAxisChart('canvas-inspect-trend',
      tr.rows.map((x) => ({ t: x.t, v: x.temp })),
      tr.rows.map((x) => ({ t: x.t, v: x.rh })),
      { lo, hi, rhMin: r.rh_min, rhMax: r.rh_max, isLight }
    );
  } catch (e) { console.warn(e); }
};

$('btn-close-inspect').addEventListener('click', () => $('modal-room-inspect').classList.add('hidden'));
$('btn-inspect-ok').addEventListener('click', () => $('modal-room-inspect').classList.add('hidden'));
$('btn-inspect-goto-trend').addEventListener('click', () => {
  $('modal-room-inspect').classList.add('hidden');
  if (STATE.inspectRoomId) {
    STATE.selectedTrendRooms = new Set([STATE.inspectRoomId]);
    if (STATE.overview) renderTrendChips(STATE.overview.rooms);
  }
  switchView('trend');
});

async function loadExecRecentAlarms() {
  try {
    const alarms = await api('/api/alarms?status=all&days=30');
    $('exec-recent-alarms-tbody').innerHTML = alarms.slice(0, 5).map((a) => `<tr>
      <td class="mono" style="font-size:11.5px;color:#8e9299;">${fmtTime(a.start_ts)}</td>
      <td style="font-weight:600;color:#f4f5f5;">${a.name}</td>
      <td>${alarmTypeTagHTML(a.type)}</td>
      <td class="mono">${a.value} <span style="color:#6c727a;">(${a.lim})</span></td>
      <td>${a.status === 'ACTIVE' ? '<span class="state-tag state-bad">ACTIVE</span>' : '<span class="state-tag state-ok">RESOLVED</span>'}</td>
      <td style="color:#c9cdd4;">${a.ack_note ? `${a.ack_note} <span style="color:#6c727a;">— ${a.ack_by}</span>` : '<span style="color:#ff9830;">Menunggu tindak lanjut Engineering</span>'}</td>
    </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;color:#8e9299;padding:16px;">Belum ada riwayat deviasi dalam 30 hari terakhir.</td></tr>';
  } catch (e) {
    console.warn(e);
  }
}

async function pollOverview() {
  try {
    const d = await api('/api/overview');
    STATE.overview = d;

    // Populate room selects once
    const simSel = $('sim-room-select');
    if (simSel.options.length <= 1) {
      const ovChartSel = $('overview-chart-room');
      if (ovChartSel) ovChartSel.innerHTML = '';
      d.rooms.forEach((r) => {
        simSel.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`);
        if (ovChartSel) ovChartSel.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name} (${r.temp_low}–${r.temp_high}°C)</option>`);
        $('rep-room').insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`);
      });
      renderTrendChips(d.rooms);
    }

    // Sidebar MQTT indicator
    $('sb-mqtt-dot').className = `status-dot ${d.mqtt ? '' : 'bad'}`;
    $('sb-mqtt-txt').textContent = d.mqtt ? 'Live' : 'Disconnected';
    if ($('diag-mqtt-state')) $('diag-mqtt-state').textContent = d.mqtt ? 'CONNECTED' : 'OFFLINE';

    // Water KPIs & Overview Water Card
    if ($('kpi-water-flow')) $('kpi-water-flow').textContent = fmtNum(d.water.flow, 2);
    if ($('kpi-water-today')) $('kpi-water-today').textContent = `${fmtNum(d.water.today, 2)} m³`;
    if ($('kpi-water-month')) $('kpi-water-month').textContent = `${fmtNum(d.water.month, 1)} m³`;

    if ($('ov-water-today')) $('ov-water-today').textContent = fmtNum(d.water.today, 2);
    if ($('ov-water-month')) $('ov-water-month').textContent = fmtNum(d.water.month, 2);
    if ($('ov-water-total')) $('ov-water-total').textContent = fmtNum(d.water.total, 2);
    const gfFlowBar = $('gf-water-flow-fill');
    if (gfFlowBar) {
      const pct = Math.min(100, Math.max(3, ((d.water.flow || 0) / 6.3) * 100));
      gfFlowBar.style.width = `${pct.toFixed(0)}%`;
      gfFlowBar.classList.toggle('leak', (d.water.flow || 0) > 4.5);
    }
    if ($('ov-water-pulse')) $('ov-water-pulse').textContent = Number(d.water.pulse || 0).toLocaleString('id-ID');
    if ($('ov-water-batt')) $('ov-water-batt').textContent = `${d.water.battery ?? 94}%`;
    if ($('ov-water-lq')) $('ov-water-lq').textContent = d.water.lq ?? 152;

    const wBadge = $('kpi-water-badge');
    if (wBadge) {
      if (d.water.flow > 4.5) {
        wBadge.className = 'state-tag state-bad';
        wBadge.textContent = 'HIGH FLOW';
      } else if (d.water.flow < 0.05) {
        wBadge.className = 'state-tag state-warn';
        wBadge.textContent = 'ZERO FLOW';
      } else {
        wBadge.className = 'state-tag state-ok';
        wBadge.textContent = 'NORMAL';
      }
    }

    // Nav alarm count & top alert strip
    const navBadge = $('nav-alarm-badge');
    navBadge.textContent = d.active.length;
    navBadge.classList.toggle('hidden', d.active.length === 0);

    const banner = $('active-alarm-banner');
    if (d.active.length > 0) {
      banner.classList.remove('hidden');
      const a = d.active[0];
      $('banner-alarm-title').textContent = `${d.active.length} Active ${d.active.length === 1 ? 'Excursion' : 'Excursions'} — ${a.name}: ${ALARM_LABELS[a.type] || a.type} (${a.value}, limit ${a.lim})`;
      $('banner-alarm-desc').textContent = a.ack_ts
        ? `Acknowledged by ${a.ack_by}: "${a.ack_note}"`
        : `Started ${fmtTime(a.start_ts)} · Automated alert dispatched to Facility Engineering.`;
    } else {
      banner.classList.add('hidden');
    }

    renderOverviewTables(d);
    if (typeof window.renderMultiPlatformOverview === 'function') {
      window.renderMultiPlatformOverview(d);
    }

    if (STATE.currentView === 'cleanroom') renderCleanroomView(d);
    if (STATE.currentView === 'water') updateWaterKPIs(d.water);
    if (STATE.currentView === 'diagnostics') renderDiagnostics(d);
  } catch (err) {
    console.warn('Poll error:', err.message);
  }
}

// ---------------------------------------------------------------- Cleanroom Floor Plan & Detail Table
const TOP_ROW_IDS = ['Assembly_Syringe_Phase_1', 'Assembly_Syringe_Phase_2', 'Assembly_Needle', 'IV_Catheter'];
const BOTTOM_ROW_IDS = ['Dialyzer', 'Blood_Bag', 'Office_Lt2_A', 'Ruang_Director', 'Office_Lt1', 'Office_Lt2_B'];

function renderFPCell(r) {
  if (!r) return '';
  const hi = r.temp_sp + r.temp_tol, lo = r.temp_sp - r.temp_tol;
  return `<div class="fp-cell zone-${r.area} st-${r.status}" onclick="onSelectRoom('${r.id}')">
    <div class="fp-cell-name">
      <span>${r.name}</span>
      ${zoneTagHTML(r.area)}
    </div>
    <div class="fp-cell-vals">
      <span class="fp-cell-temp mono">${fmtNum(r.temp, 1)} °C</span>
      <span class="fp-cell-rh mono">${fmtNum(r.rh, 1)}% RH</span>
    </div>
    <div class="fp-cell-foot mono">
      <span>Spec ${lo}–${hi}°C</span>
      <span>${r.status}</span>
    </div>
  </div>`;
}

window.onSelectRoom = (roomId) => {
  if (STATE.pov === 'admin' || STATE.pov === 'engineer') {
    $('sim-room-select').value = roomId;
    toast(`Zone "${roomId.replaceAll('_', ' ')}" selected in Fault Simulator`, 'info');
  } else {
    $('overview-chart-room').value = roomId;
    switchView('trend');
  }
};

function renderCleanroomView(d) {
  const byId = Object.fromEntries(d.rooms.map((r) => [r.id, r]));
  $('fp-top-row').innerHTML = TOP_ROW_IDS.map((id) => renderFPCell(byId[id])).join('');
  $('fp-bottom-row').innerHTML = BOTTOM_ROW_IDS.map((id) => renderFPCell(byId[id])).join('');

  const filtered = d.rooms.filter((r) => STATE.cleanroomFilter === 'all' || r.area === STATE.cleanroomFilter);
  $('cleanroom-detail-tbody').innerHTML = filtered.map((r) => {
    const hi = r.temp_sp + r.temp_tol, lo = r.temp_sp - r.temp_tol;
    const tempOut = r.temp > hi || r.temp < lo;
    const rhOut = r.rh > r.rh_max || r.rh < r.rh_min;
    return `<tr class="zone-${r.area} ${r.status === 'ALARM' ? 'is-alarm' : ''}">
      <td style="font-weight:600;color:#f4f5f5;">${r.name}</td>
      <td>${zoneTagHTML(r.area)}</td>
      <td class="mono" style="font-weight:600;color:${tempOut ? '#f2495c' : '#f4f5f5'};">${fmtNum(r.temp, 1)} °C</td>
      <td class="mono" style="color:#8e9299;">${r.temp_sp} ± ${r.temp_tol} °C (${lo}–${hi})</td>
      <td class="mono" style="color:${rhOut ? '#f2495c' : '#5794f2'};">${fmtNum(r.rh, 1)} %</td>
      <td class="mono" style="color:#8e9299;">${r.rh_min} – ${r.rh_max} %</td>
      <td class="mono" style="color:#d8d9da;">${r.calibrated_until || 'Non-GMP'}</td>
      <td class="it-only-cell mono" style="color:${r.battery < 20 ? '#f2495c' : '#73bf69'};">${r.battery ?? '--'}%</td>
      <td class="it-only-cell mono" style="color:#8e9299;">LQI ${r.lq ?? '--'} · ${r.age_s ?? 0}s</td>
      <td>${statusTagHTML(r)}</td>
    </tr>`;
  }).join('');
}

document.querySelectorAll('.cr-filter-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.cr-filter-btn').forEach((b) => b.classList.remove('btn-primary'));
    btn.classList.add('btn-primary');
    STATE.cleanroomFilter = btn.dataset.area;
    if (STATE.overview) renderCleanroomView(STATE.overview);
  });
});

// ---------------------------------------------------------------- Diagnostics View (IT Only)
function renderDiagnostics(d) {
  if (d.recentMqtt && d.recentMqtt.length) {
    $('overview-mqtt-log').innerHTML = d.recentMqtt.map((m) => {
      const t = new Date(m.ts).toLocaleTimeString('en-GB');
      return `<div><span style="color:#6c727a;">${t}</span>  <span style="color:#5794f2;">${m.topic}</span>  <span style="color:#c9cdd4;">${m.payload}</span></div>`;
    }).join('');
  }
  const nodesHtml = d.rooms.map((r) => `<tr>
    <td class="mono" style="color:#5794f2;">zigbee2mqtt/${r.id}</td>
    <td>SONOFF SNZB-02P</td>
    <td class="mono" style="color:${r.battery < 20 ? '#f2495c' : '#73bf69'};">${r.battery ?? '--'}%</td>
    <td class="mono">${r.lq ?? '--'} / 255</td>
    <td class="mono">${r.age_s != null ? `${r.age_s}s ago` : '--'}</td>
    <td><span class="state-tag ${r.simMode === 'normal' ? 'state-ok' : 'state-warn'}">${(r.simMode || 'normal').toUpperCase()}</span></td>
  </tr>`).join('');
  const waterRow = `<tr>
    <td class="mono" style="color:#5794f2;">zigbee2mqtt/Water_Meter</td>
    <td>Develco ZHEMI101 + ZENNER DN25</td>
    <td class="mono" style="color:#73bf69;">${d.water.battery ?? 94}%</td>
    <td class="mono">${d.water.lq ?? 152} / 255</td>
    <td class="mono">live</td>
    <td><span class="state-tag ${d.water.simMode === 'normal' ? 'state-ok' : 'state-warn'}">${(d.water.simMode || 'normal').toUpperCase()}</span></td>
  </tr>`;
  $('diag-nodes-tbody').innerHTML = nodesHtml + waterRow;
}

// ---------------------------------------------------------------- Grafana-Style Crisp Canvas Charts
function setupCanvas(canvas) {
  const rect = canvas.parentElement.getBoundingClientRect();
  const dpr = window.devicePixelRatio || 1;
  const w = Math.max(280, rect.width);
  const h = Math.max(180, rect.height);
  canvas.width = w * dpr;
  canvas.height = h * dpr;
  canvas.style.width = `${w}px`;
  canvas.style.height = `${h}px`;
  const ctx = canvas.getContext('2d');
  ctx.scale(dpr, dpr);
  return { ctx, w, h };
}

function drawTimeSeries(canvasId, seriesList, opts = {}) {
  const canvas = $(canvasId);
  if (!canvas) return;
  const { ctx, w, h } = setupCanvas(canvas);
  ctx.clearRect(0, 0, w, h);

  const pad = { top: 12, right: 14, bottom: 24, left: 40 };
  const pw = w - pad.left - pad.right;
  const ph = h - pad.top - pad.bottom;

  const allPts = seriesList.flatMap((s) => s.data);
  if (!allPts.length) {
    ctx.fillStyle = '#6c727a';
    ctx.font = '12px Inter, sans-serif';
    ctx.fillText('No data in selected time range', w / 2 - 80, h / 2);
    return;
  }

  const minT = Math.min(...allPts.map((p) => p.t));
  const maxT = Math.max(...allPts.map((p) => p.t));
  let minY = opts.minY ?? Math.min(...allPts.map((p) => p.v));
  let maxY = opts.maxY ?? Math.max(...allPts.map((p) => p.v));
  if (maxY - minY < 1) { minY -= 1; maxY += 1; }

  const xOf = (t) => pad.left + ((t - minT) / Math.max(1, maxT - minT)) * pw;
  const yOf = (v) => pad.top + ph - ((v - minY) / Math.max(0.001, maxY - minY)) * ph;

  // Gridlines (Grafana thin subtle lines, theme-aware)
  const isLight = STATE.theme === 'light';
  const gridCol = isLight ? 'rgba(17, 18, 23, 0.08)' : 'rgba(204, 204, 220, 0.08)';
  const vGridCol = isLight ? 'rgba(17, 18, 23, 0.05)' : 'rgba(204, 204, 220, 0.06)';
  const axisTxt = isLight ? '#5d6673' : '#8e9299';
  const ySteps = 5;
  ctx.strokeStyle = gridCol;
  ctx.lineWidth = 1;
  ctx.font = '10.5px Roboto Mono, monospace';
  ctx.fillStyle = axisTxt;
  for (let i = 0; i <= ySteps; i++) {
    const val = minY + ((maxY - minY) * i) / ySteps;
    const y = Math.round(yOf(val)) + 0.5;
    ctx.beginPath();
    ctx.moveTo(pad.left, y);
    ctx.lineTo(pad.left + pw, y);
    ctx.stroke();
    ctx.fillText(val.toFixed(opts.decimals ?? 0), 4, y + 3.5);
  }

  // Vertical Grid & X Labels
  const xSteps = 6;
  for (let i = 0; i <= xSteps; i++) {
    const t = minT + ((maxT - minT) * i) / xSteps;
    const x = Math.round(xOf(t)) + 0.5;
    ctx.strokeStyle = vGridCol;
    ctx.beginPath();
    ctx.moveTo(x, pad.top);
    ctx.lineTo(x, pad.top + ph);
    ctx.stroke();

    const d = new Date(t);
    const lbl = (maxT - minT) > 36 * 3600000
      ? d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' })
      : d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
    ctx.fillStyle = axisTxt;
    ctx.fillText(lbl, Math.min(w - 38, Math.max(pad.left, x - 16)), h - 6);
  }

  // Threshold Dashed Lines
  if (opts.thresholds) {
    opts.thresholds.forEach((th) => {
      if (th.v < minY || th.v > maxY) return;
      const y = yOf(th.v);
      ctx.save();
      ctx.strokeStyle = th.color || 'rgba(242, 73, 92, 0.65)';
      ctx.setLineDash([4, 4]);
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(pad.left, y);
      ctx.lineTo(pad.left + pw, y);
      ctx.stroke();
      ctx.restore();
    });
  }

  // Series Lines
  seriesList.forEach((s) => {
    if (!s.data.length) return;
    ctx.save();
    ctx.strokeStyle = s.color;
    ctx.lineWidth = s.width || 1.6;
    ctx.beginPath();
    s.data.forEach((pt, idx) => {
      const x = xOf(pt.t), y = yOf(pt.v);
      if (idx === 0) ctx.moveTo(x, y);
      else ctx.lineTo(x, y);
    });
    ctx.stroke();

    if (s.fill) {
      ctx.lineTo(xOf(s.data[s.data.length - 1].t), pad.top + ph);
      ctx.lineTo(xOf(s.data[0].t), pad.top + ph);
      ctx.closePath();
      ctx.fillStyle = s.fill;
      ctx.fill();
    }
    ctx.restore();
  });
}

function drawBarChart(canvasId, items) {
  const canvas = $(canvasId);
  if (!canvas) return;
  const { ctx, w, h } = setupCanvas(canvas);
  ctx.clearRect(0, 0, w, h);

  const pad = { top: 14, right: 12, bottom: 26, left: 40 };
  const pw = w - pad.left - pad.right;
  const ph = h - pad.top - pad.bottom;

  if (!items.length) return;
  const maxY = Math.max(10, ...items.map((x) => x.v)) * 1.15;

  const isLight = STATE.theme === 'light';
  ctx.strokeStyle = isLight ? 'rgba(17, 18, 23, 0.08)' : 'rgba(204, 204, 220, 0.08)';
  ctx.font = '10.5px Roboto Mono, monospace';
  ctx.fillStyle = isLight ? '#5d6673' : '#8e9299';
  for (let i = 0; i <= 4; i++) {
    const val = (maxY * i) / 4;
    const y = Math.round(pad.top + ph - (val / maxY) * ph) + 0.5;
    ctx.beginPath();
    ctx.moveTo(pad.left, y);
    ctx.lineTo(pad.left + pw, y);
    ctx.stroke();
    ctx.fillText(val.toFixed(0), 6, y + 3.5);
  }

  const gap = 3;
  const barW = Math.max(4, pw / items.length - gap);
  items.forEach((it, idx) => {
    const x = pad.left + idx * (barW + gap);
    const bh = (it.v / maxY) * ph;
    const y = pad.top + ph - bh;
    ctx.fillStyle = isLight ? '#1f60c4' : '#5794f2';
    ctx.fillRect(x, y, barW, bh);

    if (idx % Math.ceil(items.length / 6) === 0 || idx === items.length - 1) {
      ctx.fillStyle = isLight ? '#5d6673' : '#8e9299';
      ctx.fillText(it.label.slice(5), x - 4, h - 6);
    }
  });
}

// Dual-Axis Zoomed Chart (Left Axis: Temp zoomed tightly to room limits + Green Safe Band; Right Axis: RH 25-75%)
function drawDualAxisChart(canvasId, tempPts, rhPts, opts = {}) {
  const canvas = $(canvasId);
  if (!canvas) return;
  const { ctx, w, h } = setupCanvas(canvas);
  ctx.clearRect(0, 0, w, h);

  const pad = { top: 14, right: 40, bottom: 24, left: 42 };
  const pw = w - pad.left - pad.right;
  const ph = h - pad.top - pad.bottom;

  if (!tempPts || !tempPts.length) return;
  const isLight = opts.isLight ?? (STATE.theme === 'light');
  const lo = opts.lo ?? 20, hi = opts.hi ?? 24;

  const minT = Math.min(...tempPts.map((p) => p.t));
  const maxT = Math.max(...tempPts.map((p) => p.t));
  // Auto-zoom Temp Y-Axis so 0.1°C fluctuations and safe band are crystal clear!
  const tVals = tempPts.map((p) => p.v);
  const minY1 = Math.min(lo - 1.2, Math.min(...tVals) - 0.5);
  const maxY1 = Math.max(hi + 1.2, Math.max(...tVals) + 0.5);
  const minY2 = 25, maxY2 = 75;

  const xOf = (t) => pad.left + ((t - minT) / Math.max(1, maxT - minT)) * pw;
  const y1Of = (v) => pad.top + ph - ((v - minY1) / Math.max(0.5, maxY1 - minY1)) * ph;
  const y2Of = (v) => pad.top + ph - ((v - minY2) / (maxY2 - minY2)) * ph;

  // Green Safe Temperature Band Shading (between lo and hi)
  const yHi = y1Of(hi), yLo = y1Of(lo);
  ctx.fillStyle = isLight ? 'rgba(22, 163, 74, 0.10)' : 'rgba(34, 197, 94, 0.12)';
  ctx.fillRect(pad.left, yHi, pw, Math.max(1, yLo - yHi));

  // Horizontal Grid & Left Axis (Temp °C) + Right Axis (RH %)
  const gridCol = isLight ? 'rgba(15, 23, 42, 0.08)' : 'rgba(204, 204, 220, 0.08)';
  ctx.strokeStyle = gridCol;
  ctx.lineWidth = 1;
  ctx.font = '10px Roboto Mono, monospace';
  for (let i = 0; i <= 4; i++) {
    const val1 = minY1 + ((maxY1 - minY1) * i) / 4;
    const val2 = minY2 + ((maxY2 - minY2) * i) / 4;
    const y = Math.round(y1Of(val1)) + 0.5;
    ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
    ctx.fillStyle = isLight ? '#b45309' : '#fbbf24';
    ctx.fillText(val1.toFixed(1) + '°', 3, y + 3.5);
    ctx.fillStyle = isLight ? '#0369a1' : '#38bdf8';
    ctx.fillText(val2.toFixed(0) + '%', pad.left + pw + 5, y + 3.5);
  }

  // X Time Labels
  ctx.fillStyle = isLight ? '#475569' : '#8e9299';
  for (let i = 0; i <= 5; i++) {
    const t = minT + ((maxT - minT) * i) / 5;
    const x = xOf(t);
    const lbl = new Date(t).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
    ctx.fillText(lbl, Math.min(w - 44, Math.max(pad.left, x - 14)), h - 6);
  }

  // Dashed Red High/Low Temp Limits
  ctx.save();
  ctx.strokeStyle = isLight ? 'rgba(220, 38, 38, 0.7)' : 'rgba(242, 73, 92, 0.75)';
  ctx.setLineDash([4, 3]);
  ctx.lineWidth = 1.2;
  [yHi, yLo].forEach((y) => {
    ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
  });
  ctx.restore();

  // Plot RH Series (Right Axis)
  if (rhPts && rhPts.length) {
    ctx.save();
    ctx.strokeStyle = isLight ? '#0284c7' : '#38bdf8';
    ctx.lineWidth = 1.6;
    ctx.beginPath();
    rhPts.forEach((pt, i) => { const x = xOf(pt.t), y = y2Of(pt.v); if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y); });
    ctx.stroke();
    ctx.restore();
  }

  // Plot Temp Series (Left Axis, bold & highlighted)
  ctx.save();
  ctx.strokeStyle = isLight ? '#d97706' : '#facc15';
  ctx.lineWidth = 2.2;
  ctx.beginPath();
  tempPts.forEach((pt, i) => { const x = xOf(pt.t), y = y1Of(pt.v); if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y); });
  ctx.stroke();
  ctx.restore();
}

// ---------------------------------------------------------------- Load Charts
async function loadOverviewCharts() {
  try {
    const sel = $('overview-chart-room');
    const room = sel ? sel.value : 'Assembly_Syringe_Phase_1';
    const [env, wtr] = await Promise.all([
      api(`/api/trend?hours=24&rooms=${room}`),
      api('/api/water/trend?hours=24'),
    ]);
    const byT = new Map();
    env.rows.forEach((r) => {
      if (!byT.has(r.t)) byT.set(r.t, { temps: [], rhs: [] });
      byT.get(r.t).temps.push(r.temp);
      byT.get(r.t).rhs.push(r.rh);
    });
    const times = Array.from(byT.keys()).sort((a, b) => a - b);
    const tempSeries = times.map((t) => ({ t, v: byT.get(t).temps.reduce((a, b) => a + b, 0) / byT.get(t).temps.length }));
    const rhSeries = times.map((t) => ({ t, v: byT.get(t).rhs.reduce((a, b) => a + b, 0) / byT.get(t).rhs.length }));

    const isLight = STATE.theme === 'light';
    const waterPts = wtr.map((w) => ({ t: w.t, v: w.flow }));
    STATE.overviewChartData = { times, tempSeries, rhSeries, waterPts };

    const roomObj = STATE.overview?.rooms?.find((x) => x.id === room);
    const limHi = roomObj ? roomObj.temp_high : 24;
    const limLo = roomObj ? roomObj.temp_low : 20;

    drawDualAxisChart('canvas-overview-trend', tempSeries, rhSeries, {
      lo: limLo, hi: limHi, isLight,
    });
  } catch (e) {
    console.warn(e);
  }
}

// Interactive hover tooltip for Overview 24h Trend Chart
const ovCanvas = $('canvas-overview-trend');
const ovTip = $('tooltip-overview-trend');
if (ovCanvas && ovTip) {
  ovCanvas.addEventListener('mousemove', (e) => {
    const cd = STATE.overviewChartData;
    if (!cd || !cd.times.length) return;
    const rect = ovCanvas.getBoundingClientRect();
    const x = e.clientX - rect.left;
    const padL = 40, padR = 14;
    const ratio = Math.min(1, Math.max(0, (x - padL) / Math.max(1, rect.width - padL - padR)));
    const idx = Math.round(ratio * (cd.times.length - 1));
    const t = cd.times[idx];
    const tempVal = cd.tempSeries[idx]?.v;
    const rhVal = cd.rhSeries[idx]?.v;
    const wMatch = cd.waterPts.reduce((best, p) => (!best || Math.abs(p.t - t) < Math.abs(best.t - t) ? p : best), null);
    const timeStr = new Date(t).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });

    ovTip.innerHTML = `<div style="font-weight:600;margin-bottom:3px;border-bottom:1px solid rgba(255,255,255,0.15);padding-bottom:2px;">${timeStr} WIB</div>
      <div>Temp: <strong style="color:#fbbf24;">${fmtNum(tempVal, 2)} °C</strong></div>
      <div>Humidity: <strong style="color:#38bdf8;">${fmtNum(rhVal, 1)} %RH</strong></div>
      <div>Water Flow: <strong style="color:#34d399;">${wMatch ? fmtNum(wMatch.v, 2) : '--'} m³/h</strong></div>`;
    ovTip.style.display = 'block';
    const leftPos = x + 14 + ovTip.offsetWidth > rect.width ? x - ovTip.offsetWidth - 12 : x + 14;
    ovTip.style.left = `${Math.max(8, leftPos)}px`;
    ovTip.style.top = `${Math.max(8, e.clientY - rect.top - 24)}px`;
  });
  ovCanvas.addEventListener('mouseleave', () => { ovTip.style.display = 'none'; });
}
window.renderOverviewTables = renderOverviewTables;
$('overview-chart-room').addEventListener('change', () => {
  const sel = $('overview-chart-room');
  const lbl = $('gf-auto-room-label');
  if (lbl && sel.selectedIndex >= 0) lbl.textContent = sel.options[sel.selectedIndex].text;
  if (STATE.overview) renderOverviewTables(STATE.overview);
  loadOverviewCharts();
});

// ---------------------------------------------------------------- Water View
function updateWaterKPIs(w) {
  if (!w) return;
  $('w-page-flow').textContent = fmtNum(w.flow, 2);
  $('w-page-today').textContent = fmtNum(w.today, 2);
  $('w-page-today-liters').textContent = `${Number((w.today || 0) * 1000).toLocaleString('en-US')} Liters`;
  $('w-page-month').textContent = fmtNum(w.month, 2);
  $('w-page-total').textContent = fmtNum(w.total, 2);
  $('w-page-pulse').textContent = `${Number(w.pulse || 0).toLocaleString('en-US')} pulses`;
}

async function loadWaterView() {
  if (STATE.overview) updateWaterKPIs(STATE.overview.water);
  const [flowRows, dailyRows] = await Promise.all([
    api(`/api/water/trend?hours=${STATE.waterHours}`),
    api('/api/water/daily?days=30'),
  ]);
  drawTimeSeries('canvas-water-flow', [
    { color: '#73bf69', width: 1.8, fill: 'rgba(115, 191, 105, 0.14)', data: flowRows.map((r) => ({ t: r.t, v: r.flow })) },
  ], { minY: 0, maxY: 6.5, decimals: 1, thresholds: [{ v: 4.5, color: 'rgba(242,73,92,0.7)' }] });
  drawBarChart('canvas-water-daily', dailyRows.map((r) => ({ label: r.d, v: r.m3 })));
}

document.querySelectorAll('.w-range-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.w-range-btn').forEach((b) => b.classList.remove('btn-primary'));
    btn.classList.add('btn-primary');
    STATE.waterHours = Number(btn.dataset.hours);
    loadWaterView();
  });
});
$('btn-export-water-csv').addEventListener('click', () => {
  window.location.href = '/api/report?type=water&hours=720&format=csv';
});

// ---------------------------------------------------------------- Trend & Historis
function renderTrendChips(rooms) {
  const box = $('trend-room-chips');
  box.innerHTML = rooms.map((r, i) => {
    const active = STATE.selectedTrendRooms.has(r.id);
    const color = PALETTE[i % PALETTE.length];
    return `<span class="chip ${active ? 'active' : ''}" data-room="${r.id}" style="border-left:3px solid ${color};">${r.name}</span>`;
  }).join('');
  box.querySelectorAll('.chip').forEach((c) => {
    c.addEventListener('click', () => {
      const id = c.dataset.room;
      if (STATE.selectedTrendRooms.has(id) && STATE.selectedTrendRooms.size > 1) STATE.selectedTrendRooms.delete(id);
      else STATE.selectedTrendRooms.add(id);
      renderTrendChips(rooms);
      loadTrendView();
    });
  });
}

$('trend-select-cleanrooms').addEventListener('click', (e) => {
  e.preventDefault();
  if (!STATE.overview) return;
  STATE.selectedTrendRooms = new Set(STATE.overview.rooms.filter((r) => r.area === 'cleanroom').map((r) => r.id));
  renderTrendChips(STATE.overview.rooms);
  loadTrendView();
});
$('trend-select-offices').addEventListener('click', (e) => {
  e.preventDefault();
  if (!STATE.overview) return;
  STATE.selectedTrendRooms = new Set(STATE.overview.rooms.filter((r) => r.area === 'office').map((r) => r.id));
  renderTrendChips(STATE.overview.rooms);
  loadTrendView();
});
$('trend-select-all').addEventListener('click', (e) => {
  e.preventDefault();
  if (!STATE.overview) return;
  STATE.selectedTrendRooms = new Set(STATE.overview.rooms.map((r) => r.id));
  renderTrendChips(STATE.overview.rooms);
  loadTrendView();
});
document.querySelectorAll('.trend-range-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.trend-range-btn').forEach((b) => b.classList.remove('btn-primary'));
    btn.classList.add('btn-primary');
    STATE.trendHours = Number(btn.dataset.hours);
    loadTrendView();
  });
});

async function loadTrendView() {
  const roomsArr = Array.from(STATE.selectedTrendRooms);
  const d = await api(`/api/trend?hours=${STATE.trendHours}&rooms=${roomsArr.join(',')}`);
  const nameMap = Object.fromEntries((STATE.overview?.rooms || []).map((r) => [r.id, r.name]));

  const tempSeries = [];
  const rhSeries = [];
  roomsArr.forEach((rId, idx) => {
    const color = PALETTE[idx % PALETTE.length];
    const pts = d.rows.filter((x) => x.room === rId);
    tempSeries.push({ color, width: 1.5, data: pts.map((x) => ({ t: x.t, v: x.temp })) });
    rhSeries.push({ color, width: 1.5, data: pts.map((x) => ({ t: x.t, v: x.rh })) });
  });

  drawTimeSeries('canvas-trend-temp', tempSeries, {
    minY: 18, maxY: 27, decimals: 1,
    thresholds: [{ v: 24, color: 'rgba(242,73,92,0.7)' }, { v: 20, color: 'rgba(242,73,92,0.7)' }],
  });
  drawTimeSeries('canvas-trend-rh', rhSeries, {
    minY: 32, maxY: 68, decimals: 0,
    thresholds: [{ v: 60, color: 'rgba(242,73,92,0.7)' }, { v: 40, color: 'rgba(242,73,92,0.7)' }],
  });

  $('trend-stats-tbody').innerHTML = d.stats.map((s) => {
    const col = s.inspec >= 98 ? '#73bf69' : s.inspec >= 90 ? '#ff9830' : '#f2495c';
    return `<tr>
      <td style="font-weight:600;color:#f4f5f5;">${nameMap[s.room] || s.room}</td>
      <td class="mono">${fmtNum(s.tmin, 1)} °C</td>
      <td class="mono">${fmtNum(s.tmax, 1)} °C</td>
      <td class="mono" style="color:#fade2a;">${fmtNum(s.tavg, 2)} °C</td>
      <td class="mono">${fmtNum(s.hmin, 1)} %</td>
      <td class="mono">${fmtNum(s.hmax, 1)} %</td>
      <td class="mono" style="color:#5794f2;">${fmtNum(s.havg, 2)} %</td>
      <td class="mono" style="color:#8e9299;">${s.n}</td>
      <td>
        <div style="display:flex;align-items:center;gap:8px;">
          <span class="mono" style="color:${col};min-width:46px;font-weight:600;">${fmtNum(s.inspec, 1)}%</span>
          <div class="bar-track" style="flex:1;"><div class="bar-fill" style="width:${s.inspec}%;background:${col};"></div></div>
        </div>
      </td>
    </tr>`;
  }).join('');
}

// ---------------------------------------------------------------- Alarms & Event Log
async function loadAlarmsView() {
  const [alarms, notifs, audits] = await Promise.all([
    api(`/api/alarms?status=${STATE.alarmFilter}&days=30`),
    api('/api/notifications'),
    api('/api/audit'),
  ]);

  $('alarms-tbody').innerHTML = alarms.map((a) => {
    const isAct = a.status === 'ACTIVE';
    const sevCls = a.severity === 'HIGH' ? 'state-bad' : a.severity === 'MEDIUM' ? 'state-warn' : 'state-neutral';
    return `<tr class="${isAct ? 'is-alarm' : ''}">
      <td class="mono">#${a.id}</td>
      <td>${isAct ? '<span class="state-tag state-bad">ACTIVE</span>' : '<span class="state-tag state-ok">CLEARED</span>'}</td>
      <td style="font-weight:600;color:#f4f5f5;">${a.name}</td>
      <td>${alarmTypeTagHTML(a.type)}</td>
      <td><span class="state-tag ${sevCls}">${a.severity}</span></td>
      <td class="mono">${a.value} <span style="color:#6c727a;">(${a.lim})</span></td>
      <td class="mono" style="font-size:11.5px;">${fmtTime(a.start_ts)}</td>
      <td class="mono" style="font-size:11.5px;">${a.end_ts ? fmtTime(a.end_ts) : '--'}</td>
      <td>
        ${a.ack_ts
          ? `<div style="color:#73bf69;font-size:11.5px;font-weight:600;">ACK by ${a.ack_by} (${fmtTime(a.ack_ts)})</div>
             <div style="color:#d8d9da;font-size:12px;">${a.ack_note}</div>`
          : `<span style="color:#ff9830;font-size:11.5px;">Pending Acknowledgement</span>`}
      </td>
      <td class="it-only-cell">
        ${!a.ack_ts ? `<button class="btn btn-xs btn-primary" onclick="openAckModal(${a.id},'${a.name}','${ALARM_LABELS[a.type] || a.type}','${a.value}')">ACK</button>` : '--'}
      </td>
    </tr>`;
  }).join('') || '<tr><td colspan="10" style="text-align:center;color:#8e9299;padding:18px;">No alarm records found.</td></tr>';

  $('notif-tbody').innerHTML = notifs.map((n) => `<tr>
    <td class="mono" style="font-size:11px;white-space:nowrap;">${fmtTime(n.ts)}</td>
    <td><span class="state-tag ${n.channel === 'telegram' ? 'state-ok' : 'state-warn'}">${n.channel.toUpperCase()}</span></td>
    <td style="white-space:pre-line;font-size:11.5px;">${n.message}</td>
    <td class="mono" style="font-size:11px;color:#8e9299;">${n.status}</td>
  </tr>`).join('');

  $('audit-tbody').innerHTML = audits.map((a) => `<tr>
    <td class="mono" style="font-size:11px;white-space:nowrap;">${fmtTime(a.ts)}</td>
    <td class="mono" style="color:#5794f2;">${a.user}</td>
    <td><span class="state-tag state-neutral">${a.action}</span></td>
    <td style="font-size:11.5px;color:#c9cdd4;">${a.detail}</td>
  </tr>`).join('');
}

document.querySelectorAll('.alarm-filter-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.alarm-filter-btn').forEach((b) => b.classList.remove('btn-primary'));
    btn.classList.add('btn-primary');
    STATE.alarmFilter = btn.dataset.status;
    loadAlarmsView();
  });
});

window.openAckModal = (id, roomName, typeLabel, val) => {
  STATE.ackTargetId = id;
  $('ack-alarm-summary').innerHTML = `<strong>Alarm #${id} — ${roomName}</strong><br/>Excursion: ${typeLabel} (${val})`;
  $('ack-note-input').value = '';
  $('modal-ack').classList.remove('hidden');
};
document.querySelectorAll('.ack-tpl').forEach((b) => {
  b.addEventListener('click', () => { $('ack-note-input').value = b.dataset.text; });
});
$('btn-close-ack').addEventListener('click', () => $('modal-ack').classList.add('hidden'));
$('btn-cancel-ack').addEventListener('click', () => $('modal-ack').classList.add('hidden'));

$('btn-submit-ack').addEventListener('click', async () => {
  if (!STATE.ackTargetId) return;
  try {
    await api(`/api/alarms/${STATE.ackTargetId}/ack`, {
      method: 'POST',
      body: JSON.stringify({ note: $('ack-note-input').value }),
    });
    $('modal-ack').classList.add('hidden');
    toast(`Alarm #${STATE.ackTargetId} acknowledged and recorded in audit trail`, 'ok');
    loadAlarmsView();
    pollOverview();
    loadExecRecentAlarms();
  } catch (err) {
    toast(err.message, 'bad');
  }
});

$('btn-test-tg-quick').addEventListener('click', async () => {
  try {
    await api('/api/settings/test', { method: 'POST', body: JSON.stringify({ channel: 'telegram' }) });
    toast('Telegram test notification logged', 'ok');
    loadAlarmsView();
  } catch (e) {
    toast(e.message, 'bad');
  }
});

// ---------------------------------------------------------------- Reports View
async function loadReportPreview() {
  const type = $('rep-type').value;
  const hours = $('rep-hours').value;
  const room = $('rep-room').value;
  const rep = await api(`/api/report?type=${type}&hours=${hours}&rooms=${room}`);
  $('rep-meta-info').textContent = `${rep.rows.length} rows · Period ${fmtTime(rep.from)} to ${fmtTime(rep.to)} · Prepared by ${rep.by}`;
  $('rep-thead').innerHTML = `<tr>${rep.columns.map((c) => `<th>${c.replaceAll('_', ' ').toUpperCase()}</th>`).join('')}</tr>`;
  $('rep-tbody').innerHTML = rep.rows.slice(0, 250).map((r) => `<tr>${rep.columns.map((c) => {
    const v = r[c] ?? '--';
    if (v === 'DEVIATION' || v === 'ACTIVE') return `<td><span class="state-tag state-bad">${v}</span></td>`;
    if (v === 'IN-SPEC' || v === 'CLEARED') return `<td><span class="state-tag state-ok">${v}</span></td>`;
    return `<td class="mono" style="font-size:12px;">${v}</td>`;
  }).join('')}</tr>`).join('');
}

$('btn-preview-report').addEventListener('click', loadReportPreview);
$('rep-type').addEventListener('change', loadReportPreview);
$('rep-hours').addEventListener('change', loadReportPreview);
$('rep-room').addEventListener('change', loadReportPreview);
$('btn-download-csv').addEventListener('click', () => {
  window.location.href = `/api/report?type=${$('rep-type').value}&hours=${$('rep-hours').value}&rooms=${$('rep-room').value}&format=csv`;
  toast('Downloading CSV compliance report...', 'ok');
});
$('btn-print-report').addEventListener('click', () => {
  const titleMap = {
    env: 'ENVIRONMENTAL MONITORING REPORT (TEMPERATURE & RELATIVE HUMIDITY)',
    alarm: 'DEVIATION, ALARM & CORRECTIVE ACTION (CAPA) REPORT',
    water: 'CITY WATER UTILITY CONSUMPTION REPORT (DN25 TOTALIZER)',
  };
  const win = window.open('', '_blank');
  win.document.write(`<!DOCTYPE html><html><head><title>Oneject BMS Compliance Report</title>
    <style>
      body{font-family:Arial,sans-serif;padding:24px;color:#111;font-size:12px}
      h1{font-size:16px;margin:0 0 4px}
      h2{font-size:13px;margin:0 0 10px;color:#444}
      table{width:100%;border-collapse:collapse;margin-top:12px}
      th,td{border:1px solid #888;padding:5px 7px;text-align:left;font-size:11px}
      th{background:#eee}
      .sign{display:flex;justify-content:space-between;margin-top:36px;text-align:center}
      .sign div{width:190px}
    </style></head><body>
    <h1>PT ONEJECT INDONESIA — BUILDING MANAGEMENT SYSTEM (BMS)</h1>
    <h2>${titleMap[$('rep-type').value]}</h2>
    <div>${$('rep-meta-info').textContent}</div>
    ${$('rep-preview-table').outerHTML}
    <div class="sign">
      <div>Prepared By,<br/><br/><br/><br/>( Facility Engineering )</div>
      <div>Reviewed By,<br/><br/><br/><br/>( Quality Assurance )</div>
      <div>Approved By,<br/><br/><br/><br/>( Plant Director )</div>
    </div>
    <script>window.print();<\/script>
  </body></html>`);
  win.document.close();
});

// ---------------------------------------------------------------- Settings (IT/OT Only)
async function loadSettingsView() {
  try {
    const [rooms, settings] = await Promise.all([api('/api/rooms'), api('/api/settings')]);
    $('settings-rooms-tbody').innerHTML = rooms.map((r) => `<tr class="zone-${r.area}">
      <td style="font-weight:600;color:#f4f5f5;">${r.name}</td>
      <td>${zoneTagHTML(r.area)}</td>
      <td><input type="number" step="0.5" class="input mono" id="sp-${r.id}" value="${r.temp_sp}" style="width:70px;" /></td>
      <td><input type="number" step="0.5" class="input mono" id="tol-${r.id}" value="${r.temp_tol}" style="width:70px;" /></td>
      <td><input type="number" step="1" class="input mono" id="rmin-${r.id}" value="${r.rh_min}" style="width:70px;" /></td>
      <td><input type="number" step="1" class="input mono" id="rmax-${r.id}" value="${r.rh_max}" style="width:70px;" /></td>
      <td><input type="date" class="input mono" id="cal-${r.id}" value="${r.calibrated_until || ''}" /></td>
      <td><button class="btn btn-xs btn-primary" onclick="saveRoomConfig('${r.id}')">Save</button></td>
    </tr>`).join('');

    $('set-alarm-delay').value = settings.alarm_delay_s;
    $('set-offline-s').value = settings.offline_s;
    $('set-lowbatt').value = settings.lowbatt_pct;
    $('set-escalation').value = settings.escalation_min;
    $('set-tg-token').value = settings.telegram_token;
    $('set-tg-chat').value = settings.telegram_chat_id;
    $('set-email-to').value = settings.email_to;

    try {
      const users = await api('/api/users');
      $('users-tbody').innerHTML = users.map((u) => `<tr>
        <td class="mono">${u.username}</td>
        <td>${u.name}</td>
        <td><span class="state-tag state-neutral">${u.role.toUpperCase()}</span></td>
      </tr>`).join('');
    } catch {
      $('users-tbody').innerHTML = '<tr><td colspan="3" style="color:#8e9299;">IT/OT Administrator privileges required to manage accounts.</td></tr>';
    }
  } catch (e) {
    toast(e.message, 'bad');
  }
}

window.saveRoomConfig = async (roomId) => {
  try {
    await api(`/api/rooms/${roomId}`, {
      method: 'PUT',
      body: JSON.stringify({
        temp_sp: $(`sp-${roomId}`).value,
        temp_tol: $(`tol-${roomId}`).value,
        rh_min: $(`rmin-${roomId}`).value,
        rh_max: $(`rmax-${roomId}`).value,
        calibrated_until: $(`cal-${roomId}`).value || null,
      }),
    });
    toast(`Configuration saved for ${roomId.replaceAll('_', ' ')}`, 'ok');
    pollOverview();
  } catch (e) {
    toast(e.message, 'bad');
  }
};

$('btn-save-settings').addEventListener('click', async () => {
  try {
    await api('/api/settings', {
      method: 'PUT',
      body: JSON.stringify({
        alarm_delay_s: $('set-alarm-delay').value,
        offline_s: $('set-offline-s').value,
        lowbatt_pct: $('set-lowbatt').value,
        escalation_min: $('set-escalation').value,
        telegram_token: $('set-tg-token').value,
        telegram_chat_id: $('set-tg-chat').value,
        email_to: $('set-email-to').value,
      }),
    });
    toast('System parameters saved', 'ok');
  } catch (e) {
    toast(e.message, 'bad');
  }
});

$('btn-test-telegram').addEventListener('click', async () => {
  try {
    await api('/api/settings/test', { method: 'POST', body: JSON.stringify({ channel: 'telegram' }) });
    toast('Telegram test dispatched to alert log', 'ok');
  } catch (e) { toast(e.message, 'bad'); }
});

$('btn-test-email').addEventListener('click', async () => {
  try {
    await api('/api/settings/test', { method: 'POST', body: JSON.stringify({ channel: 'email' }) });
    toast('Escalation email test dispatched to alert log', 'ok');
  } catch (e) { toast(e.message, 'bad'); }
});

$('btn-save-user').addEventListener('click', async () => {
  try {
    await api('/api/users', {
      method: 'POST',
      body: JSON.stringify({
        username: $('usr-username').value.trim(),
        name: $('usr-name').value.trim(),
        role: $('usr-role').value,
        password: $('usr-pass').value,
      }),
    });
    $('usr-username').value = '';
    $('usr-name').value = '';
    $('usr-pass').value = '';
    toast('User account saved', 'ok');
    loadSettingsView();
  } catch (e) { toast(e.message, 'bad'); }
});

// ---------------------------------------------------------------- Init
window.addEventListener('resize', () => {
  if (STATE.currentView === 'overview') loadOverviewCharts();
  if (STATE.currentView === 'water') loadWaterView();
  if (STATE.currentView === 'trend') loadTrendView();
});

(async function init() {
  applyTheme(STATE.theme);
  try {
    const me = await api('/api/me');
    STATE.me = me;
    applyPOV(me.role);
  } catch {
    applyPOV('director');
  }
  await pollOverview();
  await loadOverviewCharts();
  await loadExecRecentAlarms();
  setInterval(pollOverview, 2500);
  setInterval(() => {
    if (STATE.currentView === 'overview') {
      loadOverviewCharts();
      loadExecRecentAlarms();
    }
  }, 10000);
})();
