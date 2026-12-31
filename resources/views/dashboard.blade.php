<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <meta name="bms-fingerprint" content="{{ \App\Support\BuildFingerprint::fingerprint() }}" />
  <meta name="theme-color" content="#ffffff" />
  <link rel="manifest" href="/manifest.json" />
  <link rel="icon" type="image/png" href="/img/favicon.png?v=2" />
  <link rel="apple-touch-icon" href="/img/pwa-192.png" />
  <title>Oneject BMS — Building Management System</title>
  <link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap"
    rel="stylesheet" />
  <link rel="stylesheet" href="/styles.css?v={{ \App\Support\BuildFingerprint::assetVersion('styles.css') }}" />
  <link rel="stylesheet" href="/platforms.css?v={{ \App\Support\BuildFingerprint::assetVersion('platforms.css') }}" />
  <style>
    #twin-hw-bar { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    #twin-hw-energy .twin-hw-info { min-width: 0; }
    #twin-hw-energy .twin-hw-val { white-space: normal; overflow-wrap: anywhere; }
    #twin-hw-cost { border-top: 3px solid #6366f1; }
    #twin-hw-cost .twin-hw-info { min-width: 0; }
    #twin-hw-cost .twin-hw-val { white-space: normal; overflow-wrap: anywhere; }
    #twin-hw-cost-saving { font-size: 10px; color: #059669; font-weight: 600; white-space: normal; }
    #twin-hw-cost-period { font-size: 9px; color: var(--gf-text-muted); white-space: normal; }
    #twin-hw-energy-state { font-size: 9px; color: var(--gf-text-muted); white-space: normal; }
    @media (max-width: 1180px) {
      #twin-hw-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
  </style>
</head>

<body class="pov-director theme-light">
  <script>
    (function () {
      try {
        var sp = new URLSearchParams(location.search);
        if (sp.get('tv') === '1' || localStorage.getItem('bms_tv_mode') === '1') {
          document.body.classList.add('tv-mode');
        }
      } catch (e) {}
    })();
  </script>
  <div class="app-shell">
    <div class="sidebar-overlay" id="sidebar-overlay"></div>

    <!-- SIDEBAR NAVIGATION -->
    <aside class="sidebar">
      <div class="brand-bar">
        <div class="brand-logo-wrap">
          <img src="/img/oneject-logo-white.png" alt="PT Oneject Indonesia" class="brand-logo-img" />
          <div class="brand-bms-title">Building Management System</div>
          <span class="brand-sub" id="sidebar-pov-label">Executive View</span>
        </div>
      </div>

      <div class="nav-group-label">Monitoring</div>
      <ul class="nav-list" id="sidebar-nav">
        <li class="nav-item active" data-view="overview" data-perm="overview">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <rect x="3" y="3" width="7" height="9" rx="1" />
            <rect x="14" y="3" width="7" height="5" rx="1" />
            <rect x="14" y="12" width="7" height="9" rx="1" />
            <rect x="3" y="16" width="7" height="5" rx="1" />
          </svg>
          <span>Overview</span>
        </li>
        <li class="nav-item" data-view="cleanroom" data-perm="cleanroom">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" />
          </svg>
          <span>Cleanroom (Temp &amp; RH)</span>
        </li>
        <li class="nav-item" data-view="water" data-perm="water_view,water_input">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z" />
          </svg>
          <span>Water Usage</span>
        </li>
        <li class="nav-item" data-view="energy" data-perm="overview,water_view">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" />
          </svg>
          <span>Energy &amp; PLTS (kWh)</span>
        </li>
        <li class="nav-item" data-view="trend" data-perm="trends">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
          </svg>
          <span>Trends &amp; Historian</span>
        </li>

        <div class="nav-group-label" data-group="operations" style="padding-left:6px;margin-top:8px;">Operations</div>
        <li class="nav-item" data-view="alarms" data-perm="datalog">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
            <path d="M13.73 21a2 2 0 0 1-3.46 0" />
          </svg>
          <span id="nav-alarms-label">Data &amp; Alarm Log</span>
          <span class="nav-count hidden" id="nav-alarm-badge">0</span>
        </li>
        <li class="nav-item" data-view="ai" data-perm="ai_summary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M12 2l2.4 7.2L22 12l-7.6 2.8L12 22l-2.4-7.2L2 12l7.6-2.8L12 2z" />
          </svg>
          <span>AI Briefing (Gemini)</span>
        </li>

        <div class="nav-group-label" data-group="reports_admin" style="padding-left:6px;margin-top:8px;">Reports &amp; Admin</div>
        <li class="nav-item" data-view="reports" data-perm="reports">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
            <polyline points="14 2 14 8 20 8" />
            <line x1="8" y1="13" x2="16" y2="13" />
            <line x1="8" y1="17" x2="16" y2="17" />
          </svg>
          <span>Reports &amp; Export</span>
        </li>
        <li class="nav-item" data-view="users" data-perm="manage_users">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
            <circle cx="9" cy="7" r="4" />
            <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
          </svg>
          <span>User &amp; Access</span>
        </li>
        <li class="nav-item" data-view="settings" data-perm="manage_users">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <circle cx="12" cy="12" r="3" />
            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
          </svg>
          <span>Settings &amp; Alerts</span>
        </li>
      </ul>

      <div class="sidebar-building-card" title="PT Oneject Indonesia — Cikarang Plant">
        <img src="/img/oneject-building.jpg" alt="PT Oneject Indonesia Plant" />
        <div class="sidebar-building-cap">
          <strong>PT Oneject Indonesia</strong>
          <span>Cikarang Plant · 3 Floors</span>
        </div>
      </div>

      <div class="sidebar-footer">
        <div class="sys-line">
          <span>Telemetry Feed</span>
          <span style="display:inline-flex;align-items:center;gap:5px;color:#d8d9da;">
            <span class="status-dot" id="sb-mqtt-dot"></span>
            <span id="sb-mqtt-txt">Live</span>
          </span>
        </div>
        <div class="sys-line">
          <span>Poll Interval</span>
          <span class="mono">2.5s</span>
        </div>
        <div class="sys-line">
          <span>Facility</span>
          <span>Cikarang Plant</span>
        </div>
      </div>
    </aside>

    <!-- MAIN CONTENT AREA -->
    <div class="main-area">

      <!-- TOP TOOLBAR (Structured Industrial HMI: Left Breadcrumb | Center Segmented Switcher | Right Role & Utilities) -->
      <header class="topbar">
        <div class="topbar-left-group">
          <button class="mobile-menu-btn" id="btn-mobile-menu" title="Toggle Menu">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="3" y1="6" x2="21" y2="6" />
              <line x1="3" y1="12" x2="21" y2="12" />
              <line x1="3" y1="18" x2="21" y2="18" />
            </svg>
          </button>
          <div class="breadcrumb">
            <span class="hide-md">BMS</span>
            <span class="sep hide-md">/</span>
            <strong id="topbar-page-name">Executive Overview</strong>
          </div>
        </div>

        <!-- CENTER: FACILITY STATUS INDICATOR (Single Official 3D BMS View) -->
        <div class="topbar-center-group" style="display:none;">
          <div class="platform-switcher">
            <button class="plat-btn active" data-plat="twin">Digital Twin</button>
          </div>
        </div>

        <!-- RIGHT: USER BADGE | CLOCK | UTILITIES -->
        <div class="topbar-controls">
          <div class="gf-toolbar-chip" style="display:inline-flex;align-items:center;gap:6px;">
            <span class="status-dot" style="background:#10b981;"></span>
            <strong id="tb-user-name">User</strong>
            <span class="state-tag state-neutral" id="tb-user-role" style="font-size:10px;padding:1px 6px;">Role</span>
          </div>

          <span class="tb-divider hide-md"></span>
          <div class="gf-toolbar-chip mono hide-md" id="live-clock">--:--:-- WIB</div>
          <span class="tb-divider hide-md"></span>

          <div class="topbar-util-group">
            <button class="btn btn-xs btn-ghost-sim" id="btn-toggle-sim" disabled title="Real source / read-only">DB Read-only</button>
            <button class="btn btn-xs btn-ghost" id="btn-tv-mode" data-perm="tv_mode" title="Wall TV Fullscreen Mode (Auto-Slide & Persistent)">TV Mode</button>
            <button class="btn btn-xs btn-ghost" id="btn-toggle-theme" title="Toggle Dark / Light Theme">
              <svg id="theme-icon-sun" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
              <svg id="theme-icon-moon" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" style="display:none;"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
              <span id="theme-btn-label">Light</span>
            </button>
            <a class="btn btn-xs btn-danger" href="/logout" id="btn-logout-direct" style="text-decoration:none;">Sign Out</a>
          </div>
        </div>
      </header>

      <!-- SIMULATION TEST HARNESS DRAWER -->
      <section class="sim-drawer hidden" id="sim-drawer">
        <div class="sim-drawer-group">
          <span class="sim-tag">Fault Simulator (OT Test)</span>
          <select class="input" id="sim-room-select" style="min-width:190px;height:26px;">
            <option value="all">All Zones (10 Sensors)</option>
          </select>
          <button class="btn btn-xs btn-danger" data-sim="drift">High Temp Drift</button>
          <button class="btn btn-xs btn-warn" data-sim="temp_low">Low Temp</button>
          <button class="btn btn-xs btn-warn" data-sim="rh_high">High RH</button>
          <button class="btn btn-xs" data-sim="offline">Sensor Offline</button>
          <button class="btn btn-xs" data-sim="lowbatt">Low Battery</button>
          <button class="btn btn-xs btn-danger" data-sim="water_leak" style="display:none;">Water Leak</button>
          <button class="btn btn-xs btn-ok" data-sim="normal">Reset Normal</button>
        </div>
        <div class="sim-drawer-group">
          <label style="display:inline-flex;align-items:center;gap:6px;font-size:11.5px;color:#8e9299;cursor:pointer;">
            <input type="checkbox" id="sim-instant-chk" checked />
            <span>Bypass 30s alarm delay (Instant Trigger)</span>
          </label>
        </div>
      </section>

      <!-- ACTIVE ALARM STRIP -->
      <div class="alert-strip hidden" id="active-alarm-banner">
        <div>
          <div style="font-weight:600;color:#f4f5f5;font-size:12.5px;" id="banner-alarm-title">Environmental Excursion
            Detected</div>
          <div style="font-size:11.5px;color:#c9cdd4;margin-top:2px;" id="banner-alarm-desc">Engineering team has been
            notified via automated alert.</div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
          <button class="btn btn-xs" id="btn-banner-goto-alarms">View Details</button>
          <button class="btn btn-xs btn-ok it-only" id="btn-banner-recover">Recover All</button>
        </div>
      </div>

      <!-- DASHBOARD CANVAS -->
      <main class="dashboard-canvas">

        <!-- ===========================================================
             VIEW 1: OVERVIEW — MULTI-PLATFORM INDUSTRIAL BMS
             =========================================================== -->
        <section class="view-section active" id="view-overview">

          <!-- TOP 6 ACTIONABLE INDUSTRIAL KPIS -->
          <div class="action-board">
            <div class="action-kpi kpi-alarm" id="ak-card-alarm">
              <div class="ak-head">
                <span>Active Alarms</span>
                <span class="state-tag state-ok" id="ak-alarm-badge">CLEAR</span>
              </div>
              <div class="ak-val mono" id="ak-alarm-count">0 Zones</div>
              <div class="ak-foot" id="ak-alarm-sub">All 10 zones within Low–High limits</div>
            </div>

            <div class="action-kpi kpi-warn" id="ak-card-watch">
              <div class="ak-head">
                <span>Pre-Alarms &amp; Cal.</span>
                <span class="mono" style="font-size:9.5px;" id="ak-cal-badge">CAL DUE</span>
              </div>
              <div class="ak-val mono" id="ak-watch-count">0 Warnings</div>
              <div class="ak-foot" id="ak-watch-sub">Calibration due: Blood Bag (16d)</div>
            </div>

            <div class="action-kpi kpi-cleanroom">
              <div class="ak-head">
                <span>24h In-Spec Samples</span>
                <span class="mono" id="ak-comp-24h" style="color:var(--gf-green);font-weight:700;">--</span>
              </div>
              <div class="ak-val mono" id="ak-zone-ratio">6/6 CR · 4/4 OFC</div>
              <div class="ak-foot" id="ak-sensor-online">Actual in-spec samples only · QA coverage not assessed</div>
            </div>

            <div class="action-kpi kpi-margin" id="ak-card-margin" style="cursor:pointer;"
              title="Zone closest to breaching its unique temperature limit">
              <div class="ak-head">
                <span>Tightest Margin</span>
                <span class="mono" style="font-size:9.5px;color:var(--gf-text-muted);" id="ak-margin-dp">DP Safe</span>
              </div>
              <div class="ak-val mono" id="ak-margin-val">-- °C</div>
              <div class="ak-foot" id="ak-margin-sub">Closest zone to spec limit</div>
            </div>

            <div class="action-kpi kpi-water" id="ak-card-water" style="display:none;">
              <div class="ak-head">
                <span>City Water Flow</span>
                <span class="state-tag state-ok" id="kpi-water-badge">NORMAL</span>
              </div>
              <div class="ak-val mono">
                <span id="kpi-water-flow">2.50</span>
                <span style="font-size:11px;font-weight:500;color:var(--gf-text-muted);">m³/h</span>
                <span id="kpi-water-spark" style="margin-left:auto;"></span>
              </div>
              <div class="ak-foot">Today: <strong class="mono" id="kpi-water-today">0.0 m³</strong> · Est: <strong
                  class="mono" id="kpi-water-proj">0 m³</strong> · MTD: <strong class="mono" id="kpi-water-month">0
                  m³</strong></div>
            </div>

            <div class="action-kpi kpi-fleet" id="ak-card-fleet">
              <div class="ak-head">
                <span>Sensor Health</span>
                <span class="state-tag state-ok" id="ak-fleet-badge">WAIT DB</span>
              </div>
              <div class="ak-val mono" id="ak-fleet-val">-- / 11 DB Nodes</div>
              <div class="ak-foot" id="ak-fleet-sub">MONITORING_BB1 · waiting for read</div>
            </div>
          </div>

          <!-- NON-OVERLAPPING TOP HUD BAR (Stacked Naturally Below KPIs) -->
          <div class="twin-hud-top">
            <div class="twin-hud-unified-bar">
              <div class="twin-hud-left-meta">
                <h2 class="gf-panel-title" style="font-size:12px;white-space:nowrap;" id="twin-floor-title">Floor 3
                  — Main Production 3D</h2>
                <span class="state-tag cat-cleanroom" id="twin-floor-badge" style="white-space:nowrap;">3
                  Cleanrooms</span>
              </div>
              <div class="twin-hud-right-ctrl">
                <button class="btn btn-xs" id="twin-btn-autoplay"
                  title="Toggle Auto-Cycle Between Slides (3F → 2F → 1F → AHU)">
                  <span id="twin-autoplay-dot" class="live-pulse-dot" style="background:#10B981;"></span>
                  <span id="twin-autoplay-lbl">Auto 12s</span>
                </button>
                <label class="twin-toggle"><input type="checkbox" id="twin-chk-airflow"
                    checked /><span>Airflow</span></label>
                <label class="twin-toggle"><input type="checkbox" id="twin-chk-mesh" /><span>Zigbee</span></label>
                <div class="twin-cam-controls-inline" id="twin-cam-controls">
                  <button class="twin-cam-btn" id="twin-cam-iso" title="3D Isometric View">Iso</button>
                  <button class="twin-cam-btn" id="twin-cam-top" title="Top-Down CAD Plan">Top</button>
                  <button class="twin-cam-btn" id="twin-cam-front" title="Front Elevation">Front</button>
                  <button class="twin-cam-btn active" id="twin-btn-orbit"
                    title="Toggle Smooth 360° Auto-Orbit">360°</button>
                  <button class="twin-cam-btn" id="twin-btn-load-glb"
                    title="Load & Preview a .GLB 3D Model on Current Floor (or place floor-1/2/3.glb in /public/models/)">Load .GLB</button>
                  <input type="file" id="twin-glb-input" accept=".glb,.gltf" style="display:none;" />
                </div>
              </div>
              <div class="twin-cycle-track">
                <div class="twin-cycle-bar" id="twin-cycle-bar"></div>
              </div>
            </div>
          </div>

          <!-- STYLE 1: FUXA WEB-SCADA (Archived) -->
          <div class="plat-stage" id="stage-fuxa" style="display:none;">
            <div class="fuxa-layout">
              <div class="fuxa-zone-grid-4" id="fuxa-top-4"></div>
              <div class="fuxa-corridor-bar">
                <span>PRODUCTION CLEANROOMS (TOP) &nbsp;·&nbsp; HVAC AIRLOCK CORRIDOR &nbsp;·&nbsp; CLEANROOMS &amp;
                  OFFICES (BOTTOM)</span>
                <span>DP = Dew Point (Condensation Margin) &nbsp;·&nbsp; MKT = Mean Kinetic Temp 24h (USP
                  &lt;1079&gt;)</span>
              </div>
              <div class="fuxa-zone-grid-6" id="fuxa-bot-6"></div>
              <div class="fuxa-water-strip" id="fuxa-water-strip" style="display:none;"></div>
            </div>
          </div>

          <!-- OFFICIAL 3D INTERACTIVE DIGITAL TWIN OVERVIEW -->
          <div class="plat-stage active" id="stage-twin">
            <div class="twin-fullbleed-stage" id="twin-iso-stage">
              <!-- FULL-BLEED 3D WebGL Canvas (Background of the Entire Digital Twin View!) -->
              <canvas id="twin-3d-canvas" class="twin-3d-canvas"></canvas>

              <!-- 3D-Projected Floating Room Telemetry HUD Capsules -->
              <div id="twin-pins-layer" class="twin-pins-layer"></div>

              <!-- Slide 4: Embedded Live HVAC & AHU Equipment Process -->
              <div id="twin-ahu-slide" class="twin-ahu-slide hidden">
                <svg id="twin-ahu-inline-svg" class="scada-svg" viewBox="0 0 1160 460"
                  style="min-width:0;width:100%;height:100%;" xmlns="http://www.w3.org/2000/svg"></svg>
              </div>

              <!-- FLOATING LEFT RAIL: Clean 3-Floor Selector (3F / 2F / 1F) -->
              <div class="twin-floor-rail" id="twin-floor-rail">
                <button class="twin-fl-btn active" data-floor="3"
                  title="Floor 3 — Assembly Syringe Phase 1 & 2, Assembly Needle">
                  <strong>3F</strong>
                </button>
                <button class="twin-fl-btn" data-floor="2"
                  title="Floor 2 — Dialyzer, IV Catheter, Office L2-A, Director, Office L2-B">
                  <strong>2F</strong>
                </button>
                <button class="twin-fl-btn" data-floor="1" title="Floor 1 — Ground Lobby, Office Level 1, Blood Bag">
                  <strong>1F</strong>
                </button>
              </div>

              <!-- FLOATING RIGHT GLASS HUD COLUMN (Dual-Axis Temp+RH Trend + 10-Zone Bar Chart + Live Events) -->
              <div class="twin-side-col">
                <div class="twin-glass-card">
                  <div class="twin-glass-head">
                    <h3 class="gf-panel-title" style="font-size:11.5px;">Temp &amp; RH Trend (24h)</h3>
                    <div style="display:inline-flex;align-items:center;gap:6px;">
                      <button type="button" class="btn btn-xs" id="twin-btn-trend-auto"
                        title="Klik untuk Pause / Lanjut ganti ruangan otomatis tiap 5 detik"
                        style="display:inline-flex;align-items:center;gap:5px;white-space:nowrap;">
                        <span id="twin-trend-auto-dot" class="live-pulse-dot" style="background:#10B981;"></span>
                        <span id="twin-trend-auto-lbl">Auto 5s</span>
                      </button>
                      <select class="input" id="twin-trend-room"
                        style="height:22px;font-size:10.5px;padding:0 6px;max-width:136px;"></select>
                    </div>
                  </div>
                  <div style="padding:6px 8px 5px;">
                    <div class="twin-trend-canvas-wrap">
                      <canvas id="canvas-twin-trend"></canvas>
                    </div>
                    <div class="mono" id="twin-trend-legend"
                      style="font-size:9.5px;color:var(--gf-text-muted);margin-top:3px;display:flex;justify-content:space-between;gap:6px;">
                      <span><i style="color:#38BDF8;font-style:normal;">━</i> Temp &nbsp;<i
                          style="color:#2DD4BF;font-style:normal;">┄</i> RH%</span>
                      <span id="twin-trend-now" style="color:var(--gf-text);">-- °C</span>
                    </div>
                  </div>
                </div>

                <div class="twin-glass-card">
                  <div class="twin-glass-head">
                    <h3 class="gf-panel-title" style="font-size:11.5px;">All-Zone Temp vs. High Limit</h3>
                    <span class="mono" style="font-size:9.5px;color:var(--gf-text-muted);">11 Areas · DB</span>
                  </div>
                  <div style="padding:6px 8px 6px;">
                    <div class="twin-bars-canvas-wrap">
                      <canvas id="canvas-twin-bars" style="cursor:pointer;"></canvas>
                    </div>
                  </div>
                </div>

                <div class="twin-glass-card" style="flex:1;min-height:0;display:flex;flex-direction:column;">
                  <div class="twin-glass-head">
                    <h3 class="gf-panel-title" style="font-size:11.5px;">Calibration Schedule</h3>
                    <button class="btn btn-xs" onclick="switchView('cleanroom')"
                      style="font-size:9.5px;padding:1px 6px;">Sensors</button>
                  </div>
                  <div class="twin-events-list" id="twin-events-list"></div>
                </div>
              </div>

              <!-- FLOATING BOTTOM HARDWARE & STATUS DOCK (Real Planned Hardware Only) -->
              <div class="twin-hud-bottom">
                <div class="twin-hw-bar" id="twin-hw-bar">
                  <div class="twin-hw-card" onclick="switchView('cleanroom')" title="Cleanroom HVAC Zones Status">
                    <div class="twin-hw-icon"
                      style="color:#38BDF8;background:rgba(56,189,248,0.2);border:1px solid rgba(56,189,248,0.28);">
                      <svg viewBox="0 0 24 24" width="20" height="20">
                        <g transform="translate(12,12)">
                          <g class="twin-mini-fan">
                            <ellipse cx="0" cy="-5.2" rx="2.4" ry="4.8" fill="currentColor" />
                            <ellipse cx="0" cy="-5.2" rx="2.4" ry="4.8" fill="currentColor" transform="rotate(120)" />
                            <ellipse cx="0" cy="-5.2" rx="2.4" ry="4.8" fill="currentColor" transform="rotate(240)" />
                            <circle r="2.2" fill="#ffffff" />
                          </g>
                        </g>
                      </svg>
                    </div>
                    <div>
                      <div class="twin-hw-name">HVAC / AHU</div>
                      <div class="twin-hw-val" id="twin-hw-ahu" style="color:#34D399;">-- / 11 DB fresh</div>
                    </div>
                  </div>

                  <div class="twin-hw-card" onclick="switchView('diagnostics')"
                    title="Local MQTT Broker & Historian Server">
                    <div class="twin-hw-icon" style="color:#38bdf8;background:rgba(56,189,248,0.16);">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <rect x="2" y="3" width="20" height="7" rx="2" />
                        <rect x="2" y="14" width="20" height="7" rx="2" />
                        <circle cx="6" cy="6.5" r="1" fill="currentColor" />
                        <circle cx="6" cy="17.5" r="1" fill="currentColor" />
                      </svg>
                    </div>
                    <div>
                      <div class="twin-hw-name">PostgreSQL Source</div>
                      <div class="twin-hw-val" id="twin-hw-mqtt" style="color:#10B981;display:inline-flex;align-items:center;gap:5px;">
                        <span class="live-pulse-dot" style="background:#10B981;"></span>Awaiting DB
                      </div>
                    </div>
                  </div>

                  <div class="twin-hw-card" id="twin-hw-energy" onclick="switchView('energy')" title="BMS_ENERGY · akumulasi kWh bulan berjalan · DB + CSV">
                    <div class="twin-hw-icon" style="color:#0284c7;background:rgba(2,132,199,0.16);font-size:15px;">⚡</div>
                    <div class="twin-hw-info">
                      <div class="twin-hw-name" id="twin-hw-energy-name">Energy &amp; PLTS</div>
                      <div class="twin-hw-val" id="twin-hw-energy-val" style="color:#94a3b8;" role="status">-- kWh · --% PLTS</div>
                      <div id="twin-hw-energy-state">Bulan berjalan</div>
                    </div>
                  </div>
                  <div class="twin-hw-card" id="twin-hw-cost" onclick="switchView('energy')" title="Estimasi total pembayaran PLN berjalan dari CUBICAL EM019">
                    <div class="twin-hw-info">
                      <div class="twin-hw-name">Estimasi Pembayaran PLN</div>
                      <div class="twin-hw-val" id="twin-hw-cost-val" role="status">Rp --</div>
                      <div id="twin-hw-cost-saving">Hemat PLTS: Rp --</div>
                      <div id="twin-hw-cost-period">Bulan berjalan</div>
                    </div>
                  </div>
                  <div class="twin-hw-card" onclick="switchView('reports')" title="GMP Spec Compliance (All 3 Floors)">
                    <div class="twin-hw-icon" style="color:#14b8a6;background:rgba(20,184,166,0.16);">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                        <polyline points="22 4 12 14.01 9 11.01" />
                      </svg>
                    </div>
                    <div>
                      <div class="twin-hw-name">Compliance</div>
                      <div class="twin-hw-val" id="twin-hw-comp" style="color:#22c55e;">10/10 In-Spec</div>
                    </div>
                  </div>
                </div>
                <span id="twin-env-status-pill" style="display:none;"></span>
                <span id="twin-floor-note" style="display:none;"></span>
              </div>
            </div>
          </div>

          <!-- STYLE 2: THINGSBOARD IoT -->
          <div class="plat-stage" id="stage-thingsboard">
            <div class="tb-grid-10" id="thingsboard-cards-grid"></div>
            <div class="stage-bottom-chart-row">
              <div class="gf-panel">
                <div class="gf-panel-head" style="min-height:30px;padding:5px 10px;">
                  <h2 class="gf-panel-title" style="font-size:12px;">Actual Temperature vs. Zone High Limit (10 Zones)
                  </h2>
                  <span class="gf-panel-subtitle">Blue: Cleanroom · Purple: Office · Red Cap: Unique High Limit</span>
                </div>
                <div class="gf-panel-body" style="padding:8px 10px;">
                  <div class="mini-chart-box"><canvas id="canvas-tb-compare"></canvas></div>
                </div>
              </div>
              <div class="gf-panel">
                <div class="gf-panel-head" style="min-height:30px;padding:5px 10px;">
                  <h2 class="gf-panel-title" style="font-size:12px;">City Water Flow Rate Profile (Last 24h)</h2>
                  <span class="mono" style="font-size:11px;color:#0d9488;font-weight:700;" id="tb-water-live-lbl">2.50
                    m³/h</span>
                </div>
                <div class="gf-panel-body" style="padding:8px 10px;">
                  <div class="mini-chart-box"><canvas id="canvas-tb-water"></canvas></div>
                </div>
              </div>
            </div>
          </div>

          <!-- STYLE 3: NODE-RED DASHBOARD 2.0 -->
          <div class="plat-stage" id="stage-nodered">
            <div class="nr-grid-10" id="nodered-widgets-grid"></div>
            <div class="stage-bottom-chart-row">
              <div class="gf-panel">
                <div class="gf-panel-head" style="min-height:30px;padding:5px 10px;">
                  <h2 class="gf-panel-title" style="font-size:12px;">Safety Margin to Nearest Spec Limit (°C)</h2>
                  <span class="gf-panel-subtitle">Shorter bar = closer to alarm threshold (engineering inspection
                    priority)</span>
                </div>
                <div class="gf-panel-body" style="padding:8px 10px;">
                  <div class="mini-chart-box"><canvas id="canvas-nr-margin"></canvas></div>
                </div>
              </div>
              <div class="gf-panel">
                <div class="gf-panel-head" style="min-height:30px;padding:5px 10px;">
                  <h2 class="gf-panel-title" style="font-size:12px;">24-Hour Specification Compliance (% In-Spec per
                    Zone)</h2>
                  <span class="gf-panel-subtitle">QA Cleanroom Target: ≥ 98.0%</span>
                </div>
                <div class="gf-panel-body" style="padding:8px 10px;">
                  <div class="mini-chart-box"><canvas id="canvas-nr-compliance"></canvas></div>
                </div>
              </div>
            </div>
          </div>

          <!-- STYLE 4: GRAFANA ENTERPRISE -->
          <div class="plat-stage" id="stage-grafana">
            <div class="grafana-fit-grid">
              <div class="gf-panel">
                <div class="gf-panel-head" style="min-height:30px;padding:5px 10px;">
                  <h2 class="gf-panel-title" style="font-size:12px;">Live Matrix — 10 Zones (Unique Limits, Dew Point,
                    MKT &amp; 24h Trend)</h2>
                  <div style="display:flex;gap:6px;align-items:center;">
                    <span class="gf-panel-subtitle" id="overview-room-summary">10/10 Online</span>
                    <a href="/v1-grafana/" target="_blank" class="btn btn-xs">Archive V1 ↗</a>
                  </div>
                </div>
                <div class="gf-panel-body" style="padding:0;overflow:auto;">
                  <table class="gf-table">
                    <thead>
                      <tr>
                        <th>Zone (Spec Limit)</th>
                        <th>Area</th>
                        <th>Temp / MKT</th>
                        <th>Spec Band</th>
                        <th>24h Trend</th>
                        <th>RH / DP</th>
                        <th class="it-only-cell">Batt</th>
                        <th>Status</th>
                        <th class="it-only-cell">Test</th>
                      </tr>
                    </thead>
                    <tbody id="overview-rooms-tbody"></tbody>
                  </table>
                </div>
              </div>

              <div class="grafana-right-col">
                <div class="gf-panel grafana-chart-panel">
                  <div class="gf-panel-head" style="min-height:30px;padding:5px 10px;">
                    <h2 class="gf-panel-title" style="font-size:12px;">Dual-Axis 24h Trend — <span
                        id="gf-auto-room-label" style="color:var(--gf-blue-light);">Assembly Syringe Phase 1</span></h2>
                    <div style="display:flex;gap:6px;align-items:center;">
                      <label
                        style="font-size:10.5px;color:var(--gf-text-muted);display:inline-flex;align-items:center;gap:4px;cursor:pointer;">
                        <input type="checkbox" id="chk-auto-cycle" checked />
                        <span>Auto 10s</span>
                      </label>
                      <select class="input" id="overview-chart-room"
                        style="height:22px;font-size:11px;padding:1px 6px;">
                        <option value="Assembly_Syringe_Phase_1">Assembly Syringe Phase 1</option>
                      </select>
                    </div>
                  </div>
                  <div class="gf-cycle-track">
                    <div class="gf-cycle-bar running" id="gf-cycle-bar"></div>
                  </div>
                  <div class="gf-panel-body" style="padding:8px 10px;">
                    <div class="chart-wrap">
                      <canvas id="canvas-overview-trend"></canvas>
                      <div class="chart-tooltip" id="tooltip-overview-trend"></div>
                    </div>
                    <div class="legend-bar" style="padding-top:4px;font-size:10.5px;">
                      <span class="legend-item"><span class="legend-swatch"
                          style="background:#d97706;"></span>Temperature (°C · Left Axis)</span>
                      <span class="legend-item"><span class="legend-swatch" style="background:#0284c7;"></span>Humidity
                        (%RH · Right Axis)</span>
                      <span class="legend-item"><span class="legend-swatch" style="background:#dc2626;"></span>Zone
                        Low–High Temp Limits</span>
                    </div>
                  </div>
                </div>

                <div class="gf-panel grafana-water-panel">
                  <div class="gf-panel-head" style="min-height:28px;padding:4px 10px;">
                    <h2 class="gf-panel-title" style="font-size:12px;">City Water Utility — ZENNER DN25</h2>
                    <button class="btn btn-xs" id="btn-goto-water">Details</button>
                  </div>
                  <div class="gf-panel-body" style="padding:8px 10px;justify-content:center;">
                    <div class="metric-strip-3">
                      <div class="metric-cell" style="padding:6px 10px;">
                        <div class="lbl">Today (00:00 – Now)</div>
                        <div class="val mono" style="font-size:17px;"><span id="ov-water-today">0.00</span>
                          <span>m³</span>
                        </div>
                      </div>
                      <div class="metric-cell" style="padding:6px 10px;">
                        <div class="lbl">Month-to-Date (MTD)</div>
                        <div class="val mono" style="font-size:17px;"><span id="ov-water-month">0.00</span>
                          <span>m³</span>
                        </div>
                      </div>
                      <div class="metric-cell" style="padding:6px 10px;">
                        <div class="lbl">Meter Totalizer</div>
                        <div class="val mono" style="font-size:17px;"><span id="ov-water-total">2,500.0</span>
                          <span>m³</span>
                        </div>
                      </div>
                    </div>
                    <div class="gf-water-flow-bar" title="Live flow utilization vs Q3 nominal capacity (6.3 m³/h)">
                      <div class="gf-water-flow-fill" id="gf-water-flow-fill" style="width:40%;"></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- BOTTOM ACTION & CALIBRATION TICKER -->
          <div class="action-ticker" id="action-ticker">
            <div class="ticker-left">
              <span class="live-beat" id="ticker-beat"></span>
              <span class="state-tag state-ok" id="ticker-badge">NORMAL OPERATION</span>
              <span class="ticker-msg" id="ticker-msg">All 6 Cleanrooms, 4 Offices, and City Water supply are operating
                within specification.</span>
            </div>
            <div class="ticker-right">
              <span class="mono" style="font-size:11px;color:var(--gf-text-muted);" id="ticker-cal-info"></span>
              <button class="btn btn-xs it-only" id="btn-quick-test-demo">Run Drift Test (Fast vs Slow)</button>
            </div>
          </div>

        </section>

        <!-- ===========================================================
             VIEW 1B: AHU / HVAC PROCESS MIMIC (SCADA ANIMATED EQUIPMENT + BAS CONTROL)
             =========================================================== -->
        <section class="view-section" id="view-ahu">
          <div class="ahu-mimic-shell">
            <div class="gf-panel-head" style="flex-wrap:wrap;gap:10px;">
              <div>
                <h2 class="gf-panel-title" id="ahu-mimic-title">AHU-05 — Dialyzer Process Mimic (Live SCADA Animation)
                </h2>
                <span class="gf-panel-subtitle">Real-time Outdoor Unit compressors, refrigerant piping flow, cooling
                  coil, SCR reheat, VFD blower impeller, and room PV/SV</span>
              </div>
              <div class="ahu-room-pills" id="ahu-room-pills"></div>
            </div>

            <div class="ahu-mimic-canvas">
              <svg id="ahu-mimic-svg" class="ahu-mimic-svg" viewBox="0 0 1160 470"
                xmlns="http://www.w3.org/2000/svg"></svg>
            </div>

            <div class="ahu-control-bar">
              <div class="ahu-ctrl-group">
                <span class="sim-tag">BAS Remote Control (Phase 2 Preview)</span>
                <button class="btn btn-xs btn-ok" id="btn-ahu-on" disabled title="Real data mode: no PLC writes">START AHU (ON)</button>
                <button class="btn btn-xs btn-danger" id="btn-ahu-off" disabled title="Real data mode: no PLC writes">STOP AHU (OFF)</button>
                <span style="font-size:11.5px;color:var(--gf-text-muted);margin-left:6px;">Blower VFD:</span>
                <input type="range" id="ahu-hz-slider" min="25" max="60" step="1" value="50"
                  style="width:95px;cursor:pointer;" />
                <span class="mono" id="ahu-hz-val" style="font-weight:700;min-width:44px;">50 Hz</span>
                <span style="font-size:11.5px;color:var(--gf-text-muted);margin-left:6px;">Temp SV:</span>
                <input type="number" id="ahu-sv-input" step="0.5" min="16" max="28" value="22.5" class="input mono"
                  style="width:66px;height:26px;" />
                <button class="btn btn-xs btn-primary" id="btn-ahu-apply-sv" disabled title="Real data mode: no PLC writes">Set SV</button>
              </div>
              <div class="ahu-ctrl-group">
                <button class="btn btn-xs" id="btn-ahu-ou1" disabled title="Real data mode: no PLC writes">Toggle OU 1</button>
                <button class="btn btn-xs" id="btn-ahu-ou2" disabled title="Real data mode: no PLC writes">Toggle OU 2</button>
                <button class="btn btn-xs" id="btn-ahu-ou3" disabled title="Real data mode: no PLC writes">Toggle OU 3</button>
                <button class="btn btn-xs" id="btn-ahu-goto-log">Open Log Data</button>
              </div>
            </div>
          </div>
        </section>

        <!-- ===========================================================
             VIEW 2: CLEANROOM FLOOR PLAN & ZONE SPECIFICATIONS
             =========================================================== -->
        <section class="view-section" id="view-cleanroom">
          <div class="gf-panel">
            <div class="gf-panel-head">
              <div>
                <h2 class="gf-panel-title">Facility Spatial Map — Production Cleanrooms &amp; Offices (Real-Time)</h2>
              </div>
              <div style="display:flex;gap:8px;align-items:center;">
                <span class="state-tag state-ok">Normal (In-Spec)</span>
                <span class="state-tag state-warn">Warning / Pre-Alarm</span>
                <span class="state-tag state-bad">Out of Spec</span>
              </div>
            </div>
            <div class="gf-panel-body">
              <div class="floorplan-frame">
                <div class="fp-zone-label">Primary Production Cleanrooms — Individual CAL DUE Thermal &amp; Humidity
                  Limits</div>
                <div class="fp-grid-4" id="fp-top-row"></div>
                <div class="fp-corridor">Cleanroom Airlock &amp; HVAC Distribution Corridor</div>
                <div class="fp-zone-label">Secondary Cleanrooms &amp; Administrative Offices</div>
                <div class="fp-grid-6" id="fp-bottom-row"></div>
              </div>
            </div>
          </div>

          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Zone Parameters, Dew Point, MKT &amp; Calibration Status</h2>
              <div style="display:flex;gap:6px;">
                <button class="btn btn-xs btn-primary cr-filter-btn" data-area="all">All (10)</button>
                <button class="btn btn-xs cr-filter-btn" data-area="cleanroom">Cleanrooms (6)</button>
                <button class="btn btn-xs cr-filter-btn" data-area="office">Offices (4)</button>
              </div>
            </div>
            <div class="gf-panel-body" style="padding:0;">
              <div class="table-scroll">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>Zone</th>
                      <th>Area</th>
                      <th>Actual Temp</th>
                      <th>Setpoint / Spec</th>
                      <th>Actual RH</th>
                      <th>RH Spec</th>
                      <th>Calibration Valid Until</th>
                      <th class="it-only-cell">Battery</th>
                      <th class="it-only-cell">LQI / Age</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody id="cleanroom-detail-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- ===========================================================
             VIEW 3: WATER USAGE (AppSheet Light Mode — Mobile PWA & Exec Dashboard)
             =========================================================== -->
        <section class="view-section" id="view-water">
          <style>
            /* Force clean AppSheet Light Mode palette inside Water Usage */
            #view-water {
              --wu-bg: #f1f5f9;
              --wu-card: #ffffff;
              --wu-border: #e2e8f0;
              --wu-border-strong: #cbd5e1;
              --wu-text: #1e293b;
              --wu-strong: #0f172a;
              --wu-muted: #64748b;
              --wu-blue: #1976d2;
              --wu-blue-soft: #eff6ff;
              --wu-green: #15803d;
              --wu-green-bg: #dcfce7;
              --wu-amber: #b45309;
              --wu-amber-bg: #fef3c7;
              --wu-red: #b91c1c;
              --wu-red-bg: #fee2e2;
              background: var(--wu-bg);
              color: var(--wu-text);
              border-radius: 8px;
              padding: 12px;
              min-height: calc(100vh - 76px);
            }
            #view-water .wu-topbar {
              display: flex; align-items: center; justify-content: space-between; gap: 10px;
              background: var(--wu-card); border: 1px solid var(--wu-border); border-radius: 8px;
              padding: 10px 14px; margin-bottom: 12px; flex-wrap: wrap;
              box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            }
            #view-water .wu-brand { display: flex; align-items: center; gap: 10px; }
            #view-water .wu-brand img { width: 32px; height: 32px; border-radius: 7px; }
            #view-water .wu-brand h2 { margin: 0; font-size: 16px; font-weight: 700; color: var(--wu-strong); }
            #view-water .wu-tabs { display: flex; gap: 6px; background: #f1f5f9; padding: 3px; border-radius: 7px; }
            #view-water .wu-tab {
              border: 0; background: transparent; color: var(--wu-muted); font-size: 13px; font-weight: 600;
              padding: 7px 14px; border-radius: 5px; cursor: pointer;
            }
            #view-water .wu-tab.active { background: #ffffff; color: var(--wu-blue); box-shadow: 0 1px 2px rgba(0,0,0,.08); }
            #view-water .wu-controls { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
            #view-water .wu-ctrl {
              background: #fff; color: var(--wu-strong); border: 1px solid var(--wu-border-strong);
              border-radius: 6px; padding: 6px 10px; font-size: 12.5px; font-family: inherit;
            }
            #view-water .wu-btn {
              background: #fff; color: var(--wu-strong); border: 1px solid var(--wu-border-strong);
              border-radius: 6px; padding: 6px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer;
            }
            #view-water .wu-btn.primary { background: var(--wu-blue); color: #fff; border-color: var(--wu-blue); }

            /* Panels */
            #view-water .wu-pane { display: none; }
            #view-water .wu-pane.active { display: block; }
            #view-water .wu-card {
              background: var(--wu-card); border: 1px solid var(--wu-border); border-radius: 8px;
              box-shadow: 0 1px 3px rgba(15, 23, 42, .05); overflow: hidden;
            }
            #view-water .wu-card-head {
              display: flex; align-items: center; justify-content: space-between; gap: 8px;
              padding: 11px 14px; border-bottom: 1px solid var(--wu-border); background: #fff;
            }
            #view-water .wu-card-head h3 { margin: 0; font-size: 14px; font-weight: 700; color: var(--wu-strong); }
            #view-water .wu-card-body { padding: 14px; }

            /* AppSheet Dashboard 5-panel grid (Gambar 6) */
            #view-water .wu-kpi-strip {
              display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px;
            }
            #view-water .wu-kpi {
              background: #fff; border: 1px solid var(--wu-border); border-radius: 8px; padding: 11px 14px;
            }
            #view-water .wu-kpi .lbl { font-size: 11px; color: var(--wu-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .4px; }
            #view-water .wu-kpi .val { font-family: 'JetBrains Mono', monospace; font-size: 20px; font-weight: 700; color: var(--wu-strong); margin-top: 4px; }
            #view-water .wu-kpi .val small { font-size: 12px; color: var(--wu-muted); font-weight: 500; margin-left: 3px; }
            #view-water .wu-kpi .sub { font-size: 11px; color: var(--wu-muted); margin-top: 2px; }
                        /* Industrial SCADA Water Flow & 7-Meter Telemetry Strip */
            @keyframes wuWaterFlow { from { stroke-dashoffset: 36; } to { stroke-dashoffset: 0; } }
            @keyframes wuPulseDot { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: .45; transform: scale(1.25); } }
            #view-water .wu-meter-strip {
              display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; margin-bottom: 0; flex-shrink: 0;
            }
            #view-water .wu-mcard {
              background: #fff; border: 1px solid #cbd5e1; border-radius: 7px; padding: 6px 8px;
              box-shadow: 0 1px 3px rgba(15,23,42,.05); position: relative; overflow: hidden;
            }
            #view-water .wu-mcard::before {
              content: ''; position: absolute; left: 0; top: 0; right: 0; height: 3px;
              background: linear-gradient(90deg, #0284c7, #38bdf8);
            }
            #view-water .wu-mcard.idle::before { background: #cbd5e1; }
            #view-water .wu-mcard.inlet::before { background: linear-gradient(90deg, #0369a1, #0ea5e9); }
            #view-water .wu-mcard-top { display: flex; justify-content: space-between; align-items: center; gap: 3px; }
            #view-water .wu-mcard-name { font-size: 10px; font-weight: 800; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            #view-water .wu-flow-pill {
              display: inline-flex; align-items: center; gap: 3px; font-size: 8.5px; font-weight: 800;
              padding: 1px 4px; border-radius: 99px; letter-spacing: .2px; flex-shrink: 0;
            }
            #view-water .wu-flow-pill.on { background: #e0f2fe; color: #0369a1; }
            #view-water .wu-flow-pill.on i { width: 5px; height: 5px; border-radius: 50%; background: #0284c7; animation: wuPulseDot 1.3s ease-in-out infinite; display: inline-block; }
            #view-water .wu-flow-pill.off { background: #f1f5f9; color: #64748b; }
            #view-water .wu-flow-pill.off i { width: 5px; height: 5px; border-radius: 50%; background: #94a3b8; display: inline-block; }
            #view-water .wu-mcard-stand { font-family: 'JetBrains Mono', monospace; font-size: 12.5px; font-weight: 800; color: #0b1324; margin-top: 3px; }
            #view-water .wu-mcard-sub { display: flex; justify-content: space-between; font-size: 9.5px; color: #475569; margin-top: 2px; font-family: 'JetBrains Mono', monospace; font-weight: 600; }

            /* 2D Vector Water Distribution SCADA Stage (Crisp SVG + Animated Pipes) */
            @keyframes wuPumpSpin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
            #view-water .wu-schem-stage {
              position: relative; width: 100%; flex: 1 1 0; min-height: 240px;
              background-color: #f8fafc;
              background-image: radial-gradient(#cbd5e1 1px, transparent 1px);
              background-size: 16px 16px;
              border-radius: 6px; overflow: hidden; display: flex; align-items: center; justify-content: center;
            }
            #view-water .wu-schem-svg { width: 100%; height: 100%; display: block; }
            #view-water .wu-pipe-bg { fill: none; stroke: #cbd5e1; stroke-width: 6; stroke-linecap: round; stroke-linejoin: round; }
            #view-water .wu-pipe-flow { fill: none; stroke: #0284c7; stroke-width: 4; stroke-dasharray: 10 8; stroke-linecap: round; stroke-linejoin: round; opacity: .95; animation: wuWaterFlow .9s linear infinite; }
            #view-water .wu-pipe-flow.cyan { stroke: #0ea5e9; }
            #view-water .wu-pipe-flow.teal { stroke: #0d9488; }
            #view-water .wu-pipe-flow.red { stroke: #ef4444; }
            #view-water .wu-pipe-flow.paused { stroke: #94a3b8; opacity: .35; animation: none !important; stroke-dasharray: 4 6; }

            /* Single-Page Viewport Fit on Desktop/TV (Zero Page Scroll) */
            .dashboard-canvas:has(#view-water.active) { padding: 0 !important; }
            #view-water.active {
              height: calc(100vh - 48px); max-height: calc(100vh - 48px);
              display: flex; flex-direction: column; padding: 10px 12px; border-radius: 0; overflow: hidden;
            }
            #view-water .wu-topbar { padding: 7px 12px; margin-bottom: 8px; flex-shrink: 0; }
            #view-water .wu-kpi-strip { margin-bottom: 8px; gap: 8px; flex-shrink: 0; }
            #view-water .wu-kpi { padding: 8px 12px; }
            #view-water .wu-kpi .lbl { font-size: 10.5px; font-weight: 800; }
            #view-water .wu-kpi .val { font-size: clamp(18px, 1.5vw, 22px); font-weight: 800; margin-top: 2px; }
            #view-water #wu-pane-dash.active { display: flex; flex-direction: column; flex: 1 1 0; min-height: 0; }
            #view-water #wu-pane-logs.active,
            #view-water #wu-pane-input.active { flex: 1 1 0; min-height: 0; overflow-y: auto; padding-bottom: 24px; }
            #view-water .wu-onepage-grid {
              flex: 1 1 0; min-height: 0; display: grid;
              grid-template-columns: 1.42fr 1fr; gap: 10px;
            }
            #view-water .wu-col-left,
            #view-water .wu-col-right { display: flex; flex-direction: column; gap: 8px; min-height: 0; }
            #view-water .wu-card.flex-fill { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            #view-water .wu-card.flex-fill .wu-card-head { flex-shrink: 0; padding: 8px 12px; }
            #view-water .wu-card.flex-fill .wu-card-body { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; padding: 8px 10px; }
            #view-water .wu-chart-box { flex: 1 1 0; min-height: 0; height: auto; position: relative; }
            #view-water .wu-chart-box canvas { position: absolute; inset: 0; width: 100%; height: 100%; }
            #view-water .wu-subtabs { display: inline-flex; gap: 4px; background: #f1f5f9; padding: 2px; border-radius: 6px; }
            #view-water .wu-subtab {
              border: 0; background: transparent; color: #475569; font-size: 11px; font-weight: 700;
              padding: 4px 8px; border-radius: 4px; cursor: pointer; white-space: nowrap;
            }
            #view-water .wu-subtab.active { background: #0284c7; color: #fff; }
            #view-water .wu-subpane { display: none; flex: 1 1 0; min-height: 0; overflow-y: auto; }
            #view-water .wu-subpane.active { display: flex; flex-direction: column; }
            #view-water .wu-tbl-scroll { flex: 1 1 0; min-height: 0; max-height: none; overflow-y: auto; overflow-x: auto; }
            #view-water table.wu-tbl { width: 100%; border-collapse: collapse; font-size: 12px; }
            #view-water table.wu-tbl th {
              position: sticky; top: 0; background: #f8fafc; text-align: left; font-size: 10.5px;
              color: var(--wu-muted); font-weight: 700; padding: 6px 10px; border-bottom: 1px solid var(--wu-border); white-space: nowrap;
            }
            #view-water table.wu-tbl td { padding: 6px 10px; border-bottom: 1px solid #f1f5f9; color: var(--wu-text); white-space: nowrap; }
            #view-water table.wu-tbl th.num, #view-water table.wu-tbl td.num { text-align: right; font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
            #view-water table.wu-tbl tr.tot td { font-weight: 700; background: #f8fafc; color: var(--wu-strong); }

            @media (max-width: 1180px) {
              #view-water.active { height: auto; max-height: none; overflow: visible; }
              #view-water .wu-onepage-grid { grid-template-columns: 1fr; }
              #view-water .wu-schem-stage { min-height: 300px; }
              #view-water .wu-chart-box { min-height: 220px; }
              #view-water .wu-meter-strip { grid-template-columns: repeat(4, minmax(0, 1fr)); }
            }
            @media (max-width: 720px) { #view-water .wu-meter-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

            /* Tagihan Air AppSheet Card */
            #view-water .wu-bill-hero { text-align: center; padding: 10px 0 12px; border-bottom: 1px solid var(--wu-border); }
            #view-water .wu-bill-month { font-size: 26px; font-weight: 800; color: var(--wu-strong); letter-spacing: -.4px; }
            #view-water .wu-bill-total { font-family: 'JetBrains Mono', monospace; font-size: 20px; font-weight: 700; color: var(--wu-blue); margin-top: 4px; }
            #view-water .wu-bill-period { font-size: 11.5px; color: var(--wu-muted); margin-top: 3px; }
            #view-water .wu-nav-btn {
              width: 28px; height: 28px; border-radius: 5px; border: 1px solid var(--wu-border-strong);
              background: #fff; color: var(--wu-strong); cursor: pointer; font-weight: 700;
            }

            /* AppSheet Input Form (Gambar 1, 2, 3) */
            #view-water .wu-form-wrap { max-width: 520px; margin: 0 auto; }
            #view-water .wu-form-card {
              background: #fff; border: 1px solid var(--wu-border); border-radius: 10px;
              box-shadow: 0 2px 10px rgba(15, 23, 42, .06); overflow: hidden;
            }
            #view-water .wu-form-head {
              display: flex; align-items: center; gap: 10px; padding: 12px 16px;
              border-bottom: 1px solid var(--wu-border); background: #fff;
            }
            #view-water .wu-form-head img { width: 32px; height: 32px; border-radius: 7px; }
            #view-water .wu-form-head h3 { margin: 0; font-size: 17px; font-weight: 700; color: var(--wu-strong); }
            #view-water .wu-form-body { padding: 16px; }
            #view-water .wu-fgroup { margin-bottom: 16px; }
            #view-water .wu-fgroup label.wu-flbl { display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px; }
            #view-water .wu-fgroup label.wu-flbl .req { color: var(--wu-blue); margin-left: 2px; }
            #view-water .wu-finput {
              width: 100%; box-sizing: border-box; background: #fff; color: var(--wu-strong);
              border: 1px solid var(--wu-border-strong); border-radius: 6px; padding: 11px 12px;
              font-size: 15px; font-family: inherit; min-height: 46px;
            }
            #view-water .wu-finput:focus { outline: none; border-color: var(--wu-blue); box-shadow: 0 0 0 3px rgba(25, 118, 210, .14); }
            /* 3-button Shift selector */
            #view-water .wu-shift-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
            #view-water .wu-shift-btn {
              background: #f8fafc; color: #334155; border: 1px solid var(--wu-border-strong);
              border-radius: 6px; padding: 12px 6px; font-size: 14px; font-weight: 600; cursor: pointer; text-align: center;
            }
            #view-water .wu-shift-btn.active { background: var(--wu-blue-soft); color: var(--wu-blue); border-color: var(--wu-blue); border-width: 1.5px; }
            /* Location picker trigger */
            #view-water .wu-picker-btn {
              display: flex; align-items: center; justify-content: space-between; width: 100%;
              background: #fff; color: var(--wu-strong); border: 1px solid var(--wu-border-strong);
              border-radius: 6px; padding: 12px 13px; font-size: 15px; cursor: pointer; text-align: left; min-height: 46px;
            }
            #view-water .wu-meter-meta {
              display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;
              background: #f8fafc; border: 1px solid var(--wu-border); border-radius: 6px;
              padding: 8px 11px; margin-top: 7px; font-size: 12px; color: var(--wu-muted);
            }
            #view-water .wu-meter-meta strong { color: var(--wu-strong); font-family: 'JetBrains Mono', monospace; }
            /* Camera box like AppSheet */
            #view-water .wu-cam-box {
              display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px;
              width: 100%; min-height: 82px; border: 1.5px solid var(--wu-border-strong); border-radius: 6px;
              background: #fff; color: #475569; cursor: pointer; font-size: 13px; font-weight: 500;
            }
            #view-water .wu-cam-box:hover { border-color: var(--wu-blue); background: #f8fafc; }
            #view-water .wu-photo-prev { display: none; position: relative; margin-top: 8px; }
            #view-water .wu-photo-prev img { width: 100%; max-height: 240px; object-fit: cover; border-radius: 6px; border: 1px solid var(--wu-border); }
            #view-water .wu-photo-prev button {
              position: absolute; top: 8px; right: 8px; background: rgba(15, 23, 42, .8); color: #fff;
              border: 0; border-radius: 5px; padding: 5px 10px; font-size: 12px; cursor: pointer;
            }
            /* Number input with - / + like AppSheet */
            #view-water .wu-num-box {
              display: flex; align-items: center; border: 1px solid var(--wu-border-strong);
              border-radius: 6px; background: #fff; overflow: hidden;
            }
            #view-water .wu-num-box:focus-within { border-color: var(--wu-blue); box-shadow: 0 0 0 3px rgba(25, 118, 210, .14); }
            #view-water .wu-num-box input {
              flex: 1; border: 0; outline: none; padding: 11px 12px; font-size: 18px;
              font-family: 'JetBrains Mono', monospace; color: var(--wu-strong); min-width: 0; background: transparent;
            }
            #view-water .wu-step-btn {
              width: 44px; height: 46px; border: 0; border-left: 1px solid var(--wu-border);
              background: #f8fafc; color: #334155; font-size: 20px; font-weight: 700; cursor: pointer;
            }
            #view-water .wu-step-btn:active { background: #e2e8f0; }
            #view-water .wu-auto-box {
              margin-top: 7px; padding: 8px 11px; border-radius: 6px; font-size: 12px;
              display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
              background: #f8fafc; border: 1px solid var(--wu-border); color: var(--wu-muted);
            }
            #view-water .wu-auto-box.corrected { background: #eff6ff; border-color: #93c5fd; color: #1d4ed8; }
            #view-water .wu-badge {
              display: inline-flex; align-items: center; font-size: 11px; font-weight: 700;
              padding: 3px 8px; border-radius: 99px; white-space: nowrap;
            }
            #view-water .wu-badge.ok { background: var(--wu-green-bg); color: var(--wu-green); }
            #view-water .wu-badge.warn { background: var(--wu-amber-bg); color: var(--wu-amber); }
            #view-water .wu-badge.bad { background: var(--wu-red-bg); color: var(--wu-red); }
            #view-water .wu-badge.idle { background: #e2e8f0; color: #475569; }
            #view-water .wu-form-foot {
              display: grid; grid-template-columns: 1fr 1fr; border-top: 1px solid var(--wu-border); background: #fff;
            }
            #view-water .wu-form-foot button {
              border: 0; background: #fff; padding: 15px 10px; font-size: 15px; font-weight: 700; cursor: pointer;
            }
            #view-water .wu-form-foot button.cancel { color: #334155; border-right: 1px solid var(--wu-border); }
            #view-water .wu-form-foot button.save { color: var(--wu-blue); }
            #view-water .wu-form-foot button.save:disabled { opacity: .5; cursor: wait; }

            /* AppSheet Daily Logs List (Gambar 7) */
            #view-water .wu-log-list { background: #fff; border: 1px solid var(--wu-border); border-radius: 8px; overflow: hidden; }
            #view-water .wu-log-row {
              display: flex; align-items: flex-start; gap: 12px; padding: 12px 14px;
              border-bottom: 1px solid #f1f5f9;
            }
            #view-water .wu-log-row:last-child { border-bottom: 0; }
            #view-water .wu-log-thumb {
              width: 58px; height: 58px; border-radius: 7px; object-fit: cover; flex-shrink: 0;
              border: 1px solid var(--wu-border); background: #f1f5f9; cursor: zoom-in;
              display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 11px;
            }
            #view-water .wu-log-main { flex: 1; min-width: 0; }
            #view-water .wu-log-top { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
            #view-water .wu-log-title { font-size: 14.5px; font-weight: 700; color: var(--wu-strong); }
            #view-water .wu-log-date { font-size: 12px; color: var(--wu-muted); font-family: 'JetBrains Mono', monospace; white-space: nowrap; }
            #view-water .wu-log-sub { font-size: 12.5px; color: var(--wu-muted); margin-top: 2px; }
            #view-water .wu-log-bot { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 7px; flex-wrap: wrap; }
            #view-water .wu-log-stand { font-size: 11.5px; color: #475569; font-family: 'JetBrains Mono', monospace; }
            #view-water .wu-log-actions { display: flex; gap: 8px; }
            #view-water .wu-icon-btn {
              border: 1px solid var(--wu-border); background: #f8fafc; color: #334155;
              border-radius: 5px; padding: 5px 8px; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;
            }
            #view-water .wu-icon-btn:hover { background: #e2e8f0; }
            #view-water .wu-icon-btn.del { color: var(--wu-red); }
            #view-water .wu-fab {
              position: fixed; right: 20px; bottom: 22px; width: 54px; height: 54px; border-radius: 50%;
              border: 0; background: var(--wu-blue); color: #fff; font-size: 28px; line-height: 1;
              box-shadow: 0 4px 14px rgba(25, 118, 210, .4); cursor: pointer; z-index: 40;
              display: none; align-items: center; justify-content: center;
            }
            #view-water .wu-empty { text-align: center; padding: 28px 14px; color: var(--wu-muted); font-size: 13.5px; }

            /* AppSheet Location Picker Modal (Gambar 3) */
            #wu-loc-modal, #wu-photo-modal {
              position: fixed; inset: 0; background: rgba(15, 23, 42, .55);
              display: none; align-items: center; justify-content: center; z-index: 9999; padding: 16px;
            }
            #wu-loc-modal .wu-modal-box {
              background: #fff; color: #0f172a; border-radius: 10px; width: 100%; max-width: 390px;
              max-height: 82vh; display: flex; flex-direction: column; overflow: hidden;
              box-shadow: 0 12px 32px rgba(0, 0, 0, .25);
            }
            #wu-loc-modal .wu-modal-head { padding: 14px 16px 10px; font-size: 17px; font-weight: 700; }
            #wu-loc-modal .wu-modal-search { padding: 0 16px 10px; }
            #wu-loc-modal .wu-modal-search input {
              width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1.5px solid #1976d2;
              border-radius: 6px; font-size: 14px; outline: none; color: #0f172a; background: #fff;
            }
            #wu-loc-modal .wu-loc-list { overflow-y: auto; flex: 1; }
            #wu-loc-modal .wu-loc-item {
              display: flex; align-items: center; gap: 12px; padding: 12px 16px; cursor: pointer;
              border-bottom: 1px solid #f1f5f9;
            }
            #wu-loc-modal .wu-loc-item:hover { background: #f8fafc; }
            #wu-loc-modal .wu-loc-item input { width: 18px; height: 18px; accent-color: #1976d2; }
            #wu-loc-modal .wu-modal-foot {
              display: flex; justify-content: flex-end; padding: 10px 16px; border-top: 1px solid #e2e8f0;
            }
            #wu-loc-modal .wu-modal-foot button {
              border: 0; background: transparent; color: #1976d2; font-size: 14.5px; font-weight: 700; padding: 6px 12px; cursor: pointer;
            }
            #wu-photo-modal img { max-width: 100%; max-height: 90vh; border-radius: 8px; }

            @media (max-width: 1180px) {
              #view-water .wu-dash-top, #view-water .wu-dash-bot { grid-template-columns: 1fr; }
              #view-water .wu-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            }
            @media (max-width: 640px) {
              #view-water { padding: 8px; }
              #view-water .wu-topbar { padding: 8px 10px; }
              #view-water .wu-brand h2 { font-size: 14.5px; }
            }
          </style>

          <!-- Top Navigation Bar (AppSheet style) -->
          <div class="wu-topbar">
            <div class="wu-brand">
              <img src="/img/pwa-192.png" alt="Water Usage">
              <h2 id="wu-title">Water Usage Monitoring</h2>
            </div>
            <div class="wu-tabs" id="wu-tabs">
              <button type="button" class="wu-tab" data-wutab="dash" data-perm="water_view">Dashboard</button>
              <button type="button" class="wu-tab" data-wutab="logs">Daily Logs</button>
              <button type="button" class="wu-tab" data-wutab="input" data-perm="water_input">Input Data</button>
            </div>
            <div class="wu-controls" data-perm="water_view">
              <input class="wu-ctrl" type="month" id="wu-month">
              <button type="button" class="wu-btn" id="wu-sync-sheet" title="Tarik data terbaru dari Google Sheet AppSheet">Sync AppSheet</button>
              <button type="button" class="wu-btn" id="wu-export" data-perm="water_view,reports">Export CSV</button>
            </div>
          </div>

          <!-- ==================== PANE 1: DASHBOARD (1-Page 2D Vector SCADA, Zero Scroll) ==================== -->
          <div class="wu-pane" id="wu-pane-dash" data-perm="water_view">
            <div class="wu-kpi-strip">
              <div class="wu-kpi">
                <div class="lbl">Total Inlet Utama</div>
                <div class="val"><span id="wu-k-inlet">--</span><small>m³</small></div>
                <div class="sub">Kawasan + OJI</div>
              </div>
              <div class="wu-kpi">
                <div class="lbl">Reject WTRO</div>
                <div class="val"><span id="wu-k-reject">--</span><small>m³</small></div>
                <div class="sub">WTRO × 0.70</div>
              </div>
              <div class="wu-kpi">
                <div class="lbl">Unmonitored / Domestik</div>
                <div class="val"><span id="wu-k-unmon">--</span><small>m³</small></div>
                <div class="sub" id="wu-k-unmon-pct">--</div>
              </div>
              <div class="wu-kpi">
                <div class="lbl">Status Validasi</div>
                <div class="val" style="font-size:15px;margin-top:6px;"><span class="wu-badge idle" id="wu-flagged">--</span></div>
                <div class="sub" id="wu-k-days">--</div>
              </div>
            </div>

            <div class="wu-onepage-grid">
              <!-- LEFT COLUMN: Recreated Vector 2D Animated Water Distribution SCADA + 7-Meter Strip -->
              <div class="wu-col-left">
                <div class="wu-card flex-fill">
                  <div class="wu-card-head">
                    <h3>2D Water Distribution SCADA — Cikarang Plant</h3>
                    <div style="display:flex;align-items:center;gap:8px;font-size:11px;font-weight:700;color:#475569;">
                      <span><i style="display:inline-block;width:9px;height:3px;background:#0284c7;vertical-align:middle;margin-right:4px;"></i>Aliran Air Aktif</span>
                      <span><i style="display:inline-block;width:9px;height:3px;background:#ef4444;vertical-align:middle;margin-right:4px;"></i>Inlet OJI</span>
                      <button type="button" class="wu-btn" data-wu-photo="/img/water-distribution-schematic.jpg" style="padding:3px 8px;font-size:10.5px;">Skema Asli</button>
                    </div>
                  </div>
                  <div class="wu-card-body" style="padding:6px;">
                    <div class="wu-schem-stage">
                      <svg class="wu-schem-svg" viewBox="0 0 1120 470" preserveAspectRatio="xMidYMid meet" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                          <linearGradient id="wuTankGrad" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%" stop-color="#1d4ed8"/>
                            <stop offset="45%" stop-color="#2563eb"/>
                            <stop offset="100%" stop-color="#1e40af"/>
                          </linearGradient>
                          <linearGradient id="wuFrpGrad" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%" stop-color="#cbd5e1"/>
                            <stop offset="45%" stop-color="#f8fafc"/>
                            <stop offset="100%" stop-color="#94a3b8"/>
                          </linearGradient>
                          <linearGradient id="wuWaterFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.72"/>
                            <stop offset="100%" stop-color="#0284c7" stop-opacity="0.92"/>
                          </linearGradient>
                        </defs>

                        <!-- PIPING BACKGROUND (STATIC TRACKS) -->
                        <path class="wu-pipe-bg" d="M 18 228 L 210 228 L 210 132 L 320 132 L 320 262 L 368 262" />
                        <path class="wu-pipe-bg" d="M 122 104 L 122 228" />
                        <path class="wu-pipe-bg" d="M 88 228 L 88 378 L 166 378" />
                        <!-- 12T Ground Tank -> Phase 1 Roof Tanks -> Phase 1 Distribution -->
                        <path class="wu-pipe-bg" d="M 418 260 L 418 118 L 542 118" />
                        <path class="wu-pipe-bg" d="M 656 118 L 760 118 L 760 40 L 826 40 M 760 88 L 826 88 M 760 136 L 826 136 M 760 184 L 826 184 M 760 118 L 760 184" />
                        <!-- 12T Ground Tank -> Phase 2 Roof Tanks -> Phase 2 Distribution -->
                        <path class="wu-pipe-bg" d="M 438 260 L 438 332 L 542 332" />
                        <path class="wu-pipe-bg" d="M 656 332 L 760 332 L 760 262 L 826 262 M 760 310 L 826 310 M 760 358 L 826 358 M 760 406 L 826 406 M 760 332 L 760 406" />

                        <!-- ANIMATED FLOW STREAMS (Auto-pause when branch flow = 0!) -->
                        <path id="wpipe-kaw" class="wu-pipe-flow" d="M 18 228 L 210 228 L 210 132 L 320 132 L 320 262 L 368 262" />
                        <path id="wpipe-oji" class="wu-pipe-flow red" d="M 122 104 L 122 228" />
                        <path id="wpipe-prj" class="wu-pipe-flow cyan" d="M 88 228 L 88 378 L 166 378" />
                        <path id="wpipe-p1"  class="wu-pipe-flow cyan" d="M 418 260 L 418 118 L 760 118 L 760 40 L 826 40 M 760 88 L 826 88 M 760 136 L 826 136 M 760 184 L 826 184" />
                        <path id="wpipe-p2"  class="wu-pipe-flow teal" d="M 438 260 L 438 332 L 760 332 L 760 262 L 826 262 M 760 310 L 826 310 M 760 358 L 826 358 M 760 406 L 826 406" />

                        <!-- INLET SOURCE TAGS & METER NODES -->
                        <g transform="translate(10, 14)">
                          <rect width="186" height="44" rx="7" fill="#0f172a" stroke="#0284c7" stroke-width="2"/>
                          <text x="10" y="17" font-size="10" font-weight="800" fill="#7dd3fc">AIR KAWASAN · MTR-04</text>
                          <text id="wbadge-m4" x="10" y="35" font-size="11.5" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">-- m³</text>
                        </g>
                        <line x1="60" y1="58" x2="60" y2="218" stroke="#0284c7" stroke-width="1.5" stroke-dasharray="3 3"/>
                        <circle cx="60" cy="228" r="10" fill="#ffffff" stroke="#0284c7" stroke-width="2.5"/>
                        <text x="60" y="231" text-anchor="middle" font-size="8.5" font-weight="800" fill="#0284c7">M4</text>

                        <g transform="translate(10, 68)">
                          <rect width="186" height="44" rx="7" fill="#0f172a" stroke="#ef4444" stroke-width="2"/>
                          <text x="10" y="17" font-size="10" font-weight="800" fill="#fca5a5">AIR OJI · MTR-07</text>
                          <text id="wbadge-m7" x="10" y="35" font-size="11.5" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">-- m³</text>
                        </g>
                        <circle cx="122" cy="228" r="10" fill="#ffffff" stroke="#ef4444" stroke-width="2.5"/>
                        <text x="122" y="231" text-anchor="middle" font-size="8.5" font-weight="800" fill="#dc2626">M7</text>

                        <!-- PROJECT BRANCH (BOTTOM LEFT) -->
                        <circle cx="122" cy="378" r="10" fill="#ffffff" stroke="#0ea5e9" stroke-width="2.5"/>
                        <text x="122" y="381" text-anchor="middle" font-size="8.5" font-weight="800" fill="#0284c7">M5</text>
                        <g transform="translate(166, 338)">
                          <rect width="178" height="82" rx="8" fill="#ffffff" stroke="#0ea5e9" stroke-width="1.8"/>
                          <rect width="178" height="24" rx="8" fill="#0f172a"/>
                          <text x="10" y="16" font-size="10" font-weight="800" fill="#7dd3fc">PROJECT · MTR-05</text>
                          <text id="wbadge-m5" x="10" y="42" font-size="12.5" font-weight="800" fill="#0284c7" font-family="JetBrains Mono,monospace">-- m³</text>
                          <text x="10" y="58" font-size="10" font-weight="600" fill="#475569">1. Project (OJI3)</text>
                          <text x="10" y="72" font-size="10" font-weight="600" fill="#475569">2. Security Pos 1 &amp; Pos 2</text>
                        </g>

                        <!-- TRANSFER PUMP + 3x FRP FILTER COLUMNS -->
                        <g transform="translate(166, 212)">
                          <circle cx="16" cy="16" r="15" fill="#e0f2fe" stroke="#0284c7" stroke-width="2"/>
                          <polygon points="12,9 24,16 12,23" fill="#0284c7"/>
                          <text x="16" y="43" text-anchor="middle" font-size="9.5" font-weight="700" fill="#334155">Transfer</text>
                        </g>
                        <g transform="translate(222, 146)">
                          <rect x="0" y="8" width="24" height="96" rx="11" fill="url(#wuFrpGrad)" stroke="#64748b" stroke-width="1.5"/>
                          <rect x="32" y="8" width="24" height="96" rx="11" fill="url(#wuFrpGrad)" stroke="#64748b" stroke-width="1.5"/>
                          <rect x="64" y="8" width="24" height="96" rx="11" fill="url(#wuFrpGrad)" stroke="#64748b" stroke-width="1.5"/>
                          <rect x="6" y="0" width="12" height="10" rx="2" fill="#334155"/>
                          <rect x="38" y="0" width="12" height="10" rx="2" fill="#334155"/>
                          <rect x="70" y="0" width="12" height="10" rx="2" fill="#334155"/>
                          <text x="44" y="120" text-anchor="middle" font-size="10" font-weight="800" fill="#334155">3× FRP Filter</text>
                        </g>

                        <!-- 12T GROUND WATER TANK -->
                        <g transform="translate(366, 224)">
                          <rect x="0" y="0" width="108" height="92" rx="8" fill="#ffffff" stroke="#0369a1" stroke-width="2.5"/>
                          <rect x="4" y="28" width="100" height="60" rx="5" fill="url(#wuWaterFill)"/>
                          <line x1="4" y1="28" x2="104" y2="28" stroke="#7dd3fc" stroke-width="2"/>
                          <text x="54" y="20" text-anchor="middle" font-size="10" font-weight="800" fill="#0369a1">GROUND TANK</text>
                          <text x="54" y="64" text-anchor="middle" font-size="22" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">12T</text>
                        </g>

                        <!-- PHASE 1 BOOSTER + 2x 2T ROOF TANKS -->
                        <g transform="translate(462, 102)">
                          <circle cx="16" cy="16" r="15" fill="#e0f2fe" stroke="#0284c7" stroke-width="2"/>
                          <polygon points="12,9 24,16 12,23" fill="#0284c7"/>
                          <text x="16" y="-5" text-anchor="middle" font-size="10" font-weight="800" fill="#0369a1">Phase 1</text>
                        </g>
                        <g transform="translate(534, 62)">
                          <rect x="0" y="10" width="54" height="84" rx="12" fill="url(#wuTankGrad)" stroke="#1e3a8a" stroke-width="1.8"/>
                          <rect x="14" y="2" width="26" height="10" rx="3" fill="#1e3a8a"/>
                          <text x="27" y="58" text-anchor="middle" font-size="16" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">2T</text>
                          <rect x="64" y="10" width="54" height="84" rx="12" fill="url(#wuTankGrad)" stroke="#1e3a8a" stroke-width="1.8"/>
                          <rect x="78" y="2" width="26" height="10" rx="3" fill="#1e3a8a"/>
                          <text x="91" y="58" text-anchor="middle" font-size="16" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">2T</text>
                          <text x="59" y="110" text-anchor="middle" font-size="10" font-weight="800" fill="#1e3a8a">ROOF TANK P1 (4T)</text>
                        </g>
                        <g transform="translate(684, 102)">
                          <circle cx="16" cy="16" r="14" fill="#e0f2fe" stroke="#0284c7" stroke-width="2"/>
                          <polygon points="12,10 23,16 12,22" fill="#0284c7"/>
                        </g>

                        <!-- PHASE 2 BOOSTER + 2x 2T ROOF TANKS -->
                        <g transform="translate(462, 316)">
                          <circle cx="16" cy="16" r="15" fill="#ccfbf1" stroke="#0d9488" stroke-width="2"/>
                          <polygon points="12,9 24,16 12,23" fill="#0d9488"/>
                          <text x="16" y="-5" text-anchor="middle" font-size="10" font-weight="800" fill="#0f766e">Phase 2</text>
                        </g>
                        <g transform="translate(534, 276)">
                          <rect x="0" y="10" width="54" height="84" rx="12" fill="url(#wuTankGrad)" stroke="#1e3a8a" stroke-width="1.8"/>
                          <rect x="14" y="2" width="26" height="10" rx="3" fill="#1e3a8a"/>
                          <text x="27" y="58" text-anchor="middle" font-size="16" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">2T</text>
                          <rect x="64" y="10" width="54" height="84" rx="12" fill="url(#wuTankGrad)" stroke="#1e3a8a" stroke-width="1.8"/>
                          <rect x="78" y="2" width="26" height="10" rx="3" fill="#1e3a8a"/>
                          <text x="91" y="58" text-anchor="middle" font-size="16" font-weight="800" fill="#ffffff" font-family="JetBrains Mono,monospace">2T</text>
                          <text x="59" y="110" text-anchor="middle" font-size="10" font-weight="800" fill="#1e3a8a">ROOF TANK P2 (4T)</text>
                        </g>
                        <g transform="translate(684, 316)">
                          <circle cx="16" cy="16" r="14" fill="#ccfbf1" stroke="#0d9488" stroke-width="2"/>
                          <polygon points="12,10 23,16 12,22" fill="#0d9488"/>
                        </g>

                        <!-- PHASE 1 CONSUMERS (TOP RIGHT) -->
                        <g transform="translate(826, 16)">
                          <rect width="280" height="44" rx="7" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>
                          <rect width="5" height="44" rx="2.5" fill="#64748b"/>
                          <text x="14" y="18" font-size="11" font-weight="800" fill="#0f172a">Toilet Lt 1–3 &amp; Chiller #1 HVAC P1</text>
                          <text x="14" y="34" font-size="10" font-weight="600" fill="#64748b">Domestik &amp; Utility Phase 1 (Unmetered)</text>
                        </g>
                        <g transform="translate(826, 66)">
                          <rect width="280" height="44" rx="7" fill="#ffffff" stroke="#0284c7" stroke-width="1.8"/>
                          <rect width="5" height="44" rx="2.5" fill="#0284c7"/>
                          <text x="14" y="17" font-size="11" font-weight="800" fill="#0369a1">WTP · MTR-03</text>
                          <text id="wbadge-m3" x="14" y="35" font-size="13" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">-- m³</text>
                        </g>
                        <g transform="translate(826, 116)">
                          <rect width="280" height="44" rx="7" fill="#ffffff" stroke="#0d9488" stroke-width="1.8"/>
                          <rect width="5" height="44" rx="2.5" fill="#0d9488"/>
                          <text x="14" y="17" font-size="11" font-weight="800" fill="#0f766e">WTRO KCU · MTR-01</text>
                          <text id="wbadge-m1" x="14" y="35" font-size="13" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">-- m³</text>
                        </g>
                        <g transform="translate(826, 166)">
                          <rect width="280" height="36" rx="7" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>
                          <rect width="5" height="36" rx="2.5" fill="#38bdf8"/>
                          <text x="14" y="22" font-size="11" font-weight="800" fill="#334155">WTRO Dialyzer (Branch Phase 1)</text>
                        </g>

                        <!-- PHASE 2 CONSUMERS (BOTTOM RIGHT) -->
                        <g transform="translate(826, 240)">
                          <rect width="280" height="44" rx="7" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>
                          <rect width="5" height="44" rx="2.5" fill="#64748b"/>
                          <text x="14" y="18" font-size="11" font-weight="800" fill="#0f172a">Toilet Visitor · Chiller #3 &amp; Piovan · Kantin</text>
                          <text x="14" y="34" font-size="10" font-weight="600" fill="#64748b">Domestik &amp; Utility Phase 2</text>
                        </g>
                        <g transform="translate(826, 290)">
                          <rect width="280" height="44" rx="7" fill="#ffffff" stroke="#ea580c" stroke-width="1.8"/>
                          <rect width="5" height="44" rx="2.5" fill="#ea580c"/>
                          <text x="14" y="17" font-size="11" font-weight="800" fill="#c2410c">BOILER · MTR-02</text>
                          <text id="wbadge-m2" x="14" y="35" font-size="13" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">-- m³</text>
                        </g>
                        <g transform="translate(826, 340)">
                          <rect width="280" height="44" rx="7" fill="#ffffff" stroke="#7c3aed" stroke-width="1.8"/>
                          <rect width="5" height="44" rx="2.5" fill="#7c3aed"/>
                          <text x="14" y="17" font-size="11" font-weight="800" fill="#6d28d9">MESS PROJECT · MTR-06</text>
                          <text id="wbadge-m6" x="14" y="35" font-size="13" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">-- m³</text>
                        </g>
                        <g transform="translate(826, 390)">
                          <rect width="280" height="36" rx="7" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>
                          <rect width="5" height="36" rx="2.5" fill="#94a3b8"/>
                          <text x="14" y="22" font-size="11" font-weight="800" fill="#334155">Pantry Lt 1–2 · Biosynk · ETO</text>
                        </g>
                      </svg>
                    </div>
                  </div>
                </div>

                <!-- Compact 7-Meter Live SCADA Strip -->
                <div class="wu-meter-strip" id="wu-meter-strip"></div>
              </div>

              <!-- RIGHT COLUMN: Stacked Bar Chart + Compact Tabbed Detail Card -->
              <div class="wu-col-right">
                <div class="wu-card flex-fill" style="flex:1.15 1 0;">
                  <div class="wu-card-head">
                    <h3 id="wu-chart-title">Water Usage in December 2026</h3>
                  </div>
                  <div class="wu-card-body">
                    <div class="wu-chart-box"><canvas id="wu-chart-daily"></canvas><div id="wu-chart-tip" style="display:none;position:absolute;pointer-events:none;background:rgba(15,23,42,.95);color:#f8fafc;padding:8px 11px;border-radius:7px;font-size:11.5px;line-height:1.5;box-shadow:0 6px 18px rgba(0,0,0,.22);z-index:20;min-width:155px;border:1px solid rgba(56,189,248,.35);"></div></div>
                  </div>
                </div>

                <div class="wu-card flex-fill" style="flex:1 1 0;">
                  <div class="wu-card-head" style="flex-wrap:wrap;gap:6px;">
                    <div class="wu-subtabs" id="wu-subtabs">
                      <button type="button" class="wu-subtab active" data-wusub="bill">Tagihan Air</button>
                      <button type="button" class="wu-subtab" data-wusub="daily">Daily</button>
                      <button type="button" class="wu-subtab" data-wusub="yearly" id="wu-yr-title">Tahunan</button>
                      <button type="button" class="wu-subtab" data-wusub="balance">Neraca</button>
                    </div>
                    <div id="wu-bill-nav" style="display:flex;gap:4px;align-items:center;">
                      <button type="button" class="wu-nav-btn" id="wu-bill-prev" title="Bulan sebelumnya">‹</button>
                      <button type="button" class="wu-nav-btn" id="wu-bill-next" title="Bulan berikutnya">›</button>
                    </div>
                  </div>
                  <div class="wu-card-body" style="padding:6px 10px;">
                    <div class="wu-subpane active" id="wu-sub-bill">
                      <div class="wu-bill-hero" style="padding:4px 0 6px;">
                        <div class="wu-bill-month" id="wu-bill-lbl" style="font-size:20px;">--</div>
                        <div class="wu-bill-total" id="wu-bill-tot" style="font-size:18px;margin-top:2px;">--</div>
                        <div class="wu-bill-period" id="wu-bill-per">--</div>
                      </div>
                      <div class="wu-tbl-scroll"><table class="wu-tbl" id="wu-bill-tbl" style="margin-top:4px;"></table></div>
                    </div>
                    <div class="wu-subpane" id="wu-sub-daily">
                      <div class="wu-tbl-scroll">
                        <table class="wu-tbl">
                          <thead><tr><th>Tanggal ↓</th><th class="num">Total Harian</th></tr></thead>
                          <tbody id="wu-daily-sum-tb"></tbody>
                        </table>
                      </div>
                    </div>
                    <div class="wu-subpane" id="wu-sub-yearly">
                      <div class="wu-tbl-scroll">
                        <table class="wu-tbl">
                          <thead><tr><th>Bulan</th><th class="num">Air Kawasan</th><th class="num">Air OJI</th></tr></thead>
                          <tbody id="wu-yearly-tb"></tbody>
                        </table>
                      </div>
                    </div>
                    <div class="wu-subpane" id="wu-sub-balance">
                      <div class="wu-tbl-scroll">
                        <table class="wu-tbl" id="wu-balance-tbl"></table>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- ==================== PANE 2: DAILY LOGS (Gambar 7) ==================== -->
          <div class="wu-pane" id="wu-pane-logs">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap;">
              <div style="font-size:13px;font-weight:700;color:var(--wu-strong);" id="wu-logs-heading">Daily Logs (Hari Ini)</div>
              <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                <input class="wu-ctrl" type="search" id="wu-log-search" placeholder="Cari meteran / PIC..." style="min-width:160px;">
                <select class="wu-ctrl" id="wu-filter-meter" data-perm="water_view"><option value="">Semua Meteran</option></select>
                <button type="button" class="wu-btn primary" id="wu-btn-new" data-perm="water_input">+ Input Baru</button>
              </div>
            </div>
            <div class="wu-log-list" id="wu-log-list"></div>
          </div>

          <!-- ==================== PANE 3: INPUT DATA (Gambar 1, 2, 3) ==================== -->
          <div class="wu-pane" id="wu-pane-input" data-perm="water_input">
            <div class="wu-form-wrap">
              <form class="wu-form-card" id="wu-form" autocomplete="off" novalidate>
                <input type="hidden" id="wu-edit-id" value="">
                <div class="wu-form-head">
                  <img src="/img/pwa-192.png" alt="Water Usage">
                  <h3 id="wu-form-title">Input Data</h3>
                </div>
                <div class="wu-form-body">
                  <div class="wu-fgroup">
                    <label class="wu-flbl" for="wu-date">Tanggal</label>
                    <input class="wu-finput" type="date" id="wu-date" name="log_date" required>
                  </div>

                  <div class="wu-fgroup">
                    <label class="wu-flbl">Shift<span class="req">*</span></label>
                    <input type="hidden" id="wu-shift" name="shift" value="Shift 3">
                    <div class="wu-shift-grid" id="wu-shift-grid">
                      <button type="button" class="wu-shift-btn" data-shift="Shift 1">Shift 1</button>
                      <button type="button" class="wu-shift-btn" data-shift="Shift 2">Shift 2</button>
                      <button type="button" class="wu-shift-btn active" data-shift="Shift 3">Shift 3</button>
                    </div>
                  </div>

                  <div class="wu-fgroup">
                    <label class="wu-flbl">Lokasi Meteran<span class="req">*</span></label>
                    <input type="hidden" id="wu-meter" name="meter_id" value="">
                    <button type="button" class="wu-picker-btn" id="wu-open-loc">
                      <span id="wu-loc-label" style="color:#64748b;">Pilih Lokasi Meteran...</span>
                      <span style="color:#64748b;">▾</span>
                    </button>
                    <div class="wu-meter-meta" id="wu-meter-meta" style="display:none;">
                      <span>Stand lalu: <strong id="wu-mi-prev">--</strong></span>
                      <span>Format: <strong id="wu-mi-fmt">--</strong></span>
                      <span>Batas/hari: <strong id="wu-mi-limit">--</strong></span>
                    </div>
                  </div>

                  <div class="wu-fgroup" id="wu-photo-group">
                    <label class="wu-flbl">Foto Meteran</label>
                    <label class="wu-cam-box" for="wu-photo">
                      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                      <span id="wu-photo-lbl">Tap untuk ambil foto meteran</span>
                    </label>
                    <input type="file" id="wu-photo" name="photo" accept="image/*" capture="environment" hidden>
                    <div class="wu-photo-prev" id="wu-photo-prev">
                      <img id="wu-photo-img" alt="Preview foto meteran">
                      <button type="button" id="wu-photo-clear">Hapus</button>
                    </div>
                  </div>

                  <div class="wu-fgroup">
                    <label class="wu-flbl" for="wu-reading">Angka Meteran<span class="req">*</span></label>
                    <div class="wu-num-box">
                      <input type="text" inputmode="decimal" id="wu-reading" name="reading_m3" placeholder="0.000" required>
                      <button type="button" class="wu-step-btn" id="wu-dec-btn" aria-label="Kurangi">−</button>
                      <button type="button" class="wu-step-btn" id="wu-inc-btn" aria-label="Tambah">+</button>
                    </div>
                    <div class="wu-auto-box" id="wu-auto-box">
                      <span id="wu-auto-text">Pemakaian: <strong id="wu-usage">--</strong> m³</span>
                      <span class="wu-badge idle" id="wu-status">Pilih meteran & isi angka</span>
                    </div>
                  </div>

                  <div class="wu-fgroup">
                    <label class="wu-flbl" for="wu-pic">PIC<span class="req">*</span></label>
                    <input class="wu-finput" type="text" id="wu-pic" name="pic_name" placeholder="Nama petugas (mis. Deni / Reza)" required>
                  </div>

                  <div class="wu-fgroup" style="margin-bottom:4px;">
                    <label class="wu-flbl" for="wu-notes">Catatan</label>
                    <input class="wu-finput" type="text" id="wu-notes" name="notes" maxlength="500" placeholder="Opsional (mis. meteran berembun)">
                  </div>
                </div>
                <div class="wu-form-foot">
                  <button type="button" class="cancel" id="wu-cancel">Cancel</button>
                  <button type="submit" class="save" id="wu-submit">Save</button>
                </div>
              </form>
            </div>
          </div>

          <button type="button" class="wu-fab" id="wu-fab" title="Input Data Baru">+</button>

          <!-- Location Picker Modal (AppSheet Gambar 3) -->
          <div id="wu-loc-modal">
            <div class="wu-modal-box">
              <div class="wu-modal-head">Lokasi Meteran</div>
              <div class="wu-modal-search"><input type="search" id="wu-loc-search" placeholder="Search"></div>
              <div class="wu-loc-list" id="wu-loc-list"></div>
              <div class="wu-modal-foot"><button type="button" id="wu-loc-done">Done</button></div>
            </div>
          </div>

          <div id="wu-photo-modal"><img id="wu-photo-modal-img" alt="Foto meteran"></div>
        </section>

        <!-- ===========================================================
             VIEW 4: TRENDS & HISTORIAN
             =========================================================== -->
        <section class="view-section" id="view-trend">
          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Historical Trend &amp; Specification Compliance Explorer</h2>
              <div style="display:flex;gap:5px;align-items:center;">
                <span class="gf-panel-subtitle">Range:</span>
                <button class="btn btn-xs trend-range-btn" data-hours="1">Last 1h</button>
                <button class="btn btn-xs trend-range-btn" data-hours="6">Last 6h</button>
                <button class="btn btn-xs trend-range-btn btn-primary" data-hours="24">Last 24h</button>
                <button class="btn btn-xs trend-range-btn" data-hours="168">Last 7d</button>
              </div>
            </div>
            <div class="gf-panel-body" style="display:flex;flex-direction:column;gap:12px;">
              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                <div class="chip-list" id="trend-room-chips"></div>
                <div style="display:flex;gap:10px;font-size:11.5px;">
                  <a href="#" id="trend-select-cleanrooms"
                    style="color:var(--gf-blue-light);text-decoration:none;">Cleanrooms (6)</a>
                  <a href="#" id="trend-select-offices" style="color:var(--gf-blue-light);text-decoration:none;">Offices
                    (4)</a>
                  <a href="#" id="trend-select-all" style="color:var(--gf-blue-light);text-decoration:none;">All
                    (10)</a>
                </div>
              </div>

              <div class="grid-2-eq">
                <div class="gf-panel" style="background:#14161a;">
                  <div class="gf-panel-head">
                    <h3 class="gf-panel-title">Temperature Historian (°C)</h3>
                    <span class="gf-panel-subtitle">Multi-Zone Overlay</span>
                  </div>
                  <div class="gf-panel-body">
                    <div class="chart-wrap tall"><canvas id="canvas-trend-temp"></canvas></div>
                  </div>
                </div>
                <div class="gf-panel" style="background:#14161a;">
                  <div class="gf-panel-head">
                    <h3 class="gf-panel-title">Relative Humidity Historian (%RH)</h3>
                    <span class="gf-panel-subtitle">Multi-Zone Overlay</span>
                  </div>
                  <div class="gf-panel-body">
                    <div class="chart-wrap tall"><canvas id="canvas-trend-rh"></canvas></div>
                  </div>
                </div>
              </div>

              <div class="table-scroll">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>Zone</th>
                      <th>Temp Min</th>
                      <th>Temp Max</th>
                      <th>Temp Avg</th>
                      <th>RH Min</th>
                      <th>RH Max</th>
                      <th>RH Avg</th>
                      <th>Samples</th>
                      <th>In-Spec Compliance</th>
                    </tr>
                  </thead>
                  <tbody id="trend-stats-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- ===========================================================
             VIEW 5: ALARMS & DEVIATION LOG
             =========================================================== -->
        <section class="view-section" id="view-alarms">
          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Environmental Excursions, Alarms &amp; CAPA Log</h2>
              <div style="display:flex;gap:5px;">
                <button class="btn btn-xs alarm-filter-btn btn-primary" data-status="all">All</button>
                <button class="btn btn-xs alarm-filter-btn" data-status="ACTIVE">Active</button>
                <button class="btn btn-xs alarm-filter-btn" data-status="CLEARED">Cleared</button>
              </div>
            </div>
            <div class="gf-panel-body" style="padding:0;">
              <div class="table-scroll">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Status</th>
                      <th>Zone</th>
                      <th>Event Type</th>
                      <th>Severity</th>
                      <th>Peak / Limit</th>
                      <th>Started</th>
                      <th>Cleared</th>
                      <th>Duration</th>
                      <th>Acknowledgement &amp; Corrective Action</th>
                      <th class="it-only-cell">Action</th>
                    </tr>
                  </thead>
                  <tbody id="alarms-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="grid-2-eq it-only" id="alarms-tech-logs">
            <div class="gf-panel">
              <div class="gf-panel-head">
                <h2 class="gf-panel-title">Alert Dispatch Log (Telegram &amp; Escalation Email)</h2>
                <button class="btn btn-xs" id="btn-test-tg-quick">Test Telegram</button>
              </div>
              <div class="gf-panel-body" style="padding:0;max-height:320px;overflow-y:auto;">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>Timestamp</th>
                      <th>Channel</th>
                      <th>Payload</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody id="notif-tbody"></tbody>
                </table>
              </div>
            </div>

            <div class="gf-panel">
              <div class="gf-panel-head">
                <h2 class="gf-panel-title">System Audit Trail (21 CFR Part 11 Style)</h2>
              </div>
              <div class="gf-panel-body" style="padding:0;max-height:320px;overflow-y:auto;">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>Timestamp</th>
                      <th>User</th>
                      <th>Action</th>
                      <th>Detail</th>
                    </tr>
                  </thead>
                  <tbody id="audit-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- ===========================================================
             VIEW 6: COMPLIANCE REPORTS (CSV / PDF EXPORT)
             =========================================================== -->
        <section class="view-section" id="view-reports">
          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">GMP Compliance Report Generator (CSV / Printable QA PDF)</h2>
              <div style="display:flex;gap:8px;">
                <button class="btn btn-primary btn-xs" id="btn-download-csv">Download CSV (Excel)</button>
                <button class="btn btn-xs" id="btn-print-report">Print / Save PDF</button>
              </div>
            </div>
            <div class="gf-panel-body" style="display:flex;flex-direction:column;gap:12px;">
              <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
                <div>
                  <label style="display:block;font-size:11px;color:#8e9299;margin-bottom:4px;">Report Type</label>
                  <select class="input" id="rep-type" style="min-width:260px;">
                    <option value="env">Hourly Environmental Summary (Temp &amp; RH)</option>
                    <option value="alarm">Deviation, Alarm &amp; Corrective Action Report</option>
                    <option value="water">Daily City Water Utility Consumption</option>
                  </select>
                </div>
                <div>
                  <label style="display:block;font-size:11px;color:#8e9299;margin-bottom:4px;">Period</label>
                  <select class="input" id="rep-hours">
                    <option value="24">Last 24 Hours</option>
                    <option value="168" selected>Last 7 Days</option>
                    <option value="720">Last 30 Days</option>
                  </select>
                </div>
                <div>
                  <label style="display:block;font-size:11px;color:#8e9299;margin-bottom:4px;">Zone Filter</label>
                  <select class="input" id="rep-room">
                    <option value="all">All Zones (10)</option>
                  </select>
                </div>
                <button class="btn btn-primary" id="btn-preview-report">Generate Preview</button>
              </div>

              <div class="gf-panel-subtitle" id="rep-meta-info">Loading report preview...</div>

              <div class="table-scroll" style="max-height:440px;overflow-y:auto;border:1px solid #2c3235;">
                <table class="gf-table" id="rep-preview-table">
                  <thead id="rep-thead"></thead>
                  <tbody id="rep-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- ===========================================================
             VIEW 7: OT DIAGNOSTICS & MQTT (IT/OT ONLY)
             =========================================================== -->
        <section class="view-section" id="view-diagnostics">
          <div class="stat-row">
            <div class="stat-panel">
              <div class="stat-label"><span>MQTT Broker (Mosquitto/Aedes)</span><span class="state-tag state-ok">TCP
                  1883</span></div>
              <div class="stat-value-row"><span class="stat-value mono" style="font-size:20px;"
                  id="diag-mqtt-state">CONNECTED</span></div>
              <div class="stat-meta"><span>WS Port: 9001</span><span>Zigbee2MQTT Schema</span></div>
              <div class="stat-bar"></div>
            </div>
            <div class="stat-panel">
              <div class="stat-label"><span>Zigbee Coordinator</span><span class="mono">USB</span></div>
              <div class="stat-value-row"><span class="stat-value mono" style="font-size:20px;">ZBDongle-P</span></div>
              <div class="stat-meta"><span>IEEE 802.15.4 · 2.4 GHz</span><span>11 Active Nodes</span></div>
              <div class="stat-bar blue"></div>
            </div>
            <div class="stat-panel">
              <div class="stat-label"><span>Time-Series Historian</span><span>On-Premise</span></div>
              <div class="stat-value-row"><span class="stat-value mono" style="font-size:20px;">SQLite / Influx</span>
              </div>
              <div class="stat-meta"><span>7d Env · 30d Utility</span><span>WAL Enabled</span></div>
              <div class="stat-bar blue"></div>
            </div>
            <div class="stat-panel">
              <div class="stat-label"><span>Rule &amp; Alarm Engine</span><span>Node-RED Equiv.</span></div>
              <div class="stat-value-row"><span class="stat-value mono" style="font-size:20px;">ACTIVE</span></div>
              <div class="stat-meta"><span>Eval Cycle: 2.5s</span><span>Auto-Escalation</span></div>
              <div class="stat-bar"></div>
            </div>
          </div>

          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Live MQTT Telemetry Stream (zigbee2mqtt/+)</h2>
              <div style="display:flex;gap:8px;align-items:center;">
                <a href="http://localhost:9001/raw" target="_blank" class="btn btn-xs">Open Raw Monitor (Port 9001)</a>
              </div>
            </div>
            <div class="gf-panel-body">
              <div class="log-console" id="overview-mqtt-log">Awaiting Zigbee2MQTT telemetry packets...</div>
            </div>
          </div>

          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Field Device Health (Battery &amp; Link Quality Index)</h2>
            </div>
            <div class="gf-panel-body" style="padding:0;">
              <div class="table-scroll">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>MQTT Topic</th>
                      <th>Hardware Model</th>
                      <th>Battery</th>
                      <th>Link Quality (LQI)</th>
                      <th>Last Seen</th>
                      <th>Simulator Mode</th>
                    </tr>
                  </thead>
                  <tbody id="diag-nodes-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- ===========================================================
             VIEW 8: SETTINGS & BOM (IT/OT ONLY)
             =========================================================== -->
        <section class="view-section" id="view-settings">
          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Zone Setpoints, Tolerance Limits &amp; Calibration Schedule (10 Zones)</h2>
              <span class="gf-panel-subtitle">All configuration changes are logged in the System Audit Trail</span>
            </div>
            <div class="gf-panel-body" style="padding:0;">
              <div class="table-scroll">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>Zone</th>
                      <th>Area</th>
                      <th>Temp SP (°C)</th>
                      <th>Tolerance (±°C)</th>
                      <th>RH Min (%)</th>
                      <th>RH Max (%)</th>
                      <th>Calibration Due</th>
                      <th>Save</th>
                    </tr>
                  </thead>
                  <tbody id="settings-rooms-tbody"></tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="grid-2-eq">
            <div class="gf-panel">
              <div class="gf-panel-head">
                <h2 class="gf-panel-title">Alarm Engine Parameters &amp; Alert Integrations</h2>
              </div>
              <div class="gf-panel-body" style="display:flex;flex-direction:column;gap:10px;">
                <div class="grid-2-eq">
                  <div>
                    <label style="font-size:11px;color:#8e9299;">Out-of-Spec Alarm Delay (sec)</label>
                    <input type="number" class="input" id="set-alarm-delay" style="width:100%;margin-top:3px;" />
                  </div>
                  <div>
                    <label style="font-size:11px;color:#8e9299;">Sensor Offline Timeout (sec)</label>
                    <input type="number" class="input" id="set-offline-s" style="width:100%;margin-top:3px;" />
                  </div>
                  <div>
                    <label style="font-size:11px;color:#8e9299;">Low Battery Threshold (%)</label>
                    <input type="number" class="input" id="set-lowbatt" style="width:100%;margin-top:3px;" />
                  </div>
                  <div>
                    <label style="font-size:11px;color:#8e9299;">Unacknowledged Escalation (min)</label>
                    <input type="number" class="input" id="set-escalation" style="width:100%;margin-top:3px;" />
                  </div>
                </div>
                <div>
                  <label style="font-size:11px;color:#8e9299;">Telegram Bot Token (Leave blank for Simulation
                    Mode)</label>
                  <input type="text" class="input" id="set-tg-token" placeholder="123456:ABC-DEF..."
                    style="width:100%;margin-top:3px;" />
                </div>
                <div>
                  <label style="font-size:11px;color:#8e9299;">Telegram Engineering Group Chat ID</label>
                  <input type="text" class="input" id="set-tg-chat" placeholder="-100123456789"
                    style="width:100%;margin-top:3px;" />
                </div>
                <div>
                  <label style="font-size:11px;color:#8e9299;">Escalation Email Recipients (Supervisor &amp; QA)</label>
                  <input type="text" class="input" id="set-email-to" style="width:100%;margin-top:3px;" />
                </div>
                <div style="display:flex;gap:8px;margin-top:4px;">
                  <button class="btn btn-primary" id="btn-save-settings">Save Settings</button>
                  <button class="btn" id="btn-test-telegram">Test Telegram</button>
                  <button class="btn" id="btn-test-email">Test Email</button>
                </div>
              </div>
            </div>

            <div class="gf-panel">
              <div class="gf-panel-head">
                <h2 class="gf-panel-title">User Accounts &amp; Role-Based Access Control (RBAC)</h2>
              </div>
              <div class="gf-panel-body" style="display:flex;flex-direction:column;gap:10px;">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>Username</th>
                      <th>Full Name</th>
                      <th>Role</th>
                    </tr>
                  </thead>
                  <tbody id="users-tbody"></tbody>
                </table>
                <div style="border-top:1px solid #2c3235;padding-top:10px;">
                  <div style="font-size:12px;font-weight:600;margin-bottom:6px;">Create / Update Account</div>
                  <div class="grid-2-eq">
                    <input type="text" class="input" id="usr-username" placeholder="Username" />
                    <input type="text" class="input" id="usr-name" placeholder="Full Name" />
                    <select class="input" id="usr-role">
                      <option value="director">Director / Executive (Read-Only View)</option>
                      <option value="engineer">Engineer (ACK &amp; Config)</option>
                      <option value="qa">QA Officer (Audit &amp; Export)</option>
                      <option value="admin">IT/OT Admin (Full Access)</option>
                    </select>
                    <input type="password" class="input" id="usr-pass" placeholder="Password (min 6)" />
                  </div>
                  <button class="btn btn-primary" id="btn-save-user" style="margin-top:8px;">Save Account</button>
                </div>
              </div>
            </div>
          </div>

          <!-- BOM & CAPEX Reference -->
          <div class="gf-panel">
            <div class="gf-panel-head">
              <h2 class="gf-panel-title">Bill of Material (BOM) &amp; CAPEX Estimate</h2>
              <span class="state-tag state-ok mono">Total CAPEX: IDR 9,947,500</span>
            </div>
            <div class="gf-panel-body" style="padding:0;">
              <div class="table-scroll">
                <table class="gf-table">
                  <thead>
                    <tr>
                      <th>No</th>
                      <th>Component</th>
                      <th>Model / Key Specifications</th>
                      <th>Qty</th>
                      <th>Unit Price</th>
                      <th>Subtotal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr>
                      <td>1</td>
                      <td>Temp &amp; RH Sensor</td>
                      <td>SONOFF SNZB-02P (Zigbee 3.0, ±0.2°C / ±2%RH, CR2477)</td>
                      <td>10 units</td>
                      <td class="mono">IDR 450,000</td>
                      <td class="mono">IDR 4,500,000</td>
                    </tr>
                    <tr>
                      <td>2</td>
                      <td>Zigbee Coordinator</td>
                      <td>SONOFF ZBDongle-P (CC2652P, USB Interface)</td>
                      <td>1 unit</td>
                      <td class="mono">IDR 350,000</td>
                      <td class="mono">IDR 350,000</td>
                    </tr>
                    <tr>
                      <td>3</td>
                      <td>City Water Meter DN25</td>
                      <td>ZENNER MTKD-N-ST DN25 (10 L/pulse, Q3 6.3 m³/h)</td>
                      <td>1 unit</td>
                      <td class="mono">IDR 1,800,000</td>
                      <td class="mono">IDR 1,800,000</td>
                    </tr>
                    <tr>
                      <td>4</td>
                      <td>Zigbee Meter Interface</td>
                      <td>Develco ZHEMI101 (Pulse/Reed to Zigbee2MQTT)</td>
                      <td>1 unit</td>
                      <td class="mono">IDR 1,250,000</td>
                      <td class="mono">IDR 1,250,000</td>
                    </tr>
                    <tr>
                      <td>5</td>
                      <td>Installation Materials</td>
                      <td>Mounting brackets, IP65 enclosure, conduit &amp; wiring</td>
                      <td>1 lot</td>
                      <td class="mono">IDR 750,000</td>
                      <td class="mono">IDR 750,000</td>
                    </tr>
                    <tr>
                      <td colspan="5" style="text-align:right;font-weight:600;">Total Hardware + Installation &amp;
                        Commissioning (15%)</td>
                      <td class="mono" style="font-weight:700;color:#73bf69;">IDR 9,947,500</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </section>



        <!-- ===========================================================
             VIEW: ENERGY & PLTS (kWh) — Real Factory DATALOG SCADA
             =========================================================== -->
        <section class="view-section" id="view-energy">
          <style>
            .dashboard-canvas:has(#view-energy.active) { padding: 0 !important; }
            #view-energy { background: #dfe7f0; color: #1e293b; border-radius: 0; padding: 10px 12px; min-height: calc(100vh - 48px); }
            #view-energy.active {
              height: calc(100vh - 48px); max-height: calc(100vh - 48px);
              display: flex; flex-direction: column; overflow: hidden;
            }
            #view-energy .en-bar { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; background: #fff; border: 1px solid #bdccdc; border-radius: 8px; padding: 7px 12px; margin-bottom: 8px; box-shadow: 0 2px 6px rgba(15,23,42,.05); flex-shrink: 0; }
            #view-energy .en-bar h2 { margin: 0; font-size: 15.5px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px; }
            #view-energy .en-tabs { display: inline-flex; gap: 4px; background: #f1f5f9; padding: 3px; border-radius: 7px; }
            #view-energy .en-tab { border: 0; background: transparent; color: #475569; font-size: 12px; font-weight: 700; padding: 5px 12px; border-radius: 5px; cursor: pointer; white-space: nowrap; }
            #view-energy .en-tab.active { background: #0284c7; color: #fff; box-shadow: 0 1px 3px rgba(2,132,199,.3); }
            #view-energy .en-pane { display: none; }
            #view-energy .en-pane.active { display: flex; flex-direction: column; flex: 1 1 0; min-height: 0; gap: 8px; }
            #view-energy .en-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-bottom: 0; flex-shrink: 0; }
            #view-energy .en-kpi { background: #fff; border: 1px solid #bdccdc; border-radius: 8px; padding: 8px 12px; box-shadow: 0 2px 6px rgba(15,23,42,.05); position: relative; overflow: hidden; }
            #view-energy .en-kpi::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; background: #0284c7; }
            #view-energy .en-kpi.solar::before { background: #10b981; }
            #view-energy .en-kpi.peak::before { background: #f59e0b; }
            #view-energy .en-kpi.cost::before { background: #6366f1; }
            #view-energy .en-kpi .lbl { font-size: 10.5px; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: .4px; }
            #view-energy .en-kpi .val { font-family: 'JetBrains Mono', monospace; font-size: clamp(17px, 1.5vw, 22px); font-weight: 800; color: #0b1324; margin-top: 3px; }
            #view-energy .en-kpi .val small { font-size: 11.5px; color: #64748b; font-weight: 600; margin-left: 3px; }
            #view-energy .en-kpi .sub { font-size: 10.5px; color: #475569; font-weight: 600; margin-top: 2px; }
            #view-energy .en-grid { display: grid; grid-template-columns: 1.45fr 1fr; gap: 10px; flex: 0.92 1 0; min-height: 0; margin-bottom: 0; }
            #view-energy .en-card { background: #fff; border: 1px solid #bdccdc; border-radius: 8px; box-shadow: 0 2px 6px rgba(15,23,42,.05); overflow: hidden; display: flex; flex-direction: column; min-height: 0; }
            #view-energy .en-card-head { display: flex; justify-content: space-between; align-items: center; padding: 8px 12px; border-bottom: 1px solid #e2e8f0; flex-shrink: 0; }
            #view-energy .en-card-head h3 { margin: 0; font-size: 13.5px; font-weight: 800; color: #0f172a; }
            #view-energy .en-card-body { padding: 8px 12px; flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            #view-energy .en-chart-box { flex: 1 1 0; min-height: 0; height: auto; position: relative; }
            #view-energy .en-chart-box canvas { position: absolute; inset: 0; width: 100%; height: 100%; }
            #view-energy .en-rank-row { display: grid; grid-template-columns: 145px 1fr 82px; align-items: center; gap: 10px; margin-bottom: 7px; font-size: 12px; font-weight: 600; }
            #view-energy .en-rank-track { height: 9px; background: #e2e8f0; border-radius: 99px; overflow: hidden; }
            #view-energy .en-rank-fill { height: 100%; border-radius: 99px; background: linear-gradient(90deg, #0284c7, #38bdf8); transition: width .4s ease; }
            #view-energy table.en-tbl { width: 100%; border-collapse: collapse; font-size: 12px; }
            #view-energy table.en-tbl th { position: sticky; top: 0; text-align: left; font-size: 10.5px; color: #475569; font-weight: 800; padding: 8px 10px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; text-transform: uppercase; letter-spacing: .3px; z-index: 2; }
            #view-energy table.en-tbl td { padding: 7px 10px; border-bottom: 1px solid #f1f5f9; color: #1e293b; white-space: nowrap; }
            #view-energy table.en-tbl th.num, #view-energy table.en-tbl td.num { text-align: right; font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
            #view-energy .en-pill { display: inline-flex; align-items: center; gap: 5px; font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 99px; }
            #view-energy .en-pill.on { background: #dcfce7; color: #15803d; }
            #view-energy .en-pill.off { background: #f1f5f9; color: #64748b; }
            #view-energy .en-pill.maint { background: #fef3c7; color: #b45309; border: 1px solid #fcd34d; }
            #view-energy .en-gpills { display: flex; gap: 6px; flex-wrap: wrap; padding: 8px 12px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; flex-shrink: 0; }
            #view-energy .en-gpill { border: 1px solid #cbd5e1; background: #fff; color: #334155; font-size: 11.5px; font-weight: 600; padding: 4px 10px; border-radius: 99px; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
            #view-energy .en-gpill:hover { border-color: #0284c7; color: #0284c7; }
            #view-energy .en-gpill.active { background: #0284c7; border-color: #0284c7; color: #fff; }
            #view-energy .en-gpill .m-tag { font-size: 9.5px; background: #fef3c7; color: #b45309; padding: 0 5px; border-radius: 99px; font-weight: 700; }
            #view-energy .en-gpill.active .m-tag { background: rgba(255,255,255,.22); color: #fff; }
            #view-energy .en-cat { font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 4px; text-transform: uppercase; background: #e0f2fe; color: #0369a1; }
            #view-energy .en-cat.solar { background: #dcfce7; color: #15803d; }
            #view-energy .en-cat.hvac { background: #e0e7ff; color: #4338ca; }
            #view-energy .en-cat.production { background: #fef3c7; color: #b45309; }
            #view-energy .en-cat.utility { background: #f3e8ff; color: #7e22ce; }
            #view-energy .en-cat.office { background: #f1f5f9; color: #475569; }
            /* Animated 2D Single-Line Power Flow Diagram (SLD — Hero SCADA Visual) */
            @keyframes enFlow { from { stroke-dashoffset: 40; } to { stroke-dashoffset: 0; } }
            @keyframes enSolarFlow { from { stroke-dashoffset: 32; } to { stroke-dashoffset: 0; } }
            #view-energy .en-sld-card {
              background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
              border: 1px solid #bdccdc; border-radius: 8px; margin-bottom: 0;
              box-shadow: 0 3px 12px rgba(15, 23, 42, .06); overflow: hidden;
              display: flex; flex-direction: column; flex: 1.25 1 0; min-height: 0;
            }
            #view-energy .en-sld-stage {
              position: relative; width: 100%; flex: 1 1 0; min-height: 0;
              background-color: #f8fafc;
              background-image: radial-gradient(#cbd5e1 1px, transparent 1px);
              background-size: 16px 16px; padding: 6px 10px;
              display: flex; align-items: center; justify-content: center;
            }
            #view-energy .en-sld-svg { width: 100%; height: 100%; display: block; }
            #view-energy .en-wire { fill: none; stroke: #cbd5e1; stroke-width: 5; stroke-linecap: round; stroke-linejoin: round; }
            #view-energy .en-wire-flow { fill: none; stroke: #0284c7; stroke-width: 3.5; stroke-dasharray: 10 10; stroke-linecap: round; stroke-linejoin: round; animation: enFlow 1.05s linear infinite; }
            #view-energy .en-wire-flow.solar { stroke: #10b981; stroke-dasharray: 8 8; animation: enSolarFlow .82s linear infinite; }
            #view-energy .en-wire-flow.paused { stroke: #94a3b8; animation: none !important; opacity: .35; stroke-dasharray: 4 6; }
            #view-energy .en-node { cursor: pointer; transition: transform .15s ease, filter .15s ease; }
            #view-energy .en-node:hover { filter: drop-shadow(0 4px 10px rgba(2, 132, 199, .24)); }
            #view-energy .en-node.selected rect.en-nbox { stroke: #0284c7 !important; stroke-width: 2.5 !important; fill: #eff6ff !important; }
            #view-energy .rst-bars { display: inline-flex; align-items: center; gap: 4px; font-family: 'JetBrains Mono', monospace; font-size: 10.5px; }
            #view-energy .rst-chip { padding: 1px 5px; border-radius: 3px; font-weight: 700; }
            #view-energy .rst-r { background: #fee2e2; color: #b91c1c; }
            #view-energy .rst-s { background: #fef3c7; color: #b45309; }
            #view-energy .rst-t { background: #e0f2fe; color: #0369a1; }
            @media (max-width: 1180px) {
              #view-energy.active { height: auto; max-height: none; overflow: visible; }
              #view-energy .en-kpis { grid-template-columns: repeat(2, 1fr); }
              #view-energy .en-grid { grid-template-columns: 1fr; }
              #view-energy .en-sld-stage { min-height: 290px; }
              #view-energy .en-chart-box { min-height: 220px; }
            }
          </style>

          <div class="en-bar">
            <h2>
              <span style="width:28px;height:28px;border-radius:7px;background:#e0f2fe;color:#0284c7;display:inline-flex;align-items:center;justify-content:center;">⚡</span>
              Energy &amp; PLTS Monitoring (kWh)
              <span style="font-size:11px;font-weight:700;background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:99px;" id="en-src-badge">BMS_ENERGY · Menunggu data</span>
            </h2>
            <div class="en-tabs" id="en-tabs">
              <button type="button" class="en-tab active" data-entab="overview">2D Network &amp; Overview</button>
              <button type="button" class="en-tab" data-entab="meters">Daftar 62 Meter (EM 1–8)</button>
            </div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <input type="month" id="en-month" style="background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:5px 10px;font-size:12px;color:#0f172a;">
              <button type="button" id="en-export" class="btn btn-xs">Export CSV</button>
            </div>
          </div>

          <!-- PANE 1: 1-PAGE OVERVIEW + 2D ANIMATED ELECTRICAL NETWORK (SLD) -->
          <div class="en-pane active" id="en-pane-overview">
            <div class="en-kpis">
              <div class="en-kpi">
                <div class="lbl">Total Grid PLN (LVMDP 1+2)</div>
                <div class="val"><span id="en-k-grid">--</span><small>kWh</small></div>
                <div class="sub" id="en-k-grid-sub">Bulan berjalan</div>
              </div>
              <div class="en-kpi solar">
                <div class="lbl">PLTS Solar Rooftop</div>
                <div class="val" style="color:#059669;"><span id="en-k-plts">--</span><small>kWh</small></div>
                <div class="sub" id="en-k-solar-pct">--% bauran energi hijau</div>
              </div>
              <div class="en-kpi peak">
                <div class="lbl">Peak Demand PLN (Datalog 10m)</div>
                <div class="val"><span id="en-k-peak">--</span><small>kW</small></div>
                <div class="sub" id="en-k-days">-- hari tercatat</div>
              </div>
              <div class="en-kpi cost">
                <div class="lbl">Estimasi Biaya PLN</div>
                <div class="val"><span id="en-k-cost">--</span></div>
                <div class="sub" id="en-k-save" style="color:#059669;font-weight:700;">Hemat PLTS: --</div>
              </div>
            </div>

            <!-- HERO 2D ANIMATED ELECTRICAL NETWORK FLOW (SINGLE-LINE DIAGRAM) -->
            <div class="en-sld-card">
              <div class="en-card-head">
                <h3>2D Plant Electrical Network Flow — Single-Line Diagram (CUBICAL · LVMDP · PLTS → EM 2–8)</h3>
                <div style="display:flex;align-items:center;gap:12px;font-size:11px;font-weight:700;color:#475569;">
                  <span><i style="display:inline-block;width:10px;height:3px;background:#0284c7;vertical-align:middle;margin-right:4px;"></i>Aliran PLN Grid</span>
                  <span><i style="display:inline-block;width:10px;height:3px;background:#10b981;vertical-align:middle;margin-right:4px;"></i>Aliran PLTS Solar</span>
                  <span style="color:#0284c7;">Klik blok EM 2–8 untuk detail meter</span>
                </div>
              </div>
              <div class="en-sld-stage">
                <svg id="en-sld-svg" class="en-sld-svg" viewBox="0 0 1110 294" preserveAspectRatio="xMidYMid meet" xmlns="http://www.w3.org/2000/svg">
                  <!-- STATIC BUS & FEEDER WIRES -->
                  <path class="en-wire" d="M 192 80 L 254 80 L 254 62 L 302 62 M 254 80 L 254 146 L 302 146" />
                  <path class="en-wire" d="M 192 224 L 560 224 L 560 150" />
                  <path class="en-wire" d="M 484 62 L 560 62 L 560 266 M 484 146 L 560 146" />
                  <path class="en-wire" d="M 560 26 L 650 26 M 560 66 L 650 66 M 560 106 L 650 106 M 560 146 L 650 146 M 560 186 L 650 186 M 560 226 L 650 226 M 560 266 L 650 266" />

                  <!-- ANIMATED LIVE POWER FLOW LINES -->
                  <path id="ew-cub1" class="en-wire-flow" d="M 192 80 L 254 80 L 254 62 L 302 62" />
                  <path id="ew-cub2" class="en-wire-flow" d="M 192 80 L 254 80 L 254 146 L 302 146" />
                  <path id="ew-plts" class="en-wire-flow solar" d="M 192 224 L 560 224 L 560 150" />
                  <path id="ew-bus1" class="en-wire-flow" d="M 484 62 L 560 62 L 560 146" />
                  <path id="ew-bus2" class="en-wire-flow" d="M 484 146 L 560 146 L 560 266" />
                  <path id="ew-g2" class="en-wire-flow" d="M 560 62 L 560 26 L 650 26" />
                  <path id="ew-g3" class="en-wire-flow" d="M 560 66 L 650 66" />
                  <path id="ew-g4" class="en-wire-flow" d="M 560 106 L 650 106" />
                  <path id="ew-g5" class="en-wire-flow" d="M 560 146 L 650 146" />
                  <path id="ew-g6" class="en-wire-flow" d="M 560 186 L 650 186" />
                  <path id="ew-g7" class="en-wire-flow" d="M 560 226 L 650 226" />
                  <path id="ew-g8" class="en-wire-flow" d="M 560 266 L 650 266" />

                  <!-- MAIN 380V BUSBAR HIGHLIGHT -->
                  <rect x="556" y="18" width="8" height="258" rx="4" fill="#0f172a" />
                  <text x="548" y="147" text-anchor="middle" font-size="9" font-weight="800" fill="#475569" transform="rotate(-90 548 147)">MAIN BUSBAR 380V</text>

                  <!-- NODE 1: PLN GRID 20kV CUBICAL -->
                  <g transform="translate(14, 34)">
                    <rect width="178" height="92" rx="8" fill="#0f172a" stroke="#0284c7" stroke-width="2.2"/>
                    <rect width="178" height="24" rx="8" fill="#0284c7"/>
                    <text x="12" y="16" font-size="10.5" font-weight="800" fill="#ffffff">PLN 20kV · CUBICAL</text>
                    <text id="sld-cub-kw" x="12" y="54" font-size="22" font-weight="800" fill="#38bdf8" font-family="JetBrains Mono,monospace">-- kW</text>
                    <text id="sld-cub-kwh" x="12" y="76" font-size="10.5" font-weight="700" fill="#cbd5e1" font-family="JetBrains Mono,monospace">RAW: --</text>
                  </g>

                  <!-- NODE 2: PLTS SOLAR ROOFTOP -->
                  <g transform="translate(14, 178)">
                    <rect width="178" height="92" rx="8" fill="#064e3b" stroke="#10b981" stroke-width="2.2"/>
                    <rect width="178" height="24" rx="8" fill="#10b981"/>
                    <text x="12" y="16" font-size="10.5" font-weight="800" fill="#ffffff">PLTS SOLAR ROOFTOP</text>
                    <text id="sld-plts-kw" x="12" y="54" font-size="22" font-weight="800" fill="#6ee7b7" font-family="JetBrains Mono,monospace">-- kW</text>
                    <text id="sld-plts-sub" x="12" y="76" font-size="10" font-weight="700" fill="#d1fae5" font-family="JetBrains Mono,monospace">Bln: -- kWh</text>
                  </g>

                  <!-- NODE 3: LVMDP 1 -->
                  <g transform="translate(302, 24)">
                    <rect width="182" height="74" rx="8" fill="#ffffff" stroke="#0284c7" stroke-width="2"/>
                    <rect width="6" height="74" rx="3" fill="#0284c7"/>
                    <text x="16" y="21" font-size="11" font-weight="800" fill="#0369a1">TRAFO 1 · LVMDP 1</text>
                    <text id="sld-lv1-kw" x="16" y="45" font-size="18" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">-- kW</text>
                    <text id="sld-lv1-kwh" x="16" y="63" font-size="10" font-weight="700" fill="#64748b" font-family="JetBrains Mono,monospace">Bln: -- kWh</text>
                  </g>

                  <!-- NODE 4: LVMDP 2 -->
                  <g transform="translate(302, 110)">
                    <rect width="182" height="74" rx="8" fill="#ffffff" stroke="#0ea5e9" stroke-width="2"/>
                    <rect width="6" height="74" rx="3" fill="#0ea5e9"/>
                    <text x="16" y="21" font-size="11" font-weight="800" fill="#0369a1">TRAFO 2 · LVMDP 2</text>
                    <text id="sld-lv2-kw" x="16" y="45" font-size="18" font-weight="800" fill="#0f172a" font-family="JetBrains Mono,monospace">-- kW</text>
                    <text id="sld-lv2-kwh" x="16" y="63" font-size="10" font-weight="700" fill="#64748b" font-family="JetBrains Mono,monospace">Bln: -- kWh</text>
                  </g>

                  <!-- DYNAMIC 7 FEEDER GROUPS (EM 2..EM 8) RENDERED BY renderEnergySld() -->
                  <g id="en-sld-groups"></g>
                </svg>
              </div>
            </div>

            <div class="en-grid">
              <div class="en-card">
                <div class="en-card-head">
                  <h3 id="en-chart-title">Pemakaian Listrik Harian — PLN Grid vs PLTS Solar (kWh)</h3>
                  <span style="font-size:11px;font-weight:700;color:#475569;" id="en-latest-dt">--</span>
                </div>
                <div class="en-card-body">
                  <div class="en-chart-box">
                    <canvas id="en-chart-daily"></canvas>
                    <div id="en-chart-tip" style="display:none;position:absolute;pointer-events:none;background:rgba(15,23,42,.95);color:#f8fafc;padding:8px 11px;border-radius:7px;font-size:11.5px;line-height:1.5;box-shadow:0 6px 18px rgba(0,0,0,.22);z-index:20;min-width:150px;border:1px solid rgba(16,185,129,.4);"></div>
                  </div>
                </div>
              </div>

              <div class="en-card">
                <div class="en-card-head">
                  <h3>Top Konsumsi Panel (kWh Bulan Ini)</h3>
                </div>
                <div class="en-card-body" id="en-top-list" style="overflow-y:auto;"></div>
              </div>
            </div>
          </div>

          <!-- PANE 2: DAFTAR 62 kWh METER (EM 1-8) -->
          <div class="en-pane" id="en-pane-meters">
            <div class="en-card" style="flex:1 1 0;min-height:0;">
              <div class="en-card-head" style="flex-wrap:wrap;gap:8px;">
                <h3>Daftar 62 kWh Meter — EM 1–8 (PG62 + MA62)</h3>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                  <input type="search" id="en-search" placeholder="Cari EM002 / Panel / Unit ID..." style="background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:5px 10px;font-size:12px;color:#0f172a;min-width:200px;">
                  <span style="font-size:11.5px;color:#64748b;">DB Target: BMS_ENERGY / em62</span>
                </div>
              </div>
              <div style="padding:7px 12px;border-bottom:1px solid #dbe4ee;color:#475569;font-size:11px;line-height:1.45;flex-shrink:0;">
                <strong style="color:#0369a1;">EM019 CUBICAL</strong> · <span id="en-cubical-quality">Menunggu datalog</span>
                <span style="color:#92400e;"> · * EM019: 1 RAW = 1 kWh (estimasi berjalan: PBJT 2%, meterai Rp10.000). Tidak dijumlahkan ke total PLN.</span>
              </div>
              <div class="en-gpills" id="en-group-pills"></div>
              <div style="overflow:auto;flex:1 1 0;min-height:0;">
                <table class="en-tbl">
                  <thead>
                    <tr>
                      <th>Kode</th><th>Grup</th><th>Panel</th><th class="num">Unit ID</th>
                      <th class="num">Stand Akhir (kWh / RAW)</th><th class="num">Beban 10m (kW)</th>
                      <th class="num">Current R / S / T (A)</th><th class="num">Bulan (kWh)</th>
                      <th>Status</th><th>Update WIB</th>
                    </tr>
                  </thead>
                  <tbody id="en-meters-tb"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- VIEW: AI PLANT BRIEFING (GEMINI EXECUTIVE COPILOT) -->
        <section class="view-section" id="view-ai">
          <style>
            #view-ai .ai-shell { display: flex; flex-direction: column; gap: 12px; max-width: 1240px; margin: 0 auto; width: 100%; }
            #view-ai .ai-hero {
              background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 55%, #0369a1 100%);
              color: #f8fafc; border-radius: 10px; padding: 16px 20px;
              display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;
              box-shadow: 0 6px 20px rgba(15, 23, 42, .16);
            }
            #view-ai .ai-hero h2 { margin: 0; font-size: 18px; font-weight: 800; color: #ffffff; display: flex; align-items: center; gap: 9px; }
            #view-ai .ai-hero p { margin: 4px 0 0; font-size: 12.5px; color: #bae6fd; }
            #view-ai .ai-ctx-strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
            #view-ai .ai-ctx-card {
              background: var(--gf-panel); border: 1px solid var(--gf-border); border-radius: 8px;
              padding: 10px 13px; display: flex; flex-direction: column; gap: 2px;
            }
            #view-ai .ai-ctx-card .lbl { font-size: 10.5px; font-weight: 700; color: var(--gf-text-muted); text-transform: uppercase; letter-spacing: .4px; }
            #view-ai .ai-ctx-card .val { font-size: 15px; font-weight: 800; color: var(--gf-text-strong); font-family: 'JetBrains Mono', monospace; }
            #view-ai .ai-quick-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
            #view-ai .ai-quick-btn {
              text-align: left; padding: 10px 12px; border-radius: 8px; height: auto;
              border: 1px solid var(--gf-border); background: var(--gf-panel); color: var(--gf-text-strong);
              font-size: 12px; font-weight: 700; cursor: pointer; transition: all .15s ease;
              display: flex; flex-direction: column; gap: 3px;
            }
            #view-ai .ai-quick-btn small { font-size: 10.5px; font-weight: 500; color: var(--gf-text-muted); }
            #view-ai .ai-quick-btn:hover { border-color: #0284c7; background: #eff6ff; color: #0369a1; transform: translateY(-1px); }
            body:not(.theme-light) #view-ai .ai-quick-btn:hover { background: #1e293b; color: #38bdf8; }
            #view-ai .ai-prompt-row {
              display: flex; gap: 8px; background: var(--gf-panel); border: 1.5px solid var(--gf-border);
              border-radius: 9px; padding: 6px; box-shadow: 0 2px 8px rgba(15, 23, 42, .05);
            }
            #view-ai .ai-prompt-row:focus-within { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, .15); }
            #view-ai #ai-prompt-input { border: 0 !important; background: transparent !important; flex: 1; font-size: 13.5px; padding: 8px 10px; color: var(--gf-text-strong); outline: none; }
            #view-ai .ai-report-card {
              background: var(--gf-panel); border: 1px solid var(--gf-border); border-radius: 10px;
              overflow: hidden; box-shadow: 0 4px 14px rgba(15, 23, 42, .06);
            }
            #view-ai .ai-report-head {
              display: flex; justify-content: space-between; align-items: center; padding: 10px 16px;
              background: var(--gf-panel-header); border-bottom: 1px solid var(--gf-border);
            }
            #view-ai #ai-output-box {
              padding: 18px 22px; min-height: 220px; line-height: 1.7; font-size: 13.5px;
              color: var(--gf-text-strong);
            }
            #view-ai #ai-output-box h3,
            #view-ai #ai-output-box .ai-h { font-size: 15.5px; font-weight: 800; color: #0284c7; margin: 14px 0 6px; border-bottom: 1px solid var(--gf-border); padding-bottom: 4px; }
            #view-ai #ai-output-box strong { color: var(--gf-text-strong); font-weight: 800; }
            #view-ai #ai-output-box ul { margin: 6px 0 10px 0; padding-left: 20px; }
            #view-ai #ai-output-box li { margin-bottom: 5px; }
            #view-ai .ai-pill-ok { display: inline-block; background: #dcfce7; color: #15803d; font-weight: 800; padding: 0 7px; border-radius: 4px; font-size: 12px; }
            #view-ai .ai-pill-warn { display: inline-block; background: #fef3c7; color: #b45309; font-weight: 800; padding: 0 7px; border-radius: 4px; font-size: 12px; }
            #view-ai .ai-pill-alarm { display: inline-block; background: #fee2e2; color: #b91c1c; font-weight: 800; padding: 0 7px; border-radius: 4px; font-size: 12px; }
            @media (max-width: 960px) { #view-ai .ai-ctx-strip, #view-ai .ai-quick-grid { grid-template-columns: repeat(2, 1fr); } }
          </style>

          <div class="ai-shell">
            <div class="ai-hero">
              <div>
                <h2>✦ AI Plant Briefing &amp; Executive Copilot</h2>
                <p>Analisa otomatis kondisi suhu cleanroom, alarm aktif, konsumsi air, dan energi PLN/PLTS secara real-time.</p>
              </div>
              <div style="display:flex;align-items:center;gap:8px;">
                <span class="state-tag" id="ai-engine-badge" style="background:rgba(56,189,248,.22);color:#e0f2fe;border:1px solid rgba(125,211,252,.4);font-weight:800;">Gemini 2.5 Flash · Ready</span>
              </div>
            </div>

            <div class="ai-ctx-strip">
              <div class="ai-ctx-card"><span class="lbl">Cleanroom Live</span><span class="val" id="ai-ctx-rooms">-- / 11 Area</span></div>
              <div class="ai-ctx-card"><span class="lbl">Alarm Aktif</span><span class="val" id="ai-ctx-alarms">--</span></div>
              <div class="ai-ctx-card"><span class="lbl">Air Bulan Ini</span><span class="val" id="ai-ctx-water">-- m³</span></div>
              <div class="ai-ctx-card"><span class="lbl">Energi PLN / PLTS</span><span class="val" id="ai-ctx-energy">--</span></div>
            </div>

            <div class="ai-quick-grid">
              <button class="ai-quick-btn" data-q="Ringkas kondisi suhu & RH seluruh lantai hari ini untuk laporan manajemen.">
                <span>Ringkasan Eksekutif</span><small>Laporan cepat kondisi plant hari ini</small>
              </button>
              <button class="ai-quick-btn" data-q="Ruangan mana yang sedang alarm atau paling mendekati batas suhu dan perlu perhatian engineering?">
                <span>Zona Alarm &amp; Kritis</span><small>Deteksi deviasi suhu &amp; kelembapan</small>
              </button>
              <button class="ai-quick-btn" data-q="Analisa efisiensi pemakaian listrik PLN vs PLTS Solar dan pemakaian air bulan ini.">
                <span>Efisiensi Energi &amp; Air</span><small>Evaluasi kWh PLN, PLTS &amp; m³ air</small>
              </button>
              <button class="ai-quick-btn" data-q="Berikan rekomendasi tindakan cepat (CAPA) untuk tim engineering berdasarkan data sensor saat ini.">
                <span>Rekomendasi CAPA</span><small>Langkah teknis prioritas engineering</small>
              </button>
            </div>

            <div class="ai-prompt-row">
              <input type="text" id="ai-prompt-input" placeholder="Tanyakan kondisi plant hari ini (mis. kenapa BB2 naik di atas 28°C?)..." />
              <button class="btn btn-primary" id="btn-ask-ai" style="padding:8px 18px;font-weight:700;">Generate AI Summary</button>
            </div>

            <div class="ai-report-card">
              <div class="ai-report-head">
                <span style="font-size:13px;font-weight:800;color:var(--gf-text-strong);" id="ai-report-meta">Executive Intelligence Report</span>
                <button type="button" class="btn btn-xs" id="btn-ai-copy">Copy Laporan</button>
              </div>
              <div id="ai-output-box">Pilih salah satu kartu cepat di atas atau ketik pertanyaan untuk menghasilkan analisa live berbasis data PostgreSQL &amp; Gemini 2.5 Flash.</div>
            </div>
          </div>
        </section>

        <!-- VIEW: USER & ACCESS MANAGEMENT (RBAC CHECKLIST) -->
        <section class="view-section" id="view-users">
          <div class="grid-2-eq" style="align-items:start;">
            <div class="gf-panel">
              <div class="gf-panel-head"><h2 class="gf-panel-title">Daftar Akun BMS &amp; Hak Akses</h2></div>
              <div class="gf-panel-body" style="overflow-x:auto;">
                <table class="data-table">
                  <thead><tr><th>Username</th><th>Nama</th><th>Role</th><th>Hak Akses</th><th>Status</th><th>Aksi</th></tr></thead>
                  <tbody id="rbac-users-tbody"></tbody>
                </table>
              </div>
            </div>
            <div class="gf-panel">
              <div class="gf-panel-head"><h2 class="gf-panel-title" id="rbac-form-title">Tambah Akun Baru &amp; Checklist Hak Akses</h2></div>
              <div class="gf-panel-body" style="display:flex;flex-direction:column;gap:10px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                  <div><label style="font-size:11px;color:var(--gf-text-muted);">Username</label><input class="input" id="rbac-username" style="width:100%;" placeholder="mis. deni" /></div>
                  <div><label style="font-size:11px;color:var(--gf-text-muted);">Nama Lengkap</label><input class="input" id="rbac-name" style="width:100%;" placeholder="Deni Teknisi" /></div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                  <div>
                    <label style="font-size:11px;color:var(--gf-text-muted);">Role Preset</label>
                    <select class="input" id="rbac-role" style="width:100%;">
                      <option value="it_eng">IT-Eng</option>
                      <option value="manager">Manager</option>
                      <option value="assistant_manager">Assistant Manager</option>
                      <option value="section_head">Section Head</option>
                      <option value="qa">QA</option>
                      <option value="teknisi" selected>Teknisi</option>
                      <option value="tv_mode">TV Mode</option>
                    </select>
                  </div>
                  <div><label style="font-size:11px;color:var(--gf-text-muted);">Password (kosongkan jika edit)</label><input type="password" class="input" id="rbac-pass" style="width:100%;" placeholder="Min 6 karakter" /></div>
                </div>
                <label style="display:flex;align-items:center;gap:6px;font-size:12px;"><input type="checkbox" id="rbac-active" checked /> Akun Aktif</label>
                <div style="font-size:11px;color:var(--gf-text-muted);font-weight:600;">Checklist Hak Akses:</div>
                <div id="rbac-perm-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:6px;font-size:12px;"></div>
                <div style="display:flex;gap:8px;margin-top:6px;">
                  <button class="btn btn-primary" id="btn-rbac-save">Simpan Akun</button>
                  <button class="btn" id="btn-new-user-reset">Reset Form</button>
                </div>
              </div>
            </div>
          </div>
        </section>

      </main>
    </div>
  </div>

  <!-- MODAL: ACKNOWLEDGE ALARM -->
  <div class="modal-backdrop hidden" id="modal-ack">
    <div class="modal-box">
      <div class="modal-head">
        <span>Acknowledge Alarm &amp; Record Corrective Action</span>
        <button class="btn btn-xs" id="btn-close-ack">Close</button>
      </div>
      <div class="modal-body">
        <div id="ack-alarm-summary"
          style="background:rgba(242,73,92,0.1);border:1px solid rgba(242,73,92,0.4);padding:8px 10px;border-radius:2px;font-size:12px;">
        </div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;">
          <button class="btn btn-xs ack-tpl"
            data-text="AHU pre-filter cleaned and supply airflow restored to nominal.">Cleaned AHU Filter</button>
          <button class="btn btn-xs ack-tpl"
            data-text="AHU chilled water valve recalibrated; zone temperature returning to setpoint.">Recalibrated
            Valve</button>
          <button class="btn btn-xs ack-tpl"
            data-text="Dehumidifier reset by duty technician; relative humidity returning in-spec.">Reset
            Dehumidifier</button>
          <button class="btn btn-xs ack-tpl"
            data-text="Replaced CR2477 battery on SONOFF SNZB-02P sensor node.">Replaced Battery</button>
        </div>
        <textarea class="input" id="ack-note-input" rows="3" style="width:100%;"
          placeholder="Enter corrective action taken..."></textarea>
      </div>
      <div class="modal-foot">
        <button class="btn" id="btn-cancel-ack">Cancel</button>
        <button class="btn btn-primary" id="btn-submit-ack">Confirm Acknowledge</button>
      </div>
    </div>
  </div>

  <!-- MODAL: LOGIN -->
  <div class="modal-backdrop hidden" id="modal-login">
    <div class="modal-box" style="max-width:380px;">
      <div class="modal-head">
        <span>Oneject BMS Account Sign-In</span>
        <button class="btn btn-xs" id="btn-close-login">Close</button>
      </div>
      <div class="modal-body">
        <div style="display:flex;gap:5px;flex-wrap:wrap;">
          <button class="btn btn-xs login-quick" data-u="director" data-p="dir123">Director</button>
          <button class="btn btn-xs login-quick" data-u="admin" data-p="admin123">IT/OT Admin</button>
          <button class="btn btn-xs login-quick" data-u="engineer" data-p="eng123">Engineer</button>
          <button class="btn btn-xs login-quick" data-u="qa" data-p="qa123">QA</button>
        </div>
        <div>
          <label style="font-size:11px;color:#8e9299;">Username</label>
          <input type="text" class="input" id="login-user" value="director" style="width:100%;margin-top:3px;" />
        </div>
        <div>
          <label style="font-size:11px;color:#8e9299;">Password</label>
          <input type="password" class="input" id="login-pass" value="dir123" style="width:100%;margin-top:3px;" />
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-primary" id="btn-submit-login" style="width:100%;justify-content:center;">Sign
          In</button>
      </div>
    </div>
  </div>

  <!-- MODAL: QUICK ZONE INSPECTOR -->
  <div class="modal-backdrop hidden" id="modal-room-inspect">
    <div class="modal-box" style="max-width:560px;">
      <div class="modal-head">
        <span id="inspect-room-title">Zone Telemetry Inspector</span>
        <button class="btn btn-xs" id="btn-close-inspect">Close</button>
      </div>
      <div class="modal-body">
        <div style="display:flex;justify-content:space-between;align-items:center;" id="inspect-room-tags"></div>
        <div class="room-inspect-grid">
          <div class="inspect-box">
            <div class="lbl">Actual Temperature</div>
            <div class="val mono" id="inspect-temp">-- °C</div>
            <div style="font-size:11px;color:var(--gf-text-muted);margin-top:3px;" id="inspect-temp-spec">Spec: --</div>
          </div>
          <div class="inspect-box">
            <div class="lbl">Relative Humidity (RH)</div>
            <div class="val mono" id="inspect-rh">-- %</div>
            <div style="font-size:11px;color:var(--gf-text-muted);margin-top:3px;" id="inspect-rh-spec">Spec: --</div>
          </div>
          <div class="inspect-box">
            <div class="lbl">Sensor Calibration Status</div>
            <div class="val mono" style="font-size:15px;" id="inspect-cal">--</div>
            <div style="font-size:11px;color:var(--gf-text-muted);margin-top:3px;">Hardware: SONOFF SNZB-02P</div>
          </div>
          <div class="inspect-box">
            <div class="lbl">Last Telemetry Update</div>
            <div class="val mono" style="font-size:15px;" id="inspect-age">--</div>
            <div style="font-size:11px;color:var(--gf-text-muted);margin-top:3px;" id="inspect-signal">Status: Online
            </div>
          </div>
        </div>
        <div style="font-size:11.5px;color:var(--gf-text-muted);">Dual-Axis 24h Trend (Temp °C Left · RH % Right):</div>
        <div class="chart-wrap" style="height:175px;">
          <canvas id="canvas-inspect-trend"></canvas>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn" id="btn-inspect-goto-trend">Open in Historian</button>
        <button class="btn btn-primary" id="btn-inspect-ok">Done</button>
      </div>
    </div>
  </div>

  
  <!-- TV MODE 3-PILLAR AUTO-SLIDE HUD (Temp 3D -> Water SCADA -> Energy SLD) -->
  <div id="tv-slide-hud" style="display:none;position:fixed;bottom:14px;left:50%;transform:translateX(-50%);z-index:900;background:rgba(15,23,42,.92);color:#f8fafc;border:1px solid rgba(56,189,248,.4);border-radius:99px;padding:6px 14px;align-items:center;gap:10px;box-shadow:0 8px 24px rgba(0,0,0,.35);font-size:12px;backdrop-filter:blur(8px);">
    <span style="font-weight:700;color:#38bdf8;letter-spacing:.4px;">TV AUTO-SLIDE</span>
    <button type="button" class="tv-sl-btn" data-tvview="overview" style="border:0;background:transparent;color:#cbd5e1;cursor:pointer;font-weight:600;padding:3px 9px;border-radius:99px;">1. Suhu 3D</button>
    <button type="button" class="tv-sl-btn" data-tvview="water" style="border:0;background:transparent;color:#cbd5e1;cursor:pointer;font-weight:600;padding:3px 9px;border-radius:99px;">2. Water SCADA</button>
    <button type="button" class="tv-sl-btn" data-tvview="energy" style="border:0;background:transparent;color:#cbd5e1;cursor:pointer;font-weight:600;padding:3px 9px;border-radius:99px;">3. Energy &amp; PLTS</button>
    <button type="button" id="tv-sl-pause" style="border:1px solid rgba(255,255,255,.25);background:transparent;color:#fff;cursor:pointer;border-radius:99px;padding:2px 9px;font-size:11px;font-weight:600;">Pause</button>
  </div>

  <div class="toast-stack" id="toast-container"></div>
  <script type="module" src="/twin3d.js?v={{ \App\Support\BuildFingerprint::assetVersion('twin3d.js') }}"></script>
  <script src="/app.js?v={{ (json_decode(file_get_contents(public_path('bms-version.json')), true)['version'] ?? '5.6') . '-' . \App\Support\BuildFingerprint::assetVersion('app.js') }}"></script>
  <script src="/platforms.js?v={{ \App\Support\BuildFingerprint::assetVersion('platforms.js') }}"></script>
</body>

</html>