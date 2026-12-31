// =====================================================================
// Oneject BMS - Industrial Grafana Dashboard Controller
// Dual POV: Executive/Director View vs IT/Engineering View vs QA View
// =====================================================================
const $ = (id) => document.getElementById(id);

const STATE = {
  currentView: 'overview',
  pov: 'director', // 'director' | 'admin' (IT/Engineering) | 'qa'
  theme: localStorage.getItem('bms_theme_v2') || 'light',
  me: { username: 'director', name: 'Management / Director', role: 'director' },
  overview: null,
  overviewZoneFilter: 'all',
  overviewChartData: null,
  inspectRoomId: null,
  cleanroomFilter: 'all',
  waterHours: 24,
  trendHours: 24,
  selectedTrendRooms: new Set(),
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
  water: { director: 'Water Usage Monitoring', admin: 'Water Usage Monitoring', qa: 'Water Usage Monitoring', teknisi: 'Input Meteran Air', section_head: 'Water Usage Monitoring', manager: 'Water Usage Monitoring', assistant_manager: 'Water Usage Monitoring', it_eng: 'Water Usage Monitoring' },
  trend: { director: 'Historical Trends & Compliance', admin: 'Multi-Series Historian', qa: 'Historical QA Trend Review' },
  alarms: { director: 'Deviation & CAPA Log', admin: 'Alarms & Alert Dispatch', qa: 'Deviation & CAPA Audit Log' },
  reports: { director: 'Reports & Export', admin: 'Reports & Export', qa: 'Reports & Export' },
  energy: { director: 'Energy & PLTS (kWh)', admin: 'Energy & PLTS (kWh)', qa: 'Energy & PLTS (kWh)', it_eng: 'Energy & PLTS (kWh)', manager: 'Energy & PLTS (kWh)', assistant_manager: 'Energy & PLTS (kWh)', section_head: 'Energy & PLTS (kWh)' },
  ai: { director: 'AI Plant Briefing (Gemini)', admin: 'AI Plant Briefing (Gemini)', qa: 'AI Plant Briefing (Gemini)' },
  users: { director: 'User & Access Management', admin: 'User & Access Management', qa: 'User & Access Management' },
  diagnostics: { director: 'OT Diagnostics', admin: 'MQTT Broker & Node Diagnostics', qa: 'OT Diagnostics' },
  settings: { director: 'System Settings', admin: 'System Settings & Alerting', qa: 'System Settings' },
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
    day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone:'Asia/Jakarta',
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
  localStorage.setItem('bms_theme_v2', STATE.theme);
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
  if (STATE.currentView === 'trend') redrawTrendView();
}

$('btn-toggle-theme')?.addEventListener('click', () => {
  applyTheme(STATE.theme === 'dark' ? 'light' : 'dark');
});

