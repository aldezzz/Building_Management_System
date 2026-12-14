<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Oneject BMS — Building Management System</title>
  <link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap"
    rel="stylesheet" />
  <link rel="stylesheet" href="/styles.css" />
  <link rel="stylesheet" href="/platforms.css" />
</head>

<body class="pov-director">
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
        <li class="nav-item active" data-view="overview">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <rect x="3" y="3" width="7" height="9" rx="1" />
            <rect x="14" y="3" width="7" height="5" rx="1" />
            <rect x="14" y="12" width="7" height="9" rx="1" />
            <rect x="3" y="16" width="7" height="5" rx="1" />
          </svg>
          <span>Overview</span>
        </li>
        <li class="nav-item" data-view="ahu" style="display:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <circle cx="12" cy="12" r="9" />
            <path
              d="M12 12c0-3 2.5-5 4-4s1 4-4 4zm0 0c3 0 5 2.5 4 4s-4 1-4-4zm0 0c0 3-2.5 5-4 4s-1-4 4-4zm0 0c-3 0-5-2.5-4-4s4-1 4 4z" />
          </svg>
          <span>HVAC &amp; AHU Control</span>
        </li>
        <li class="nav-item" data-view="cleanroom">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" />
          </svg>
          <span>Cleanroom (Temp &amp; RH)</span>
        </li>
        <li class="nav-item" data-view="water" style="display:none;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z" />
          </svg>
          <span>City Water Utility</span>
        </li>
        <li class="nav-item" data-view="trend">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
          </svg>
          <span>Trends &amp; Historian</span>
        </li>
        <li class="nav-item" data-view="reports">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
            <polyline points="14 2 14 8 20 8" />
            <line x1="8" y1="13" x2="16" y2="13" />
            <line x1="8" y1="17" x2="16" y2="17" />
          </svg>
          <span>Compliance Reports</span>
        </li>

        <div class="nav-group-label it-only" style="padding-left:6px;margin-top:8px;">Operations &amp; IT/OT</div>

        <li class="nav-item" data-view="alarms" data-roles="director,admin,engineer,qa">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
            <path d="M13.73 21a2 2 0 0 1-3.46 0" />
          </svg>
          <span id="nav-alarms-label">Deviation Log</span>
          <span class="nav-count hidden" id="nav-alarm-badge">0</span>
        </li>
        <li class="nav-item it-only" data-view="diagnostics">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <polyline points="4 17 10 11 4 5" />
            <line x1="12" y1="19" x2="20" y2="19" />
          </svg>
          <span>OT Diagnostics &amp; MQTT</span>
        </li>
        <li class="nav-item it-only" data-view="settings">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <circle cx="12" cy="12" r="3" />
            <path
              d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
          </svg>
          <span>Settings &amp; BOM</span>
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

        <!-- RIGHT: ROLE SELECTOR | CLOCK | GHOST UTILITY CONTROLS -->
        <div class="topbar-controls">
          <div class="pov-switch" title="Role-Based Perspective">
            <button class="pov-btn active" data-pov="director">Director</button>
            <button class="pov-btn" data-pov="admin">IT / Eng</button>
            <button class="pov-btn" data-pov="qa">QA</button>
          </div>

          <span class="tb-divider hide-md"></span>

          <div class="gf-toolbar-chip mono hide-md" id="live-clock">--:--:-- WIB</div>

          <span class="tb-divider hide-md"></span>

          <div class="topbar-util-group">
            <button class="btn btn-xs btn-ghost-sim" id="btn-toggle-sim" title="Open/Close Live Fault Simulation Panel">
              Simulate
            </button>

            <button class="btn btn-xs btn-ghost" id="btn-tv-mode" title="Wall TV Fullscreen Kiosk Mode">
              TV Mode
            </button>

            <button class="btn btn-xs btn-ghost" id="btn-toggle-theme" title="Toggle Dark / Light Theme">
              <svg id="theme-icon-sun" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor"
                stroke-width="2">
                <circle cx="12" cy="12" r="5" />
                <line x1="12" y1="1" x2="12" y2="3" />
                <line x1="12" y1="21" x2="12" y2="23" />
                <line x1="4.22" y1="4.22" x2="5.64" y2="5.64" />
                <line x1="18.36" y1="18.36" x2="19.78" y2="19.78" />
                <line x1="1" y1="12" x2="3" y2="12" />
                <line x1="21" y1="12" x2="23" y2="12" />
                <line x1="4.22" y1="19.78" x2="5.64" y2="18.36" />
                <line x1="18.36" y1="5.64" x2="19.78" y2="4.22" />
              </svg>
              <svg id="theme-icon-moon" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor"
                stroke-width="2" style="display:none;">
                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
              </svg>
              <span id="theme-btn-label">Light</span>
            </button>

            <button class="btn btn-xs btn-ghost" id="btn-open-login">Account</button>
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
                <span class="mono" style="font-size:9.5px;" id="ak-cal-badge">ISO/GMP</span>
              </div>
              <div class="ak-val mono" id="ak-watch-count">0 Warnings</div>
              <div class="ak-foot" id="ak-watch-sub">Calibration due: Blood Bag (16d)</div>
            </div>

            <div class="action-kpi kpi-cleanroom">
              <div class="ak-head">
                <span>24h Compliance</span>
                <span class="mono" id="ak-comp-24h" style="color:var(--gf-green);font-weight:700;">100%</span>
              </div>
              <div class="ak-val mono" id="ak-zone-ratio">6/6 CR · 4/4 OFC</div>
              <div class="ak-foot" id="ak-sensor-online">Zero active deviations · MKT active</div>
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
                <span class="state-tag state-ok" id="ak-fleet-badge">ONLINE</span>
              </div>
              <div class="ak-val mono" id="ak-fleet-val">11/11 Nodes</div>
              <div class="ak-foot" id="ak-fleet-sub">Lowest battery: --</div>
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

              <!-- FLOATING SINGLE-ROW TOP HUD BAR (Zero Wrap, Zero Overlap with 3D Pins!) -->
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
                    <select class="input" id="twin-trend-room"
                      style="height:22px;font-size:10.5px;padding:0 6px;max-width:136px;"></select>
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
                    <span class="mono" style="font-size:9.5px;color:var(--gf-text-muted);">10 Zones · Live</span>
                  </div>
                  <div style="padding:6px 8px 6px;">
                    <div class="twin-bars-canvas-wrap">
                      <canvas id="canvas-twin-bars" style="cursor:pointer;"></canvas>
                    </div>
                  </div>
                </div>

                <div class="twin-glass-card" style="flex:1;min-height:0;display:flex;flex-direction:column;">
                  <div class="twin-glass-head">
                    <h3 class="gf-panel-title" style="font-size:11.5px;">Events &amp; Calibration Watch</h3>
                    <button class="btn btn-xs" onclick="switchView('alarms')"
                      style="font-size:9.5px;padding:1px 6px;">View All</button>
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
                      <div class="twin-hw-val" id="twin-hw-ahu" style="color:#34D399;">6/6 Running</div>
                    </div>
                  </div>

                  <div class="twin-hw-card" onclick="switchView('cleanroom')"
                    title="SONOFF SNZB-02P Zigbee Temp & RH Sensors">
                    <div class="twin-hw-icon" style="color:#22c55e;background:rgba(34,197,94,0.16);">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <path d="M14 14.76V3.5a2.5 2.5 0 0 0-5 0v11.26a4.5 4.5 0 1 0 5 0z" />
                      </svg>
                    </div>
                    <div>
                      <div class="twin-hw-name">SONOFF SNZB-02P</div>
                      <div class="twin-hw-val" id="twin-hw-sensors" style="color:#22c55e;">10/10 Online</div>
                    </div>
                  </div>

                  <div class="twin-hw-card" onclick="switchView('diagnostics')"
                    title="SONOFF ZBDongle-P Zigbee 3.0 Coordinator">
                    <div class="twin-hw-icon" style="color:#a855f7;background:rgba(168,85,247,0.16);">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <path d="M5 12.55a11 11 0 0 1 14.08 0" />
                        <path d="M1.42 9a16 16 0 0 1 21.16 0" />
                        <path d="M8.53 16.11a6 6 0 0 1 6.95 0" />
                        <circle cx="12" cy="20" r="1" />
                      </svg>
                    </div>
                    <div>
                      <div class="twin-hw-name">ZBDongle-P</div>
                      <div class="twin-hw-val" id="twin-hw-coord" style="color:#22c55e;">Zigbee 3.0 OK</div>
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
                      <div class="twin-hw-name">MQTT Broker</div>
                      <div class="twin-hw-val" style="color:#10B981;display:inline-flex;align-items:center;gap:5px;">
                        <span class="live-pulse-dot" style="background:#10B981;"></span>Live · 2.5s
                      </div>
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
                <button class="btn btn-xs btn-ok" id="btn-ahu-on">START AHU (ON)</button>
                <button class="btn btn-xs btn-danger" id="btn-ahu-off">STOP AHU (OFF)</button>
                <span style="font-size:11.5px;color:var(--gf-text-muted);margin-left:6px;">Blower VFD:</span>
                <input type="range" id="ahu-hz-slider" min="25" max="60" step="1" value="50"
                  style="width:95px;cursor:pointer;" />
                <span class="mono" id="ahu-hz-val" style="font-weight:700;min-width:44px;">50 Hz</span>
                <span style="font-size:11.5px;color:var(--gf-text-muted);margin-left:6px;">Temp SV:</span>
                <input type="number" id="ahu-sv-input" step="0.5" min="16" max="28" value="22.5" class="input mono"
                  style="width:66px;height:26px;" />
                <button class="btn btn-xs btn-primary" id="btn-ahu-apply-sv">Set SV</button>
              </div>
              <div class="ahu-ctrl-group">
                <button class="btn btn-xs" id="btn-ahu-ou1">Toggle OU 1</button>
                <button class="btn btn-xs" id="btn-ahu-ou2">Toggle OU 2</button>
                <button class="btn btn-xs" id="btn-ahu-ou3">Toggle OU 3</button>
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
                <div class="fp-zone-label">Primary Production Cleanrooms — Individual ISO/GMP Thermal &amp; Humidity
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
             VIEW 3: CITY WATER UTILITY
             =========================================================== -->
        <section class="view-section" id="view-water">
          <div class="stat-row">
            <div class="stat-panel">
              <div class="stat-label"><span>Live Flow Rate</span><span class="mono">m³/h</span></div>
              <div class="stat-value-row"><span class="stat-value mono" id="w-page-flow">2.50</span><span
                  class="stat-unit">m³/h</span></div>
              <div class="stat-meta"><span>Nominal Q3: 6.3 m³/h</span><span>ZENNER DN25</span></div>
              <div class="stat-bar teal"></div>
            </div>
            <div class="stat-panel">
              <div class="stat-label"><span>Today's Consumption</span><span>00:00 – Now</span></div>
              <div class="stat-value-row"><span class="stat-value mono" id="w-page-today">0.00</span><span
                  class="stat-unit">m³</span></div>
              <div class="stat-meta"><span id="w-page-today-liters" class="mono">0
                  Liters</span><span>Auto-Metered</span></div>
              <div class="stat-bar blue"></div>
            </div>
            <div class="stat-panel">
              <div class="stat-label"><span>Month-to-Date (MTD)</span><span>Monthly Rollup</span></div>
              <div class="stat-value-row"><span class="stat-value mono" id="w-page-month">0.00</span><span
                  class="stat-unit">m³</span></div>
              <div class="stat-meta"><span>Eliminates manual shift logging</span></div>
              <div class="stat-bar indigo"></div>
            </div>
            <div class="stat-panel">
              <div class="stat-label"><span>Cumulative Totalizer</span><span>Physical Dial Sync</span></div>
              <div class="stat-value-row"><span class="stat-value mono" id="w-page-total">2,500.00</span><span
                  class="stat-unit">m³</span></div>
              <div class="stat-meta"><span>Pulse Factor: 10 L/pulse</span><span class="mono it-only-cell"
                  id="w-page-pulse">250,000 pulses</span></div>
              <div class="stat-bar blue"></div>
            </div>
          </div>

          <div class="grid-2-eq">
            <div class="gf-panel">
              <div class="gf-panel-head">
                <h2 class="gf-panel-title">Time-Series — City Water Flow Rate (m³/h)</h2>
                <div style="display:flex;gap:5px;">
                  <button class="btn btn-xs btn-primary w-range-btn" data-hours="24">24h</button>
                  <button class="btn btn-xs w-range-btn" data-hours="168">7d</button>
                  <button class="btn btn-xs btn-danger it-only" data-watersim="water_leak">Test Leak</button>
                  <button class="btn btn-xs btn-ok it-only" data-watersim="water_normal">Normal</button>
                </div>
              </div>
              <div class="gf-panel-body">
                <div class="chart-wrap tall"><canvas id="canvas-water-flow"></canvas></div>
                <div class="legend-bar">
                  <span class="legend-item"><span class="legend-swatch" style="background:#0d9488;"></span>Flow Rate
                    (m³/h)</span>
                  <span class="legend-item"><span class="legend-swatch" style="background:#dc2626;"></span>Leak Anomaly
                    Threshold (4.5 m³/h)</span>
                </div>
              </div>
            </div>

            <div class="gf-panel">
              <div class="gf-panel-head">
                <h2 class="gf-panel-title">Daily Water Consumption — Last 30 Days (m³/day)</h2>
                <button class="btn btn-xs" id="btn-export-water-csv">Export CSV</button>
              </div>
              <div class="gf-panel-body">
                <div class="chart-wrap tall"><canvas id="canvas-water-daily"></canvas></div>
                <div class="legend-bar">
                  <span class="legend-item"><span class="legend-swatch" style="background:#0284c7;"></span>Daily Total
                    Consumption (m³)</span>
                </div>
              </div>
            </div>
          </div>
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
                      <th>Measured / Limit</th>
                      <th>Started</th>
                      <th>Cleared</th>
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

  <div class="toast-stack" id="toast-container"></div>
  <script type="module" src="/twin3d.js?v=20261214e"></script>
  <script src="/app.js"></script>
  <script src="/platforms.js"></script>
</body>

</html>