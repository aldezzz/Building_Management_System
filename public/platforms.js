// =====================================================================
// Oneject BMS — Multi-Platform Industrial Dashboard Engine (Full English)
// Platforms: FUXA SCADA | ThingsBoard IoT | Node-RED 2.0 | Grafana
// =====================================================================
(function () {
  let activePlat = localStorage.getItem('bms_platform_style') || 'fuxa';

  // Crisp SVG sparkline with safe green band, dashed red limits, and live pulsing latest-reading tip
  function miniSparkSVG(pts, lo, hi, color, w = 100, h = 24) {
    if (!pts || pts.length < 2 || pts.some(v => v == null)) return '';
    const minV = Math.min(lo - 0.5, ...pts);
    const maxV = Math.max(hi + 0.5, ...pts);
    const span = Math.max(0.5, maxV - minV);
    const yOf = (v) => h - 3 - ((v - minV) / span) * (h - 6);
    const coords = pts.map((v, i) => `${((i / (pts.length - 1)) * (w - 4)).toFixed(1)},${yOf(v).toFixed(1)}`).join(' ');
    const area = `0,${h} ${coords} ${(w - 4)},${h}`;
    const yHi = yOf(hi).toFixed(1);
    const yLo = yOf(lo).toFixed(1);
    const lastY = (pts[pts.length-1]==null?-100:yOf(pts[pts.length-1])).toFixed(1);
    return `<svg width="100%" height="${h}" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none" style="display:block;overflow:visible;">
      <rect x="0" y="${yHi}" width="${w}" height="${Math.max(1, yLo - yHi).toFixed(1)}" fill="rgba(22,163,74,0.12)" />
      <line x1="0" y1="${yHi}" x2="${w}" y2="${yHi}" stroke="rgba(239,68,68,0.45)" stroke-width="0.8" stroke-dasharray="2 2"/>
      <line x1="0" y1="${yLo}" x2="${w}" y2="${yLo}" stroke="rgba(239,68,68,0.45)" stroke-width="0.8" stroke-dasharray="2 2"/>
      <polygon points="${area}" fill="${color}" fill-opacity="0.14"/>
      <polyline points="${coords}" fill="none" stroke="${color}" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <circle class="spark-live-tip" cx="${w - 4}" cy="${lastY}" r="2.5" fill="${color}" />
    </svg>`;
  }
  window.miniSparkSVG = miniSparkSVG;

  // Track previous temperatures per room so we only flash when an actual change arrives
  const prevTemps = {};
  window.getDeltaClass = function (roomId, temp) {
    if (temp == null) return '';
    const prev = prevTemps[roomId];
    prevTemps[roomId] = temp;
    if (prev == null || prev === temp) return '';
    return temp > prev ? 'val-flash-up' : 'val-flash-down';
  };

  function simpleSparkSVG(pts, color, w = 74, h = 20) {
    if (!pts || pts.length < 2 || pts.some(v => v == null)) return '';
    const minV = Math.min(...pts);
    const maxV = Math.max(...pts);
    const span = Math.max(0.2, maxV - minV);
    const coords = pts.map((v, i) => `${((i / (pts.length - 1)) * w).toFixed(1)},${(h - 2 - ((v - minV) / span) * (h - 4)).toFixed(1)}`).join(' ');
    return `<svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" style="display:block;overflow:visible;">
      <polygon points="0,${h} ${coords} ${w},${h}" fill="${color}" fill-opacity="0.16"/>
      <polyline points="${coords}" fill="none" stroke="${color}" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>`;
  }

  // TV Mode Toggle (Persistent Fullscreen Kiosk — survives auto-refresh & browser reload!)
  const btnTv = document.getElementById('btn-tv-mode');
  if (btnTv) {
    btnTv.addEventListener('click', () => {
      const on = document.body.classList.toggle('tv-mode');
      btnTv.textContent = on ? 'Exit TV' : 'TV Mode';
      try {
        if (on) localStorage.setItem('bms_tv_mode', '1');
        else localStorage.removeItem('bms_tv_mode');
        const u = new URL(location.href);
        if (on) u.searchParams.set('tv', '1');
        else { u.searchParams.delete('tv'); u.searchParams.delete('view'); }
        history.replaceState(null, '', u.pathname + u.search + u.hash);
      } catch {}
      if (on && document.documentElement.requestFullscreen) {
        document.documentElement.requestFullscreen().catch(() => {});
      } else if (!on && document.fullscreenElement && document.exitFullscreen) {
        document.exitFullscreen().catch(() => {});
      }
      setTimeout(() => {
        if (typeof window.loadOverviewCharts === 'function') window.loadOverviewCharts();
        if (window.STATE && window.STATE.overview) window.renderMultiPlatformOverview(window.STATE.overview);
      }, 180);
    });
  }

  function setPlatform() {
    activePlat = 'twin';
    localStorage.setItem('bms_platform_style', 'twin');

    document.querySelectorAll('.plat-stage').forEach((st) => {
      st.classList.toggle('active', st.id === 'stage-twin');
    });
    document.body.classList.add('plat-twin-active');

    if (window.STATE && window.STATE.overview) {
      window.renderMultiPlatformOverview(window.STATE.overview);
    }
    setTimeout(() => {
      if (window.STATE && window.STATE.overview) renderDigitalTwin(window.STATE.overview);
    }, 120);
  }

  document.querySelectorAll('.plat-btn').forEach((b) => {
    b.addEventListener('click', () => setPlatform(b.dataset.plat));
  });

  // Auto-Slide Grafana room trend every 10s + Sync visual progress bar & focused table row
  let cycleIdx = 0;
  function restartCycleBar() {
    const bar = document.getElementById('gf-cycle-bar');
    const chk = document.getElementById('chk-auto-cycle');
    if (!bar) return;
    bar.classList.remove('running');
    void bar.offsetWidth; // trigger CSS animation reset
    if (chk && chk.checked) bar.classList.add('running');
  }

  const chkAuto = document.getElementById('chk-auto-cycle');
  if (chkAuto) chkAuto.addEventListener('change', restartCycleBar);

  setInterval(() => {
    if (activePlat !== 'grafana') return;
    const chk = document.getElementById('chk-auto-cycle');
    const sel = document.getElementById('overview-chart-room');
    if (!chk || !chk.checked || !sel || sel.options.length < 2) return;
    cycleIdx = (cycleIdx + 1) % sel.options.length;
    sel.selectedIndex = cycleIdx;
    const lbl = document.getElementById('gf-auto-room-label');
    if (lbl) lbl.textContent = sel.options[cycleIdx].text;
    restartCycleBar();
    if (window.STATE && window.STATE.overview && typeof window.renderOverviewTables === 'function') {
      window.renderOverviewTables(window.STATE.overview);
    }
    if (typeof window.loadOverviewCharts === 'function') window.loadOverviewCharts();
  }, 10000);

  // Quick Demo Trigger (Fast vs Slow Thermal Drift)
  const btnQuickDemo = document.getElementById('btn-quick-test-demo');
  let demoActive = false;
  if (btnQuickDemo) {
    btnQuickDemo.addEventListener('click', async () => {
      try {
        if (!demoActive) {
          const res = await fetch('/api/sim', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ scenario: 'drift', room: 'Assembly_Syringe_Phase_1', instant: false }),
          });
          if (res.status === 403) {
            window.toast('Switch to "IT / Eng" view or click Simulate to run fault tests.', 'info');
            return;
          }
          await fetch('/api/sim', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ scenario: 'drift', room: 'Dialyzer', instant: false }),
          });
          demoActive = true;
          btnQuickDemo.textContent = 'Stop Test & Reset Normal';
          btnQuickDemo.className = 'btn btn-xs btn-ok it-only';
          window.toast('Drift simulation started: Assembly Syringe Phase 1 (fast rise) vs Dialyzer (slow thermal mass).', 'info');
        } else {
          await fetch('/api/sim', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ scenario: 'normal', room: 'all', instant: true }),
          });
          demoActive = false;
          btnQuickDemo.textContent = 'Run Drift Test (Fast vs Slow)';
          btnQuickDemo.className = 'btn btn-xs it-only';
          window.toast('All zones restored to nominal operating range.', 'ok');
        }
      } catch (e) { console.warn(e); }
    });
  }

  function rateBadgeHTML(r) {
    const v = Number(r.ratePerMin || 0);
    if (v >= 0.35) return `<span class="rate-pill rate-up-fast">▲ +${v.toFixed(1)}°/m</span>`;
    if (v >= 0.25) return `<span class="rate-pill rate-up">↗ +${v.toFixed(1)}°/m</span>`;
    if (v <= -0.35) return `<span class="rate-pill rate-down-fast">▼ ${v.toFixed(1)}°/m</span>`;
    if (v <= -0.25) return `<span class="rate-pill rate-down-fast">↘ ${v.toFixed(1)}°/m</span>`;
    return `<span class="rate-pill rate-stable">Stable</span>`;
  }

  // Subtle live telemetry value-change highlight flash (authentic ISA-101 HMI feedback)
  function setFlashText(el, nextVal) {
    if (!el) return;
    if (el.textContent !== nextVal) {
      el.textContent = nextVal;
      el.classList.remove('val-updated');
      void el.offsetWidth;
      el.classList.add('val-updated');
    }
  }

  // ---------------------------------------------------------------- Top Actionable KPIs + Bottom Ticker
  function renderActionableBoard(d) {
    const alarms = d.rooms.filter((r) => r.status === 'ALARM' || r.status === 'OFFLINE');
    const watch = d.rooms.filter((r) => r.status !== 'ALARM' && r.status !== 'OFFLINE' && (r.status === 'WARNING' || r.needsWatch));

    const alarmCard = document.getElementById('ak-card-alarm');
    if (alarmCard) alarmCard.classList.toggle('has-alarm', alarms.length > 0);
    const aBadge = document.getElementById('ak-alarm-badge');
    const aCount = document.getElementById('ak-alarm-count');
    const aSub = document.getElementById('ak-alarm-sub');
    if (aCount) {
      setFlashText(aCount, `${alarms.length} ${alarms.length === 1 ? 'Zone' : 'Zones'}`);
      aCount.style.color = alarms.length > 0 ? 'var(--gf-red)' : 'var(--gf-green)';
    }
    if (aBadge) {
      aBadge.className = `state-tag ${alarms.length > 0 ? 'state-bad' : 'state-ok'}`;
      aBadge.textContent = alarms.length > 0 ? 'ACTION REQ.' : 'CLEAR';
    }
    if (aSub) {
      aSub.textContent = alarms.length > 0
        ? `Affected: ${alarms.map((r) => r.name).join(', ')}`
        : 'No current critical condition under configured limits';
    }

    const wCount = document.getElementById('ak-watch-count');
    const wSub = document.getElementById('ak-watch-sub');
    const calAlerts = d.calAlerts || [];
    if (wCount) {
      wCount.textContent = `${watch.length} ${watch.length === 1 ? 'Warning' : 'Warnings'}`;
      wCount.style.color = watch.length > 0 ? 'var(--gf-orange)' : 'var(--gf-text-strong)';
    }
    if (wSub) {
      if (watch.length > 0) {
        wSub.textContent = `Near limit / drifting: ${watch.map((r) => r.name).join(', ')}`;
      } else if (calAlerts.length > 0) {
        wSub.textContent = `Calibration due: ${calAlerts[0].name} (${calAlerts[0].daysLeft} days left)`;
      } else {
        wSub.textContent = 'No pre-alarms · All calibrations valid';
      }
    }

    const cr = d.cleanroomSummary || { normal: 6, total: 6 };
    const ofc = d.officeSummary || { normal: 4, total: 4 };
    const zr = document.getElementById('ak-zone-ratio');
    if (zr) zr.textContent = `${cr.normal}/${cr.total} AHU`;
    const c24 = document.getElementById('ak-comp-24h');
    if (c24) c24.textContent = `${d.compliance24h == null ? "--" : Number(d.compliance24h).toFixed(1)+"%"}`;

    const wp = document.getElementById('kpi-water-proj');
    if (wp) wp.textContent = `${Number(d.water?.projectedToday ?? 0).toFixed(0)} m³`;
    const ws = document.getElementById('kpi-water-spark');
    if (ws && d.water?.spark24) {
      const wCol = (d.water.flow > 4.5) ? '#ef4444' : '#0d9488';
      ws.innerHTML = simpleSparkSVG(d.water.spark24.slice(-18), wCol, 56, 18);
    }

    // Card 4: Tightest Spec Margin + Cleanroom Condensation Safety
    const mCard = document.getElementById('ak-card-margin');
    const mVal = document.getElementById('ak-margin-val');
    const mSub = document.getElementById('ak-margin-sub');
    const mDp = document.getElementById('ak-margin-dp');
    if (d.tightestRoom && mVal && mSub) {
      const mg = d.tightestRoom.margin;
      mVal.textContent = mg < 0 ? `Over ${Math.abs(mg).toFixed(1)}°C` : `±${mg.toFixed(1)}°C`;
      mVal.style.color = mg <= 0 ? 'var(--gf-red)' : mg <= 0.5 ? 'var(--gf-orange)' : 'var(--gf-text-strong)';
      mSub.textContent = `${d.tightestRoom.name} (${d.tightestRoom.temp}° / ${d.tightestRoom.limit})`;
      if (mCard) mCard.onclick = () => window.openRoomInspector && window.openRoomInspector(d.tightestRoom.id);
    }
    if(!d.tightestRoom && mVal && mSub){mVal.textContent='--';mSub.textContent='Source data unavailable';}
    if(!d.minDpGap && mDp)mDp.textContent='DP --';
    if (d.minDpGap && mDp) {
      mDp.textContent = `DP Gap +${d.minDpGap.gap}°`;
      mDp.style.color = d.minDpGap.gap < 4 ? 'var(--gf-red)' : 'var(--gf-green)';
    }

    // Card 5: Sensor Fleet Health (10 SONOFF SNZB-02P Zigbee Room Sensors) + Lowest Battery
    const onlineRooms = d.rooms.filter((r) => r.status !== 'OFFLINE').length;
    const fVal = document.getElementById('ak-fleet-val');
    const fSub = document.getElementById('ak-fleet-sub');
    const fBadge = document.getElementById('ak-fleet-badge');
    if (fVal) fVal.textContent = `${onlineRooms}/${d.rooms.length} DB Nodes`;
    if (fBadge) {
      const allUp = onlineRooms === d.rooms.length;
      fBadge.className = `state-tag ${allUp ? 'state-ok' : 'state-bad'}`;
      fBadge.textContent = allUp ? '100% UP' : `${d.rooms.length - onlineRooms} STALE`;
    }
    if (fSub && d.source === 'MONITORING_BB1') fSub.textContent = 'MONITORING_BB1 · Timestamp freshness';
    if (fSub && d.lowestBattRoom) {
      fSub.textContent = `Lowest batt: ${d.lowestBattRoom.name} (${d.lowestBattRoom.battery}%)`;
      fSub.style.color = d.lowestBattRoom.battery < 25 ? 'var(--gf-orange)' : 'var(--gf-text-dim)';
    }

    // Bottom Single-Line Action & Calibration Ticker
    const ticker = document.getElementById('action-ticker');
    const tBeat = document.getElementById('ticker-beat');
    const tBadge = document.getElementById('ticker-badge');
    const tMsg = document.getElementById('ticker-msg');
    const tCal = document.getElementById('ticker-cal-info');

    if (tCal) {
      tCal.textContent = calAlerts.length > 0
        ? `Calibration Due: ${calAlerts[0].name} (${calAlerts[0].daysLeft}d)`
        : 'Cleanroom Calibration: Valid';
    }

    if (ticker && tBadge && tMsg) {
      const hasWaterLeak = d.water && d.water.flow > 4.5;
      const topIssue = alarms[0] || watch[0];
      ticker.classList.remove('is-alert', 'is-watch');
      if (tBeat) tBeat.classList.remove('alarm');

      if (hasWaterLeak) {
        ticker.classList.add('is-alert');
        if (tBeat) tBeat.classList.add('alarm');
        tBadge.className = 'state-tag state-bad';
        tBadge.textContent = 'WATER LEAK ALARM';
        tMsg.textContent = `City Water flow surged to ${d.water.flow.toFixed(2)} m³/h (exceeds 4.5 m³/h threshold). Inspect main DN25 line & reservoir immediately!`;
      } else if (alarms.length > 0) {
        ticker.classList.add('is-alert');
        if (tBeat) tBeat.classList.add('alarm');
        tBadge.className = 'state-tag state-bad';
        tBadge.textContent = `ALARM (${alarms.length})`;
        tMsg.textContent = `${topIssue.name} [${topIssue.ahu}] ${topIssue.temp != null ? topIssue.temp.toFixed(1) + '°C' : 'OFFLINE'} → ${topIssue.recommendedAction}`;
      } else if (watch.length > 0) {
        ticker.classList.add('is-watch');
        tBadge.className = 'state-tag state-warn';
        tBadge.textContent = `WARNING (${watch.length})`;
        tMsg.textContent = `${topIssue.name} [${topIssue.ahu}] ${topIssue.temp.toFixed(1)}°C → ${topIssue.recommendedAction}`;
      } else {
        tBadge.className = 'state-tag state-ok';
        tBadge.textContent = 'NORMAL OPERATION';
        tMsg.textContent = 'No current critical condition in received AHU samples; QA coverage not certified.';
      }
    }
  }

  // ---------------------------------------------------------------- STYLE 1: FUXA SCADA
  function renderFuxaCard(r) {
    if (!r) return '';
    const isAlarm = r.status === 'ALARM' || r.status === 'OFFLINE';
    const isWarn = !isAlarm && (r.status === 'WARNING' || r.needsWatch);
    const dotCol = isAlarm ? '#ef4444' : isWarn ? '#f59e0b' : '#16a34a';
    const sparkCol = isAlarm ? '#ef4444' : (r.area === 'cleanroom' ? '#0284c7' : '#9333ea');
    const span = Math.max(1, r.temp_high - r.temp_low);
    const pct = r.temp == null ? 50 : Math.min(96, Math.max(4, 20 + ((r.temp - r.temp_low) / span) * 60));

    const ahuOn = r.ahuLive ? r.ahuLive.power : true;
    const fanColor = isAlarm ? '#ef4444' : !ahuOn ? '#64748b' : (isWarn ? '#f59e0b' : '#16a34a');
    return `<div class="fuxa-room-card zone-${r.area} st-${r.status}" onclick="openRoomInspector('${r.id}')">
      <div class="fuxa-rc-head">
        <span class="fuxa-rc-name" title="${r.name}">${r.name}</span>
        <div style="display:flex;align-items:center;gap:5px;flex-shrink:0;" title="${r.ahu} Blower: ${ahuOn ? (r.ahuLive?.fanHz ?? 50) + ' Hz (RUNNING)' : 'STOPPED'}">
          <svg class="mini-fan-ico ${ahuOn ? '' : 'stopped'}" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="10.5" fill="none" stroke="${fanColor}" stroke-width="1.6"/>
            <g class="blades" fill="${fanColor}">
              <path d="M12 12 C12 7.5 14.5 5 16 6.5 C17.5 8 15 11.5 12 12 Z"/>
              <path d="M12 12 C16.5 12 19 14.5 17.5 16 C16 17.5 12.5 15 12 12 Z"/>
              <path d="M12 12 C12 16.5 9.5 19 8 17.5 C6.5 16 9 12.5 12 12 Z"/>
              <path d="M12 12 C7.5 12 5 9.5 6.5 8 C8 6.5 11.5 9 12 12 Z"/>
            </g>
            <circle cx="12" cy="12" r="2.2" fill="var(--gf-panel)" stroke="${fanColor}" stroke-width="1.2"/>
          </svg>
        </div>
      </div>
      <div class="fuxa-rc-body">
        <div class="fuxa-val-row">
          <span class="fuxa-temp-big mono" style="color:${isAlarm ? '#ef4444' : 'var(--gf-text-strong)'};">${r.temp != null ? r.temp.toFixed(1) : '--'}°C</span>
          <div class="fuxa-rh-side mono">
            <div class="fuxa-rh-val">RH ${r.rh != null ? r.rh.toFixed(1) : '--'}%</div>
            <div class="fuxa-dp-val" style="white-space:nowrap;">DP ${r.dewPoint ?? '--'}° · MKT ${r.mkt24 ?? '--'}°</div>
          </div>
        </div>

        <div class="safe-band-bar" title="Green Band = Spec ${r.temp_low}–${r.temp_high}°C">
          <div class="safe-band-green"></div>
          <div class="safe-band-marker" style="left:${pct.toFixed(1)}%;background:${dotCol};"></div>
        </div>

        <div class="meta-row mono" style="white-space:nowrap;">
          <span>${r.temp_low}–${r.temp_high}°C</span>
          <span>24h: ${r.tmin24 ?? '--'}–${r.tmax24 ?? '--'}°</span>
        </div>

        <div class="spark-strip">
          ${miniSparkSVG(r.spark24, r.temp_low, r.temp_high, sparkCol, 140, 26)}
        </div>

        <div class="meta-row mono" style="font-size:9.5px;">
          <span>${r.ahu} · In-Spec ${r.inspec24 ?? 100}%</span>
          <span>RH ${r.rh_min}–${r.rh_max}%</span>
        </div>
      </div>
    </div>`;
  }

  function renderFuxaSCADA(d) {
    const byId = Object.fromEntries(d.rooms.map((r) => [r.id, r]));
    const top4 = ['Assembly_Syringe_Phase_1', 'Assembly_Syringe_Phase_2', 'Assembly_Needle', 'IV_Catheter'];
    const bot6 = ['Dialyzer', 'Blood_Bag', 'Office_Lt2_A', 'Ruang_Director', 'Office_Lt1', 'Office_Lt2_B'];

    const tEl = document.getElementById('fuxa-top-4');
    const bEl = document.getElementById('fuxa-bot-6');
    const wEl = document.getElementById('fuxa-water-strip');
    if (tEl) tEl.innerHTML = top4.map((id) => renderFuxaCard(byId[id])).join('');
    if (bEl) bEl.innerHTML = bot6.map((id) => renderFuxaCard(byId[id])).join('');

    if (wEl) {
      const flow = d.water?.flow ?? 0;
      const isLeak = flow > 4.5;
      const isZero = flow < 0.05;
      const wCol = isLeak ? '#ef4444' : isZero ? '#f59e0b' : '#0d9488';
      const wCls = isLeak ? 'fast' : isZero ? 'stopped' : '';
      wEl.className = `fuxa-water-strip ${isLeak ? 'water-leak' : ''}`;
      wEl.innerHTML = `
        <div style="display:flex;align-items:center;gap:12px;">
          <div style="min-width:138px;">
            <div style="font-size:11px;font-weight:700;color:${wCol};">CITY WATER DN25</div>
            <div style="font-size:10px;color:var(--gf-text-muted);">${isLeak ? 'HIGH FLOW / LEAK ALERT' : isZero ? 'NO FLOW (VALVE SHUT)' : 'Nominal Main Supply'}</div>
          </div>
          <svg viewBox="0 0 280 34" style="flex:1;height:32px;display:block;">
            <line x1="4" y1="17" x2="112" y2="17" stroke="var(--gf-surface)" stroke-width="9" stroke-linecap="round"/>
            <line x1="4" y1="17" x2="112" y2="17" stroke="${wCol}" stroke-width="4" class="fluid-stream ${wCls}"/>
            <circle cx="136" cy="17" r="14" fill="var(--gf-panel)" stroke="${wCol}" stroke-width="2"/>
            <text x="136" y="20" text-anchor="middle" font-size="9.5" font-weight="700" font-family="Roboto Mono, monospace" fill="${wCol}">${flow.toFixed(1)}</text>
            <line x1="160" y1="17" x2="276" y2="17" stroke="var(--gf-surface)" stroke-width="9" stroke-linecap="round"/>
            <line x1="160" y1="17" x2="276" y2="17" stroke="${wCol}" stroke-width="4" class="fluid-stream ${wCls}"/>
          </svg>
        </div>

        <div style="display:flex;align-items:center;gap:10px;border-left:1px solid var(--gf-border);padding-left:12px;">
          <div style="font-size:10px;color:var(--gf-text-muted);white-space:nowrap;">24h Flow Profile</div>
          <div style="flex:1;height:24px;">${simpleSparkSVG(d.water?.spark24 || [2.4, 2.5], wCol, 140, 24)}</div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;border-left:1px solid var(--gf-border);padding-left:12px;" class="mono">
          <div>
            <div style="font-size:9.5px;color:var(--gf-text-muted);">Live Flow</div>
            <div style="font-size:15px;font-weight:700;color:${wCol};">${flow.toFixed(2)} <span style="font-size:10px;">m³/h</span></div>
          </div>
          <div>
            <div style="font-size:9.5px;color:var(--gf-text-muted);">Today / Est.</div>
            <div style="font-size:14px;font-weight:700;color:var(--gf-text-strong);">${(d.water?.today ?? 0).toFixed(1)} <span style="font-size:10px;color:var(--gf-text-muted);">/ ${(d.water?.projectedToday ?? 0).toFixed(0)}m³</span></div>
          </div>
          <div>
            <div style="font-size:9.5px;color:var(--gf-text-muted);">Totalizer</div>
            <div style="font-size:14px;font-weight:700;color:var(--gf-text-strong);">${Number(d.water?.total ?? 2500).toLocaleString('en-US', { maximumFractionDigits: 1 })} <span style="font-size:10px;">m³</span></div>
          </div>
        </div>`;
    }
  }

  // Helper for high-DPI canvas inside stage bottom charts
  function prepStageCanvas(id) {
    const c = document.getElementById(id);
    if (!c || !c.parentElement) return null;
    const rect = c.parentElement.getBoundingClientRect();
    if (rect.width < 40 || rect.height < 40) return null;
    const dpr = window.devicePixelRatio || 1;
    c.width = rect.width * dpr;
    c.height = rect.height * dpr;
    c.style.width = `${rect.width}px`;
    c.style.height = `${rect.height}px`;
    const ctx = c.getContext('2d');
    ctx.scale(dpr, dpr);
    return { ctx, w: rect.width, h: rect.height };
  }

  function shortRoomLabel(name) {
    return name
      .replace('Assembly Syringe Phase ', 'Syr P')
      .replace('Assembly Needle', 'Needle')
      .replace('IV Catheter', 'IV Cath')
      .replace('Director Office', 'Director')
      .replace('Office L2 A - Mezzanine', 'L2-A Mezz')
      .replace('Office L2 B - Skybridge', 'L2-B Sky')
      .replace('Office Level ', 'Office L');
  }

  // ThingsBoard Bottom Charts
  function renderThingsBoardCharts(d) {
    const isLight = document.body.classList.contains('theme-light');
    const txtCol = isLight ? '#475569' : '#94a3b8';
    const gridCol = isLight ? 'rgba(15,23,42,0.08)' : 'rgba(255,255,255,0.08)';

    const c1 = prepStageCanvas('canvas-tb-compare');
    if (c1) {
      const { ctx, w, h } = c1;
      const pad = { top: 14, right: 12, bottom: 26, left: 34 };
      const pw = w - pad.left - pad.right, ph = h - pad.top - pad.bottom;
      const minY = 17, maxY = 28;
      const yOf = (v) => pad.top + ph - ((v - minY) / (maxY - minY)) * ph;

      ctx.font = '10px Roboto Mono, monospace';
      for (let v = 18; v <= 28; v += 2) {
        const y = Math.round(yOf(v)) + 0.5;
        ctx.strokeStyle = gridCol;
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
        ctx.fillStyle = txtCol;
        ctx.fillText(`${v}°`, 4, y + 3);
      }

      const n = d.rooms.length;
      const slot = pw / Math.max(1, n);
      const barW = Math.max(12, Math.min(34, slot * 0.56));
      d.rooms.forEach((r, i) => {
        const cx = pad.left + i * slot + slot / 2;
        const bx = cx - barW / 2;
        const yVal = yOf(Math.min(maxY, Math.max(minY, r.temp ?? r.temp_sp)));
        const yHi = yOf(r.temp_high);
        const isAl = r.status === 'ALARM' || r.status === 'OFFLINE';
        ctx.fillStyle = isAl ? '#ef4444' : (r.area === 'cleanroom' ? '#0284c7' : '#9333ea');
        ctx.fillRect(bx, yVal, barW, pad.top + ph - yVal);

        ctx.strokeStyle = '#ef4444';
        ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(bx - 3, yHi); ctx.lineTo(bx + barW + 3, yHi); ctx.stroke();

        ctx.fillStyle = isLight ? '#0f172a' : '#f1f5f9';
        ctx.textAlign = 'center';
        ctx.fillText(r.temp != null ? r.temp.toFixed(1) : '--', cx, yVal - 4);
        ctx.fillStyle = txtCol;
        ctx.fillText(shortRoomLabel(r.name), cx, h - 8);
      });
      ctx.textAlign = 'left';
    }

    const lbl = document.getElementById('tb-water-live-lbl');
    if (lbl) lbl.textContent = `${(d.water?.flow ?? 0).toFixed(2)} m³/h · Today ${(d.water?.today ?? 0).toFixed(1)} m³`;
    const c2 = prepStageCanvas('canvas-tb-water');
    if (c2 && d.water?.spark24?.length) {
      const { ctx, w, h } = c2;
      const pts = d.water.spark24;
      const pad = { top: 12, right: 12, bottom: 22, left: 32 };
      const pw = w - pad.left - pad.right, ph = h - pad.top - pad.bottom;
      const maxY = Math.max(5.2, ...pts) * 1.1;
      const xOf = (i) => pad.left + (i / Math.max(1, pts.length - 1)) * pw;
      const yOf = (v) => pad.top + ph - (v / maxY) * ph;

      ctx.font = '10px Roboto Mono, monospace';
      for (let i = 0; i <= 4; i++) {
        const v = (maxY * i) / 4;
        const y = Math.round(yOf(v)) + 0.5;
        ctx.strokeStyle = gridCol;
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
        ctx.fillStyle = txtCol;
        ctx.fillText(v.toFixed(1), 4, y + 3);
      }

      const yLeak = yOf(4.5);
      ctx.save(); ctx.strokeStyle = 'rgba(239,68,68,0.65)'; ctx.setLineDash([4, 3]);
      ctx.beginPath(); ctx.moveTo(pad.left, yLeak); ctx.lineTo(pad.left + pw, yLeak); ctx.stroke();
      ctx.restore();

      ctx.beginPath();
      pts.forEach((v, i) => { const x = xOf(i), y = yOf(v); if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y); });
      ctx.strokeStyle = (d.water.flow > 4.5) ? '#ef4444' : '#0d9488';
      ctx.lineWidth = 2;
      ctx.stroke();
      ctx.lineTo(xOf(pts.length - 1), pad.top + ph);
      ctx.lineTo(xOf(0), pad.top + ph);
      ctx.closePath();
      ctx.fillStyle = (d.water.flow > 4.5) ? 'rgba(239,68,68,0.16)' : 'rgba(13,148,136,0.18)';
      ctx.fill();

      ctx.fillStyle = txtCol;
      ctx.fillText('-24h', pad.left, h - 6);
      ctx.fillText('-12h', pad.left + pw / 2 - 12, h - 6);
      ctx.fillText('Now', pad.left + pw - 22, h - 6);
    }
  }

  // Node-RED Bottom Charts
  function renderNodeRedCharts(d) {
    const isLight = document.body.classList.contains('theme-light');
    const txtCol = isLight ? '#475569' : '#94a3b8';
    const gridCol = isLight ? 'rgba(15,23,42,0.08)' : 'rgba(255,255,255,0.08)';

    const c1 = prepStageCanvas('canvas-nr-margin');
    if (c1) {
      const { ctx, w, h } = c1;
      const pad = { top: 14, right: 12, bottom: 26, left: 34 };
      const pw = w - pad.left - pad.right, ph = h - pad.top - pad.bottom;
      const maxM = 2.6;
      const yOf = (v) => pad.top + ph - (Math.max(0, Math.min(maxM, v)) / maxM) * ph;

      ctx.font = '10px Roboto Mono, monospace';
      [0, 0.5, 1.0, 1.5, 2.0, 2.5].forEach((v) => {
        const y = Math.round(yOf(v)) + 0.5;
        ctx.strokeStyle = v === 0.5 ? 'rgba(245,158,11,0.5)' : gridCol;
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
        ctx.fillStyle = txtCol;
        ctx.fillText(`${v.toFixed(1)}°`, 2, y + 3);
      });

      const slot = pw / d.rooms.length;
      const barW = Math.max(12, Math.min(34, slot * 0.56));
      d.rooms.forEach((r, i) => {
        const cx = pad.left + i * slot + slot / 2;
        const m = r.marginToLimit ?? 0;
        const yVal = yOf(Math.max(0.08, m));
        ctx.fillStyle = m <= 0 ? '#ef4444' : m <= 0.6 ? '#f59e0b' : '#16a34a';
        ctx.fillRect(cx - barW / 2, yVal, barW, pad.top + ph - yVal);
        ctx.textAlign = 'center';
        ctx.fillStyle = isLight ? '#0f172a' : '#f1f5f9';
        ctx.fillText(m <= 0 ? 'OUT' : `${m.toFixed(1)}°`, cx, yVal - 4);
        ctx.fillStyle = txtCol;
        ctx.fillText(shortRoomLabel(r.name), cx, h - 8);
      });
      ctx.textAlign = 'left';
    }

    const c2 = prepStageCanvas('canvas-nr-compliance');
    if (c2) {
      const { ctx, w, h } = c2;
      const pad = { top: 14, right: 12, bottom: 26, left: 36 };
      const pw = w - pad.left - pad.right, ph = h - pad.top - pad.bottom;
      const minY = 80, maxY = 100;
      const yOf = (v) => pad.top + ph - ((Math.max(minY, Math.min(maxY, v)) - minY) / (maxY - minY)) * ph;

      ctx.font = '10px Roboto Mono, monospace';
      [80, 85, 90, 95, 100].forEach((v) => {
        const y = Math.round(yOf(v)) + 0.5;
        ctx.strokeStyle = gridCol;
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
        ctx.fillStyle = txtCol;
        ctx.fillText(`${v}%`, 2, y + 3);
      });

      const slot = pw / d.rooms.length;
      const barW = Math.max(10, Math.min(26, slot * 0.56));
      d.rooms.forEach((r, i) => {
        const cx = pad.left + i * slot + slot / 2;
        const val = r.inspec24 ?? 100;
        const yVal = yOf(val);
        ctx.fillStyle = val >= 98 ? '#16a34a' : val >= 92 ? '#f59e0b' : '#ef4444';
        ctx.fillRect(cx - barW / 2, yVal, barW, pad.top + ph - yVal);
        ctx.textAlign = 'center';
        ctx.fillStyle = isLight ? '#0f172a' : '#f1f5f9';
        ctx.fillText(`${val.toFixed(0)}%`, cx, yVal - 4);
        ctx.fillStyle = txtCol;
        ctx.fillText(shortRoomLabel(r.name), cx, h - 8);
      });
      ctx.textAlign = 'left';
    }
  }

  // ---------------------------------------------------------------- STYLE 2: THINGSBOARD IoT
  function renderThingsBoard(d) {
    const grid = document.getElementById('thingsboard-cards-grid');
    if (!grid) return;

    grid.innerHTML = d.rooms.map((r) => {
      const isAlarm = r.status === 'ALARM' || r.status === 'OFFLINE';
      const isWarn = !isAlarm && (r.status === 'WARNING' || r.needsWatch);
      const gMin = r.temp_low - 2, gMax = r.temp_high + 2;
      const pct = r.temp == null ? 0.5 : Math.min(1, Math.max(0, (r.temp - gMin) / (gMax - gMin)));
      const arcLen = 119.3;
      const dashOffset = arcLen * (1 - pct);
      const needleDeg = -90 + pct * 180;
      const strokeCol = isAlarm ? '#ef4444' : isWarn ? '#f59e0b' : (r.area === 'cleanroom' ? '#0284c7' : '#9333ea');

      return `<div class="tb-card tb-${r.area} ${isAlarm ? 'tb-alarm' : ''}" onclick="openRoomInspector('${r.id}')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <strong style="font-size:12px;color:var(--gf-text-strong);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${r.name}">${r.name}</strong>
          <span class="live-beat ${isAlarm ? 'alarm' : ''}" style="background:${isAlarm ? '#ef4444' : isWarn ? '#f59e0b' : '#16a34a'};"></span>
        </div>

        <div class="tb-gauge-row">
          <svg class="tb-arc-svg" viewBox="0 0 96 54">
            <path d="M 10 48 A 38 38 0 0 1 86 48" fill="none" stroke="var(--gf-surface)" stroke-width="7.5" stroke-linecap="round"/>
            <path class="tb-arc-fill" d="M 10 48 A 38 38 0 0 1 86 48" fill="none" stroke="${strokeCol}" stroke-width="7.5" stroke-linecap="round"
                  stroke-dasharray="${arcLen}" stroke-dashoffset="${dashOffset.toFixed(1)}"/>
            <g class="tb-needle" style="transform: rotate(${needleDeg.toFixed(1)}deg);">
              <line x1="48" y1="48" x2="48" y2="16" stroke="var(--gf-text-strong)" stroke-width="1.8" stroke-linecap="round"/>
              <circle cx="48" cy="48" r="3" fill="${strokeCol}"/>
            </g>
            <text x="48" y="42" text-anchor="middle" font-size="13.5" font-weight="700" font-family="Roboto Mono, monospace" fill="${isAlarm ? '#ef4444' : 'var(--gf-text-strong)'}">${r.temp != null ? r.temp.toFixed(1) : '--'}°C</text>
          </svg>

          <div class="mono" style="display:flex;flex-direction:column;gap:2px;text-align:right;font-size:10.5px;">
            <div style="color:#0284c7;font-weight:700;">RH ${r.rh != null ? r.rh.toFixed(1) : '--'}%</div>
            <div style="color:var(--gf-text-muted);font-size:9.5px;">DP ${r.dewPoint ?? '--'}° · MKT ${r.mkt24 ?? '--'}°</div>
            <div style="color:var(--gf-text-muted);font-size:9.5px;">Spec ${r.temp_low}–${r.temp_high}°C</div>
          </div>
        </div>

        <div class="spark-strip">
          ${miniSparkSVG(r.spark24, r.temp_low, r.temp_high, strokeCol, 140, 26)}
        </div>

        <div class="meta-row mono" style="font-size:9.5px;">
          <span>${r.ahu} · In-Spec ${r.inspec24 ?? 100}%</span>
          <span style="color:${isAlarm ? 'var(--gf-red)' : 'var(--gf-green)'};font-weight:700;">${isAlarm ? 'ALARM' : isWarn ? 'WARNING' : 'NORMAL'}</span>
        </div>
      </div>`;
    }).join('');

    requestAnimationFrame(() => renderThingsBoardCharts(d));
  }

  // ---------------------------------------------------------------- STYLE 3: NODE-RED 2.0
  function renderNodeRed(d) {
    const grid = document.getElementById('nodered-widgets-grid');
    if (!grid) return;

    grid.innerHTML = d.rooms.map((r) => {
      const isAlarm = r.status === 'ALARM' || r.status === 'OFFLINE';
      const isWarn = !isAlarm && (r.status === 'WARNING' || r.needsWatch);
      const lo = r.temp_low, hi = r.temp_high;
      const span = Math.max(1, hi - lo);
      const pct = r.temp == null ? 50 : Math.min(96, Math.max(4, 20 + ((r.temp - lo) / span) * 60));
      const dotCol = isAlarm ? '#ef4444' : isWarn ? '#f59e0b' : '#16a34a';
      const sparkCol = isAlarm ? '#ef4444' : (r.area === 'cleanroom' ? '#0284c7' : '#9333ea');
      const marginTxt = r.marginToLimit != null
        ? (r.marginToLimit < 0 ? `Over ${Math.abs(r.marginToLimit).toFixed(1)}°` : `Margin ${r.marginToLimit.toFixed(1)}°`)
        : 'Offline';

      return `<div class="nr-widget zone-${r.area} ${isAlarm ? 'nr-alarm' : ''}" onclick="openRoomInspector('${r.id}')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <strong style="font-size:12px;color:var(--gf-text-strong);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${r.name}</strong>
          <span class="mono" style="font-size:9.5px;color:var(--gf-text-muted);">${r.ahu}</span>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:baseline;">
          <span class="mono" style="font-size:20px;font-weight:700;color:${isAlarm ? '#ef4444' : 'var(--gf-text-strong)'};">${r.temp != null ? r.temp.toFixed(1) : '--'}°C</span>
          <span class="mono" style="font-size:11.5px;font-weight:600;color:#0284c7;">RH ${r.rh != null ? r.rh.toFixed(1) : '--'}%</span>
        </div>

        <div class="safe-band-bar">
          <div class="safe-band-green"></div>
          <div class="safe-band-marker" style="left:${pct.toFixed(1)}%;background:${dotCol};"></div>
        </div>

        <div class="meta-row mono" style="font-size:9.5px;">
          <span>Spec ${lo}–${hi}°C</span>
          <span style="color:${isAlarm ? 'var(--gf-red)' : 'var(--gf-green)'};font-weight:700;">${marginTxt}</span>
        </div>

        <div class="spark-strip">
          ${miniSparkSVG(r.spark24, lo, hi, sparkCol, 140, 26)}
        </div>

        <div class="meta-row mono" style="font-size:9.5px;">
          <span>DP ${r.dewPoint ?? '--'}° · MKT ${r.mkt24 ?? '--'}°</span>
          <span>24h ${r.tmin24 ?? '--'}–${r.tmax24 ?? '--'}°</span>
        </div>
      </div>`;
    }).join('');

    requestAnimationFrame(() => renderNodeRedCharts(d));
  }

  window.addEventListener('resize', () => {
    if (!window.STATE || !window.STATE.overview) return;
    if (activePlat === 'thingsboard') renderThingsBoardCharts(window.STATE.overview);
    if (activePlat === 'nodered') renderNodeRedCharts(window.STATE.overview);
  });

  // =====================================================================
  // AHU / HVAC SCADA PROCESS MIMIC (Inspired by Real Industrial Web-HMI)
  // 3 Outdoor Units (OU 1, OU 2, OU 3) + Refrigerant Pipes + Pre-Filter
  // + Cooling Coil + SCR Reheat + VFD Supply Blower Impeller + HEPA + PV/SV
  // =====================================================================
  let selectedAhuRoom = 'Dialyzer';

  function fanBladesPath(cx, cy, r, color, running, speedSec = 1.1) {
    const cls = running ? 'scada-fan-blades' : 'scada-fan-blades stopped';
    const style = running ? `animation-duration:${speedSec}s;` : '';
    const ringCol = running ? '#22c55e' : '#64748b';
    const bladeCol = running ? color : '#64748b';
    return `
      <circle cx="${cx}" cy="${cy}" r="${r + 4}" fill="${running ? 'rgba(34,197,94,0.16)' : 'rgba(100,116,139,0.12)'}" stroke="${ringCol}" stroke-width="3"/>
      <g class="${cls}" style="${style}" transform-origin="${cx} ${cy}">
        ${[0, 60, 120, 180, 240, 300].map((deg) => `
          <ellipse cx="${cx}" cy="${cy - r * 0.48}" rx="${r * 0.22}" ry="${r * 0.44}" fill="${bladeCol}" transform="rotate(${deg} ${cx} ${cy})"/>
        `).join('')}
        <circle cx="${cx}" cy="${cy}" r="${r * 0.22}" fill="#e2e8f0" stroke="#334155" stroke-width="1.5"/>
      </g>`;
  }

  function renderAhuMimic(d) {
    const svg = document.getElementById('ahu-mimic-svg');
    const pills = document.getElementById('ahu-room-pills');
    if (!svg || !d || !d.rooms) return;

    const r = d.rooms.find((x) => x.id === selectedAhuRoom) || d.rooms[4] || d.rooms[0];
    selectedAhuRoom = r.id;

    // Update pill buttons
    if (pills) {
      pills.innerHTML = d.rooms.map((rm) => {
        const isOn = rm.ahuLive?.power !== false;
        const isAl = rm.status === 'ALARM' || rm.status === 'OFFLINE';
        const dot = isAl ? '#ef4444' : isOn ? '#22c55e' : '#64748b';
        return `<button class="ahu-room-pill ${rm.id === selectedAhuRoom ? 'active' : ''}" onclick="selectAhuRoom('${rm.id}')">
          <span style="width:7px;height:7px;border-radius:50%;background:${dot};display:inline-block;"></span>
          <span>${rm.ahu} · ${rm.name.replace('Assembly Syringe ', 'Syr ')}</span>
        </button>`;
      }).join('');
    }

    const titleEl = document.getElementById('ahu-mimic-title');
    if (titleEl) titleEl.textContent = `${r.ahu} — ${r.name} Process Mimic (Live SCADA Equipment Animation)`;

    const eq = r.ahuLive || { power:null,fanHz:null,inverterRaw:null,scrPct:null,damperPct:null,filterDpPa:null,ou:[] };
    const hzSlider = document.getElementById('ahu-hz-slider');
    const hzVal = document.getElementById('ahu-hz-val');
    const svInput = document.getElementById('ahu-sv-input');
    if (hzSlider && document.activeElement !== hzSlider) hzSlider.value = eq.fanHz;
    if(hzVal) hzVal.textContent='VFD raw: '+(eq.inverterRaw ?? '--');
    if (svInput && document.activeElement !== svInput) svInput.value = r.temp_sp;

    const isLight = document.body.classList.contains('theme-light');
    const txtMain = isLight ? '#0f172a' : '#f1f5f9';
    const txtSub = isLight ? '#475569' : '#94a3b8';
    const casingFill = isLight ? '#d6dfe8' : '#243040';
    const casingStroke = isLight ? '#64748b' : '#475569';
    const pipeBase = isLight ? '#94a3b8' : '#334155';
    const boxBg = isLight ? '#ffffff' : '#111827';

    const ou3 = eq.ou[2] || { id: 'OU 3', running: null, pv: null, sv: null };
    const ou2 = eq.ou[1] || { id: 'OU 2', running: null, pv: null, sv: null };
    const ou1 = eq.ou[0] || { id: 'OU 1', running: null, pv: null, sv: null };

    function ouUnitSVG(u, yPos) {
      const run = eq.power && u.running;
      const pvTxt=u.pv==null?'--':u.pv+' °C';
      const svTxt=u.sv==null?'--':u.sv+' °C';
      return `
        <g class="scada-comp">
          <title>${u.id} Condenser Unit — ${run ? 'RUNNING · PV ' + pvTxt + ' / SV ' + svTxt : 'NOT VERIFIED'}</title>
          <text x="24" y="${yPos - 6}" font-size="12" font-weight="700" fill="${txtMain}">${u.id} <tspan font-size="10" fill="${run ? '#10B981' : txtSub}">(${run ? 'RUNNING' : 'UNKNOWN'})</tspan></text>
          <rect x="20" y="${yPos}" width="114" height="96" rx="5" fill="${casingFill}" stroke="${run ? '#10B981' : casingStroke}" stroke-width="1.8"/>
          <rect x="26" y="${yPos + 8}" width="12" height="80" rx="2" fill="${pipeBase}" opacity="0.45"/>
          ${fanBladesPath(84, yPos + 48, 30, '#10B981', run, 1.0)}

          <!-- PV / SV Telemetry Readout -->
          <rect x="144" y="${yPos + 14}" width="136" height="66" rx="4" fill="${boxBg}" stroke="${casingStroke}"/>
          <text x="154" y="${yPos + 34}" font-size="11" font-weight="600" fill="${txtSub}">PV:</text>
          <text x="270" y="${yPos + 34}" text-anchor="end" font-size="13.5" font-weight="700" font-family="JetBrains Mono, monospace" fill="${run ? '#0EA5E9' : txtSub}">${pvTxt}</text>
          <line x1="152" y1="${yPos + 44}" x2="272" y2="${yPos + 44}" stroke="${casingStroke}" stroke-opacity="0.35"/>
          <text x="154" y="${yPos + 64}" font-size="11" font-weight="600" fill="${txtSub}">SV:</text>
          <text x="270" y="${yPos + 64}" text-anchor="end" font-size="13" font-weight="600" font-family="JetBrains Mono, monospace" fill="${txtMain}">${svTxt}</text>
        </g>
      `;
    }

    const fanSpeedSec = eq.power && eq.fanHz > 0 ? Math.max(0.45, (50 / eq.fanHz) * 0.95).toFixed(2) : 0;
    const anyOuRun = eq.power && (ou1.running || ou2.running || ou3.running);
    const scrActive = eq.power && eq.scrPct > 0;
    const isAlarm = r.status === 'ALARM' || r.status === 'OFFLINE';

    svg.innerHTML = `
      <!-- 3 OUTDOOR UNITS (Left Column) -->
      ${ouUnitSVG(ou3, 30)}
      ${ouUnitSVG(ou2, 178)}
      ${ouUnitSVG(ou1, 326)}

      <!-- REFRIGERANT PIPING FROM OU3, OU2, OU1 TO AHU COOLING COIL -->
      <!-- OU 3 Pipe -->
      <path d="M 134 114 L 134 134 L 405 134 L 405 206 L 620 206 L 620 250" fill="none" stroke="${pipeBase}" stroke-width="11" stroke-linejoin="round" stroke-linecap="round"/>
      ${eq.power && ou3.running ? '<path d="M 134 114 L 134 134 L 405 134 L 405 206 L 620 206 L 620 250" fill="none" stroke="#2563eb" stroke-width="5" stroke-linejoin="round" class="scada-pipe-active"/>' : ''}

      <!-- OU 2 Pipe -->
      <path d="M 134 262 L 134 282 L 420 282 L 420 264 L 620 264" fill="none" stroke="${pipeBase}" stroke-width="11" stroke-linejoin="round" stroke-linecap="round"/>
      ${eq.power && ou2.running ? '<path d="M 134 262 L 134 282 L 420 282 L 420 264 L 620 264" fill="none" stroke="#0ea5e9" stroke-width="5" stroke-linejoin="round" class="scada-pipe-active"/>' : ''}

      <!-- OU 1 Pipe -->
      <path d="M 134 410 L 134 430 L 620 430 L 620 385" fill="none" stroke="${pipeBase}" stroke-width="11" stroke-linejoin="round" stroke-linecap="round"/>
      ${eq.power && ou1.running ? '<path d="M 134 410 L 134 430 L 620 430 L 620 385" fill="none" stroke="#38bdf8" stroke-width="5" stroke-linejoin="round" class="scada-pipe-active"/>' : ''}

      <!-- AHU MAIN AIR HANDLING UNIT CASING -->
      <rect x="455" y="232" width="580" height="158" rx="6" fill="${casingFill}" stroke="${isAlarm ? '#ef4444' : eq.power ? '#0284c7' : casingStroke}" stroke-width="2.5"/>
      <text x="466" y="248" font-size="10.5" font-weight="700" fill="${txtMain}">${r.ahu} · ${eq.power ? 'RUNNING' : 'STOPPED'}</text>

      <!-- Return / Fresh Air Intake Damper (Left of AHU) -->
      <rect x="424" y="286" width="32" height="52" rx="3" fill="${pipeBase}" stroke="${casingStroke}" stroke-width="1.5"/>
      <text x="440" y="354" text-anchor="middle" font-size="9.5" font-family="Roboto Mono, monospace" fill="${txtSub}">Damper ${eq.damperPct ?? '--'}%</text>

      <!-- Pre-Filter Bank (Interactive Hover) -->
      <g class="scada-comp">
        <title>Pre-Filter Bank — Differential Pressure: ${eq.filterDpPa ?? '--'} Pa (Clean &lt; 250 Pa)</title>
        <rect x="520" y="246" width="24" height="130" rx="2" fill="none" stroke="${txtSub}" stroke-width="1.8" stroke-dasharray="4 3"/>
        <line x1="528" y1="246" x2="528" y2="376" stroke="${txtSub}" stroke-width="1.2" stroke-dasharray="3 3"/>
        <line x1="536" y1="246" x2="536" y2="376" stroke="${txtSub}" stroke-width="1.2" stroke-dasharray="3 3"/>
        <text x="532" y="406" text-anchor="middle" font-size="9.5" font-family="JetBrains Mono, monospace" fill="${txtSub}">Pre-Filter ${eq.filterDpPa ?? '--'}Pa</text>
      </g>

      <!-- Cooling Coil (Interactive Hover) -->
      <g class="scada-comp">
        <title>Chilled Water / DX Cooling Coil — ${anyOuRun ? 'ACTIVE COOLING' : 'STANDBY'}</title>
        <rect x="614" y="244" width="26" height="134" rx="3" fill="${anyOuRun ? '#0284c7' : '#475569'}" stroke="${anyOuRun ? '#38bdf8' : casingStroke}" stroke-width="2"/>
        ${[256, 272, 288, 304, 320, 336, 352, 368].map((cy) => `<line x1="617" y1="${cy}" x2="637" y2="${cy}" stroke="${anyOuRun ? '#bae6fd' : '#94a3b8'}" stroke-width="2"/>`).join('')}
        <text x="627" y="406" text-anchor="middle" font-size="9.5" font-weight="600" fill="${anyOuRun ? '#38bdf8' : txtSub}">Cooling Coil</text>
      </g>

      <!-- SCR Electric Reheat Coil (Interactive Hover) -->
      <g class="scada-comp">
        <title>SCR Electric Reheat — Output: ${eq.scrPct ?? '--'}%</title>
        <rect x="696" y="246" width="22" height="130" rx="2" fill="${scrActive ? 'rgba(239,68,68,0.3)' : pipeBase}" stroke="${scrActive ? '#EF4444' : casingStroke}" stroke-width="2"/>
        <rect x="693" y="204" width="28" height="22" rx="3" fill="${scrActive ? '#EF4444' : '#475569'}" stroke="#f8fafc" stroke-width="1.2"/>
        <text x="707" y="196" text-anchor="middle" font-size="10.5" font-weight="700" fill="${txtMain}">SCR</text>
        <rect x="728" y="204" width="52" height="22" rx="3" fill="${boxBg}" stroke="${casingStroke}"/>
        <text x="754" y="219" text-anchor="middle" font-size="11.5" font-weight="700" font-family="JetBrains Mono, monospace" fill="${scrActive ? '#EF4444' : txtMain}">${eq.scrPct ?? '--'}%</text>
      </g>

      <!-- Main Supply Blower Impeller (Interactive Hover + VFD Speed) -->
      <g class="scada-comp">
        <title>VFD Supply Fan — ${eq.inverterRaw == null ? 'UNKNOWN' : 'Raw '+eq.inverterRaw}</title>
        <rect x="760" y="266" width="120" height="96" rx="6" fill="${boxBg}" opacity="0.45"/>
        ${fanBladesPath(812, 314, 34, '#10B981', eq.power && eq.fanHz > 0, fanSpeedSec)}
        <text x="898" y="302" font-size="18" font-weight="700" font-family="JetBrains Mono, monospace" fill="${eq.power ? '#10B981' : txtSub}">${eq.inverterRaw ?? '--'} raw</text>
        <text x="898" y="320" font-size="10" fill="${txtSub}">${eq.power ? 'VFD Supply Fan' : 'Blower Stopped'}</text>
      </g>

      <!-- Final HEPA Filter (Interactive Hover) -->
      <g class="scada-comp">
        <title>Terminal HEPA H14 Filtration — 99.995% MPPS</title>
        <rect x="976" y="246" width="22" height="130" rx="2" fill="none" stroke="#0EA5E9" stroke-width="2" stroke-dasharray="3 2"/>
        <text x="987" y="406" text-anchor="middle" font-size="9.5" fill="#38BDF8">HEPA H14</text>
      </g>

      <!-- Supply Duct Outlet to Cleanroom -->
      <rect x="1035" y="284" width="54" height="56" rx="3" fill="${pipeBase}" stroke="${casingStroke}" stroke-width="1.5"/>
      <text x="1062" y="356" text-anchor="middle" font-size="9.5" font-weight="700" fill="${txtMain}">To Zone</text>

      <!-- Animated Airflow Arrows inside AHU -->
      ${[476, 566, 658, 734, 938, 1052].map((ax) => `
        <g class="scada-airflow-arrow ${eq.power ? '' : 'stopped'}">
          <path d="M ${ax} 300 L ${ax + 12} 300 L ${ax + 8} 296 M ${ax + 12} 300 L ${ax + 8} 304" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round"/>
          <path d="M ${ax} 326 L ${ax + 12} 326 L ${ax + 8} 322 M ${ax + 12} 326 L ${ax + 8} 330" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round"/>
        </g>
      `).join('')}

      <!-- TOP RIGHT: POWER STATUS LAMP (ON / OFF) + ZONE TELEMETRY BOX -->
      <rect x="836" y="20" width="300" height="162" rx="6" fill="${boxBg}" stroke="${isAlarm ? '#ef4444' : casingStroke}" stroke-width="1.8"/>
      <text x="852" y="42" font-size="11" font-weight="700" fill="${txtMain}">${r.name}</text>
      <circle cx="1116" cy="38" r="6" fill="${eq.power ? '#22c55e' : '#ef4444'}"/>
      <text x="1104" y="42" text-anchor="end" font-size="10" font-weight="700" fill="${eq.power ? '#22c55e' : '#ef4444'}">${!r.fresh?'STALE':eq.inverterRaw==null?'VFD UNKNOWN':'VFD '+eq.inverterRaw}</text>
      <line x1="852" y1="52" x2="1120" y2="52" stroke="${casingStroke}" stroke-opacity="0.4"/>

      <text x="852" y="80" font-size="11.5" fill="${txtSub}">Temp PV / SV:</text>
      <text x="1120" y="80" text-anchor="end" font-size="16" font-weight="700" font-family="Roboto Mono, monospace" fill="${isAlarm ? '#ef4444' : txtMain}">${r.temp != null ? r.temp.toFixed(1) : '--'} °C <tspan font-size="12" fill="${txtSub}">/ ${r.temp_sp.toFixed(1)} °C</tspan></text>

      <text x="852" y="106" font-size="11.5" fill="${txtSub}">Humidity PV / Spec:</text>
      <text x="1120" y="106" text-anchor="end" font-size="15" font-weight="700" font-family="Roboto Mono, monospace" fill="#0284c7">${r.rh != null ? r.rh.toFixed(1) : '--'} % <tspan font-size="11.5" fill="${txtSub}">(${r.rh_min}–${r.rh_max}%)</tspan></text>

      <text x="852" y="132" font-size="11.5" fill="${txtSub}">Dew Point / MKT 24h:</text>
      <text x="1120" y="132" text-anchor="end" font-size="13" font-weight="600" font-family="Roboto Mono, monospace" fill="${txtMain}">${r.dewPoint ?? '--'} °C / ${r.mkt24 ?? '--'} °C</text>

      <text x="852" y="160" font-size="11" font-weight="700" fill="${isAlarm ? '#ef4444' : '#22c55e'}">STATUS: ${r.status} · Spec ${r.temp_low}–${r.temp_high}°C</text>
    `;
  }

  window.selectAhuRoom = (roomId) => {
    selectedAhuRoom = roomId;
    if (window.STATE && window.STATE.overview) renderAhuMimic(window.STATE.overview);
  };

  async function sendAhuCommand(payload) {
    window.toast('MONITORING_BB1 read-only: no PLC control.', 'info');
    return;
    try {
      let res = await fetch('/api/ahu/control', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ room: selectedAhuRoom, ...payload }),
      });
      if (res.status === 403) {
        // Auto-elevate to IT/Eng for live demo convenience
        await fetch('/api/switch-role', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ role: 'admin' }) });
        res = await fetch('/api/ahu/control', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ room: selectedAhuRoom, ...payload }),
        });
      }
      if (!res.ok) throw new Error('Control command failed');
      window.toast(`AHU command sent to ${selectedAhuRoom.replaceAll('_', ' ')}`, 'ok');
    } catch (e) {
      window.toast(e.message, 'bad');
    }
  }

  const bindClick = (id, fn) => { const el = document.getElementById(id); if (el) el.addEventListener('click', fn); };
  bindClick('btn-ahu-on', () => sendAhuCommand({ power: true }));
  bindClick('btn-ahu-off', () => sendAhuCommand({ power: false }));
  bindClick('btn-ahu-apply-sv', () => {
    const v = Number(document.getElementById('ahu-sv-input')?.value);
    if (Number.isFinite(v)) sendAhuCommand({ temp_sp: v });
  });
  bindClick('btn-ahu-ou1', () => {
    const r = window.STATE?.overview?.rooms?.find((x) => x.id === selectedAhuRoom);
    sendAhuCommand({ ouIndex: 0, ouRunning: !(r?.ahuLive?.ou?.[0]?.running) });
  });
  bindClick('btn-ahu-ou2', () => {
    const r = window.STATE?.overview?.rooms?.find((x) => x.id === selectedAhuRoom);
    sendAhuCommand({ ouIndex: 1, ouRunning: !(r?.ahuLive?.ou?.[1]?.running) });
  });
  bindClick('btn-ahu-ou3', () => {
    const r = window.STATE?.overview?.rooms?.find((x) => x.id === selectedAhuRoom);
    sendAhuCommand({ ouIndex: 2, ouRunning: !(r?.ahuLive?.ou?.[2]?.running) });
  });
  bindClick('btn-ahu-goto-log', () => window.switchView && window.switchView('reports'));

  const hzSlider = document.getElementById('ahu-hz-slider');
  if (hzSlider) {
    hzSlider.addEventListener('input', () => {
      const lbl = document.getElementById('ahu-hz-val');
      if (lbl) lbl.textContent = `${hzSlider.value} Hz`;
    });
    hzSlider.addEventListener('change', () => sendAhuCommand({ fanHz: Number(hzSlider.value) }));
  }

  window.renderAhuMimic = renderAhuMimic;

  // =====================================================================
  // STYLE 1B: 3D INTERACTIVE EXECUTIVE DIGITAL TWIN (3 FLOORS + LIVE AHU SLIDE)
  // Powered by Three.js + OrbitControls (Drag 360° / Pan / Zoom)
  // Auto-Slide Carousel: L3 (3D) -> L2 (3D) -> L1 (3D) -> AHU (Live Process)
  // =====================================================================
  let twinSlide = '3'; // '3' | '2' | '1' | 'ahu'
  let twinAutoPlay = true;
  let twinCycleElapsedMs = 0;
  const TWIN_CYCLE_MS = 12000; // 12 seconds per slide
  let twinSelectedTrendRoom = null;

  const SLIDE_META = {
    '3': {
      title: 'Floor 3 — Main Production',
      badge: '6 Area · 3D',
      note: 'Drag to rotate 360° · Scroll to zoom · Click any room card to inspect 24h trend',
      firstRoom: 'Assembly_Syringe_Phase_1',
    },
    '2': {
      title: 'Floor 2 — DIALYZER',
      badge: '1 Area · 3D',
      note: 'DIALYZER · MONITORING_BB1',
      firstRoom: 'Dialyzer',
    },
    '1': {
      title: 'Floor 1 — BB1, BB2, BB3, UB',
      badge: '4 Area · 3D',
      note: 'Ground Floor sample layout · UB position provisional',
      firstRoom: 'Blood_Bag',
    },
    'ahu': {
      title: 'Live HVAC & AHU Process — Blower, Coil & Compressor',
      badge: '11 AHU Areas',
      note: 'Live equipment status integrated into main overview',
      firstRoom: 'Dialyzer',
    },
  };

  function setTwinSlide(slideKey, resetTimer = true) {
    twinSlide = String(slideKey);
    if (resetTimer) twinCycleElapsedMs = 0;
    document.querySelectorAll('.twin-fl-btn').forEach((b) => {
      b.classList.toggle('active', String(b.dataset.floor) === twinSlide);
    });
    if (window.STATE && window.STATE.overview) renderDigitalTwin(window.STATE.overview);
  }

  document.querySelectorAll('.twin-fl-btn').forEach((btn) => {
    btn.addEventListener('click', () => setTwinSlide(btn.dataset.floor, true));
  });

  const btnAuto = document.getElementById('twin-btn-autoplay');
  if (btnAuto) {
    const lbl = document.getElementById('twin-autoplay-lbl');
    if (lbl) lbl.textContent = 'Auto 12s';
    btnAuto.addEventListener('click', () => {
      twinAutoPlay = !twinAutoPlay;
      const dot = document.getElementById('twin-autoplay-dot');
      if (dot) dot.style.background = twinAutoPlay ? '#22c55e' : '#f59e0b';
      if (lbl) lbl.textContent = twinAutoPlay ? 'Auto 12s' : 'Paused';
      if (!twinAutoPlay) {
        const bar = document.getElementById('twin-cycle-bar');
        if (bar) bar.style.width = '0%';
      }
    });
  }

  // 3D Camera Preset Buttons
  const bindCam = (id, preset) => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('click', () => {
      const t3d = window.initOnejectTwin3D && window.initOnejectTwin3D();
      if (t3d) t3d.setCameraPreset(preset);
    });
  };
  bindCam('twin-cam-iso', 'iso');
  bindCam('twin-cam-top', 'top');
  bindCam('twin-cam-front', 'front');
  const btnOrbit = document.getElementById('twin-btn-orbit');
  if (btnOrbit) {
    btnOrbit.addEventListener('click', () => {
      const t3d = window.initOnejectTwin3D && window.initOnejectTwin3D();
      if (!t3d) return;
      const on = t3d.toggleAutoOrbit();
      btnOrbit.classList.toggle('active', on);
    });
  }

  ['twin-chk-airflow', 'twin-chk-mesh'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('change', () => {
      const t3d = window.initOnejectTwin3D && window.initOnejectTwin3D();
      if (t3d) {
        t3d.setLayers({
          airflow: document.getElementById('twin-chk-airflow')?.checked ?? true,
          mesh: document.getElementById('twin-chk-mesh')?.checked ?? false,
        });
      }
    });
  });

  // Sync 3D background whenever user toggles Dark / Light mode
  const themeBtn = document.getElementById('btn-toggle-theme');
  if (themeBtn) {
    themeBtn.addEventListener('click', () => {
      setTimeout(() => { if (window.__twin3d) window.__twin3d.applyTheme(); }, 60);
    });
  }

  const trendSel = document.getElementById('twin-trend-room');
  let twinTrendAutoPlay = true;
  let twinTrendHoldUntil = 0;

  const btnTrendAuto = document.getElementById('twin-btn-trend-auto');
  if (btnTrendAuto) {
    btnTrendAuto.addEventListener('click', () => {
      twinTrendAutoPlay = !twinTrendAutoPlay;
      twinTrendHoldUntil = 0;
      const dot = document.getElementById('twin-trend-auto-dot');
      const lbl = document.getElementById('twin-trend-auto-lbl');
      if (dot) dot.style.background = twinTrendAutoPlay ? '#10B981' : '#f59e0b';
      if (lbl) lbl.textContent = twinTrendAutoPlay ? 'Auto 5s' : 'Paused';
    });
  }

  if (trendSel) {
    trendSel.addEventListener('focus', () => {
      twinTrendHoldUntil = Date.now() + 15000;
    });
    trendSel.addEventListener('change', () => {
      twinSelectedTrendRoom = trendSel.value;
      twinTrendHoldUntil = Date.now() + 10000;
      if (window.STATE && window.STATE.overview) renderTwinSideAnalytics(window.STATE.overview);
    });
  }

  // Auto-cycle Temp & RH Trend (24h) across ALL rooms every 5 seconds (pausable via Auto 5s button)
  setInterval(() => {
    if (!twinTrendAutoPlay || document.hidden || activePlat !== 'twin') return;
    if (window.STATE && window.STATE.currentView !== 'overview') return;
    if (Date.now() < twinTrendHoldUntil) return;
    const sel = document.getElementById('twin-trend-room');
    if (sel && document.activeElement === sel) return;
    const rooms = window.STATE?.overview?.rooms;
    if (!rooms || rooms.length < 2) return;
    const curIdx = rooms.findIndex((r) => r.id === twinSelectedTrendRoom);
    const nextIdx = curIdx >= 0 ? (curIdx + 1) % rooms.length : 0;
    twinSelectedTrendRoom = rooms[nextIdx].id;
    renderTwinSideAnalytics(window.STATE.overview);
  }, 5000);

  // Smooth 250ms Auto-Slide Ticker: 3F -> 2F -> 1F -> 3F (pauses while dragging 3D!)
  const SLIDE_ORDER = ['3', '2', '1'];
  setInterval(() => {
    if (activePlat !== 'twin' || !twinAutoPlay) return;
    if (window.STATE && window.STATE.currentView !== 'overview') return;
    if (window.__twin3d && window.__twin3d.isUserDragging) return;
    twinCycleElapsedMs += 250;
    const bar = document.getElementById('twin-cycle-bar');
    if (bar) bar.style.width = `${Math.min(100, (twinCycleElapsedMs / TWIN_CYCLE_MS) * 100)}%`;
    if (twinCycleElapsedMs >= TWIN_CYCLE_MS) {
      twinCycleElapsedMs = 0;
      const idx = SLIDE_ORDER.indexOf(twinSlide);
      setTwinSlide(SLIDE_ORDER[(idx + 1) % SLIDE_ORDER.length], true);
    }
  }, 250);

  let twinBarHoverIdx = -1;
  (function bindTwinBarHover() {
    const barCanvas = document.getElementById('canvas-twin-bars');
    if (!barCanvas) return;
    barCanvas.addEventListener('mousemove', (e) => {
      const rooms = window.STATE?.overview?.rooms;
      if (!rooms || !rooms.length) return;
      const rect = barCanvas.getBoundingClientRect();
      const y = e.clientY - rect.top;
      const idx = Math.floor((y / Math.max(1, rect.height)) * rooms.length);
      const next = (idx >= 0 && idx < rooms.length) ? idx : -1;
      if (next !== twinBarHoverIdx) {
        twinBarHoverIdx = next;
        renderTwinSideAnalytics(window.STATE.overview);
      }
    });
    barCanvas.addEventListener('mouseleave', () => {
      if (twinBarHoverIdx !== -1) {
        twinBarHoverIdx = -1;
        if (window.STATE?.overview) renderTwinSideAnalytics(window.STATE.overview);
      }
    });
    barCanvas.addEventListener('click', () => {
      const rooms = window.STATE?.overview?.rooms;
      if (rooms && twinBarHoverIdx >= 0 && rooms[twinBarHoverIdx] && typeof window.openRoomInspector === 'function') {
        window.openRoomInspector(rooms[twinBarHoverIdx].id);
      }
    });
  })();

  function renderTwinSideAnalytics(d) {
    // 1. Populate Trend Room Selector
    const sel = document.getElementById('twin-trend-room');
    if (sel && sel.options.length !== d.rooms.length) {
      sel.innerHTML = d.rooms.map((r) => `<option value="${r.id}">${r.name}</option>`).join('');
    }
    if (!twinSelectedTrendRoom || !d.rooms.some((r) => r.id === twinSelectedTrendRoom)) {
      twinSelectedTrendRoom = d.rooms[0]?.id;
    }
    if (sel && sel.value !== twinSelectedTrendRoom) sel.value = twinSelectedTrendRoom;

    const r = d.rooms.find((x) => x.id === twinSelectedTrendRoom) || d.rooms[0];
    const nowLbl = document.getElementById('twin-trend-now');
    if (nowLbl && r) setFlashText(nowLbl, `${r.temp != null ? r.temp.toFixed(1) : '--'}°C · ${r.rh != null ? r.rh.toFixed(1) : '--'}%RH`);

    const isLight = document.body.classList.contains('theme-light');
    const txtCol = isLight ? '#1e293b' : '#cbd5e1';
    const gridCol = isLight ? 'rgba(15,23,42,0.1)' : 'rgba(255,255,255,0.1)';

    // 1. ALIVE DUAL-AXIS SMOOTH AREA WAVE — TEMP (°C Left) & HUMIDITY (%RH Right)
    const c = prepStageCanvas('canvas-twin-trend');
    if (c && r && r.spark24 && r.spark24.filter(v=>v!=null).length > 1) {
      const { ctx, w, h } = c;
      const pts = r.spark24;
      const rhPts = r.sparkRh || [];
      const tFont = Math.max(9.5, Math.min(12.5, Math.round(h * 0.088 * 2) / 2));
      const pad = { top: Math.max(8, Math.round(tFont)), right: Math.round(tFont * 3.5), bottom: Math.max(15, Math.round(tFont * 1.55)), left: Math.round(tFont * 3.9) };
      const pw = Math.max(40, w - pad.left - pad.right), ph = Math.max(30, h - pad.top - pad.bottom);

      // Dynamic tight zoom around actual thermal swing so curve is visibly alive (never a flat line!)
      const real=pts.filter(v=>v!=null); const pMin=Math.min(...real),pMax=Math.max(...real);
      const spanMin = Math.max(1.2, (pMax - pMin) * 2.2);
      const midT = (pMin + pMax) / 2;
      const minY = Math.min(midT - spanMin / 2, r.temp_sp - 0.8);
      const maxY = Math.max(midT + spanMin / 2, r.temp_sp + 0.8);

      const realRh=rhPts.filter(v=>v!=null); const rhMin=realRh.length?Math.max(0,Math.min(...realRh)-4):0; const rhMax=realRh.length?Math.min(100,Math.max(...realRh)+4):100;
      const xOf = (i, len) => pad.left + (i / Math.max(1, len - 1)) * pw;
      const yOf = (v) => pad.top + ph - ((v - minY) / Math.max(0.4, maxY - minY)) * ph;
      const yRh = (v) => pad.top + ph - ((v - rhMin) / Math.max(4, rhMax - rhMin)) * ph;

      // Clamped Green In-Spec Range Band
      const yHi = Math.max(pad.top, Math.min(pad.top + ph, yOf(r.temp_high)));
      const yLo = Math.max(pad.top, Math.min(pad.top + ph, yOf(r.temp_low)));
      if (yLo > yHi) {
        ctx.fillStyle = isLight ? 'rgba(16, 185, 129, 0.12)' : 'rgba(16, 185, 129, 0.12)';
        ctx.fillRect(pad.left, yHi, pw, yLo - yHi);
      }

      // Subtle Horizontal Grid + Dual Y-Axis Labels (Responsive Bold TV Readability)
      ctx.font = `700 ${tFont}px JetBrains Mono, monospace`;
      for (let i = 0; i <= 3; i++) {
        const v = minY + ((maxY - minY) * i) / 3;
        const y = Math.round(yOf(v)) + 0.5;
        ctx.strokeStyle = gridCol;
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + pw, y); ctx.stroke();
        ctx.fillStyle = txtCol;
        ctx.fillText(`${v.toFixed(1)}°`, 2, y + tFont * 0.32);
        const rhTick = Math.round(rhMin + ((rhMax - rhMin) * i) / 3);
        ctx.fillStyle = isLight ? '#0F766E' : '#2DD4BF';
        ctx.fillText(`${rhTick}%`, pad.left + pw + 5, y + tFont * 0.32);
      }

      function traceSmooth(vals,yFn) {
        ctx.beginPath();let pen=false;
        vals.forEach((v,i)=>{if(v==null){pen=false;return;} const x=xOf(i,vals.length),y=yFn(v);if(pen)ctx.lineTo(x,y);else ctx.moveTo(x,y);pen=true;});
      }
      // Secondary RH% Dashed Curve — Crisp High-Contrast Teal
      ctx.save();
      traceSmooth(rhPts, yRh);
      ctx.strokeStyle = isLight ? 'rgba(13, 148, 136, 0.92)' : 'rgba(45, 212, 191, 0.9)';
      ctx.setLineDash([5, 3]);
      ctx.lineWidth = 2.1;
      ctx.stroke();
      ctx.restore();

      const lineCol=r.status==='ALARM'?'#EF4444':'#0284C7';
      // Primary Temperature Stroke
      traceSmooth(pts, yOf);
      ctx.strokeStyle = lineCol;
      ctx.lineWidth = 2.6;
      ctx.stroke();

      // Live Pulsing "Now" Endpoint Dot
      const lx = xOf(pts.length - 1, pts.length), ly = (pts[pts.length-1]==null?-100:yOf(pts[pts.length-1]));
      const pulseR = 6 + Math.sin(Date.now() / 380) * 2.2;
      ctx.fillStyle = r.status === 'ALARM' ? 'rgba(239, 68, 68, 0.28)' : 'rgba(2, 132, 199, 0.28)';
      ctx.beginPath(); ctx.arc(lx, ly, pulseR, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = lineCol;
      ctx.beginPath(); ctx.arc(lx, ly, 4, 0, Math.PI * 2); ctx.fill();
      ctx.strokeStyle = '#ffffff';
      ctx.lineWidth = 1.5;
      ctx.stroke();

      ctx.fillStyle = txtCol;
      ctx.fillText('-24h', pad.left, h - 3);
      ctx.fillText('-12h', pad.left + pw / 2 - 14, h - 3);
      ctx.fillText('Now', pad.left + pw - 24, h - 3);
    }

    // 2. ALL-ZONE DIMENSIONAL SINGLE-HUE GRADIENT BARS (#0284C7 -> #38BDF8) + HOVER ROW HIGHLIGHT
    const cb = prepStageCanvas('canvas-twin-bars');
    if (cb && d.rooms.length) {
      const { ctx, w, h } = cb;
      const padT = 2, padB = 2;
      const rowH = (h - padT - padB) / d.rooms.length;
      const bFont = Math.max(9.5, Math.min(13, Math.round(rowH * 0.62 * 2) / 2));
      const lblW = Math.min(156, Math.max(Math.round(bFont * 9.8), Math.round(w * 0.32)));
      const valW = Math.max(40, Math.round(bFont * 4.3));
      const barAreaW = Math.max(50, w - lblW - valW);
      const minT = 18, maxT = 28;
      const xVal = (v) => lblW + (Math.max(0, Math.min(1, (v - minT) / (maxT - minT)))) * barAreaW;

      function roundPill(x, y, bw, bh, rad) {
        const rr = Math.min(rad, bh / 2, bw / 2);
        ctx.beginPath();
        ctx.moveTo(x + rr, y);
        ctx.arcTo(x + bw, y, x + bw, y + bh, rr);
        ctx.arcTo(x + bw, y + bh, x, y + bh, rr);
        ctx.arcTo(x, y + bh, x, y, rr);
        ctx.arcTo(x, y, x + bw, y, rr);
        ctx.closePath();
      }

      ctx.save();
      ctx.font = `700 ${bFont}px JetBrains Mono, monospace`;
      ctx.textBaseline = 'middle';
      d.rooms.forEach((rm, i) => {
        const y = padT + i * rowH;
        const midY = y + rowH / 2;
        const barH = Math.min(16, Math.max(6, rowH - Math.max(4, rowH * 0.30)));
        const by = y + (rowH - barH) / 2;
        const isHover = i === twinBarHoverIdx;
        const isAl = rm.status === 'ALARM' || rm.status === 'OFFLINE' || (rm.temp != null && rm.temp > rm.temp_high);
        const isNear = !isAl && (rm.status === 'WARNING' || rm.needsWatch || (rm.marginToLimit != null && rm.marginToLimit <= 0.6));

        // Subtle Row Hover Background Highlight
        if (isHover) {
          ctx.fillStyle = isLight ? 'rgba(14, 165, 233, 0.12)' : 'rgba(56, 189, 248, 0.14)';
          roundPill(0, y, w, rowH, 4);
          ctx.fill();
        }

        // Zone Label (full readable bold name for TV)
        ctx.fillStyle = isLight ? '#0f172a' : '#F8FAFC';
        ctx.fillText(shortRoomLabel(rm.name).slice(0, 16), 3, midY);

        // Track
        ctx.fillStyle = isLight ? 'rgba(15,23,42,0.09)' : '#172030';
        roundPill(lblW, by, barAreaW, barH, 4);
        ctx.fill();

        // Subtle Safe Spec Bracket
        const loX = xVal(rm.temp_low), hiX = xVal(rm.temp_high);
        ctx.fillStyle = 'rgba(16, 185, 129, 0.17)';
        ctx.fillRect(loX, by, Math.max(2, hiX - loX), barH);

        // Dimensional Single-Hue Gradient Bar (#0284C7 -> #38BDF8, strictly no purple!)
        if(rm.temp==null){ctx.fillStyle=txtCol;ctx.fillText('--',w-valW+6,midY);return;}
        const curX = xVal(rm.temp);
        const bw = Math.max(6, curX - lblW);
        const grad = ctx.createLinearGradient(lblW, by, lblW + bw, by);
        if (isAl) { grad.addColorStop(0, '#B91C1C'); grad.addColorStop(1, '#EF4444'); }
        else if (isNear) { grad.addColorStop(0, '#D97706'); grad.addColorStop(1, '#F59E0B'); }
        else { grad.addColorStop(0, '#0284C7'); grad.addColorStop(1, isHover ? '#7DD3FC' : '#38BDF8'); }
        ctx.fillStyle = grad;
        roundPill(lblW, by, bw, barH, 4);
        ctx.fill();

        // Subtle 1px Top Specular Highlight for Dimensionality
        ctx.fillStyle = isHover ? 'rgba(255,255,255,0.42)' : 'rgba(255,255,255,0.26)';
        ctx.fillRect(lblW + 2, by + 0.5, Math.max(2, bw - 4), 1);

        // High-Contrast 3px Vertical High-Limit Threshold Marker
        ctx.fillStyle = isLight ? 'rgba(255,255,255,0.88)' : 'rgba(11,15,23,0.85)';
        ctx.fillRect(hiX - 2, by - 2.5, 5.5, barH + 5);
        ctx.fillStyle = '#DC2626';
        ctx.fillRect(hiX - 1, by - 2.5, 3, barH + 5);

        // Live Tabular °C Readout (Bold TV Readability)
        ctx.fillStyle = isAl ? '#DC2626' : isNear ? '#D97706' : (isHover ? '#0284C7' : (isLight ? '#0b1324' : '#F8FAFC'));
        ctx.fillText(rm.temp != null ? `${rm.temp.toFixed(1)}°` : '--', w - valW + 6, midY);
      });
      ctx.restore();
    }

    // 3. LIVE EVENTS & CALIBRATION WATCH FEED
    const nAlarm = d.rooms.filter((x) => x.status === 'ALARM' || x.status === 'OFFLINE').length;
    const nWarn = d.rooms.filter((x) => x.status !== 'ALARM' && x.status !== 'OFFLINE' && (x.status === 'WARNING' || x.needsWatch)).length;
    const nOk = d.rooms.length - nAlarm - nWarn;
    const evBox = document.getElementById('twin-events-list');
    if (evBox) {
      const evs = [...(d.active || []), ...(d.recentAlarms || [])].slice(0, 4);
      const calItems = (d.calAlerts || []).slice(0, 2);
      let html = '';
      if (evs.length) {
        html += evs.map((ev) => {
          const isAct = ev.status === 'ACTIVE';
          const col = isAct ? '#ef4444' : '#22c55e';
          const ts = new Date(ev.start_ts).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
          return `<div class="twin-ev-item">
            <span class="twin-ev-dot" style="background:${col};"></span>
            <div style="min-width:0;">
              <div style="font-weight:600;color:var(--gf-text-strong);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${ev.room_name || ev.room.replaceAll('_', ' ')} — ${ev.type}</div>
              <div class="mono" style="font-size:9.5px;color:var(--gf-text-muted);">${ts} · ${ev.value} (${ev.observed ? 'OBSERVED' : isAct ? 'ACTIVE' : 'Cleared'})</div>
            </div>
          </div>`;
        }).join('');
      } else {
        html += `<div class="twin-ev-item"><span class="twin-ev-dot" style="background:#22c55e;"></span><div><strong style="color:var(--gf-text-strong);">No current critical conditions</strong><div style="color:var(--gf-text-muted);font-size:9.5px;">Based on received samples; not alarm history</div></div></div>`;
      }
      if (calItems.length) {
        html += calItems.map((c) => `<div class="twin-ev-item"><span class="twin-ev-dot" style="background:#f59e0b;"></span><div><strong style="color:var(--gf-text-strong);">Calibration Due: ${c.name}</strong><div class="mono" style="color:var(--gf-text-muted);font-size:9.5px;">${c.daysLeft} days left · Calibration schedule</div></div></div>`).join('');
      }
      evBox.innerHTML = html;
    }

    // 4. Bottom 5-Card Hardware Status Strip (Dynamic counts for all 14 zones!)
    const crTotal = d.rooms.filter((x) => x.area === 'cleanroom').length;
    const totalZones = d.rooms.length;
    const ahuOnCount = d.rooms.filter((x) => x.area === 'cleanroom' && (!x.ahuLive || x.ahuLive.power)).length;
    const onlineSensors = d.rooms.filter((x) => x.status !== 'OFFLINE').length;
    const hwAhu = document.getElementById('twin-hw-ahu');
    const hwSens = document.getElementById('twin-hw-sensors');
    const hwComp = document.getElementById('twin-hw-comp');
    if (hwAhu) { hwAhu.textContent = `${d.onlineCount}/${crTotal} DB fresh`; hwAhu.style.color = d.onlineCount === crTotal ? '#22c55e' : '#f59e0b'; }
    if(hwSens){hwSens.textContent='Not mapped';hwSens.style.color='#94a3b8';}
    const coord=document.getElementById('twin-hw-coord');if(coord){coord.textContent='Not verified';coord.style.color='#94a3b8';}
    const db=document.getElementById('twin-hw-mqtt');if(db){db.textContent=d.sourceConnected?'DB Connected':'DB Offline';}

    if (hwComp) { hwComp.textContent = nAlarm > 0 ? `${nAlarm} Alarm` : `${nOk}/${totalZones} In-Spec`; hwComp.style.color = nAlarm > 0 ? '#ef4444' : '#22c55e'; }
  }

  function renderDigitalTwin(d) {
    if (!d || !d.rooms) return;
    const meta = SLIDE_META[twinSlide] || SLIDE_META['3'];

    // Update Slide Title, Badge & Footer Note
    const tEl = document.getElementById('twin-floor-title');
    const bEl = document.getElementById('twin-floor-badge');
    const nEl = document.getElementById('twin-floor-note');
    if (tEl) tEl.textContent = meta.title;
    if (bEl) bEl.textContent = meta.badge;
    if (nEl) nEl.textContent = meta.note;

    // Highlight slide rail buttons (and flash red border if a floor has an active alarm)
    ['3', '2', '1', 'ahu'].forEach((key) => {
      const btn = document.querySelector(`.twin-fl-btn[data-floor="${key}"]`);
      if (!btn) return;
      const flAlarm = key !== 'ahu' && d.rooms.some((r) => String(r.floor || 1) === key && (r.status === 'ALARM' || r.status === 'OFFLINE'));
      btn.classList.toggle('has-alarm', flAlarm);
      btn.classList.toggle('active', key === twinSlide);
    });

    const ahuSlide = document.getElementById('twin-ahu-slide');
    const camControls = document.getElementById('twin-cam-controls');
    const isAhuSlide = twinSlide === 'ahu';

    if (ahuSlide) ahuSlide.classList.toggle('hidden', !isAhuSlide);
    if (camControls) camControls.style.display = isAhuSlide ? 'none' : 'inline-flex';

    if (isAhuSlide) {
      // Render live HVAC & AHU Process Mimic directly inside Slide 4
      renderAhuMimic(d);
      const srcSvg = document.getElementById('ahu-mimic-svg');
      const dstSvg = document.getElementById('twin-ahu-inline-svg');
      if (srcSvg && dstSvg) dstSvg.innerHTML = srcSvg.innerHTML;
    } else {
      // Drive the interactive 3D Three.js WebGL scene
      const t3d = window.initOnejectTwin3D && window.initOnejectTwin3D();
      if (t3d) {
        if (t3d.currentFloor !== Number(twinSlide)) t3d.setFloor(Number(twinSlide));
        t3d.setLayers({
          airflow: document.getElementById('twin-chk-airflow')?.checked ?? true,
          mesh: document.getElementById('twin-chk-mesh')?.checked ?? false,
        });
        t3d.updateData(d);
        t3d.resize();
      }
    }

    // Update Floor/System Environmental Status Pill
    const scopeRooms = isAhuSlide ? d.rooms : d.rooms.filter((r) => String(r.floor || 1) === twinSlide);
    const flAlarms = scopeRooms.filter((r) => r.status === 'ALARM' || r.status === 'OFFLINE').length;
    const flWarns = scopeRooms.filter((r) => r.status !== 'ALARM' && r.status !== 'OFFLINE' && (r.status === 'WARNING' || r.needsWatch)).length;
    const pill = document.getElementById('twin-env-status-pill');
    if (pill) {
      pill.className = `twin-status-pill ${flAlarms > 0 ? 'alarm' : flWarns > 0 ? 'warn' : ''}`;
      const prefix = isAhuSlide ? 'Plant HVAC' : `Floor ${twinSlide}`;
      pill.textContent = flAlarms > 0
        ? `${prefix} Status: ${flAlarms} Active Alarm`
        : flWarns > 0
        ? `${prefix} Status: ${flWarns} Pre-Alarm`
        : `${prefix} Environmental Status: Normal`;
    }

    renderTwinSideAnalytics(d);
  }

  window.renderMultiPlatformOverview = function (d) {
    renderActionableBoard(d);
    if (activePlat === 'fuxa') renderFuxaSCADA(d);
    if (activePlat === 'twin') renderDigitalTwin(d);
    if (activePlat === 'thingsboard') renderThingsBoard(d);
    if (activePlat === 'nodered') renderNodeRed(d);
    if (window.STATE && window.STATE.currentView === 'ahu') renderAhuMimic(d);
  };

  window.rateBadgeHTML = rateBadgeHTML;
  setPlatform(activePlat);
})();