function applyPOV(role) {
  const isIt = (role === 'it_eng' || role === 'admin' || role === 'engineer' || role === 'section_head' || role === 'assistant_manager');
  const povKey = isIt ? 'it' : role === 'qa' ? 'qa' : 'director';
  STATE.pov = role;
  document.body.classList.remove('pov-director', 'pov-it', 'pov-qa');
  document.body.classList.add(`pov-${povKey}`);

  const subLabel = STATE.me?.role_label || role || 'BMS View';
  if ($('sidebar-pov-label')) $('sidebar-pov-label').textContent = subLabel;
  if ($('tb-user-name')) $('tb-user-name').textContent = STATE.me?.name || 'User';
  if ($('tb-user-role')) $('tb-user-role').textContent = subLabel;
  if ($('nav-alarms-label')) $('nav-alarms-label').textContent = 'Data & Alarm Log';

  // Hide simulator drawer automatically when user lacks manage_users permission
  const perms = STATE.me?.permissions || [];
  const hasPerm = (p) => STATE.me?.role === 'it_eng' || perms.includes(p);

  document.querySelectorAll('[data-perm]').forEach((el) => {
    const reqs = (el.dataset.perm || '').split(',').map((s) => s.trim()).filter(Boolean);
    const ok = reqs.some((r) => hasPerm(r));
    el.style.display = ok ? '' : 'none';
  });

  // Hide empty sidebar group labels when none of their items are visible
  const opsGroup = document.querySelector('[data-group="operations"]');
  if (opsGroup) {
    const anyOps = hasPerm('datalog') || hasPerm('ai_summary');
    opsGroup.style.display = anyOps ? '' : 'none';
  }
  const repGroup = document.querySelector('[data-group="reports_admin"]');
  if (repGroup) {
    const anyRep = hasPerm('reports') || hasPerm('manage_users');
    repGroup.style.display = anyRep ? '' : 'none';
  }

  if (!hasPerm('manage_users') && $('sim-drawer')) {
    $('sim-drawer').classList.add('hidden');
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

$('btn-toggle-sim')?.addEventListener('click', async () => {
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
    void pollEnergyOverview();
  }
  if (view === 'ahu' && STATE.overview && typeof window.renderAhuMimic === 'function') {
    window.renderAhuMimic(STATE.overview);
  }
  if (view === 'cleanroom') {
    renderCleanroomView(STATE.overview);
    void pollOverview();
  }
  if (view === 'water') loadWaterView();
  if (view === 'energy') loadEnergyView();
  if (view === 'trend') loadTrendView();
  if (view === 'alarms') loadAlarmsView();
  if (view === 'reports') loadReportPreview();
  if (view === 'diagnostics' && STATE.overview) renderDiagnostics(STATE.overview);
  if (view === 'settings') loadSettingsView();
  if (view === 'users') loadRbacUsersView();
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

$('btn-banner-recover')?.addEventListener('click', () => triggerSim('normal', 'all', true));

// ---------------------------------------------------------------- Login Modal
$('btn-open-login')?.addEventListener('click', () => $('modal-login').classList.remove('hidden'));
$('btn-close-login')?.addEventListener('click', () => $('modal-login').classList.add('hidden'));
document.querySelectorAll('.login-quick').forEach((b) => {
  b.addEventListener('click', () => {
    $('login-user').value = b.dataset.u;
    $('login-pass').value = b.dataset.p;
  });
});
$('btn-submit-login')?.addEventListener('click', async () => {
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
  if (room.status === 'WARNING') return room.source === 'MONITORING_BB1'
    ? '<span class="state-tag state-warn">WARNING</span>'
    : '<span class="state-tag state-warn">LOW BATTERY</span>';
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
  $('overview-room-summary').textContent = `${onlineCount}/${d.rooms.length} Online · ${activeCount} Active`;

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
      <td class="it-only-cell mono" style="font-size:11px;color:${r.battery != null && r.battery < 20 ? '#f2495c' : '#73bf69'};">${r.battery ?? '--'}%</td>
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

// Quick Room Inspector Modal (MONITORING_BB1)
let INSPECT_SEQ=0;
function renderBb1Inspector(r,readError=false) {
  $('inspect-room-title').textContent=`Zone Telemetry Inspector — ${r.name}`;
  $('inspect-room-tags').innerHTML=`<div style="display:flex;gap:6px;align-items:center;">${zoneTagHTML(r.area)} ${crStatus(r,readError)}</div>
    <span class="mono" style="font-size:11px;color:var(--gf-text-muted);">MONITORING_BB1 · ${wuEsc(r.source_table||'--')}</span>`;
  $('inspect-temp').textContent=crValue(r.temp,' °C');
  $('inspect-temp-spec').textContent=`PLC SV: ${crValue(r.ahuLive?.suhuSv,' °C')} · Spec: ${crValue(r.temp_low)}–${crValue(r.temp_high,' °C')}`;
  $('inspect-rh').textContent=crValue(r.rh,' %RH');
  $('inspect-rh-spec').textContent=`PLC SV: ${crValue(r.ahuLive?.rhSv,' %RH')} · Spec: ${crValue(r.rh_min)}–${crValue(r.rh_max,' %RH')} · DP: ${crValue(r.dewPoint,' °C')}`;
  $('inspect-cal').textContent=r.calibrated_until||'--';
  const calNote=$('inspect-cal').nextElementSibling;
  if(calNote)calNote.textContent='Master ruangan (bukan pembacaan sensor)';
  $('inspect-age').textContent=crWib(r.ts);
  $('inspect-signal').textContent=readError?'API gagal · data terakhir':r.fresh===true?'Data DB aktual':'OFFLINE / data belum aktual';
  const historyLabel=$('canvas-inspect-trend')?.parentElement?.previousElementSibling;
  if(historyLabel)historyLabel.textContent='24h Trend — histori MONITORING_BB1 (WIB)';
}
window.openRoomInspector = async (roomId) => {
  const r=crRooms(STATE.overview).find(x=>x.id===roomId);
  if(!r)return;
  const seq=++INSPECT_SEQ;
  STATE.inspectRoomId=roomId;
  renderBb1Inspector(r,Boolean(STATE.cleanroomReadError));
  $('modal-room-inspect').classList.remove('hidden');
  const canvas=$('canvas-inspect-trend');
  if(canvas){
    const {ctx,w,h}=setupCanvas(canvas);ctx.clearRect(0,0,w,h);ctx.fillStyle='#64748b';ctx.fillText('Memuat histori...',12,20);
  }
  try {
    const tr=await api('/api/trend?hours=24&rooms='+encodeURIComponent(roomId),{cache:'no-store'});
    if(seq!==INSPECT_SEQ||STATE.inspectRoomId!==roomId)return;
    if(tr.source!=='MONITORING_BB1'||!Array.isArray(tr.rows))throw new Error('Invalid history source');
    const rows=tr.rows.filter(x=>x.room===roomId);
    drawDualAxisChart('canvas-inspect-trend', rows.map(x=>({t:x.t,v:x.temp})), rows.map(x=>({t:x.t,v:x.rh})),
      {lo:r.temp_low,hi:r.temp_high,rhMin:r.rh_min,rhMax:r.rh_max,bucketMs:tr.bucketMs,isLight:STATE.theme==='light',wib:true});
  } catch(e) {
    if(seq===INSPECT_SEQ && canvas){const {ctx,w,h}=setupCanvas(canvas);ctx.clearRect(0,0,w,h);ctx.fillStyle='#dc2626';ctx.fillText('Histori MONITORING_BB1 tidak tersedia',12,20);}
    console.warn(e);
  }
};

$('btn-close-inspect')?.addEventListener('click', () => $('modal-room-inspect').classList.add('hidden'));
$('btn-inspect-ok')?.addEventListener('click', () => $('modal-room-inspect').classList.add('hidden'));
$('btn-inspect-goto-trend')?.addEventListener('click', () => {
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

// Overview energy/PLTS savings keep their original source; billing uses EM019.
let ENERGY_OV_IN_FLIGHT = false;
let OV_CUBICAL = null, OV_CUBICAL_IN_FLIGHT = false, OV_CUBICAL_NEXT = 0, OV_COST_LAST = null;
function ovBillingMonth() {
  const parts=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit'}).formatToParts(new Date()).map(x=>[x.type,x.value]));
  return parts.year+'-'+parts.month;
}

function renderEnergyOverview(d) {
  const el = $('twin-hw-energy-val');
  const title = $('twin-hw-energy-name');
  const card = $('twin-hw-energy');
  const stateEl = $('twin-hw-energy-state');
  const cost = d?.month_cost;
  const summary = cost?.energy_summary || {};
  const format = (v, decimals = 2) => typeof v === 'number' && Number.isFinite(v)
    ? v.toLocaleString('id-ID', {minimumFractionDigits: decimals, maximumFractionDigits: decimals}) : '--';
  const status = cost?.status === 'OK' ? '' : cost?.status === 'PARTIAL' ? ' · Parsial' : cost?.status === 'ESTIMATE' ? ' · Estimasi' : ' · Belum tersedia';
  const month = cost?.month_start ? cost.month_start.slice(0,7) : 'Bulan berjalan';
  const available = typeof summary.grand_total_kwh === 'number' && Number.isFinite(summary.grand_total_kwh);
  if (el && card) {
    if (title) title.textContent = 'Energy & PLTS';
    el.textContent = available
      ? format(summary.grand_total_kwh) + ' kWh · ' + format(summary.solar_pct) + '% PLTS'
      : '-- kWh · --% PLTS';
    if (stateEl) stateEl.textContent = month + status + (cost?.uses_hourly_csv ? ' · DB + CSV' : '');
    el.style.color = available && cost?.status === 'OK' ? '#0284c7' : '#b45309';
    const names = {EM002:'LVMDP1', EM003:'LVMDP2', EM050:'PLTS'};
    card.title = [
      'BMS_ENERGY · Akumulasi kWh bulan berjalan (bukan kW rata-rata)',
      cost?.cutoff_wib ? 'Periode: ' + cost.month_start + ' 00:00:00 sampai ' + cost.cutoff_wib + ' WIB' : 'Data belum tersedia',
      ...Object.entries(cost?.meters || {}).map(([id,m]) =>
        (names[id] || id) + ': ' + format(m.kwh) + ' kWh · cakupan ' + (m.coverage_pct ?? '--') + '%'),
      'Total PLN 1: ' + format(summary.pln1_kwh) + ' kWh',
      'Total PLN 2 (LVMDP2 + PLTS): ' + format(summary.pln2_kwh) + ' kWh',
      'Grand Total: ' + format(summary.grand_total_kwh) + ' kWh',
      'Kontribusi PLTS: ' + format(summary.solar_pct) + '%',
      cost?.uses_hourly_csv ? 'DB 10 menit + histori CSV kandidat per jam; tidak dihitung ganda.' : '',
      cost?.status === 'PARTIAL' ? 'Parsial: cakupan meter dapat berbeda. Persentase hanya atas data tersedia, bukan hasil bulan penuh.' : '',
      'Klik untuk halaman Energy (modul detail belum diintegrasikan).'
    ].join('\n');
  }
  renderOverviewCost(cost);
}

function renderOverviewCost(cost) {
  OV_COST_LAST=cost;
  const card = $('twin-hw-cost');
  const val = $('twin-hw-cost-val');
  const saving = $('twin-hw-cost-saving');
  const period = $('twin-hw-cost-period');
  if (!card || !val || !saving || !period) return;
  const month=ovBillingMonth();
  const c=OV_CUBICAL?.month===month?OV_CUBICAL:null;
  const bill=c?.billing;
  const rupiah = v => typeof v === 'number' && Number.isFinite(v)
    ? 'Rp ' + Math.round(v).toLocaleString('id-ID') : 'Rp --';
  // Do not silently substitute the old LVMDP energy-only cost if CUBICAL fails.
  val.textContent=rupiah(bill?.payment_rp);
  saving.textContent='Hemat PLTS: '+rupiah(cost?.month_start?.slice(0,7)===month?cost.estimated_plts_saving_rp:null);
  const status=bill?.mode==='STAND_ESTIMATE'?' · Estimasi celah'
    : bill?.mode==='COVERED_ONLY'?' · Parsial'
    : bill?.mode==='FULL'?' · Estimasi'
    : c?.status==='OFFLINE'?' · DB offline':' · Belum tersedia';
  period.textContent=month+' · CUBICAL'+status;
  card.title=[
    'EM019 CUBICAL - estimasi total pembayaran PLN berjalan (bukan tagihan final)',
    c?.cutoff_wib?'Cutoff CUBICAL: '+c.cutoff_wib+' WIB':'Belum ada data CUBICAL',
    'Tarif WBP/LWBP database; PBJT 2%, meterai Rp10.000, kVArh Rp0 asumsi (belum terukur), biaya lain belum dihitung.',
    bill?.mode==='STAND_ESTIMATE'?'Estimasi kWh celah: '+bill.gap_estimated_kwh.toLocaleString('id-ID')+'; proporsi WBP dari tagihan November.':'',
    bill?.mode==='COVERED_ONLY'?'Data parsial; hanya data tercakup yang dihitung.':'',
    'Hemat PLTS tetap dari perhitungan BMS_ENERGY sebelumnya, tidak dikurangi lagi.',
    cost?.cutoff_wib?'Cutoff PLTS: '+cost.cutoff_wib+' WIB':'Data hemat PLTS belum tersedia.'
  ].join('\n');
}
async function pollCubicalOverview() {
  if(OV_CUBICAL_IN_FLIGHT||STATE.currentView!=='overview'||!STATE.me?.authenticated)return;
  if(STATE.me.role!=='it_eng'&&!(STATE.me.permissions||[]).includes('overview'))return;
  const month=ovBillingMonth();
  if(OV_CUBICAL?.month===month && Date.now()<OV_CUBICAL_NEXT)return;
  OV_CUBICAL_IN_FLIGHT=true;
  const abort=new AbortController(), timer=setTimeout(()=>abort.abort(),130000);
  try{
    const d=await api('/api/energy/cubical?month='+encodeURIComponent(month),{cache:'no-store',signal:abort.signal});
    if(d.month!==month||d.device_id!=='EM019'||!d.billing)throw new Error('Invalid billing payload');
    OV_CUBICAL=d;
    OV_CUBICAL_NEXT=Date.now()+120000;
  }catch{
    OV_CUBICAL={month,status:'OFFLINE'};
    OV_CUBICAL_NEXT=Date.now()+60000;
  }finally{
    clearTimeout(timer);OV_CUBICAL_IN_FLIGHT=false;
    if(STATE.currentView==='overview')renderOverviewCost(OV_COST_LAST);
  }
}

async function pollEnergyOverview() {
  if (ENERGY_OV_IN_FLIGHT || STATE.currentView !== 'overview' || !STATE.me?.authenticated) return;
  if (STATE.me.role !== 'it_eng' && !(STATE.me.permissions || []).includes('overview')) return;
  ENERGY_OV_IN_FLIGHT = true;
  const abort = new AbortController();
  const timeout = setTimeout(() => abort.abort(), 12000);
  try {
    const d = await api('/api/energy/overview', {cache: 'no-store', signal: abort.signal});
    renderEnergyOverview(d);
  } catch {
    renderEnergyOverview(null);
  } finally {
    clearTimeout(timeout);
    ENERGY_OV_IN_FLIGHT = false;
    void pollCubicalOverview();
  }
}

let POLL_IN_FLIGHT = false;
async function pollOverview(force = false) {
  if (POLL_IN_FLIGHT) return;
  const needsOv = ['overview', 'cleanroom', 'diagnostics'].includes(STATE.currentView);
  if (!force && !needsOv) return;
  const perms = STATE.me?.permissions || [];
  const canOverview = STATE.me?.role === 'it_eng' || perms.includes('overview');
  const canCleanroom = STATE.me?.role === 'it_eng' || perms.includes('cleanroom');
  if (!STATE.me?.authenticated || (!canOverview && !(STATE.currentView === 'cleanroom' && canCleanroom))) return;
  POLL_IN_FLIGHT = true;
  let sourceRead = false;
  try {
    const d = await api('/api/overview', {cache:'no-store'});
    if (d.source !== 'MONITORING_BB1' || !Array.isArray(d.rooms)) throw new Error('Invalid MONITORING_BB1 source');
    sourceRead = true;
    STATE.cleanroomReadError = false;
    d.water = d.water || {};
    STATE.overview = d;
    if (STATE.currentView === 'cleanroom') {
      renderCleanroomView(d);
      refreshCleanroomInspector(d);
    }
    // Cleanroom-only users must not trigger Overview rendering or its auxiliary APIs.
    if (!canOverview) return;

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
    $('sb-mqtt-dot').className = `status-dot ${d.sourceConnected ? '' : 'bad'}`;
    $('sb-mqtt-txt').textContent = d.sourceConnected ? 'DB Live' : 'DB Disconnected';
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
        : `Observed ${fmtTime(a.start_ts)} · No automatic notification.`;
    } else {
      banner.classList.add('hidden');
    }

    renderOverviewTables(d);
    if (typeof window.renderMultiPlatformOverview === 'function') {
      window.renderMultiPlatformOverview(d);
    }

    if (STATE.currentView === 'diagnostics') renderDiagnostics(d);
  } catch (err) {
    if (!sourceRead) {
      STATE.cleanroomReadError = true;
      if (STATE.currentView === 'cleanroom') {
        renderCleanroomView(STATE.overview);
        refreshCleanroomInspector(STATE.overview);
      }
    }
    console.warn('Poll error:', err.message);
    if($('sb-mqtt-txt')) $('sb-mqtt-txt').textContent='DB read failed';
    if($('sb-mqtt-dot')) $('sb-mqtt-dot').className='status-dot bad';
  } finally {
    POLL_IN_FLIGHT = false;
  }
}

// ---------------------------------------------------------------- Cleanroom Floor Plan & Detail Table
const TOP_ROW_IDS = ['Assembly_Syringe_Phase_1','Injection_Phase_1','Assembly_Needle','Assembly_Syringe_Phase_2','BCT_Phase_2','Injection_Phase_2'];
const BOTTOM_ROW_IDS = ['Dialyzer','Blood_Bag','Blood_Bag_2','Blood_Bag_3','IV_Catheter'];

function crWib(ts) {
  return ts == null || !Number.isFinite(Number(ts)) || Number(ts)<=0 ? '--'
    : new Date(Number(ts)).toLocaleString('id-ID', {timeZone:'Asia/Jakarta', day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'})+' WIB';
}
function crValue(v,unit='',digits=1) {
  return v == null || !Number.isFinite(Number(v)) ? '--' : fmtNum(v,digits)+unit;
}
function crStatus(r,readError=false) {
  return readError ? '<span class="state-tag state-bad">DATA LAMA</span>' : statusTagHTML(r);
}
function crRooms(d) {
  return d?.source==='MONITORING_BB1' && Array.isArray(d.rooms)
    ? d.rooms.filter(r=>r.source==='MONITORING_BB1' && [...TOP_ROW_IDS,...BOTTOM_ROW_IDS].includes(r.id)) : [];
}
function renderFPCell(r,readError=false) {
  if (!r) return '';
  const lo=r.temp_low, hi=r.temp_high;
  const stale=readError || r.status==='OFFLINE' || r.fresh===false;
  return `<div class="fp-cell zone-${wuEsc(r.area)} st-${stale?'OFFLINE':wuEsc(r.status)}" onclick="onSelectRoom('${r.id}')">
    <div class="fp-cell-name"><span>${wuEsc(r.name)} · Lt. ${wuEsc(r.floor)}</span>${zoneTagHTML(r.area)}</div>
    <div class="fp-cell-vals">
      <span class="fp-cell-temp mono">${crValue(r.temp,' °C')}</span>
      <span class="fp-cell-rh mono">${crValue(r.rh,'% RH')}</span>
    </div>
    <div style="font-size:10px;color:var(--gf-text-muted);">PLC SV: ${crValue(r.ahuLive?.suhuSv,' °C')} · ${crValue(r.ahuLive?.rhSv,'% RH')}</div>
    <div class="fp-cell-foot mono"><span>Spec ${crValue(lo,'',1)}–${crValue(hi,'°C',1)}</span><span>${readError?'DATA LAMA':wuEsc(r.status)}</span></div>
    <div style="font-size:10px;color:var(--gf-text-muted);">${crWib(r.ts)}${stale&&r.ts!=null?' · Data terakhir':''}</div>
  </div>`;
}

window.onSelectRoom = (roomId) => {
  if (crRooms(STATE.overview).some(r=>r.id===roomId)) window.openRoomInspector(roomId);
};

function renderCleanroomView(d) {
  const root=$('view-cleanroom');
  if (!root) return;
  const rooms=crRooms(d);
  const readError=Boolean(STATE.cleanroomReadError);
  const byId=Object.fromEntries(rooms.map(r=>[r.id,r]));
  const titles=root.querySelectorAll('.gf-panel-title');
  if(titles[0])titles[0].textContent='Facility Spatial Map — Temperature & RH';
  if(titles[1])titles[1].textContent='Zone Parameters — PV, PLC SV, Spec & 24h History';
  const labels=root.querySelectorAll('.fp-zone-label');
  if(labels[0])labels[0].textContent='Lantai 3 — Production Areas';
  if(labels[1])labels[1].textContent='Lantai 2 & 1 — Production Areas';
  const corridor=root.querySelector('.fp-corridor');
  if(corridor)corridor.textContent='Distribusi area berdasarkan mapping MONITORING_BB1';
  let info=$('cr-bb1-source');
  if(!info){
    info=document.createElement('div'); info.id='cr-bb1-source';
    info.style.cssText='font-size:11px;padding:8px 12px;color:var(--gf-text-muted);';
    root.querySelector('.floorplan-frame')?.before(info);
  }
  if(info) {
    const fresh=rooms.filter(r=>r.fresh===true&&r.status!=='OFFLINE').length;
    info.textContent=readError?'MONITORING_BB1 · API gagal dibaca · '+(rooms.length?'menampilkan data terakhir, bukan live':'data belum tersedia'):
      !rooms.length?'MONITORING_BB1 · menunggu data':
      `MONITORING_BB1 · ${d.sourceConnected?'DB terhubung':'DB terputus'} · ${fresh}/${rooms.length} area online · Historian ${d.historyConnected?'tersedia':'belum tersedia'} · auto refresh 5 detik`;
    info.style.color=readError||(rooms.length&&!d.sourceConnected)?'#dc2626':'var(--gf-text-muted)';
  }
  $('fp-top-row').innerHTML=TOP_ROW_IDS.map(id=>renderFPCell(byId[id],readError)).join('');
  $('fp-bottom-row').innerHTML=BOTTOM_ROW_IDS.map(id=>renderFPCell(byId[id],readError)).join('');

  // Existing metadata filters; counts come from the actual API payload, not hardcoded demo counts.
  root.querySelectorAll('.cr-filter-btn').forEach(btn=>{
    const area=btn.dataset.area, n=rooms.filter(r=>area==='all'||r.area===area).length;
    btn.textContent=(area==='all'?'All':area==='cleanroom'?'Cleanrooms':'Offices')+' ('+n+')';
  });
  const headers=root.querySelectorAll('.gf-table thead th');
  if(headers.length===10){
    const names=['Zone / Source','Area','Temp PV (°C)','PLC Temp SV / Spec','RH PV (%)','PLC RH SV / Spec','Calibration (Master)','Dew Point (°C)','Last Update (WIB)','Status'];
    headers.forEach((h,i)=>{h.textContent=names[i];if(i===7||i===8)h.classList.remove('it-only-cell');});
  }
  const filtered=rooms.filter(r=>STATE.cleanroomFilter==='all'||r.area===STATE.cleanroomFilter);
  $('cleanroom-detail-tbody').innerHTML=filtered.length?filtered.map(r=>{
    const lo=r.temp_low,hi=r.temp_high;
    const tempOut=r.temp!=null&&lo!=null&&hi!=null&&(r.temp<lo||r.temp>hi);
    const rhOut=r.rh!=null&&r.rh_min!=null&&r.rh_max!=null&&(r.rh<r.rh_min||r.rh>r.rh_max);
    const stale=readError||r.status==='OFFLINE'||r.fresh===false;
    return `<tr class="clickable-row zone-${wuEsc(r.area)} ${stale||r.status==='ALARM'?'is-alarm':''}" onclick="onSelectRoom('${r.id}')">
      <td style="font-weight:600;">${wuEsc(r.name)} · Lt. ${wuEsc(r.floor)}<div class="mono" style="font-size:10px;color:var(--gf-text-muted);">public.${wuEsc(r.source_table||'--')}</div></td>
      <td>${zoneTagHTML(r.area)}</td>
      <td class="mono" style="font-weight:600;color:${tempOut?'#f2495c':'var(--gf-text)'};">${crValue(r.temp,' °C')}<div style="font-size:10px;color:var(--gf-text-muted);">24h: ${crValue(r.tmin24)}–${crValue(r.tmax24,'°C')}</div></td>
      <td class="mono"><strong>${crValue(r.ahuLive?.suhuSv,' °C')}</strong><div style="font-size:10px;color:var(--gf-text-muted);">Spec: ${crValue(lo)}–${crValue(hi,'°C')}</div></td>
      <td class="mono" style="color:${rhOut?'#f2495c':'#5794f2'};">${crValue(r.rh,'%')}<div style="font-size:10px;color:var(--gf-text-muted);">24h: ${crValue(r.hmin24)}–${crValue(r.hmax24,'%')}</div></td>
      <td class="mono"><strong>${crValue(r.ahuLive?.rhSv,'%')}</strong><div style="font-size:10px;color:var(--gf-text-muted);">Spec: ${crValue(r.rh_min)}–${crValue(r.rh_max,'%')}</div></td>
      <td class="mono">${wuEsc(r.calibrated_until||'--')}</td>
      <td class="mono">${crValue(r.dewPoint,' °C')}</td>
      <td class="mono" style="font-size:11px;">${crWib(r.ts)}${stale&&r.ts!=null?'<div style="color:#b45309;">Data terakhir</div>':''}</td>
      <td>${crStatus(r,readError)}</td>
    </tr>`;
  }).join(''):'<tr><td colspan="10" style="text-align:center;padding:18px;">'+(readError?'Data MONITORING_BB1 tidak dapat dibaca':rooms.length?'Tidak ada area pada filter ini':'Menunggu data MONITORING_BB1')+'</td></tr>';
}

// Update the existing inspector when Cleanroom receives a new snapshot, without polling history every 5 seconds.
function refreshCleanroomInspector(d) {
  if (STATE.currentView!=='cleanroom'||$('modal-room-inspect')?.classList.contains('hidden')) return;
  const r=crRooms(d).find(r=>r.id===STATE.inspectRoomId);
  if(r)renderBb1Inspector(r,Boolean(STATE.cleanroomReadError));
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
    <td class="mono" style="color:${r.battery != null && r.battery < 20 ? '#f2495c' : '#73bf69'};">${r.battery ?? '--'}%</td>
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

  const allPts=seriesList.flatMap(s=>s.data).filter(p=>p.v!=null&&Number.isFinite(p.v)&&Number.isFinite(p.t));
  if (!allPts.length) {
    ctx.fillStyle = '#6c727a';
    ctx.font = '12px Inter, sans-serif';
    ctx.fillText(opts.emptyMessage||'No data in selected time range', 16, h / 2);
    return;
  }

  const minT = Math.min(opts.from??Infinity,...allPts.map(p=>p.t));
  const maxT = Math.max(opts.to??-Infinity,...allPts.map(p=>p.t));
  let minY=Math.min(opts.minY??Infinity,...allPts.map(p=>p.v));
  let maxY=Math.max(opts.maxY??-Infinity,...allPts.map(p=>p.v));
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
      ? d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', timeZone:'Asia/Jakarta' })
      : d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone:'Asia/Jakarta',hourCycle:'h23' });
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
    let last=null;s.data.forEach(pt=>{if(pt.v==null){last=null;return;}const x=xOf(pt.t),y=yOf(pt.v);if(last==null||(opts.bucketMs&&pt.t-last>opts.bucketMs*1.5))ctx.moveTo(x,y);else ctx.lineTo(x,y);last=pt.t;});
    ctx.stroke();

    if (opts.markIsolated) {
      for (let i=0;i<s.data.length;i++){
        const p=s.data[i];if(p.v==null)continue;
        const prev=s.data[i-1],next=s.data[i+1];
        if((!prev||prev.v==null||p.t-prev.t>opts.bucketMs*1.5)&&(!next||next.v==null||next.t-p.t>opts.bucketMs*1.5)){
          ctx.fillStyle=s.color;ctx.beginPath();ctx.arc(xOf(p.t),yOf(p.v),2.5,0,2*Math.PI);ctx.fill();
        }
      }
    }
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

  if(!tempPts||(!tempPts.some(p=>p.v!=null)&&(!opts.wib||!(rhPts||[]).some(p=>p.v!=null)))){ctx.fillText('No source readings',12,20);return;}
  const isLight = opts.isLight ?? (STATE.theme === 'light');
  const lo = opts.lo ?? 20, hi = opts.hi ?? 24;

  const minT = Math.min(...tempPts.map((p) => p.t));
  const maxT = Math.max(...tempPts.map((p) => p.t));
  // Auto-zoom Temp Y-Axis so 0.1°C fluctuations and safe band are crystal clear!
  const tVals=tempPts.map(p=>p.v).filter(v=>v!=null);
  const minY1 = Math.min(lo - 1.2, Math.min(...tVals) - 0.5);
  const maxY1 = Math.max(hi + 1.2, Math.max(...tVals) + 0.5);
  const rhValues=(rhPts||[]).map(p=>p.v).filter(v=>v!=null);const minY2=Math.min(25,...rhValues),maxY2=Math.max(75,...rhValues);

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
    const lbl = new Date(t).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', ...(opts.wib?{timeZone:'Asia/Jakarta'}:{}) });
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
    let last=null;rhPts.forEach(pt=>{if(pt.v==null){last=null;return;}const x=xOf(pt.t),y=y2Of(pt.v);if(last==null||pt.t-last>(opts.bucketMs||300000)*1.5)ctx.moveTo(x,y);else ctx.lineTo(x,y);last=pt.t;});
    ctx.stroke();
    ctx.restore();
  }

  // Plot Temp Series (Left Axis, bold & highlighted)
  ctx.save();
  ctx.strokeStyle = isLight ? '#d97706' : '#facc15';
  ctx.lineWidth = 2.2;
  ctx.beginPath();
  let last=null;tempPts.forEach(pt=>{if(pt.v==null){last=null;return;}const x=xOf(pt.t),y=y1Of(pt.v);if(last==null||pt.t-last>(opts.bucketMs||300000)*1.5)ctx.moveTo(x,y);else ctx.lineTo(x,y);last=pt.t;});
  ctx.stroke();
  ctx.restore();
}

// ---------------------------------------------------------------- Load Charts
async function loadOverviewCharts() {
  try {
    const sel = $('overview-chart-room');
    const room = sel ? sel.value : 'Assembly_Syringe_Phase_1';
    const env=await api('/api/trend?hours=24&rooms='+room);const wtr=[];
    const byT = new Map();
    env.rows.forEach((r) => {
      if (!byT.has(r.t)) byT.set(r.t, { temps: [], rhs: [] });
      if(r.temp!=null) byT.get(r.t).temps.push(r.temp);
      if(r.rh!=null) byT.get(r.t).rhs.push(r.rh);
    });
    const times = Array.from(byT.keys()).sort((a, b) => a - b);
    const tempSeries = times.map((t) => ({ t, v: byT.get(t).temps.length ? byT.get(t).temps.reduce((a, b) => a + b, 0) / byT.get(t).temps.length : null }));
    const rhSeries = times.map((t) => ({ t, v: byT.get(t).rhs.length ? byT.get(t).rhs.reduce((a, b) => a + b, 0) / byT.get(t).rhs.length : null }));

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
$('overview-chart-room')?.addEventListener('change', () => {
  const sel = $('overview-chart-room');
  const lbl = $('gf-auto-room-label');
  if (lbl && sel.selectedIndex >= 0) lbl.textContent = sel.options[sel.selectedIndex].text;
  if (STATE.overview) renderOverviewTables(STATE.overview);
  loadOverviewCharts();
});

// ---------------------------------------------------------------- Water Usage (AppSheet Light Mode)
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/sw.js').catch(() => {});
}

const WU = {
  data: null,
  month: null,
  meters: [],
  photoUrl: null,
  tab: null,
  billIdx: 1,
  editId: null,
  editPrev: null,
};
const wuCan = (p) => STATE.me?.role === 'it_eng' || (STATE.me?.permissions || []).includes(p);
const wuEsc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const wuNum = (v, d = 2) => (v == null || Number.isNaN(Number(v)) ? '--' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }));
const wuRp = (v) => 'Rp' + Math.round(Number(v) || 0).toLocaleString('en-US');
const wuBadgeCls = (s) => (s === 'OK' ? 'ok' : /Turun/i.test(s || '') ? 'bad' : /CEK/i.test(s || '') ? 'warn' : 'idle');
const wuToday = () => new Date(Date.now() + 7 * 3600 * 1000).toISOString().slice(0, 10);

function updateWaterKPIs() { /* legacy hook */ }

/**
 * Auto-decimal formula (sama persis dengan server & AppSheet):
 * - MTR-01/02/03/05/06: 2 desimal (mis. 152145 -> 1521.45)
 * - MTR-04 Kawasan:     3 desimal (mis. 85050320 -> 85050.320; atau 8505032 -> 85050.320)
 * - MTR-07 OJI:         0 desimal (bilangan bulat)
 */
function wuNormalizeReading(rawStr, prev, dec) {
  const clean = String(rawStr ?? '').trim().replace(/\s+/g, '');
  if (!clean) return { value: null, auto: false };
  const hasSep = clean.includes('.') || clean.includes(',');
  const num = Number(clean.replace(',', '.'));
  if (!Number.isFinite(num)) return { value: null, auto: false };
  let val = num;
  let auto = false;
  if (!hasSep && dec > 0 && prev > 0) {
    const div = Math.pow(10, dec);
    if (val >= prev * (div * 0.4)) {
      val = Math.round((val / div) * div) / div;
      auto = true;
    } else if (dec === 3 && val >= prev * 40) {
      val = Math.round((val / 100) * 1000) / 1000;
      auto = true;
    }
  }
  const factor = Math.pow(10, dec);
  return { value: Math.round(val * factor) / factor, auto };
}

function wuSwitchTab(tab) {
  WU.tab = tab;
  document.querySelectorAll('#wu-tabs .wu-tab').forEach((b) => {
    b.classList.toggle('active', b.dataset.wutab === tab);
  });
  document.querySelectorAll('#view-water .wu-pane').forEach((p) => {
    p.classList.toggle('active', p.id === `wu-pane-${tab}`);
  });
  const fab = $('wu-fab');
  if (fab) fab.style.display = (tab === 'logs' && wuCan('water_input')) ? 'flex' : 'none';
  if (tab === 'dash' && WU.data?.daily) setTimeout(() => { wuDrawDaily(WU.data.daily); if (typeof window.updateWater3D === 'function') window.updateWater3D(WU.data); }, 40);
}

async function loadWaterView() {
  const canView = wuCan('water_view');
  const canInput = wuCan('water_input');
  if (!WU.month) WU.month = wuToday().slice(0, 7);
  if ($('wu-month') && !$('wu-month').value) $('wu-month').value = WU.month;
  if ($('wu-date') && !$('wu-date').value) $('wu-date').value = wuToday();
  if ($('wu-pic') && !$('wu-pic').value) {
    $('wu-pic').value = localStorage.getItem('wu_last_pic') || STATE.me?.name || '';
  }

  // Default tab: Teknisi -> Input Data; Section Head+ -> Dashboard
  if (!WU.tab || (WU.tab === 'dash' && !canView) || (WU.tab === 'input' && !canInput)) {
    WU.tab = canView ? 'dash' : 'input';
  }
  wuSwitchTab(WU.tab);

  const qs = new URLSearchParams({ month: WU.month });
  const mf = $('wu-filter-meter')?.value;
  if (mf) qs.set('meter', mf);

  WU.cache = WU.cache || {};
  const cKey = qs.toString();
  const applyData = (payload) => {
    WU.data = payload;
    WU.meters = payload.meters || [];
    const fsel = $('wu-filter-meter');
    if (fsel && fsel.options.length <= 1) {
      fsel.insertAdjacentHTML('beforeend', WU.meters.map((m) => `<option value="${wuEsc(m.id)}">${wuEsc(m.name)} (${wuEsc(m.id)})</option>`).join(''));
    }
    if (!WU.editId && $('wu-meter')?.value && wuLoggedForDate($('wu-date')?.value || wuToday()).has($('wu-meter').value)) $('wu-meter').value = '';
  wuRenderMeterInfo();
    if ($('wu-logs-heading')) {
      $('wu-logs-heading').textContent = canView
        ? `Daily Logs — ${payload.month_label || WU.month} (${(payload.logs || []).length} data)`
        : `Daily Logs Hari Ini (${payload.today}) — ${(payload.logs || []).length} inputan`;
    }
    wuRenderLogs(payload.logs || [], canView);
    if (canView && payload.summary) wuRenderExec(payload);
  };
  if (WU.cache[cKey]) applyData(WU.cache[cKey]);

  let d;
  try {
    d = await api(`/api/water-usage/dashboard?${qs}`);
    WU.cache[cKey] = d;
  } catch (err) {
    if (!WU.cache[cKey]) toast(`Water Usage: ${err.message}`, 'bad');
    return;
  }
  WU.data = d;
  WU.meters = d.meters || [];

  // Populate filter meter dropdown (water_view)
  const fsel = $('wu-filter-meter');
  if (fsel && fsel.options.length <= 1) {
    fsel.insertAdjacentHTML('beforeend', WU.meters.map((m) => `<option value="${wuEsc(m.id)}">${wuEsc(m.name)} (${wuEsc(m.id)})</option>`).join(''));
  }

  // Refresh selected meter metadata if one is selected
  if (!WU.editId && $('wu-meter')?.value && wuLoggedForDate($('wu-date')?.value || wuToday()).has($('wu-meter').value)) $('wu-meter').value = '';
  wuRenderMeterInfo();

  if ($('wu-logs-heading')) {
    $('wu-logs-heading').textContent = canView
      ? `Daily Logs — ${d.month_label || WU.month} (${(d.logs || []).length} data)`
      : `Daily Logs Hari Ini (${d.today}) — ${(d.logs || []).length} inputan`;
  }
  wuRenderLogs(d.logs || [], canView);
  if (canView && d.summary) wuRenderExec(d);
}

function wuSelectedMeter() {
  return WU.meters.find((m) => m.id === $('wu-meter')?.value) || null;
}

function wuLoggedForDate(dt) {
  const map = WU.data?.logged_by_date || {};
  return new Set(map[dt] || []);
}

function wuRemainingMeters(dt) {
  const done = wuLoggedForDate(dt);
  return WU.meters.filter((m) => m.is_active && !done.has(m.id));
}

function wuRenderMeterInfo() {
  const m = wuSelectedMeter();
  const lbl = $('wu-loc-label');
  const meta = $('wu-meter-meta');
  if (!m) {
    const dt = $('wu-date')?.value || wuToday();
    const rem = wuRemainingMeters(dt);
    const total = WU.meters.filter((x) => x.is_active).length;
    if (lbl) {
      if (total > 0 && rem.length === 0) {
        lbl.textContent = `Semua ${total} meteran sudah diinput untuk tanggal ini ✓`;
        lbl.style.color = '#15803d';
      } else if (total > 0) {
        lbl.textContent = `Pilih Lokasi Meteran... (tersisa ${rem.length} dari ${total})`;
        lbl.style.color = '#64748b';
      } else {
        lbl.textContent = 'Pilih Lokasi Meteran...';
        lbl.style.color = '#64748b';
      }
    }
    if (meta) meta.style.display = 'none';
    wuCalcPreview();
    return;
  }
  if (lbl) { lbl.textContent = `${m.name} (${m.id})`; lbl.style.color = '#0f172a'; }
  const prev = WU.editId ? WU.editPrev : m.last_reading_m3;
  const dec = m.decimals ?? 2;
  $('wu-mi-prev').textContent = `${wuNum(prev, dec)} m³`;
  $('wu-mi-fmt').textContent = dec === 0 ? 'Bilangan bulat' : `${dec} angka di belakang koma`;
  $('wu-mi-limit').textContent = `${wuNum(m.daily_limit_m3, 0)} m³`;
  if ($('wu-reading')) $('wu-reading').placeholder = dec === 0 ? '24923' : dec === 3 ? '84970.320' : '1519.39';
  if (meta) meta.style.display = 'flex';
  wuCalcPreview();
}

function wuCalcPreview() {
  const m = wuSelectedMeter();
  const raw = $('wu-reading')?.value ?? '';
  const st = $('wu-status');
  const box = $('wu-auto-box');
  const txt = $('wu-auto-text');
  if (!m || !raw.trim()) {
    box.className = 'wu-auto-box';
    txt.innerHTML = 'Pemakaian: <strong id="wu-usage">--</strong> m³';
    st.className = 'wu-badge idle';
    st.textContent = m ? 'Isi angka meteran' : 'Pilih meteran & isi angka';
    return;
  }
  const prev = WU.editId ? WU.editPrev : Number(m.last_reading_m3);
  const dec = m.decimals ?? 2;
  const norm = wuNormalizeReading(raw, prev, dec);
  if (norm.value == null) {
    box.className = 'wu-auto-box';
    txt.innerHTML = 'Format angka tidak valid';
    st.className = 'wu-badge bad';
    st.textContent = 'CEK ANGKA';
    return;
  }
  const factor = Math.pow(10, dec);
  const usage = Math.round((norm.value - prev) * factor) / factor;
  const status = usage < 0 ? 'CEK: Angka Turun' : usage > m.daily_limit_m3 ? 'CEK: Lonjakan Tinggi' : 'OK';
  box.className = norm.auto ? 'wu-auto-box corrected' : 'wu-auto-box';
  txt.innerHTML = norm.auto
    ? `Auto-koma: <strong>${wuNum(norm.value, dec)}</strong> m³ · Pakai: <strong>${wuNum(usage, dec)} m³</strong>`
    : `Pemakaian: <strong id="wu-usage">${wuNum(usage, dec)}</strong> m³`;
  st.className = `wu-badge ${wuBadgeCls(status)}`;
  st.textContent = status;
}

function wuRenderLogs(logs, canView) {
  const list = $('wu-log-list');
  if (!list) return;
  const q = ($('wu-log-search')?.value || '').trim().toLowerCase();
  const filtered = q ? logs.filter((l) =>
    `${l.meter_id} ${l.meter_name} ${l.officer_name} ${l.shift} ${l.log_date} ${l.notes || ''}`.toLowerCase().includes(q)
  ) : logs;
  if (!filtered.length) {
    list.innerHTML = `<div class="wu-empty">${canView ? 'Belum ada data log pada periode ini.' : 'Belum ada inputan hari ini. Klik tombol + di kanan bawah atau tab Input Data.'}</div>`;
    return;
  }
  const me = STATE.me?.username;
  const today = WU.data?.today;
  const isSup = STATE.me?.role === 'it_eng' || STATE.me?.role === 'section_head';
  const canEdit = (l) => isSup || (l.officer_username === me && (l.recorded_at || '').slice(0, 10) === today);
  const canDel = (l) => STATE.me?.role === 'it_eng' || (l.officer_username === me && (l.recorded_at || '').slice(0, 10) === today);

  list.innerHTML = filtered.map((l) => {
    const dec = l.decimals ?? 2;
    const thumb = l.photo_url
      ? `<img class="wu-log-thumb" src="${wuEsc(l.photo_url)}" data-wu-photo="${wuEsc(l.photo_url)}" alt="foto" loading="lazy">`
      : `<div class="wu-log-thumb" style="cursor:default;">No Foto</div>`;
    const dtParts = (l.log_date || '').split('-');
    const dtFmt = dtParts.length === 3 ? `${dtParts[1]}/${dtParts[2]}/${dtParts[0]}` : l.log_date;
    return `<div class="wu-log-row">
      ${thumb}
      <div class="wu-log-main">
        <div class="wu-log-top">
          <div class="wu-log-title">${wuEsc(l.meter_name || l.meter_id)} | ${wuNum(l.usage_m3, dec)} m³</div>
          <div class="wu-log-date">${wuEsc(dtFmt)}</div>
        </div>
        <div class="wu-log-sub">${wuEsc(l.officer_name)} | ${wuEsc(l.shift)}${l.notes ? ' · ' + wuEsc(l.notes) : ''}</div>
        <div class="wu-log-bot">
          <span class="wu-log-stand">Stand: ${wuNum(l.prev_reading_m3, dec)} → <strong>${wuNum(l.reading_m3, dec)}</strong> m³ <span class="wu-badge ${wuBadgeCls(l.validation_status)}" style="margin-left:4px;">${wuEsc(l.validation_status)}</span></span>
          <div class="wu-log-actions">
            ${canEdit(l) ? `<button type="button" class="wu-icon-btn" data-wu-edit="${l.id}" title="Edit">✎ Edit</button>` : ''}
            ${canDel(l) ? `<button type="button" class="wu-icon-btn del" data-wu-del="${l.id}" title="Hapus">🗑</button>` : ''}
          </div>
        </div>
      </div>
    </div>`;
  }).join('');
}

function wuRenderExec(d) {
  const s = d.summary;
  const pm = s.per_meter || {};
  $('wu-k-inlet').textContent = wuNum(s.total_inlet, 2);
  $('wu-k-reject').textContent = wuNum(s.reject_wtro, 2);
  $('wu-k-unmon').textContent = wuNum(s.unmonitored, 2);
  const kaw = pm['MTR-04'] || 0;
  $('wu-k-unmon-pct').textContent = kaw > 0 ? `${wuNum((s.unmonitored / kaw) * 100, 1)}% dari Kawasan` : '--';
  const fl = $('wu-flagged');
  fl.className = `wu-badge ${s.flagged ? 'warn' : 'ok'}`;
  fl.textContent = s.flagged ? `${s.flagged} perlu dicek` : 'Semua Valid (OK)';
  $('wu-k-days').textContent = `${s.days_logged} hari tercatat`;
  $('wu-chart-title').textContent = `Water Usage in ${d.month_label || WU.month}`;
  $('wu-yr-title').textContent = `Rekap Tahunan ${d.year || 2026}`;

  // 1. Live 7-Meter SCADA Telemetry Strip + State-Driven Flow Animations (stops automatically when flow = 0!)
  const latestDay = (d.daily || []).length ? d.daily[d.daily.length - 1] : {};
  const dayVal = (id) => Number(latestDay[id] || 0);
  const meterOrder = ['MTR-04', 'MTR-07', 'MTR-03', 'MTR-01', 'MTR-02', 'MTR-06', 'MTR-05'];
  const stripEl = $('wu-meter-strip');
  if (stripEl) {
    stripEl.innerHTML = meterOrder.map((id) => {
      const m = WU.meters.find((x) => x.id === id);
      if (!m) return '';
      const dec = m.decimals ?? 2;
      const mTot = Number(pm[id] || 0);
      const dTot = dayVal(id);
      const flowing = dTot > 0;
      return `<div class="wu-mcard ${m.meter_type === 'inlet' ? 'inlet' : ''} ${flowing ? '' : 'idle'}">
        <div class="wu-mcard-top">
          <span class="wu-mcard-name">${wuEsc(m.name)}</span>
          <span class="wu-flow-pill ${flowing ? 'on' : 'off'}"><i></i>${flowing ? 'FLOW' : 'IDLE'}</span>
        </div>
        <div class="wu-mcard-stand">${wuNum(m.last_reading_m3, dec)} <small style="font-size:10px;color:#64748b;font-weight:500;">m³</small></div>
        <div class="wu-mcard-sub">
          <span>Bln: ${wuNum(mTot, 1)}</span>
          <span style="color:${flowing ? '#0284c7' : '#94a3b8'};font-weight:700;">+${wuNum(dTot, dec)}</span>
        </div>
      </div>`;
    }).join('');
  }

  // 2. Animated Schematic Callout Badges + Auto-Pause Pipes when branch flow = 0
  const setBadge = (elId, mId) => {
    const el = $(elId);
    if (!el) return;
    const mTot = Number(pm[mId] || 0);
    const dTot = dayVal(mId);
    el.textContent = `${wuNum(mTot, 1)} m³ (+${wuNum(dTot, 1)})`;
  };
  setBadge('wbadge-m4', 'MTR-04');
  setBadge('wbadge-m7', 'MTR-07');
  setBadge('wbadge-m5', 'MTR-05');
  setBadge('wbadge-m3', 'MTR-03');
  setBadge('wbadge-m1', 'MTR-01');
  setBadge('wbadge-m2', 'MTR-02');
  setBadge('wbadge-m6', 'MTR-06');

  const setPipe = (elId, active) => {
    const el = $(elId);
    if (el) el.classList.toggle('paused', !active);
  };
  const hasFlow = (id) => (Number(pm[id] || 0) > 0) || (dayVal(id) > 0);
  setPipe('wpipe-kaw', hasFlow('MTR-04'));
  setPipe('wpipe-oji', hasFlow('MTR-07'));
  setPipe('wpipe-prj', hasFlow('MTR-05'));
  setPipe('wpipe-p1', hasFlow('MTR-03') || hasFlow('MTR-01') || hasFlow('MTR-04'));
  setPipe('wpipe-p2', hasFlow('MTR-02') || hasFlow('MTR-06') || hasFlow('MTR-04'));

  // Daily Total Summary (descending like AppSheet)
  const descDaily = [...(d.daily || [])].reverse();
  $('wu-daily-sum-tb').innerHTML = descDaily.length
    ? descDaily.map((r) => {
        const p = r.date.split('-');
        const dt = p.length === 3 ? `${p[1]}/${p[2]}/${p[0]}` : r.date;
        return `<tr><td>${dt}</td><td class="num"><strong>${wuNum(r.inlet, 2)}</strong></td></tr>`;
      }).join('')
    : '<tr><td colspan="2" style="text-align:center;color:#94a3b8;">Belum ada data</td></tr>';

  // Rekap Tahunan
  const yr = d.yearly || [];
  const totK = yr.reduce((a, r) => a + (r.kawasan || 0), 0);
  const totO = yr.reduce((a, r) => a + (r.oji || 0), 0);
  $('wu-yearly-tb').innerHTML = yr.map((r) => `<tr>
      <td>${wuEsc(r.bulan)}</td>
      <td class="num">${wuNum(r.kawasan, 2)}</td>
      <td class="num">${wuNum(r.oji, 2)}</td>
    </tr>`).join('') + `<tr class="tot"><td>Total</td><td class="num">${wuNum(totK, 2)}</td><td class="num">${wuNum(totO, 2)}</td></tr>`;

  // Tagihan Air card (with < > switcher)
  const bl = d.billing_list || [d.billing];
  const activeIdx = bl.findIndex((x) => x.label === d.billing?.label);
  WU.billIdx = activeIdx >= 0 ? activeIdx : 0;
  wuRenderBillingCard();

  // Neraca Air
  const name = (id) => WU.meters.find((m) => m.id === id)?.name || id;
  const subs = ['MTR-01', 'MTR-02', 'MTR-03', 'MTR-05', 'MTR-06'];
  const subTot = subs.reduce((a, id) => a + (pm[id] || 0), 0) + (s.reject_wtro || 0);
  $('wu-balance-tbl').innerHTML = `<thead><tr><th>Komponen</th><th class="num">m³</th></tr></thead><tbody>
      <tr><td><strong>Kawasan</strong> (MTR-04)</td><td class="num">${wuNum(pm['MTR-04'] || 0, 2)}</td></tr>
      <tr><td><strong>OJI</strong> (MTR-07)</td><td class="num">${wuNum(pm['MTR-07'] || 0, 2)}</td></tr>
      <tr class="tot"><td>Total Inlet</td><td class="num">${wuNum(s.total_inlet, 2)}</td></tr>
      ${subs.map((id) => `<tr><td>&nbsp;&nbsp;${wuEsc(name(id))}</td><td class="num">${wuNum(pm[id] || 0, 2)}</td></tr>`).join('')}
      <tr><td>&nbsp;&nbsp;Reject WTRO (×0.7)</td><td class="num">${wuNum(s.reject_wtro, 2)}</td></tr>
      <tr class="tot"><td>Sub-Meteran Kawasan</td><td class="num">${wuNum(subTot, 2)}</td></tr>
      <tr><td><strong>Unmonitored / Domestik</strong></td><td class="num" style="color:#b45309;font-weight:700;">${wuNum(s.unmonitored, 2)}</td></tr>
    </tbody>`;

  if (WU.tab === 'dash') { wuDrawDaily(d.daily || []); if (typeof window.updateWater3D === 'function') setTimeout(() => window.updateWater3D(d), 40); }
}

function wuRenderBillingCard() {
  const bl = WU.data?.billing_list || [];
  const b = bl[WU.billIdx] || WU.data?.billing;
  if (!b) return;
  $('wu-bill-lbl').textContent = b.label || '--';
  $('wu-bill-tot').textContent = wuRp(b.total);
  const fD = (x) => new Date(x + 'T00:00:00').toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
  $('wu-bill-per').textContent = `${fD(b.period_from)} sd ${fD(b.period_to)} (${wuNum(b.m3, 2)} m³)`;
  $('wu-bill-tbl').innerHTML = `<tbody>
      <tr><td>Air Bersih (×14.725)</td><td class="num">${wuRp(b.air_bersih)}</td></tr>
      <tr><td>Abonemen</td><td class="num">${wuRp(b.abonemen)}</td></tr>
      <tr><td>Air Limbah (×11.160)</td><td class="num">${wuRp(b.air_limbah)}</td></tr>
      <tr><td>PPN 11%</td><td class="num">${wuRp(b.ppn)}</td></tr>
      <tr><td>PPh 23 (-2%)</td><td class="num" style="color:#b91c1c;">${wuRp(b.pph23)}</td></tr>
    </tbody>`;
}

// Sleek Industrial SCADA Stacked Bar (Executive Grafana/Datadog style — zero clutter, nice ticks, avg line, rich hover)
function wuRoundRect(ctx, x, y, w, h, r) {
  if (h <= 0 || w <= 0) return;
  const rr = Math.min(r, w / 2, h / 2);
  ctx.beginPath();
  ctx.moveTo(x + rr, y);
  ctx.lineTo(x + w - rr, y);
  ctx.quadraticCurveTo(x + w, y, x + w, y + rr);
  ctx.lineTo(x + w, y + h);
  ctx.lineTo(x, y + h);
  ctx.lineTo(x, y + rr);
  ctx.quadraticCurveTo(x, y, x + rr, y);
  ctx.closePath();
  ctx.fill();
}

function wuNiceCeil(v) {
  if (v <= 20) return 20;
  const mag = Math.pow(10, Math.floor(Math.log10(v)));
  const norm = v / mag;
  const step = norm <= 1.2 ? 1.2 : norm <= 1.6 ? 1.6 : norm <= 2 ? 2 : norm <= 2.4 ? 2.4 : norm <= 3.2 ? 3.2 : norm <= 4 ? 4 : norm <= 6 ? 6 : norm <= 8 ? 8 : 10;
  return Math.ceil((step * mag) / 4) * 4;
}

function wuDrawDaily(rows, hoverIdx = -1) {
  const cv = $('wu-chart-daily');
  if (!cv) return;
  const box = cv.parentElement;
  const dpr = window.devicePixelRatio || 1;
  const W = box.clientWidth, H = box.clientHeight;
  if (!W) return;
  cv.width = W * dpr; cv.height = H * dpr;
  cv.style.width = `${W}px`; cv.style.height = `${H}px`;
  const ctx = cv.getContext('2d');
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  ctx.clearRect(0, 0, W, H);
  if (!rows.length) {
    ctx.fillStyle = '#64748b'; ctx.font = '12px Inter, sans-serif'; ctx.textAlign = 'center';
    ctx.fillText('Belum ada data pada bulan ini', W / 2, H / 2);
    return;
  }

  const pad = { l: 40, r: 14, t: 36, b: 26 };
  const iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;

  // Individual meter stacks (each location has its own crisp industrial color, stacked cleanly)
  const SERIES = [
    { key: 'prj',    label: 'Project',      top: '#f59e0b', bot: '#d97706' },
    { key: 'mess',   label: 'Mess project', top: '#818cf8', bot: '#4f46e5' },
    { key: 'boiler', label: 'Boiler',       top: '#2dd4bf', bot: '#0d9488' },
    { key: 'wtro',   label: 'WTRO',         top: '#22d3ee', bot: '#0891b2' },
    { key: 'wtp',    label: 'WTP',          top: '#38bdf8', bot: '#0284c7' },
    { key: 'dom',    label: 'Kawasan',      top: '#475569', bot: '#1e293b' },
  ];

  const pts = rows.map((r) => {
    const prj = Number(r['MTR-05'] || 0);
    const mess = Number(r['MTR-06'] || 0);
    const boiler = Number(r['MTR-02'] || 0);
    const wtro = Number(r['MTR-01'] || 0) + Number(r.reject_wtro || 0);
    const wtp = Number(r['MTR-03'] || 0);
    const dom = Number(r.unmonitored || 0);
    const tot = prj + mess + boiler + wtro + wtp + dom;
    return { date: r.date, d: r.date.slice(8, 10), prj, mess, boiler, wtro, wtp, dom, tot };
  });

  const maxRaw = Math.max(20, ...pts.map((p) => p.tot));
  const maxV = wuNiceCeil(maxRaw * 1.14);
  const y = (v) => pad.t + ih - (v / maxV) * ih;

  // Crisp top legend strip (all 6 stacked locations)
  let lx = pad.l;
  ctx.font = '600 10.5px Inter, sans-serif'; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
  [...SERIES].reverse().forEach((s) => {
    ctx.fillStyle = s.top;
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(lx, 7, 9, 9, 2.5);
    else ctx.rect(lx, 7, 9, 9);
    ctx.fill();
    ctx.fillStyle = '#334155';
    ctx.fillText(s.label, lx + 13, 12);
    lx += ctx.measureText(s.label).width + 23;
  });

  // Clean round Y-axis gridlines
  ctx.font = '10.5px JetBrains Mono, monospace';
  ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
  for (let i = 0; i <= 4; i++) {
    const v = (maxV / 4) * i;
    const yy = Math.round(y(v)) + 0.5;
    ctx.strokeStyle = i === 0 ? '#cbd5e1' : '#e2e8f0';
    ctx.setLineDash(i === 0 ? [] : [4, 4]);
    ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(pad.l, yy); ctx.lineTo(W - pad.r, yy); ctx.stroke();
    ctx.fillStyle = '#64748b'; ctx.fillText(Math.round(v), pad.l - 8, yy);
  }
  ctx.setLineDash([]);

  const step = iw / pts.length;
  const bw = Math.max(10, Math.min(28, step * 0.64));

  // Hover column highlight band
  if (hoverIdx >= 0 && hoverIdx < pts.length) {
    ctx.fillStyle = 'rgba(2, 132, 199, 0.08)';
    ctx.fillRect(pad.l + step * hoverIdx + 1, pad.t, step - 2, ih);
  }

  let peakIdx = 0;
  pts.forEach((p, i) => { if (p.tot > pts[peakIdx].tot) peakIdx = i; });

  // Draw industrial gradient stacked bars with crisp 1.5px white segment separators
  pts.forEach((p, i) => {
    const x = pad.l + step * i + (step - bw) / 2;
    const isHov = i === hoverIdx;
    ctx.globalAlpha = (hoverIdx >= 0 && !isHov) ? 0.42 : 1;

    let acc = 0;
    const activeSegs = SERIES.filter((s) => (p[s.key] || 0) > 0.01);
    activeSegs.forEach((s, si) => {
      const v = p[s.key];
      const topY = y(acc + v);
      const botY = y(acc);
      const segH = Math.max(1.5, botY - topY - (si > 0 ? 1.2 : 0));
      const grad = ctx.createLinearGradient(0, topY, 0, botY);
      grad.addColorStop(0, s.top);
      grad.addColorStop(1, s.bot);
      ctx.fillStyle = grad;
      if (si === activeSegs.length - 1) {
        wuRoundRect(ctx, x, topY, bw, segH, 5);
      } else {
        ctx.fillRect(x, topY, bw, segH);
      }
      acc += v;
    });

    ctx.globalAlpha = 1;
    if (step > 16 || i % 2 === 0 || i === pts.length - 1) {
      ctx.fillStyle = isHov ? '#0284c7' : '#64748b';
      ctx.font = isHov ? '700 10.5px JetBrains Mono, monospace' : '10.5px JetBrains Mono, monospace';
      ctx.textAlign = 'center'; ctx.textBaseline = 'top';
      ctx.fillText(p.d, x + bw / 2, H - pad.b + 7);
    }
  });

  // Subtle dashed Daily Average reference line
  const nz = pts.filter((p) => p.tot > 0);
  const avgVal = nz.length ? nz.reduce((a, p) => a + p.tot, 0) / nz.length : 0;
  if (avgVal > 0) {
    const ay = Math.round(y(avgVal)) + 0.5;
    ctx.strokeStyle = 'rgba(71, 85, 105, 0.55)';
    ctx.lineWidth = 1.2;
    ctx.setLineDash([5, 4]);
    ctx.beginPath(); ctx.moveTo(pad.l, ay); ctx.lineTo(W - pad.r, ay); ctx.stroke();
    ctx.setLineDash([]);
    const tag = `Avg ${avgVal.toFixed(1)} m³`;
    ctx.font = '600 9.5px JetBrains Mono, monospace';
    const tw = ctx.measureText(tag).width + 10;
    ctx.fillStyle = '#f8fafc'; ctx.strokeStyle = '#cbd5e1'; ctx.lineWidth = 1;
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(W - pad.r - tw, ay - 9, tw, 17, 4);
    else ctx.rect(W - pad.r - tw, ay - 9, tw, 17);
    ctx.fill(); ctx.stroke();
    ctx.fillStyle = '#334155'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText(tag, W - pad.r - tw / 2, ay);
  }

  // Crisp single Peak / Hovered total pill
  const bIdx = hoverIdx >= 0 ? hoverIdx : peakIdx;
  const bp = pts[bIdx];
  if (bp && bp.tot > 0) {
    const bx = pad.l + step * bIdx + step / 2;
    const by = Math.max(pad.t + 10, y(bp.tot) - 10);
    const lbl = `${bp.tot.toFixed(1)} m³`;
    ctx.font = '700 10px JetBrains Mono, monospace';
    const tw = ctx.measureText(lbl).width + 10;
    const cx = Math.min(W - pad.r - tw / 2, Math.max(pad.l + tw / 2, bx));
    ctx.fillStyle = hoverIdx >= 0 ? '#0284c7' : '#0f172a';
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(cx - tw / 2, by - 9, tw, 17, 4);
    else ctx.rect(cx - tw / 2, by - 9, tw, 17);
    ctx.fill();
    ctx.fillStyle = '#ffffff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText(lbl, cx, by);
  }

  // Interactive hover tooltip showing EVERY individual meter location
  if (!cv.dataset.hoverWired) {
    cv.dataset.hoverWired = '1';
    cv.addEventListener('mousemove', (e) => {
      const list = WU.data?.daily || [];
      if (!list.length) return;
      const rect = cv.getBoundingClientRect();
      const mx = e.clientX - rect.left;
      const idx = Math.floor((mx - 40) / ((rect.width - 54) / list.length));
      const tip = $('wu-chart-tip');
      if (idx < 0 || idx >= list.length) {
        if (tip) tip.style.display = 'none';
        wuDrawDaily(list, -1);
        return;
      }
      wuDrawDaily(list, idx);
      const r = list[idx];
      if (tip) {
        const row = (dot, lbl, val) => `<div style="display:flex;justify-content:space-between;gap:12px;"><span><i style="display:inline-block;width:7px;height:7px;border-radius:2px;background:${dot};margin-right:5px;"></i>${lbl}</span><strong>${wuNum(val || 0, 2)} m³</strong></div>`;
        tip.innerHTML = `<div style="font-weight:700;color:#7dd3fc;margin-bottom:4px;border-bottom:1px solid rgba(255,255,255,.14);padding-bottom:3px;">${wuEsc(r.date)} · Total ${wuNum(r['MTR-04'] || 0, 2)} m³</div>`
          + row('#475569', 'Kawasan', r.unmonitored)
          + row('#38bdf8', 'WTP', r['MTR-03'])
          + row('#22d3ee', 'WTRO (+Rej)', Number(r['MTR-01'] || 0) + Number(r.reject_wtro || 0))
          + row('#2dd4bf', 'Boiler', r['MTR-02'])
          + row('#818cf8', 'Mess project', r['MTR-06'])
          + row('#f59e0b', 'Project', r['MTR-05'])
          + `<div style="margin-top:4px;padding-top:3px;border-top:1px solid rgba(255,255,255,.12);color:#fca5a5;display:flex;justify-content:space-between;"><span>OJI (Inlet 2)</span><strong>${wuNum(r['MTR-07'] || 0, 1)} m³</strong></div>`;
        tip.style.display = 'block';
        tip.style.left = `${Math.min(rect.width - 195, Math.max(8, mx + 14))}px`;
        tip.style.top = '34px';
      }
    });
    cv.addEventListener('mouseleave', () => {
      if ($('wu-chart-tip')) $('wu-chart-tip').style.display = 'none';
      if (WU.data?.daily) wuDrawDaily(WU.data.daily, -1);
    });
  }
}

// ---- Location Picker Modal (Gambar 3 — otomatis sembunyikan yang sudah diinput pada tanggal tsb) ----
function wuRenderLocModal(filter = '') {
  const cur = $('wu-meter')?.value;
  const dt = $('wu-date')?.value || wuToday();
  const done = wuLoggedForDate(dt);
  const q = filter.trim().toLowerCase();
  const list = $('wu-loc-list');
  const avail = WU.meters.filter((m) => m.is_active && !done.has(m.id));
  const items = avail.filter((m) => !q || `${m.name} ${m.id} ${m.area_note || ''}`.toLowerCase().includes(q));
  if (!avail.length) {
    list.innerHTML = `<div style="padding:24px 16px;text-align:center;color:#15803d;font-weight:600;font-size:13.5px;">Semua meteran sudah diinput untuk tanggal ${wuEsc(dt)} ✓<br><span style="color:#64748b;font-weight:400;font-size:12px;">Gunakan tombol Edit di Daily Logs jika ingin mengubah data.</span></div>`;
    return;
  }
  if (!items.length) {
    list.innerHTML = `<div style="padding:20px 16px;text-align:center;color:#64748b;font-size:13px;">Tidak ada meteran yang cocok dengan pencarian.</div>`;
    return;
  }
  list.innerHTML = items.map((m) => `<label class="wu-loc-item">
      <input type="radio" name="wu_loc_radio" value="${wuEsc(m.id)}" ${m.id === cur ? 'checked' : ''}>
      <div>
        <div style="font-size:15px;font-weight:600;color:#0f172a;">${wuEsc(m.name)}</div>
        <div style="font-size:11.5px;color:#64748b;">${wuEsc(m.id)} · Stand terakhir: ${wuNum(m.last_reading_m3, m.decimals ?? 2)} m³</div>
      </div>
    </label>`).join('');
}

function wuResetForm() {
  WU.editId = null;
  WU.editPrev = null;
  $('wu-edit-id').value = '';
  if ($('wu-meter')) $('wu-meter').value = '';
  $('wu-form-title').textContent = 'Input Data';
  $('wu-open-loc').disabled = false;
  $('wu-date').disabled = false;
  $('wu-photo-group').style.display = '';
  $('wu-reading').value = '';
  $('wu-notes').value = '';
  wuClearPhoto();
  wuRenderMeterInfo();
}

function wuClearPhoto() {
  if (WU.photoUrl) URL.revokeObjectURL(WU.photoUrl);
  WU.photoUrl = null;
  if ($('wu-photo')) $('wu-photo').value = '';
  if ($('wu-photo-prev')) $('wu-photo-prev').style.display = 'none';
  if ($('wu-photo-lbl')) $('wu-photo-lbl').textContent = 'Tap untuk ambil foto meteran';
}

async function wuCompress(file) {
  if (!file || !/^image\/(jpeg|png|webp)$/i.test(file.type)) return file;
  try {
    const bmp = await createImageBitmap(file);
    const scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
    c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
    const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.82));
    return blob && blob.size < file.size ? new File([blob], 'meter.jpg', { type: 'image/jpeg' }) : file;
  } catch { return file; }
}

// ---- Event bindings ----
document.querySelectorAll('#wu-tabs .wu-tab').forEach((b) => {
  b.addEventListener('click', () => wuSwitchTab(b.dataset.wutab));
});
document.querySelectorAll('#wu-shift-grid .wu-shift-btn').forEach((b) => {
  b.addEventListener('click', () => {
    document.querySelectorAll('#wu-shift-grid .wu-shift-btn').forEach((x) => x.classList.remove('active'));
    b.classList.add('active');
    $('wu-shift').value = b.dataset.shift;
  });
});
if ($('wu-open-loc')) {
  $('wu-open-loc')?.addEventListener('click', () => {
    $('wu-loc-search').value = '';
    wuRenderLocModal('');
    $('wu-loc-modal').style.display = 'flex';
    setTimeout(() => $('wu-loc-search').focus(), 60);
  });
}
if ($('wu-loc-search')) $('wu-loc-search')?.addEventListener('input', (e) => wuRenderLocModal(e.target.value));
if ($('wu-loc-list')) {
  $('wu-loc-list')?.addEventListener('change', (e) => {
    if (e.target.name === 'wu_loc_radio') {
      $('wu-meter').value = e.target.value;
      wuRenderMeterInfo();
      $('wu-loc-modal').style.display = 'none';
    }
  });
}
if ($('wu-loc-done')) $('wu-loc-done')?.addEventListener('click', () => { $('wu-loc-modal').style.display = 'none'; });
if ($('wu-loc-modal')) $('wu-loc-modal')?.addEventListener('click', (e) => { if (e.target.id === 'wu-loc-modal') $('wu-loc-modal').style.display = 'none'; });

if ($('wu-date')) $('wu-date')?.addEventListener('change', () => {
  if (!WU.editId && $('wu-meter')?.value && wuLoggedForDate($('wu-date').value).has($('wu-meter').value)) {
    $('wu-meter').value = '';
  }
  wuRenderMeterInfo();
});
if ($('wu-reading')) $('wu-reading')?.addEventListener('input', wuCalcPreview);
const wuStep = (dir) => {
  const m = wuSelectedMeter();
  const dec = m ? (m.decimals ?? 2) : 2;
  const step = dec === 0 ? 1 : dec === 3 ? 0.01 : 0.1;
  const cur = Number(String($('wu-reading').value || '0').replace(',', '.')) || (m ? m.last_reading_m3 : 0);
  $('wu-reading').value = Math.max(0, cur + dir * step).toFixed(dec);
  wuCalcPreview();
};
if ($('wu-dec-btn')) $('wu-dec-btn')?.addEventListener('click', () => wuStep(-1));
if ($('wu-inc-btn')) $('wu-inc-btn')?.addEventListener('click', () => wuStep(1));

if ($('wu-month')) $('wu-month')?.addEventListener('change', (e) => { WU.month = e.target.value || wuToday().slice(0, 7); loadWaterView(); });
if ($('wu-filter-meter')) $('wu-filter-meter')?.addEventListener('change', loadWaterView);
if ($('wu-log-search')) $('wu-log-search')?.addEventListener('input', () => wuRenderLogs(WU.data?.logs || [], wuCan('water_view')));
if ($('wu-export')) $('wu-export')?.addEventListener('click', () => { window.location.href = `/api/water-usage/export?month=${encodeURIComponent(WU.month || wuToday().slice(0, 7))}`; });
if ($('wu-bill-prev')) $('wu-bill-prev')?.addEventListener('click', () => { if (WU.billIdx > 0) { WU.billIdx--; wuRenderBillingCard(); } });
if ($('wu-bill-next')) $('wu-bill-next')?.addEventListener('click', () => { if (WU.billIdx < (WU.data?.billing_list?.length || 1) - 1) { WU.billIdx++; wuRenderBillingCard(); } });
if ($('wu-fab')) $('wu-fab')?.addEventListener('click', () => { wuResetForm(); wuSwitchTab('input'); });
if ($('wu-btn-new')) $('wu-btn-new')?.addEventListener('click', () => { wuResetForm(); wuSwitchTab('input'); });
if ($('wu-cancel')) $('wu-cancel')?.addEventListener('click', () => { wuResetForm(); wuSwitchTab('logs'); });
window.addEventListener('resize', () => { if (STATE.currentView === 'water' && WU.tab === 'dash' && WU.data?.daily) wuDrawDaily(WU.data.daily); });

if ($('wu-photo')) {
  $('wu-photo')?.addEventListener('change', (e) => {
    const f = e.target.files?.[0];
    if (!f) return wuClearPhoto();
    if (f.size > 8 * 1024 * 1024) { toast('Ukuran foto maksimal 8 MB', 'bad'); return wuClearPhoto(); }
    if (WU.photoUrl) URL.revokeObjectURL(WU.photoUrl);
    WU.photoUrl = URL.createObjectURL(f);
    $('wu-photo-img').src = WU.photoUrl;
    $('wu-photo-prev').style.display = 'block';
    $('wu-photo-lbl').textContent = 'Tap untuk ganti foto';
  });
  $('wu-photo-clear')?.addEventListener('click', wuClearPhoto);
}

if ($('wu-form')) {
  $('wu-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const m = wuSelectedMeter();
    const raw = ($('wu-reading').value || '').trim();
    const pic = ($('wu-pic').value || '').trim();
    if (!m) return toast('Pilih Lokasi Meteran dulu', 'bad');
    if (!raw) return toast('Isi Angka Meteran', 'bad');
    if (!pic) return toast('Isi nama PIC', 'bad');

    const dec = m.decimals ?? 2;
    const prev = WU.editId ? WU.editPrev : Number(m.last_reading_m3);
    const norm = wuNormalizeReading(raw, prev, dec);
    if (norm.value == null) return toast('Format angka meteran tidak valid', 'bad');
    const usage = norm.value - prev;
    if (usage < 0 && !confirm(`Angka (${wuNum(norm.value, dec)}) lebih kecil dari stand lalu (${wuNum(prev, dec)}). Tetap simpan?`)) return;
    if (usage > m.daily_limit_m3 && !confirm(`Pemakaian ${wuNum(usage, dec)} m³ melebihi batas wajar ${m.daily_limit_m3} m³. Tetap simpan?`)) return;

    localStorage.setItem('wu_last_pic', pic);
    const btn = $('wu-submit');
    btn.disabled = true; btn.textContent = 'Saving...';
    try {
      let out;
      if (WU.editId) {
        out = await api(`/api/water-usage/logs/${WU.editId}`, {
          method: 'PUT',
          body: JSON.stringify({ shift: $('wu-shift').value, reading_m3: raw, pic_name: pic, notes: $('wu-notes').value }),
        });
        toast(`Updated: ${m.name} → ${wuNum(out.log.reading_m3, dec)} m³`, 'ok');
      } else {
        const fd = new FormData();
        fd.append('meter_id', m.id);
        fd.append('log_date', $('wu-date').value);
        fd.append('shift', $('wu-shift').value);
        fd.append('reading_m3', raw);
        fd.append('pic_name', pic);
        fd.append('notes', $('wu-notes').value);
        const f = $('wu-photo').files?.[0];
        if (f) fd.append('photo', await wuCompress(f));
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch('/api/water-usage/logs', {
          method: 'POST', body: fd, credentials: 'same-origin',
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        });
        out = await res.json().catch(() => ({}));
        if (!res.ok) {
          const msg = out.errors ? Object.values(out.errors).flat()[0] : (out.error || out.message || `HTTP ${res.status}`);
          throw new Error(msg);
        }
        toast(`Tersimpan: ${m.name} (${wuNum(out.log.usage_m3, dec)} m³)${out.auto_corrected ? ' · Auto-koma' : ''}`, out.log.validation_status === 'OK' ? 'ok' : 'info');
      }
      WU.cache = {};
      wuResetForm();
      wuSwitchTab('logs');
      await loadWaterView();
    } catch (err) {
      toast(`Gagal simpan: ${err.message}`, 'bad');
    } finally {
      btn.disabled = false; btn.textContent = 'Save';
    }
  });
}

document.addEventListener('click', async (e) => {
  const ph = e.target.closest('[data-wu-photo]');
  if (ph) { $('wu-photo-modal-img').src = ph.dataset.wuPhoto; $('wu-photo-modal').style.display = 'flex'; return; }
  if (e.target.closest('#wu-photo-modal')) { $('wu-photo-modal').style.display = 'none'; return; }

  const ed = e.target.closest('[data-wu-edit]');
  if (ed) {
    const log = (WU.data?.logs || []).find((x) => String(x.id) === ed.dataset.wuEdit);
    if (!log) return;
    WU.editId = log.id;
    WU.editPrev = log.prev_reading_m3;
    $('wu-edit-id').value = log.id;
    $('wu-form-title').textContent = `Edit Data — ${log.meter_name || log.meter_id}`;
    $('wu-date').value = log.log_date;
    $('wu-date').disabled = true;
    $('wu-shift').value = log.shift;
    document.querySelectorAll('#wu-shift-grid .wu-shift-btn').forEach((x) => x.classList.toggle('active', x.dataset.shift === log.shift));
    $('wu-meter').value = log.meter_id;
    $('wu-open-loc').disabled = true;
    $('wu-photo-group').style.display = 'none';
    $('wu-reading').value = String(log.reading_m3);
    $('wu-pic').value = log.officer_name || '';
    $('wu-notes').value = log.notes || '';
    wuRenderMeterInfo();
    wuSwitchTab('input');
    return;
  }

  const del = e.target.closest('[data-wu-del]');
  if (del) {
    if (!confirm('Hapus inputan ini?')) return;
    try {
      await api(`/api/water-usage/logs/${del.dataset.wuDel}`, { method: 'DELETE' });
      WU.cache = {};
      toast('Inputan dihapus', 'ok');
      loadWaterView();
    } catch (err) { toast(err.message, 'bad'); }
  }
});

// ---------------------------------------------------------------- Trend & Historian: actual BB1 datalog + shared Overview metadata
const TREND = {rooms:[],data:null,busy:false,pending:false,seq:0,error:'',snapshot:null,snapshotRead:false};
const TREND_COLORS=['#2563eb','#059669','#ca8a04','#7c3aed','#dc2626','#0891b2','#db2777','#ea580c','#0d9488','#64748b','#4338ca'];
function trendColor(id) {const n=TREND.rooms.findIndex(r=>r.id===id);return TREND_COLORS[Math.max(0,n)%TREND_COLORS.length];}
function trendNum(v){return typeof v==='number'&&Number.isFinite(v)?v:null;}
function trendSelected(){return TREND.rooms.filter(r=>STATE.selectedTrendRooms.has(r.id));}
function trendKey(){return STATE.trendHours+'|'+[...STATE.selectedTrendRooms].sort().join(',');}
function trendStatus(text,bad=false){
  const root=$('view-trend');
  if(!root)return;
  let node=$('trend-bb1-status');
  if(!node){
    node=document.createElement('div');node.id='trend-bb1-status';
    node.style.cssText='font-size:11px;color:var(--gf-text-muted);padding:7px 0;line-height:1.5;';
    $('trend-room-chips')?.parentElement?.after(node);
  }
  node.textContent=text;node.style.color=bad?'#dc2626':'var(--gf-text-muted)';
}
function renderTrendChips(rooms) {
  const box=$('trend-room-chips');if(!box)return;
  // The actual source allows the same 11 mapped IDs as Cleanroom. Do not use demo IDs.
  const clean=crRooms({source:'MONITORING_BB1',rooms});
  if(clean.length){
    TREND.rooms=clean;
    const ids=new Set(clean.map(r=>r.id));
    STATE.selectedTrendRooms=new Set([...STATE.selectedTrendRooms].filter(id=>ids.has(id)));
    if(!STATE.selectedTrendRooms.size)STATE.selectedTrendRooms=new Set(ids);
  } else if(!TREND.rooms.length) {
    box.textContent='Menunggu daftar ruangan MONITORING_BB1';return;
  }
  box.innerHTML=TREND.rooms.map(r=>{
    const active=STATE.selectedTrendRooms.has(r.id);
    return `<button type="button" class="chip ${active?'active':''}" aria-pressed="${active}" data-room="${wuEsc(r.id)}" style="border-left:4px solid ${trendColor(r.id)};" title="Lantai ${wuEsc(r.floor)}">${wuEsc(r.name)}</button>`;
  }).join('');
  box.querySelectorAll('[data-room]').forEach(c=>c.addEventListener('click',()=>{
    const id=c.dataset.room;
    if(STATE.selectedTrendRooms.has(id)){
      if(STATE.selectedTrendRooms.size===1)return;
      STATE.selectedTrendRooms.delete(id);
    }else STATE.selectedTrendRooms.add(id);
    renderTrendChips(TREND.rooms);void loadTrendView();
  }));
  [['trend-select-cleanrooms','Cleanrooms','cleanroom'],['trend-select-offices','Offices','office'],['trend-select-all','All','all']].forEach(([id,label,area])=>{
    const el=$(id);if(!el)return;
    const n=TREND.rooms.filter(r=>area==='all'||r.area===area).length;
    el.textContent=label+' ('+n+')';el.style.display=n?'':'none';
  });
}
function trendSelectArea(area){
  const ids=TREND.rooms.filter(r=>area==='all'||r.area===area).map(r=>r.id);
  if(!ids.length)return;
  STATE.selectedTrendRooms=new Set(ids);
  renderTrendChips(TREND.rooms);void loadTrendView();
}
$('trend-select-cleanrooms')?.addEventListener('click',e=>{e.preventDefault();trendSelectArea('cleanroom');});
$('trend-select-offices')?.addEventListener('click',e=>{e.preventDefault();trendSelectArea('office');});
$('trend-select-all')?.addEventListener('click',e=>{e.preventDefault();trendSelectArea('all');});
document.querySelectorAll('.trend-range-btn').forEach(btn=>btn.addEventListener('click',()=>{
  const h=Number(btn.dataset.hours);if(![1,6,24,168].includes(h))return;
  document.querySelectorAll('.trend-range-btn').forEach(b=>b.classList.toggle('btn-primary',b===btn));
  STATE.trendHours=h;void loadTrendView();
}));

function trendLimits(rooms,low,high){
  if(!rooms.length)return [];
  const ranges=rooms.map(r=>[trendNum(r[low]),trendNum(r[high])]);
  const [lo,hi]=ranges[0];
  // Show common lines only if EVERY selected area has identical, actual configured limits.
  if(lo===null||hi===null||lo>hi||!ranges.every(([l,h])=>l===lo&&h===hi))return [];
  return [{v:lo,color:'rgba(220,38,38,0.75)'},{v:hi,color:'rgba(220,38,38,0.75)'}];
}
function trendChartHint(canvasId,text){
  const panel=$(canvasId)?.closest('.gf-panel');
  const sub=panel?.querySelector('.gf-panel-subtitle');if(sub)sub.textContent=text;
}
function trendRender(d,rooms){
  const ids=new Set(rooms.map(r=>r.id));
  const byRoom=new Map(rooms.map(r=>[r.id,[]]));
  for(const x of d.rows){
    if(!ids.has(x.room))continue;
    const t=trendNum(x.t);if(t===null)continue;
    // Retain the first partial bucket, whose timestamp is its opening time.
    if(t<d.from-d.bucketMs||t>d.to)continue;
    byRoom.get(x.room).push({t,temp:trendNum(x.temp),rh:trendNum(x.rh)});
  }
  for(const rows of byRoom.values())rows.sort((a,b)=>a.t-b.t);
  const makeSeries=field=>rooms.map(r=>({color:trendColor(r.id),width:1.7,data:byRoom.get(r.id).map(x=>({t:x.t,v:x[field]}))}));
  const tl=trendLimits(rooms,'temp_low','temp_high'),hl=trendLimits(rooms,'rh_min','rh_max');
  const axis=(limits,decimals)=>({from:d.from,to:d.to,decimals,bucketMs:d.bucketMs,markIsolated:true,
    thresholds:limits,...(limits.length?{minY:limits[0].v,maxY:limits[1].v}:{})});
  drawTimeSeries('canvas-trend-temp',makeSeries('temp'),axis(tl,1));
  drawTimeSeries('canvas-trend-rh',makeSeries('rh'),axis(hl,1));
  trendChartHint('canvas-trend-temp','PV actual · WIB · '+(tl.length?'Spec sama: '+tl[0].v+'–'+tl[1].v+' °C':'Spec tiap area (lihat tabel)'));
  trendChartHint('canvas-trend-rh','PV actual · WIB · '+(hl.length?'Spec sama: '+hl[0].v+'–'+hl[1].v+'%':'Spec tiap area (lihat tabel)'));

  const stats=new Map(d.stats.filter(x=>ids.has(x.room)).map(x=>[x.room,x]));
  $('trend-stats-tbody').innerHTML=rooms.map(r=>{
    const st=stats.get(r.id)||{}, n=trendNum(st.n)??0, valid=trendNum(st.valid);
    const pct=trendNum(st.inspec);
    const rate=pct!==null&&pct>=0&&pct<=100?pct:null;
    const col=rate===null?'var(--gf-text-muted)':rate>=98?'#16a34a':rate>=90?'#ca8a04':'#dc2626';
    const src=typeof r.source_table==='string'&&r.source_table.startsWith('live_')?'public.datalog_'+r.source_table.slice(5):'--';
    const liveLabel=TREND.snapshotRead&&r.fresh===true&&TREND.snapshot?.sourceConnected?'Live PV/SV':'PV/SV terakhir';
    const muted='font-size:10px;color:var(--gf-text-muted);';
    return `<tr>
      <td style="font-weight:600;"><span style="display:inline-block;width:8px;height:8px;border-radius:2px;background:${trendColor(r.id)};margin-right:7px;"></span>${wuEsc(r.name)} · Lt. ${wuEsc(r.floor)}
        <div class="mono" style="${muted}">${wuEsc(src)}</div>
        <div style="${muted}">${liveLabel} T: ${crValue(r.temp,'°C')}/${crValue(r.ahuLive?.suhuSv,'°C')} · RH: ${crValue(r.rh,'%')}/${crValue(r.ahuLive?.rhSv,'%')}</div>
        <div style="${muted}">${crWib(r.ts)}</div>
        <div style="${muted}">Spec: ${crValue(r.temp_low)}–${crValue(r.temp_high,'°C')} · ${crValue(r.rh_min)}–${crValue(r.rh_max,'% RH')}</div></td>
      <td class="mono">${crValue(st.tmin,' °C')}</td><td class="mono">${crValue(st.tmax,' °C')}</td><td class="mono">${crValue(st.tavg,' °C',2)}</td>
      <td class="mono">${crValue(st.hmin,' %')}</td><td class="mono">${crValue(st.hmax,' %')}</td><td class="mono">${crValue(st.havg,' %',2)}</td>
      <td class="mono">${fmtNum(n,0)}<div style="${muted}">Valid PV & RH: ${valid===null?'--':fmtNum(valid,0)}</div></td>
      <td>${rate===null?'--':`<div style="display:flex;align-items:center;gap:8px;"><strong class="mono" style="color:${col};min-width:46px;">${fmtNum(rate,1)}%</strong><div class="bar-track" style="flex:1;"><div class="bar-fill" style="width:${rate}%;background:${col};"></div></div></div>`}</td>
    </tr>`;
  }).join('');
  const count=rooms.filter(r=>byRoom.get(r.id).some(x=>x.temp!==null||x.rh!==null)).length;
  const info=`MONITORING_BB1 · ${count}/${rooms.length} area dengan histori · ${crWib(d.from)} – ${crWib(d.to)} · grafik rata-rata ${d.bucketMs/60000} menit · statistik sampel asli · Live PV/SV dari Overview · auto refresh 60 detik`;
  trendStatus(TREND.error?'Data histori terakhir (gagal memperbarui) · '+info:info,Boolean(TREND.error));
}
function trendEmpty(message){
  drawTimeSeries('canvas-trend-temp',[],{emptyMessage:message});
  drawTimeSeries('canvas-trend-rh',[],{emptyMessage:message});
  trendChartHint('canvas-trend-temp','PV actual · WIB');trendChartHint('canvas-trend-rh','PV actual · WIB');
  if($('trend-stats-tbody'))$('trend-stats-tbody').innerHTML='<tr><td colspan="9" style="padding:18px;text-align:center;">'+wuEsc(message)+'</td></tr>';
}
function redrawTrendView(){
  if(STATE.currentView!=='trend')return;
  if(TREND.data?.key===trendKey())trendRender(TREND.data.payload,trendSelected());
  else trendEmpty(TREND.error||'Menunggu histori MONITORING_BB1...');
}
async function loadTrendView(){
  if(STATE.currentView!=='trend'||!STATE.me?.authenticated||!(STATE.me.role==='it_eng'||['overview','cleanroom','trends','datalog'].some(p=>(STATE.me.permissions||[]).includes(p))))return;
  const seq=++TREND.seq;
  if(TREND.data?.key!==trendKey())trendEmpty('Memuat histori MONITORING_BB1...');
  trendStatus('MONITORING_BB1 · memuat data...');
  if(TREND.busy){TREND.pending=true;return;}
  TREND.busy=true;TREND.error='';TREND.snapshotRead=false;
  try{
    // Fetch source metadata and current PV/SV via exactly the same Overview API.
    const snap=await api('/api/overview',{cache:'no-store'});
    if(seq!==TREND.seq||STATE.currentView!=='trend')return;
    const rooms=crRooms(snap);if(!rooms.length)throw Error('Daftar ruangan MONITORING_BB1 tidak tersedia');
    TREND.snapshot=snap;TREND.snapshotRead=true;renderTrendChips(rooms);
    // Update common room metadata, with no calls to Overview/energy rendering.
    snap.water=snap.water||{};STATE.overview=snap;
    const selected=trendSelected(), hours=STATE.trendHours;
    if(!selected.length||![1,6,24,168].includes(hours))throw Error('Pilih area dan rentang yang valid');
    const key=trendKey();
    const query=new URLSearchParams({hours:String(hours),rooms:selected.map(r=>r.id).join(',')});
    const d=await api('/api/trend?'+query.toString(),{cache:'no-store'});
    if(seq!==TREND.seq||STATE.currentView!=='trend'||key!==trendKey())return;
    if(d.source!=='MONITORING_BB1'||!Array.isArray(d.rows)||!Array.isArray(d.stats)||trendNum(d.from)===null||trendNum(d.to)===null||d.to<=d.from||trendNum(d.bucketMs)===null||d.bucketMs<=0)throw Error('Histori MONITORING_BB1 tidak valid');
    TREND.data={key,payload:d};TREND.error='';trendRender(d,selected);
  }catch(e){
    if(seq===TREND.seq&&STATE.currentView==='trend'){
      TREND.error='Histori MONITORING_BB1 tidak tersedia';
      redrawTrendView();
      if(TREND.data?.key!==trendKey())trendStatus(TREND.error,true);
      console.warn('Trend:',e.message);
    }
  }finally{
    TREND.busy=false;
    const queued=TREND.pending;TREND.pending=false;
    if(queued&&STATE.currentView==='trend')void loadTrendView();
  }
}
setInterval(()=>{if(STATE.currentView==='trend'&&!TREND.busy&&!document.hidden)void loadTrendView();},60000);

// ---------------------------------------------------------------- Live Data Log + Alarms & Event Log
async function loadDataLogTable() {
  const roomSel = $('datalog-room');
  const hoursSel = $('datalog-hours');
  if (!roomSel || !$('datalog-tbody')) return;
  if (roomSel.options.length <= 1 && STATE.overview?.rooms?.length) {
    roomSel.innerHTML = `<option value="all">All Zones (${STATE.overview.rooms.length})</option>` +
      STATE.overview.rooms.map((r) => `<option value="${r.id}">${r.name}</option>`).join('');
  }
  const room = roomSel.value || 'all';
  const hours = hoursSel ? hoursSel.value : '24';
  try {
    const rep = await api(`/api/report?type=raw&hours=${hours}&rooms=${room}`);
    if ($('datalog-meta')) {
      $('datalog-meta').textContent = `${rep.rows.length} rekaman terbaru · ${fmtTime(rep.from)} s/d ${fmtTime(rep.to)}`;
    }
    $('datalog-tbody').innerHTML = rep.rows.slice(0, 300).map((r) => {
      const isDev = r.status === 'DEVIATION';
      return `<tr>
        <td class="mono" style="font-size:11.5px;white-space:nowrap;">${r.time_wib}</td>
        <td style="font-weight:600;">${r.zone}</td>
        <td class="mono" style="font-weight:700;color:${isDev ? '#ef4444' : '#38bdf8'};">${r.temp_pv_c} °C</td>
        <td class="mono" style="color:#2dd4bf;">${r.rh_pv_pct ?? '--'} %</td>
        <td class="mono" style="color:#94a3b8;">${r.min_spec} – ${r.max_spec} °C</td>
        <td><span class="state-tag ${isDev ? 'state-bad' : 'state-ok'}">${r.status}</span></td>
      </tr>`;
    }).join('') || '<tr><td colspan="6" style="text-align:center;color:#8e9299;padding:18px;">Belum ada data log pada rentang ini.</td></tr>';
  } catch (e) {
    $('datalog-tbody').innerHTML = `<tr><td colspan="6" style="text-align:center;color:#ef4444;padding:18px;">Gagal memuat data log: ${e.message}</td></tr>`;
  }
}

if ($('datalog-room')) $('datalog-room')?.addEventListener('change', loadDataLogTable);
if ($('datalog-hours')) $('datalog-hours')?.addEventListener('change', loadDataLogTable);
if ($('btn-datalog-refresh')) $('btn-datalog-refresh')?.addEventListener('click', loadDataLogTable);
if ($('btn-datalog-csv')) $('btn-datalog-csv')?.addEventListener('click', () => {
  const room = $('datalog-room')?.value || 'all';
  const hours = $('datalog-hours')?.value || '24';
  window.location.href = `/api/report?type=raw&hours=${hours}&rooms=${room}&format=csv`;
  toast('Downloading Live Data Log CSV...', 'ok');
});

async function loadAlarmsView() {
  loadDataLogTable();
  const [alarms, notifs, audits] = await Promise.all([
    api(`/api/alarms?status=${STATE.alarmFilter}&days=30`).catch(() => []),
    api('/api/notifications').catch(() => []),
    api('/api/audit').catch(() => []),
  ]);

  $('alarms-tbody').innerHTML = alarms.map((a) => {
    const isAct = a.status === 'ACTIVE';
    const sevCls = a.severity === 'HIGH' ? 'state-bad' : a.severity === 'MEDIUM' ? 'state-warn' : 'state-neutral';
    return `<tr class="${isAct ? 'is-alarm' : ''}">
      <td class="mono">${a.observed?'LIVE':'#'+a.id}</td>
      <td>${isAct ? '<span class="state-tag state-bad">ACTIVE</span>' : '<span class="state-tag state-ok">CLEARED</span>'}</td>
      <td style="font-weight:600;color:#f4f5f5;">${a.name}</td>
      <td>${alarmTypeTagHTML(a.type)}</td>
      <td><span class="state-tag ${sevCls}">${a.severity}</span></td>
      <td class="mono">${a.value} <span style="color:#6c727a;">(${a.lim})</span></td>
      <td class="mono" style="font-size:11.5px;">${fmtTime(a.start_ts)}</td>
      <td class="mono" style="font-size:11.5px;">${a.end_ts ? fmtTime(a.end_ts) : '--'}</td>
      <td class="mono" style="font-size:11.5px;font-weight:700;color:${isAct ? '#ef4444' : '#0284c7'};">${a.duration_text || '--'}</td>
      <td>
        ${a.ack_ts
          ? `<div style="color:#73bf69;font-size:11.5px;font-weight:600;">ACK by ${a.ack_by} (${fmtTime(a.ack_ts)})</div>
             <div style="color:var(--gf-text);font-size:12px;">${a.ack_note}</div>`
          : `<span style="color:#f59e0b;font-size:11.5px;font-weight:600;">Pending ACK</span>`}
      </td>
      <td class="it-only-cell">
        ${!a.observed && !a.ack_ts ? `<button class="btn btn-xs btn-primary" onclick="openAckModal(${a.id},'${a.name}','${ALARM_LABELS[a.type] || a.type}','${a.value}')">ACK</button>` : '--'}
      </td>
    </tr>`;
  }).join('') || '<tr><td colspan="11" style="text-align:center;color:#8e9299;padding:18px;">No alarm episodes recorded (fleeting spikes &lt;3m are auto-filtered).</td></tr>';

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
$('btn-close-ack')?.addEventListener('click', () => $('modal-ack').classList.add('hidden'));
$('btn-cancel-ack')?.addEventListener('click', () => $('modal-ack').classList.add('hidden'));

$('btn-submit-ack')?.addEventListener('click', async () => {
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

$('btn-test-tg-quick')?.addEventListener('click', async () => {
  try {
    await api('/api/settings/test', { method: 'POST', body: JSON.stringify({ channel: 'telegram' }) });
    toast('Telegram test notification logged', 'ok');
    loadAlarmsView();
  } catch (e) {
    toast(e.message, 'bad');
  }
});

// ---------------------------------------------------------------- Reports View
const REP_TYPE_INFO = {
  env: 'Hourly Summary: Rata-rata (Avg), Minimum, dan Maksimum suhu & RH per jam untuk rekap harian/mingguan.',
  raw: 'Raw Datalog: Semua rekaman mentah PV Suhu & RH per waktu pencatatan (ideal untuk audit detail di Excel).',
  alarm: 'Alarm & Deviation History: Daftar kejadian alarm / suhu keluar batas spec beserta statusnya.',
};

function toLocalInputValue(dateObj) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${dateObj.getFullYear()}-${pad(dateObj.getMonth() + 1)}-${pad(dateObj.getDate())}T${pad(dateObj.getHours())}:${pad(dateObj.getMinutes())}`;
}

function buildReportQuery() {
  const type = $('rep-type').value;
  const hoursVal = $('rep-hours').value;
  const room = $('rep-room').value;
  const params = new URLSearchParams({ type, rooms: room });
  if (hoursVal === 'custom') {
    const fromVal = $('rep-from')?.value;
    const toVal = $('rep-to')?.value;
    if (fromVal) params.set('from', String(new Date(fromVal).getTime()));
    if (toVal) params.set('to', String(new Date(toVal).getTime()));
  } else {
    params.set('hours', hoursVal);
  }
  return params.toString();
}

function syncReportCustomCalendar() {
  const box = $('rep-custom-range');
  if (!box) return;
  const isCustom = $('rep-hours').value === 'custom';
  box.style.display = isCustom ? 'flex' : 'none';
  if (isCustom && (!$('rep-from').value || !$('rep-to').value)) {
    const now = new Date();
    const yest = new Date(now.getTime() - 24 * 3600 * 1000);
    $('rep-from').value = toLocalInputValue(yest);
    $('rep-to').value = toLocalInputValue(now);
  }
}

async function loadReportPreview() {
  const type = $('rep-type').value;
  const descEl = $('rep-type-desc');
  if (descEl) descEl.textContent = REP_TYPE_INFO[type] || '';
  syncReportCustomCalendar();
  $('rep-meta-info').textContent = 'Loading report preview...';
  try {
    const rep = await api(`/api/report?${buildReportQuery()}`);
    $('rep-meta-info').textContent = `${rep.rows.length} rows · Period ${fmtTime(rep.from)} to ${fmtTime(rep.to)} · Prepared by ${rep.by}`;
    $('rep-thead').innerHTML = `<tr>${rep.columns.map((c) => `<th>${c.replaceAll('_', ' ').toUpperCase()}</th>`).join('')}</tr>`;
    if (!rep.rows.length) {
      $('rep-tbody').innerHTML = `<tr><td colspan="${rep.columns.length}" style="text-align:center;color:#94a3b8;padding:24px;">No data found for the selected zone &amp; date range.</td></tr>`;
      return;
    }
    $('rep-tbody').innerHTML = rep.rows.slice(0, 300).map((r) => `<tr>${rep.columns.map((c) => {
      const v = r[c] ?? '--';
      if (v === 'DEVIATION' || v === 'ACTIVE') return `<td><span class="state-tag state-bad">${v}</span></td>`;
      if (v === 'IN-SPEC' || v === 'CLEARED') return `<td><span class="state-tag state-ok">${v}</span></td>`;
      return `<td class="mono" style="font-size:12px;">${v}</td>`;
    }).join('')}</tr>`).join('');
  } catch (err) {
    $('rep-meta-info').textContent = `Error: ${err.message}`;
    toast(err.message, 'bad');
  }
}

$('btn-preview-report')?.addEventListener('click', loadReportPreview);
$('rep-type')?.addEventListener('change', loadReportPreview);
$('rep-hours')?.addEventListener('change', () => { syncReportCustomCalendar(); loadReportPreview(); });
$('rep-room')?.addEventListener('change', loadReportPreview);
if ($('rep-from')) $('rep-from')?.addEventListener('change', loadReportPreview);
if ($('rep-to')) $('rep-to')?.addEventListener('change', loadReportPreview);
$('btn-download-csv')?.addEventListener('click', () => {
  window.location.href = `/api/report?${buildReportQuery()}&format=csv`;
  toast('Downloading CSV compliance report...', 'ok');
});
$('btn-print-report')?.addEventListener('click', () => {
  const titleMap = {
    env: 'HOURLY ENVIRONMENTAL MONITORING SUMMARY (TEMP & RH)',
    raw: 'RAW ENVIRONMENTAL DATALOG REPORT (PV TEMP & RH)',
    alarm: 'ALARM & DEVIATION HISTORY REPORT',
  };
  const win = window.open('', '_blank');
  if (!win) return toast('Pop-up blocked! Izinkan pop-up untuk Print / Save PDF.', 'warn');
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
    <h2>${titleMap[$('rep-type').value] || 'BMS COMPLIANCE REPORT'}</h2>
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

$('btn-save-settings')?.addEventListener('click', async () => {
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

$('btn-test-telegram')?.addEventListener('click', async () => {
  try {
    await api('/api/settings/test', { method: 'POST', body: JSON.stringify({ channel: 'telegram' }) });
    toast('Telegram test dispatched to alert log', 'ok');
  } catch (e) { toast(e.message, 'bad'); }
});

$('btn-test-email')?.addEventListener('click', async () => {
  try {
    await api('/api/settings/test', { method: 'POST', body: JSON.stringify({ channel: 'email' }) });
    toast('Escalation email test dispatched to alert log', 'ok');
  } catch (e) { toast(e.message, 'bad'); }
});

$('btn-save-user')?.addEventListener('click', async () => {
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

// ---------------------------------------------------------------- Instant Sign Out + Real Fullscreen + Strict TV Mode
let POLL_TIMER_1 = null;
let POLL_TIMER_2 = null;

function instantLogout() {
  if (POLL_TIMER_1) clearInterval(POLL_TIMER_1);
  if (POLL_TIMER_2) clearInterval(POLL_TIMER_2);
  if (document.fullscreenElement && document.exitFullscreen) {
    document.exitFullscreen().catch(() => {});
  }
  const btn = $('btn-logout-direct');
  if (btn) { btn.disabled = true; btn.textContent = 'Exiting...'; }
  // Direct GET /logout clears session & redirects in one shot without waiting behind background polls
  window.location.replace('/logout');
}

if ($('btn-logout-direct')) {
  $('btn-logout-direct')?.addEventListener('click', instantLogout);
}

// True browser fullscreen toggle (100% full screen without browser bar!)
if ($('btn-fullscreen')) {
  $('btn-fullscreen')?.addEventListener('click', async () => {
    try {
      if (!document.fullscreenElement) {
        await document.documentElement.requestFullscreen();
      } else {
        await document.exitFullscreen();
      }
    } catch (e) {
      toast('Tekan F11 untuk Fullscreen penuh di browser ini', 'info');
    }
  });
  document.addEventListener('fullscreenchange', () => {
    const b = $('btn-fullscreen');
    if (b) b.textContent = document.fullscreenElement ? 'Exit Full' : 'Fullscreen';
  });
}

// ---------------------------------------------------------------- Gemini AI Plant Briefing (Executive Copilot)
let AI_LAST_RAW = '';

function updateAiContextCards() {
  const ov = STATE.overview;
  if (ov && $('ai-ctx-rooms')) {
    const rooms = ov.rooms || [];
    const ok = rooms.filter((r) => r.status === 'NORMAL').length;
    $('ai-ctx-rooms').textContent = `${ok}/${rooms.length} Normal`;
    const al = (ov.active || []).length;
    $('ai-ctx-alarms').textContent = al > 0 ? `${al} Aktif` : '0 (Clear)';
    $('ai-ctx-alarms').style.color = al > 0 ? '#dc2626' : '#059669';
  }
  if (typeof WU !== 'undefined' && WU.data?.summary && $('ai-ctx-water')) {
    $('ai-ctx-water').textContent = `${wuNum(WU.data.summary.total_inlet_m3, 1)} m³`;
  }
  if (typeof EN !== 'undefined' && EN.data?.summary && $('ai-ctx-energy')) {
    $('ai-ctx-energy').textContent = `${wuNum(EN.data.summary.grid_kwh, 0)} / ${wuNum(EN.data.summary.plts_kwh, 0)} kWh`;
  }
}

function formatAiMarkdown(text) {
  const esc = (s) => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const lines = esc(text).split(/\r?\n/);
  let out = '';
  let inList = false;
  const inlineFmt = (s) => s
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/\*(.+?)\*/g, '<em>$1</em>')
    .replace(/\b(Normal\s*\([^)]*\))/gi, '<span class="ai-pill-ok">$1</span>')
    .replace(/\b(Warning\s*\([^)]*\))/gi, '<span class="ai-pill-warn">$1</span>')
    .replace(/\b(Alarm\s*\([^)]*\))/gi, '<span class="ai-pill-alarm">$1</span>');

  for (const raw of lines) {
    const line = raw.trim();
    if (!line) {
      if (inList) { out += '</ul>'; inList = false; }
      continue;
    }
    if (/^#{1,4}\s+/.test(line)) {
      if (inList) { out += '</ul>'; inList = false; }
      out += `<div class="ai-h">${inlineFmt(line.replace(/^#{1,4}\s+/, ''))}</div>`;
    } else if (/^[-*•]\s+/.test(line) || /^\d+\.\s+/.test(line)) {
      if (!inList) { out += '<ul>'; inList = true; }
      out += `<li>${inlineFmt(line.replace(/^([-*•]|\d+\.)\s+/, ''))}</li>`;
    } else {
      if (inList) { out += '</ul>'; inList = false; }
      out += `<p style="margin:6px 0;">${inlineFmt(line)}</p>`;
    }
  }
  if (inList) out += '</ul>';
  return out;
}

async function runAiBriefing(promptText) {
  const box = $('ai-output-box');
  const badge = $('ai-engine-badge');
  const meta = $('ai-report-meta');
  const btn = $('btn-ask-ai');
  if (!box) return;
  updateAiContextCards();
  if (btn) { btn.disabled = true; btn.textContent = 'Analyzing...'; }
  if (badge) badge.textContent = 'Gemini Analyzing...';
  box.innerHTML = '<div style="display:flex;align-items:center;gap:10px;color:var(--gf-text-muted);font-weight:600;"><span class="live-pulse-dot" style="background:#0284c7;width:9px;height:9px;"></span>Mengambil data live 11 ruangan, Water Usage &amp; Energy dari PostgreSQL dan menyusun laporan eksekutif...</div>';
  try {
    const res = await api('/api/ai/summary', {
      method: 'POST',
      body: JSON.stringify({ prompt: promptText || '' }),
    });
    AI_LAST_RAW = res.summary || '';
    if (badge) badge.textContent = res.source === 'gemini' ? `Gemini (${res.model})` : 'Live BMS Engine';
    if (meta) meta.textContent = `Generated: ${res.generated_at} · Engine: ${res.model}`;
    box.innerHTML = formatAiMarkdown(AI_LAST_RAW);
  } catch (e) {
    box.innerHTML = `<div style="color:#dc2626;font-weight:700;">Gagal menghasilkan ringkasan AI: ${e.message}</div>`;
    if (badge) badge.textContent = 'Error';
    toast(e.message, 'bad');
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = 'Generate AI Summary'; }
  }
}

if ($('btn-ask-ai')) {
  $('btn-ask-ai')?.addEventListener('click', () => runAiBriefing($('ai-prompt-input')?.value?.trim()));
}
$('ai-prompt-input')?.addEventListener('keydown', (e) => {
  if (e.key === 'Enter') runAiBriefing($('ai-prompt-input')?.value?.trim());
});
$('btn-ai-copy')?.addEventListener('click', () => {
  if (!AI_LAST_RAW) return toast('Belum ada laporan untuk disalin.', 'warn');
  navigator.clipboard?.writeText(AI_LAST_RAW).then(() => toast('Laporan AI disalin ke clipboard!', 'ok'));
});
document.querySelectorAll('.ai-quick-btn').forEach((b) => {
  b.addEventListener('click', () => {
    if ($('ai-prompt-input')) $('ai-prompt-input').value = b.dataset.q || '';
    runAiBriefing(b.dataset.q || '');
  });
});

// ---------------------------------------------------------------- User & Access Checklist (IT-Eng)
let RBAC_CACHE = { accounts: [], catalog: {}, presets: {} };

function renderRbacPermCheckboxes(selectedPerms = []) {
  const grid = $('rbac-perm-grid');
  if (!grid) return;
  const set = new Set(selectedPerms);
  grid.innerHTML = Object.entries(RBAC_CACHE.catalog).map(([key, label]) => `
    <label style="display:flex;align-items:center;gap:8px;padding:7px 10px;background:#0B0F17;border:1px solid #1E293B;border-radius:5px;font-size:12px;color:#E2E8F0;cursor:pointer;">
      <input type="checkbox" class="rbac-perm-chk" value="${key}" ${set.has(key) ? 'checked' : ''} />
      <span>${label}</span>
    </label>
  `).join('');
}

async function loadRbacUsersView() {
  const tbody = $('rbac-users-tbody');
  if (!tbody) return;
  try {
    const data = await api('/api/users');
    RBAC_CACHE = data;
    tbody.innerHTML = data.accounts.map((u) => {
      const chips = (u.permissions || []).slice(0, 5).map((p) =>
        `<span class="state-tag state-neutral" style="font-size:10px;margin:1px;">${data.catalog[p] || p}</span>`
      ).join('') + ((u.permissions || []).length > 5 ? ` <span class="mono" style="font-size:10.5px;color:#94a3b8;">+${u.permissions.length - 5} lainnya</span>` : '');
      const delBtn = (u.username !== 'iteng' && u.username !== STATE.me?.username)
        ? `<button class="btn btn-xs btn-danger" onclick="deleteRbacUser('${u.username}')">Hapus</button>` : '';
      return `<tr>
        <td class="mono" style="font-weight:600;color:#38BDF8;">${u.username}</td>
        <td>${u.name}</td>
        <td><span class="state-tag state-ok">${u.role_label}</span></td>
        <td>${chips}</td>
        <td><span class="state-tag ${u.is_active ? 'state-ok' : 'state-bad'}">${u.is_active ? 'AKTIF' : 'NONAKTIF'}</span></td>
        <td style="white-space:nowrap;display:flex;gap:5px;">
          <button class="btn btn-xs btn-primary" onclick="editRbacUser('${u.username}')">Edit</button>
          ${delBtn}
        </td>
      </tr>`;
    }).join('');
    if (!$('rbac-perm-grid').children.length) {
      const defRole = $('rbac-role')?.value || 'teknisi';
      renderRbacPermCheckboxes(data.presets[defRole]?.perms || []);
    }
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:#ef4444;padding:18px;">${e.message}</td></tr>`;
  }
}

window.editRbacUser = (username) => {
  const u = RBAC_CACHE.accounts.find((x) => x.username === username);
  if (!u) return;
  $('rbac-form-title').textContent = `Edit Akun: ${u.username}`;
  $('rbac-username').value = u.username;
  $('rbac-username').readOnly = true;
  $('rbac-name').value = u.name;
  $('rbac-role').value = u.role;
  $('rbac-pass').value = '';
  $('rbac-active').checked = !!u.is_active;
  renderRbacPermCheckboxes(u.permissions || []);
  $('rbac-form-title').scrollIntoView({ behavior: 'smooth', block: 'center' });
};

window.deleteRbacUser = async (username) => {
  if (!confirm(`Hapus akun "${username}"?`)) return;
  try {
    await api(`/api/users/${encodeURIComponent(username)}`, { method: 'DELETE' });
    toast(`Akun ${username} dihapus`, 'ok');
    loadRbacUsersView();
  } catch (e) { toast(e.message, 'bad'); }
};

if ($('btn-new-user-reset')) {
  $('btn-new-user-reset')?.addEventListener('click', () => {
    $('rbac-form-title').textContent = 'Tambah Akun Baru & Checklist Hak Akses';
    $('rbac-username').value = '';
    $('rbac-username').readOnly = false;
    $('rbac-name').value = '';
    $('rbac-role').value = 'teknisi';
    $('rbac-pass').value = '';
    $('rbac-active').checked = true;
    renderRbacPermCheckboxes(RBAC_CACHE.presets?.teknisi?.perms || ['water_input']);
  });
}

if ($('rbac-role')) {
  $('rbac-role')?.addEventListener('change', () => {
    const r = $('rbac-role').value;
    renderRbacPermCheckboxes(RBAC_CACHE.presets?.[r]?.perms || []);
  });
}

if ($('btn-rbac-save')) {
  $('btn-rbac-save')?.addEventListener('click', async () => {
    const selectedPerms = Array.from(document.querySelectorAll('.rbac-perm-chk:checked')).map((el) => el.value);
    try {
      await api('/api/users', {
        method: 'POST',
        body: JSON.stringify({
          username: $('rbac-username').value.trim(),
          name: $('rbac-name').value.trim(),
          role: $('rbac-role').value,
          password: $('rbac-pass').value || null,
          is_active: $('rbac-active').checked,
          permissions: selectedPerms,
        }),
      });
      toast('Akun & checklist hak akses berhasil disimpan!', 'ok');
      $('rbac-username').readOnly = false;
      $('rbac-pass').value = '';
      loadRbacUsersView();
    } catch (e) { toast(e.message, 'bad'); }
  });
}

// ---------------------------------------------------------------- Init
window.addEventListener('resize', () => {
  if (STATE.currentView === 'overview') loadOverviewCharts();
  if (STATE.currentView === 'water') loadWaterView();
  if (STATE.currentView === 'trend') redrawTrendView();
});

(async function init() {
  applyTheme(STATE.theme);
  const urlParams = new URLSearchParams(window.location.search);
  const wantTv = urlParams.get('tv') === '1' || localStorage.getItem('bms_tv_mode') === '1';
  try {
    const me = await api('/api/me');
    if (!me || !me.authenticated) {
      window.location.href = wantTv ? '/tv' : '/login';
      return;
    }
    STATE.me = me;
    applyPOV(me.role);
    if (me.role === 'teknisi') {
      applyTheme('light');
      if ($('btn-fullscreen')) $('btn-fullscreen').style.display = 'none';
      if ($('btn-tv-mode')) $('btn-tv-mode').style.display = 'none';
    }

    // Auto-launch & LOCK TV Mode when opened via /tv, ?tv=1, localStorage, or tv_mode account
    if (wantTv || me.role === 'tv_mode') {
      document.body.classList.add('tv-mode');
      try { localStorage.setItem('bms_tv_mode', '1'); } catch {}
      if ($('btn-tv-mode')) {
        if (me.role === 'tv_mode') $('btn-tv-mode').style.display = 'none';
        else $('btn-tv-mode').textContent = 'Exit TV';
      }
      const savedView = urlParams.get('view') || sessionStorage.getItem('bms_tv_view');
      if (savedView && ['overview', 'water', 'energy'].includes(savedView) && savedView !== STATE.currentView) {
        switchView(savedView);
      }
      setTimeout(() => { if (typeof syncTvSlideHud === 'function') syncTvSlideHud(); }, 80);
    }

    // Clean noisy cache-bust query param after reload while keeping ?tv=1 intact
    if (urlParams.has('_bms_update')) {
      urlParams.delete('_bms_update');
      const qs = urlParams.toString();
      history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
    }

    // If user (e.g. Teknisi) doesn't have 'overview' permission, land on their first allowed view!
    const perms = me.permissions || [];
    if (me.role !== 'it_eng' && !perms.includes('overview')) {
      const firstNav = Array.from(document.querySelectorAll('#sidebar-nav .nav-item')).find((li) => li.style.display !== 'none');
      if (firstNav && firstNav.dataset.view) {
        switchView(firstNav.dataset.view);
      }
    }
  } catch {
    if (wantTv) {
      // Never kick a Director TV out of TV Mode during a brief server restart/network hiccup — retry!
      setTimeout(() => location.reload(), 3000);
      return;
    }
    window.location.href = '/login';
    return;
  }
  const canOv = STATE.me?.role === 'it_eng' || (STATE.me?.permissions || []).includes('overview');
  const canCr = STATE.me?.role === 'it_eng' || (STATE.me?.permissions || []).includes('cleanroom');
  if (canOv || canCr) {
    POLL_TIMER_1 = setInterval(() => pollOverview(false), 5000);
  }
  if (canOv) {
    pollOverview(true);
    if (STATE.currentView === 'overview') {
      loadOverviewCharts();
      loadExecRecentAlarms();
    }
    void pollEnergyOverview();
    setInterval(pollEnergyOverview, 5000);
    // Silent background pre-warm for Water & Energy so switching tabs is 0ms instant!
    setTimeout(() => {
      if (STATE.currentView === 'overview') {
        if (typeof loadWaterView === 'function' && (!WU?.data)) void loadWaterView();
        if (typeof loadEnergyView === 'function' && !EN.cache[EN.month]) void loadEnergyView(true);
      }
      if (typeof updateAiContextCards === 'function') updateAiContextCards();
    }, 1800);
    POLL_TIMER_2 = setInterval(() => {
      if (STATE.currentView === 'overview') {
        loadOverviewCharts();
        loadExecRecentAlarms();
      }
    }, 15000);
  }
})();


// ---------------------------------------------------------------- Energy & PLTS (kWh) SCADA Module
const wibMonth=()=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit'}).formatToParts(new Date()).map(x=>[x.type,x.value]));return p.year+'-'+p.month;};
const EN = { data: null, month: wibMonth(), cache: {}, group: 0, search: '', inFlight: false, cubical: null, cubicalFlight: null, cubicalSeq: 0 };
if ($('en-month')) $('en-month').value = EN.month;
async function loadEnergyView(silent = false) {
  if ($('en-month')?.value) EN.month = $('en-month').value;
  if (EN.inFlight) return;
  const month = EN.month;
  EN.inFlight = true;
  // Instant 0ms Stale-While-Revalidate from RAM or localStorage!
  if (!EN.cache[month]) {
    try {
      const saved = localStorage.getItem('bms_en_swr_' + month);
      if (saved) EN.cache[month] = JSON.parse(saved);
    } catch {}
  }
  if (EN.cache[month]) {
    renderEnergyView(EN.cache[month]);
  } else if (!silent) {
    renderEnergyView({ summary: {}, meters: [], daily: [], em_groups: [], status: 'LOADING', month_label: month });
  }
  const abort = new AbortController(); const timer = setTimeout(() => abort.abort(), 150000);
  try {
    const d = await api(`/api/energy/dashboard?month=${encodeURIComponent(month)}`, { signal: abort.signal, cache: 'no-store' });
    if (EN.month !== month) return;
    EN.cache[month] = d;
    try { localStorage.setItem('bms_en_swr_' + month, JSON.stringify(d)); } catch {}
    renderEnergyView(d);
    if (typeof updateAiContextCards === 'function') updateAiContextCards();
    void loadCubicalView(month);
  } catch (err) {
    if (EN.month === month && !EN.cache[month] && !silent) {
      renderEnergyView({ summary: {}, meters: [], daily: [], em_groups: [], status: 'OFFLINE' });
      toast('Energy BMS_ENERGY: data tidak tersedia. ' + err.message, 'bad');
    }
  } finally { clearTimeout(timer); EN.inFlight = false; if (EN.month !== month && STATE.currentView === 'energy') void loadEnergyView(); }
}
setInterval(()=>{if(STATE.currentView==='energy')void loadEnergyView();},60000);
const enRp=v=>v==null?'Rp --':'Rp '+Math.round(v).toLocaleString('id-ID');
function enCubicalData() {
  return EN.cubical?.month===EN.month && EN.data?.month===EN.month ? EN.cubical : null;
}
function renderEnergyBillingCost() {
  const el=$('en-k-cost');
  if(!el)return;
  const bill=enCubicalData()?.billing;
  el.textContent=typeof bill?.payment_rp==='number' && Number.isFinite(bill.payment_rp) ? enRp(bill.payment_rp) : 'Rp --';
  el.title='EM019 CUBICAL - estimasi total pembayaran PLN berjalan (bukan tagihan final)';
}
function renderCubicalQuality() {
  const c=enCubicalData(), el=$('en-cubical-quality');
  if(!el)return;
  if(!c){el.textContent='Menunggu datalog CUBICAL';return;}
  if(c.status==='OFFLINE'){el.textContent='Sumber tidak tersedia; tidak ada estimasi baru';return;}
  const state=c.status==='PARTIAL'?'Data parsial':c.status==='ESTIMATE'?'Data tercakup, estimasi':'Belum ada data';
  const cost=c.covered_minutes!==c.rated_minutes?' · Tarif sebagian tidak tersedia':'';
  el.textContent=state+' · '+c.cutoff_wib+' WIB · cakupan '+wuNum(c.coverage_pct,1)+'% · DB '+c.db_blocks+' blok 10m + CSV '+c.csv_hours+' jam'+cost;
}
async function loadCubicalView(month) {
  if(EN.cubicalFlight===month)return;
  EN.cubicalFlight=month;
  const seq=++EN.cubicalSeq;
  const ctrl=new AbortController(), timer=setTimeout(()=>ctrl.abort(),130000);
  try {
    const c=await api('/api/energy/cubical?month='+encodeURIComponent(month),{signal:ctrl.signal,cache:'no-store'});
    if(c.month!==month||c.device_id!=='EM019'||c.scale_verified!==false)throw new Error('Invalid CUBICAL payload');
    if(EN.month===month && seq===EN.cubicalSeq)EN.cubical=c;
  } catch(e) {
    if(EN.month===month && seq===EN.cubicalSeq)EN.cubical={month,status:'OFFLINE'};
  } finally {
    clearTimeout(timer);
    if(seq===EN.cubicalSeq)EN.cubicalFlight=null;
    if(seq===EN.cubicalSeq && EN.month===month && EN.data?.month===month) {
      renderCubicalQuality();renderEnergyBillingCost();renderEnergyTable();
      if(typeof window.updateEnergy3D==='function'&&STATE.currentView==='energy')window.updateEnergy3D({...EN.data,cubical:enCubicalData()});
    }
  }
}

const enState=d=>d.status==='OK'?'Lengkap':d.status==='ESTIMATE'?'Estimasi':d.status==='PARTIAL'?'Parsial':d.status==='OFFLINE'?'DB Offline':d.status==='LOADING'?'Memuat DB':'Belum ada data';

function renderEnergyView(d) {
  EN.data=d;
  renderCubicalQuality();
  const s = d.summary || {};
  $('en-k-grid').textContent = wuNum(s.grid_kwh, 0);
  $('en-k-grid-sub').textContent = `Total Plant: ${wuNum(s.total_plant_kwh, 2)} kWh`;
  $('en-k-grid-sub').title='PLN1: '+wuNum(s.pln1_kwh,2)+' kWh · PLN2 (LVMDP2 + PLTS): '+wuNum(s.pln2_kwh,2)+' kWh · '+enState(d);
  $('en-k-plts').textContent = wuNum(s.plts_kwh, 0);
  $('en-k-solar-pct').textContent = `${wuNum(s.solar_pct, 1)}% dari total energi pabrik`;
  $('en-k-peak').textContent = wuNum(s.peak_kw, 0);
  $('en-k-days').textContent = `${s.days_logged || 0} hari tercatat`;
  renderEnergyBillingCost();
  $('en-k-save').textContent = 'Hemat PLTS: '+enRp(s.est_plts_saving_rp);
  $('en-chart-title').textContent = `Pemakaian Listrik Harian (${d.month_label || EN.month}) — PLN Grid vs PLTS`;
  $('en-latest-dt').textContent = d.cutoff_wib ? `${enState(d)} · ${d.cutoff_wib} WIB` : enState(d);

  // Top Consumers Horizontal Bar Ranking
  const top = (d.top_consumers || []).filter(m => String(m.em_code || '').trim().toUpperCase() !== 'EM005');
  const maxC = Math.max(1, ...top.map((x) => x.month_kwh || 0));
  $('en-top-list').innerHTML = top.map((m) => {
    const pct = Math.min(100, Math.max(2, ((m.month_kwh || 0) / maxC) * 100));
    return `<div class="en-rank-row">
      <div style="font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${wuEsc(m.name)} · cakupan ${wuNum(m.coverage_pct,1)}%">${wuEsc(m.name)}</div>
      <div class="en-rank-track"><div class="en-rank-fill" style="width:${pct.toFixed(1)}%;"></div></div>
      <div style="text-align:right;font-family:'JetBrains Mono',monospace;font-weight:700;color:#0369a1;">${wuNum(m.month_kwh, 0)}</div>
    </div>`;
  }).join('');

  // Header badge (62 meters, 54 O, 8 M)
  if ($('en-src-badge')) {
    $('en-src-badge').textContent = `BMS_ENERGY · ${d.total_meters ?? '--'} Meter (${d.operational_count ?? '--'} O · ${d.maintenance_count ?? '--'} M) · ${enState(d)}`;
  }

  // EM 1–EM 8 Filter Pills
  const gp = $('en-group-pills');
  if (gp) {
    const groups = d.em_groups || [];
    const pills = [
      `<button type="button" class="en-gpill ${EN.group === 0 ? 'active' : ''}" data-engroup="0">Semua (${d.total_meters ?? '--'})</button>`,
      ...groups.map((g) => `<button type="button" class="en-gpill ${EN.group === g.group ? 'active' : ''}" data-engroup="${g.group}">${wuEsc(g.code)} ${wuEsc(g.name)} (${g.total})${g.maintenance > 0 ? `<span class="m-tag">${g.maintenance} M</span>` : ''}</button>`),
    ];
    gp.innerHTML = pills.join('');
  }

  renderEnergySld(d);
  renderEnergyTable();
  if (typeof window.updateEnergy3D === 'function') setTimeout(() => {if(EN.data===d)window.updateEnergy3D({...d,cubical:enCubicalData()});}, 40);

  enDrawDaily(d.daily || []);
}

function enDrawDaily(rows, hoverIdx = -1) {
  const cv = $('en-chart-daily');
  if (!cv) return;
  const box = cv.parentElement;
  const dpr = window.devicePixelRatio || 1;
  const W = box.clientWidth, H = box.clientHeight;
  if (!W) return;
  cv.width = W * dpr; cv.height = H * dpr;
  cv.style.width = `${W}px`; cv.style.height = `${H}px`;
  const ctx = cv.getContext('2d');
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  ctx.clearRect(0, 0, W, H);
  if (!rows.length) {
    ctx.fillStyle = '#64748b'; ctx.font = '12px Inter, sans-serif'; ctx.textAlign = 'center';
    ctx.fillText('Belum ada data energi pada bulan ini', W / 2, H / 2);
    return;
  }
  const pad = { l: 50, r: 12, t: 30, b: 24 };
  const iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
  const maxV = Math.max(1000, ...rows.map((r) => (r.grid_kwh || 0) + (r.plts_kwh || 0))) * 1.15;
  const y = (v) => pad.t + ih - (v / maxV) * ih;

  // Legend
  ctx.font = '11px Inter, sans-serif'; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
  [['#0284c7', 'PLN Grid (LVMDP 1+2)'], ['#10b981', 'PLTS Solar Rooftop']].reduce((lx, [c, t]) => {
    ctx.fillStyle = c; ctx.beginPath(); ctx.arc(lx + 4, 11, 4, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#334155'; ctx.fillText(t, lx + 13, 11);
    return lx + ctx.measureText(t).width + 30;
  }, pad.l);

  // Gridlines
  ctx.font = '10px JetBrains Mono, monospace'; ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
  for (let i = 0; i <= 4; i++) {
    const v = (maxV / 4) * i;
    const yy = Math.round(y(v)) + 0.5;
    ctx.strokeStyle = i === 0 ? '#cbd5e1' : '#e2e8f0';
    ctx.setLineDash(i === 0 ? [] : [3, 3]);
    ctx.beginPath(); ctx.moveTo(pad.l, yy); ctx.lineTo(W - pad.r, yy); ctx.stroke();
    ctx.fillStyle = '#64748b'; ctx.fillText(`${Math.round(v / 1000)}k`, pad.l - 6, yy);
  }
  ctx.setLineDash([]);

  const step = iw / rows.length;
  const bw = Math.max(8, Math.min(28, step * 0.62));
  if (hoverIdx >= 0 && hoverIdx < rows.length) {
    ctx.fillStyle = 'rgba(2,132,199,0.08)';
    ctx.fillRect(pad.l + step * hoverIdx, pad.t, step, ih);
  }
  rows.forEach((r, i) => {
    const x = pad.l + step * i + (step - bw) / 2;
    const g = r.grid_kwh ?? 0, p = r.plts_kwh ?? 0;
    if (r.grid_kwh == null || r.plts_kwh == null) {ctx.strokeStyle='#b45309';ctx.strokeRect(x,y(0)-5,bw,5);}
    const gradG = ctx.createLinearGradient(0, y(g), 0, y(0));
    gradG.addColorStop(0, '#0ea5e9'); gradG.addColorStop(1, '#0369a1');
    ctx.fillStyle = gradG;
    if (p <= 0) wuRoundRect(ctx, x, y(g), bw, y(0) - y(g), 4);
    else ctx.fillRect(x, y(g), bw, y(0) - y(g));
    if (p > 0) {
      ctx.fillStyle = '#10b981';
      wuRoundRect(ctx, x, y(g + p), bw, Math.max(2, y(g) - y(g + p)), 4);
    }
    if (step > 16 || i % 2 === 0 || i === rows.length - 1) {
      ctx.fillStyle = i === hoverIdx ? '#0284c7' : '#64748b';
      ctx.font = i === hoverIdx ? '700 10px JetBrains Mono, monospace' : '10px JetBrains Mono, monospace';
      ctx.textAlign = 'center'; ctx.textBaseline = 'top';
      ctx.fillText(r.date.slice(8, 10), x + bw / 2, H - pad.b + 6);
    }
  });

  if (!cv.dataset.hoverWired) {
    cv.dataset.hoverWired = '1';
    cv.addEventListener('mousemove', (e) => {
      const list = EN.data?.daily || [];
      if (!list.length) return;
      const rect = cv.getBoundingClientRect();
      const mx = e.clientX - rect.left;
      const idx = Math.floor((mx - 50) / ((rect.width - 62) / list.length));
      const tip = $('en-chart-tip');
      if (idx < 0 || idx >= list.length) { if (tip) tip.style.display = 'none'; enDrawDaily(list, -1); return; }
      enDrawDaily(list, idx);
      const r = list[idx];
      if (tip) {
        tip.innerHTML = `<div style="font-weight:700;color:#6ee7b7;margin-bottom:3px;">${wuEsc(r.date)}</div>
          <div>PLN Grid: <strong>${wuNum(r.grid_kwh, 0)} kWh</strong></div>
          <div>PLTS Solar: <strong style="color:#34d399;">${wuNum(r.plts_kwh, 0)} kWh</strong></div>
          <div>Total: <strong>${wuNum(r.grid_kwh==null||r.plts_kwh==null?null:r.grid_kwh+r.plts_kwh, 0)} kWh</strong></div>`;
        tip.style.display = 'block';
        tip.style.left = `${Math.min(rect.width - 165, Math.max(8, mx + 12))}px`;
        tip.style.top = '28px';
      }
    });
    cv.addEventListener('mouseleave', () => {
      if ($('en-chart-tip')) $('en-chart-tip').style.display = 'none';
      if (EN.data?.daily) enDrawDaily(EN.data.daily, -1);
    });
  }
}

$('en-month')?.addEventListener('change', (e) => { EN.month = e.target.value || wibMonth(); loadEnergyView(); });
$('en-export')?.addEventListener('click', () => { window.location.href = `/api/energy/export?month=${encodeURIComponent(EN.month || wibMonth())}`; });
window.addEventListener('resize', () => { if (STATE.currentView === 'energy' && EN.data?.daily) enDrawDaily(EN.data.daily); });


function renderEnergyTable() {
  const d = EN.data;
  if (!d || !$('en-meters-tb')) return;
  const q = (EN.search || '').trim().toLowerCase();
  const rows = (d.meters || []).filter((m) => {
    if (EN.group > 0 && Number(m.em_group) !== EN.group) return false;
    if (q && !`${m.em_code} ${m.id} ${m.name} ${m.em_group_name} ${m.unit_id ?? ''}`.toLowerCase().includes(q)) return false;
    return true;
  });
  if (!rows.length) {
    $('en-meters-tb').innerHTML = '<tr><td colspan="10" style="text-align:center;color:#64748b;padding:20px;">Tidak ada meteran yang cocok.</td></tr>';
    return;
  }
  $('en-meters-tb').innerHTML = rows.map((m) => {
    if(m.em_code==='EM019') {
      const c=enCubicalData(), ok=c && c.status!=='OFFLINE';
      const raw=ok?c.last_raw:m.cubical_raw;
      const bill=ok?c.billing:null;
      const kw=ok?c.last_kw:null, month=ok?(bill?.kwh??c.month_kwh):null;
      const active=ok?c.last_raw!=null:m.energy_status==='CONNECT';
      const dt=ok?(c.last_stamp?c.last_stamp+' WIB':'--'):m.last_recorded_at;
      const est=(n,d=0)=>n==null?'--':wuNum(n,d)+'*';
      const rp=v=>typeof v==='number' && Number.isFinite(v)?enRp(v):'Rp --';
      return `<tr>
        <td style="font-family:'JetBrains Mono',monospace;font-weight:700;color:#0369a1;">EM019</td>
        <td><span class="en-cat main">EM 1 · Suplai</span></td>
        <td><strong>${wuEsc(m.name)}</strong> <span style="color:#64748b;font-size:11px;">(CUBICAL)</span><div style="font-size:10px;color:#92400e;">Skala belum diverifikasi</div></td>
        <td class="num" style="color:#64748b;">${m.unit_id ?? '--'}</td>
        <td class="num">${wuNum(raw,0)} RAW</td>
        <td class="num" style="font-weight:700;color:#0369a1;">${est(kw,1)} kW</td>
        <td class="num" style="color:#64748b;">--</td>
        <td class="num">
          <strong style="color:#0369a1;">${est(month,2)} kWh</strong>
          <div style="font-size:10px;color:#047857;font-weight:700;" title="Estimasi Total Pembayaran Berjalan">${rp(bill?.payment_rp)}</div>
        </td>
        <td><span class="en-pill ${active?'on':'off'}">${active?'● CONNECT':'○ DATA TIDAK AKTUAL'}</span></td>
        <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:#64748b;">${wuEsc(dt||'--')}</td>
      </tr>`;
    }
    const isMaint = m.op_status === 'M';
    const pill = isMaint
      ? '<span class="en-pill maint">🔧 PERAWATAN (M)</span>'
      : (m.op_status==='U' ? '<span class="en-pill off">STATUS --</span>' : (m.active ? '<span class="en-pill on">● OPERASIONAL</span>' : '<span class="en-pill off">○ '+wuEsc(m.energy_status || 'NO DATA')+'</span>'));
    const last = m.table_last_valid || {};
    const value = k => m[k] ?? last[k]?.value ?? null;
    const tip = k => last[k] ? ` title="Data terakhir valid: ${wuEsc(last[k].stamp)}"` : "";
    const rst = (value('current_r') != null || value('current_s') != null || value('current_t') != null)
      ? `<span class="rst-bars"><span class="rst-chip rst-r"${tip('current_r')}>R ${wuNum(value('current_r'), 0)}</span><span class="rst-chip rst-s"${tip('current_s')}>S ${wuNum(value('current_s'), 0)}</span><span class="rst-chip rst-t"${tip('current_t')}>T ${wuNum(value('current_t'), 0)}</span></span>`
      : '<span class="rst-bars" style="opacity:.55;"><span class="rst-chip rst-r">R --</span><span class="rst-chip rst-s">S --</span><span class="rst-chip rst-t">T --</span></span>';
    return `<tr${isMaint ? ' style="background:#fffbeb;"' : ''}>
      <td style="font-family:'JetBrains Mono',monospace;font-weight:700;color:${isMaint ? '#b45309' : '#0369a1'};">${wuEsc(m.em_code)}</td>
      <td><span class="en-cat ${wuEsc(m.category)}">EM ${m.em_group} · ${wuEsc(m.em_group_name)}</span></td>
      <td><strong>${wuEsc(m.name)}</strong> <span style="color:#64748b;font-size:11px;">(${wuEsc(m.id)})</span></td>
      <td class="num" style="color:#64748b;">${m.unit_id ?? '--'}</td>
      <td class="num"${tip('last_reading_kwh')}>${m.profile==='cub' ? wuNum(m.cubical_raw,0)+' RAW' : wuNum(value('last_reading_kwh'), 2)}</td>
      <td class="num"${tip('last_hourly_kw')} style="color:${m.active ? '#0284c7' : '#94a3b8'};font-weight:700;">${value('last_hourly_kw')!=null ? `${wuNum(value('last_hourly_kw'), 1)} kW` : '--'}</td>
      <td class="num" style="font-size:11.5px;">${rst}</td>
      <td class="num"><strong title="DB ${m.db_blocks} blok; CSV ${m.csv_hours} jam; tanpa pembanding ${m.unverified_csv_hours} jam">${wuNum(m.month_kwh, 2)}</strong><div style="font-size:10px;color:#64748b;">${m.coverage_pct==null?'--':wuNum(m.coverage_pct,1)+'% cakupan'}</div></td>
      <td>${pill}</td>
      <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:#64748b;">${wuEsc(m.last_recorded_at)}</td>
    </tr>`;
  }).join('');
}

$('en-group-pills')?.addEventListener('click', (e) => {
  const b = e.target.closest('[data-engroup]');
  if (!b) return;
  EN.group = Number(b.dataset.engroup || 0);
  document.querySelectorAll('#en-group-pills .en-gpill').forEach((x) => x.classList.toggle('active', Number(x.dataset.engroup) === EN.group));
  renderEnergyTable();
});
$('en-search')?.addEventListener('input', (e) => { EN.search = e.target.value || ''; renderEnergyTable(); });


function renderEnergySld(d) {
  const meters = d.meters || [];
  const byId = Object.fromEntries(meters.map((m) => [m.id, m]));
  const cub = byId.CUBICAL || {};
  const plts = byId.PLTS || {};
  const lv1 = byId.LVMDP1 || {};
  const lv2 = byId.LVMDP2 || {};

  if ($('sld-cub-kw')) $('sld-cub-kw').textContent = `${wuNum(cub.last_hourly_kw, 0)} kW`;
  if ($('sld-cub-kwh')) $('sld-cub-kwh').textContent = `RAW: ${wuNum(cub.cubical_raw, 0)}`;
  if ($('sld-plts-kw')) $('sld-plts-kw').textContent = `${wuNum(plts.last_hourly_kw, 0)} kW`;
  if ($('sld-plts-sub')) $('sld-plts-sub').textContent = `Bln: ${wuNum(d.summary?.plts_kwh, 0)} kWh (${wuNum(d.summary?.solar_pct, 1)}%)`;
  if ($('sld-lv1-kw')) $('sld-lv1-kw').textContent = `${wuNum(lv1.last_hourly_kw, 0)} kW`;
  if ($('sld-lv1-kwh')) $('sld-lv1-kwh').textContent = `Bln: ${wuNum(lv1.month_kwh, 0)} kWh`;
  if ($('sld-lv2-kw')) $('sld-lv2-kw').textContent = `${wuNum(lv2.last_hourly_kw, 0)} kW`;
  if ($('sld-lv2-kwh')) $('sld-lv2-kwh').textContent = `Bln: ${wuNum(lv2.month_kwh, 0)} kWh`;

  // Overview energy is independent of the legacy monthly Energy page.

  // State-driven wire animation (auto-pauses when load = 0 kW!)
  const wire = (id, on) => { const el = $(id); if (el) el.classList.toggle('paused', !on); };
  wire('ew-cub1', (lv1.last_hourly_kw || 0) > 0);
  wire('ew-cub2', (lv2.last_hourly_kw || 0) > 0);
  wire('ew-plts', (plts.last_hourly_kw || 0) > 0);
  wire('ew-bus1', (lv1.last_hourly_kw || 0) > 0);
  wire('ew-bus2', (lv2.last_hourly_kw || 0) > 0);

  // Render 7 clickable Load Group Boxes (EM 2 .. EM 8) on right fan-out
  const host = $('en-sld-groups');
  if (!host) return;
  const groups = (d.em_groups || []).filter((g) => g.group >= 2 && g.group <= 8);
  const maxKwh = Math.max(1, ...groups.map((g) => g.month_kwh || 0));
  const yPos = { 2: 9, 3: 49, 4: 89, 5: 129, 6: 169, 7: 209, 8: 249 };
  const grpColors = { 2: '#4f46e5', 3: '#0284c7', 4: '#0d9488', 5: '#7c3aed', 6: '#64748b', 7: '#d97706', 8: '#0369a1' };

  host.innerHTML = groups.map((g) => {
    const yy = yPos[g.group] ?? 9;
    const gMeters = meters.filter((m) => Number(m.em_group) === g.group);
    const liveKw = gMeters.every(m=>m.last_hourly_kw!=null) ? gMeters.reduce((a,m)=>a+m.last_hourly_kw,0) : null;
    const pct = Math.min(100, Math.max(4, ((g.month_kwh || 0) / maxKwh) * 100));
    const col = grpColors[g.group] || '#0284c7';
    wire(`ew-g${g.group}`, liveKw > 0);
    const selCls = EN.group === g.group ? ' selected' : '';
    const mBadge = g.maintenance > 0
      ? `<rect x="388" y="8" width="38" height="17" rx="8" fill="#fef3c7" stroke="#f59e0b" stroke-width="1"/><text x="407" y="20" text-anchor="middle" font-size="9.5" font-weight="700" fill="#b45309">${g.maintenance} M</text>`
      : `<rect x="388" y="8" width="38" height="17" rx="8" fill="#dcfce7"/><text x="407" y="20" text-anchor="middle" font-size="9.5" font-weight="700" fill="#15803d">${g.operational} O</text>`;
    return `<g class="en-node${selCls}" data-sldgroup="${g.group}" transform="translate(650, ${yy})">
      <rect class="en-nbox" width="440" height="34" rx="6" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.3"/>
      <rect width="5" height="34" rx="2.5" fill="${col}"/>
      <text x="14" y="14" font-size="10.5" font-weight="700" fill="#0f172a">${wuEsc(g.code)} · ${wuEsc(g.name)}</text>
      <text x="14" y="27" font-size="9.5" fill="#64748b" font-family="JetBrains Mono,monospace">${g.operational}/${g.total} Operasional</text>
      <!-- Mini load share bar -->
      <rect x="175" y="12" width="105" height="8" rx="4" fill="#e2e8f0"/>
      <rect x="175" y="12" width="${(105 * pct / 100).toFixed(1)}" height="8" rx="4" fill="${col}"/>
      <text x="292" y="15" font-size="11" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">${liveKw!=null ? `${wuNum(liveKw, 0)} kW` : '-- kW'}</text>
      <text x="292" y="27" font-size="9.5" fill="#475569" font-family="JetBrains Mono,monospace">${g.month_kwh != null ? `${wuNum(g.month_kwh, 0)} kWh/bln${g.partial?' *':''}` : '--'}</text>
      ${mBadge}
    </g>`;
  }).join('');
}

function setEnergySubTab(tab) {
  document.querySelectorAll('#en-tabs .en-tab').forEach((b) => b.classList.toggle('active', b.dataset.entab === tab));
  document.querySelectorAll('#view-energy .en-pane').forEach((p) => p.classList.toggle('active', p.id === 'en-pane-' + tab));
  if (tab === 'overview' && EN.data?.daily && typeof enDrawDaily === 'function') {
    setTimeout(() => enDrawDaily(EN.data.daily), 40);
  }
}

$('en-tabs')?.addEventListener('click', (e) => {
  const b = e.target.closest('.en-tab[data-entab]');
  if (b) setEnergySubTab(b.dataset.entab);
});

$('wu-subtabs')?.addEventListener('click', (e) => {
  const b = e.target.closest('.wu-subtab[data-wusub]');
  if (!b) return;
  const sub = b.dataset.wusub;
  document.querySelectorAll('#wu-subtabs .wu-subtab').forEach((x) => x.classList.toggle('active', x.dataset.wusub === sub));
  document.querySelectorAll('#view-water .wu-subpane').forEach((p) => p.classList.toggle('active', p.id === 'wu-sub-' + sub));
  const nav = $('wu-bill-nav');
  if (nav) nav.style.display = (sub === 'bill') ? 'flex' : 'none';
});

$('wu-sync-sheet')?.addEventListener('click', async () => {
  const btn = $('wu-sync-sheet');
  if (!btn || btn.disabled) return;
  btn.disabled = true;
  btn.textContent = 'Syncing...';
  try {
    const r = await api('/api/water-usage/sync-sheets', { method: 'POST' });
    toast(`Sync AppSheet berhasil: ${r.upserted || 0} data baru/diperbarui (${r.synced_at || 'now'})`, 'ok');
    if (typeof loadWaterView === 'function') await loadWaterView();
  } catch (err) {
    toast('Sync AppSheet gagal: ' + err.message, 'bad');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Sync AppSheet';
  }
});

$('en-sld-svg')?.addEventListener('click', (e) => {
  const n = e.target.closest('[data-sldgroup]');
  if (!n) return;
  const g = Number(n.dataset.sldgroup || 0);
  EN.group = (EN.group === g) ? 0 : g;
  document.querySelectorAll('#en-group-pills .en-gpill').forEach((x) => x.classList.toggle('active', Number(x.dataset.engroup) === EN.group));
  if (EN.data) renderEnergySld(EN.data);
  renderEnergyTable();
  if (EN.group > 0) setEnergySubTab('meters');
});

// ---- TV MODE 3-PILLAR AUTO-SLIDE (3D Temp -> Water SCADA -> Energy & PLTS) ----
const TV_SLIDES = ['overview', 'water', 'energy'];
let TV_SLIDE_TIMER = null;
let TV_SLIDE_PAUSED = false;

function syncTvSlideHud() {
  const hud = $('tv-slide-hud');
  if (!hud) return;
  const isTv = document.body.classList.contains('tv-mode');
  const canMulti = STATE.me?.role === 'it_eng' || (STATE.me?.permissions || []).includes('water_view');
  hud.style.display = (isTv && canMulti) ? 'flex' : 'none';
  document.querySelectorAll('#tv-slide-hud .tv-sl-btn').forEach((b) => {
    const act = b.dataset.tvview === STATE.currentView;
    b.style.background = act ? '#0284c7' : 'transparent';
    b.style.color = act ? '#ffffff' : '#cbd5e1';
  });
  if (isTv && canMulti && !TV_SLIDE_TIMER) {
    TV_SLIDE_TIMER = setInterval(() => {
      if (TV_SLIDE_PAUSED || !document.body.classList.contains('tv-mode')) return;
      const curIdx = TV_SLIDES.indexOf(STATE.currentView);
      const nextView = TV_SLIDES[(curIdx + 1) % TV_SLIDES.length];
      switchView(nextView);
      syncTvSlideHud();
    }, 25000);
  }
  if (!isTv && TV_SLIDE_TIMER) { clearInterval(TV_SLIDE_TIMER); TV_SLIDE_TIMER = null; }
}

document.querySelectorAll('#tv-slide-hud .tv-sl-btn').forEach((b) => {
  b.addEventListener('click', () => { switchView(b.dataset.tvview); syncTvSlideHud(); });
});
$('tv-sl-pause')?.addEventListener('click', () => {
  TV_SLIDE_PAUSED = !TV_SLIDE_PAUSED;
  $('tv-sl-pause').textContent = TV_SLIDE_PAUSED ? 'Resume' : 'Pause';
});
$('btn-tv-mode')?.addEventListener('click', () => setTimeout(syncTvSlideHud, 80));

// Auto-refresh: deteksi perubahan codingan (PHP, Blade, JS, CSS, routes, config) + auto-refresh data & TV 24/7
(() => {
  const initialFp = document.querySelector('meta[name="bms-fingerprint"]')?.getAttribute('content') || '';
  let busy = false;
  let pendingFp = null;
  let reloading = false;
  let tvCleanTimer = null;

  function isModalOrInputBusy() {
    if (document.querySelector('dialog[open], .modal:not(.hidden), .modal-backdrop:not(.hidden)')) return true;
    const wuPhoto = $('wu-photo-modal');
    const wuLoc = $('wu-loc-modal');
    if (wuPhoto && getComputedStyle(wuPhoto).display !== 'none') return true;
    if (wuLoc && getComputedStyle(wuLoc).display !== 'none') return true;
    if (document.activeElement?.matches('input,textarea,select,[contenteditable=true]')) return true;
    return false;
  }

  function isFormInProgress() {
    if (typeof WU !== 'undefined' && WU.editId) return true;
    if ($('wu-reading')?.value || $('wu-notes')?.value || $('wu-photo')?.files?.length) return true;
    if (STATE.currentView === 'water' && $('wu-pane-input')?.classList.contains('active') && !document.body.classList.contains('tv-mode')) return true;
    if (['users', 'settings'].includes(STATE.currentView)) return true;
    return false;
  }

  function performReload(reasonFp) {
    if (reloading) return;
    reloading = true;
    if (reasonFp) sessionStorage.setItem('bms_reloaded_fp', reasonFp);
    const url = new URL(location.href);
    const isTv = document.body.classList.contains('tv-mode') || localStorage.getItem('bms_tv_mode') === '1';
    if (isTv) {
      try {
        localStorage.setItem('bms_tv_mode', '1');
        sessionStorage.setItem('bms_tv_view', STATE.currentView || 'overview');
      } catch {}
      url.searchParams.set('tv', '1');
      if (STATE.currentView) url.searchParams.set('view', STATE.currentView);
    }
    url.searchParams.set('_bms_update', String(Date.now()));
    if (!isTv && typeof toast === 'function') {
      toast('Update sistem terdeteksi — memuat ulang halaman...', 'info');
      setTimeout(() => location.replace(url.href), 800);
    } else {
      location.replace(url.href);
    }
  }

  function tryApplyPendingReload() {
    if (!pendingFp || reloading) return;
    if (sessionStorage.getItem('bms_reloaded_fp') === pendingFp) {
      pendingFp = null;
      return;
    }
    if (isModalOrInputBusy()) return;
    const isTv = document.body.classList.contains('tv-mode');
    if (!isTv && isFormInProgress()) return;
    performReload(pendingFp);
  }

  async function checkCodeUpdate() {
    if (busy || reloading || !STATE.me?.authenticated) return;
    busy = true;
    try {
      const r = await fetch('/api/version?_t=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' });
      if (!r.ok) return;
      const d = await r.json().catch(() => null);
      if (d?.fingerprint && initialFp && d.fingerprint !== initialFp) {
        pendingFp = d.fingerprint;
      }
      tryApplyPendingReload();
    } catch (e) {
      console.warn('BMS update check:', e.message);
    } finally {
      busy = false;
    }
  }

  // Polling auto-refresh data untuk halaman Water Usage (30s) & Alarms (15s) di Dashboard / TV
  setInterval(() => {
    if (document.hidden || !STATE.me?.authenticated) return;
    if (STATE.currentView === 'water' && !isModalOrInputBusy() && !isFormInProgress() && typeof loadWaterView === 'function') {
      void loadWaterView();
    }
  }, 30000);

  setInterval(() => {
    if (document.hidden || !STATE.me?.authenticated) return;
    if (STATE.currentView === 'alarms' && !STATE.ackTargetId && !isModalOrInputBusy() && typeof loadAlarmsView === 'function') {
      void loadAlarmsView();
    }
  }, 15000);

  // TV Display 24/7: refresh bersih berkala tiap 30 menit agar WebGL & memori browser tetap segar
  function syncTvPeriodicReload() {
    const isTv = document.body.classList.contains('tv-mode');
    if (isTv && !tvCleanTimer) {
      tvCleanTimer = setInterval(() => {
        if (!document.body.classList.contains('tv-mode') || isModalOrInputBusy()) return;
        performReload('');
      }, 30 * 60 * 1000);
    } else if (!isTv && tvCleanTimer) {
      clearInterval(tvCleanTimer);
      tvCleanTimer = null;
    }
  }

  setInterval(() => {
    syncTvPeriodicReload();
    void checkCodeUpdate();
  }, 10000);

  window.addEventListener('focus', () => { void checkCodeUpdate(); });
  window.addEventListener('focusout', () => { setTimeout(tryApplyPendingReload, 250); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) void checkCodeUpdate(); });
  $('btn-tv-mode')?.addEventListener('click', () => setTimeout(syncTvPeriodicReload, 100));

  setTimeout(() => {
    syncTvPeriodicReload();
    void checkCodeUpdate();
  }, 4000);
})();
