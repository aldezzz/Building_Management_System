// =====================================================================
// PT ONEJECT INDONESIA — FULL-3D DIGITAL TWIN ENGINE FOR WATER & ENERGY
// Built with Three.js + OrbitControls (360° Rotate / Pan / Zoom)
//  - WaterTwin3D  : 3D Water Treatment & Distribution Plant (MTR-01..07)
//  - EnergyTwin3D : 3D Electrical Substation, PLTS Solar & EM 1–8 Load Bay
// Zero idle overhead: auto-pauses RAF whenever its view tab is inactive.
// =====================================================================
import * as THREE from './vendor/three/three.module.js';
import { OrbitControls } from './vendor/three/OrbitControls.js';

function makeRenderer(canvas) {
  const r = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
  r.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  r.shadowMap.enabled = true;
  r.shadowMap.type = THREE.PCFSoftShadowMap;
  r.toneMapping = THREE.ACESFilmicToneMapping;
  r.toneMappingExposure = 1.12;
  return r;
}

function addStudioLights(scene) {
  scene.add(new THREE.HemisphereLight(0xf8fafc, 0x94a3b8, 1.05));
  const dir = new THREE.DirectionalLight(0xffffff, 1.35);
  dir.position.set(14, 22, 14);
  dir.castShadow = true;
  dir.shadow.mapSize.set(1024, 1024);
  dir.shadow.camera.near = 2;
  dir.shadow.camera.far = 65;
  const d = 18;
  dir.shadow.camera.left = -d; dir.shadow.camera.right = d;
  dir.shadow.camera.top = d; dir.shadow.camera.bottom = -d;
  dir.shadow.bias = -0.0005;
  scene.add(dir);
  const fill = new THREE.DirectionalLight(0xbae6fd, 0.45);
  fill.position.set(-14, 10, -10);
  scene.add(fill);
}

function addFloorPad(scene, w, d, color = 0xe2e8f0) {
  const pad = new THREE.Mesh(
    new THREE.BoxGeometry(w, 0.35, d),
    new THREE.MeshStandardMaterial({ color, roughness: 0.55, metalness: 0.08 })
  );
  pad.position.set(0, -0.18, 0);
  pad.receiveShadow = true;
  scene.add(pad);

  const rim = new THREE.Mesh(
    new THREE.BoxGeometry(w + 0.3, 0.14, d + 0.3),
    new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.5, metalness: 0.25 })
  );
  rim.position.set(0, -0.32, 0);
  scene.add(rim);

  const grid = new THREE.GridHelper(Math.max(w, d) + 10, 28, 0x94a3b8, 0xcbd5e1);
  grid.position.y = -0.36;
  grid.material.opacity = 0.45;
  grid.material.transparent = true;
  scene.add(grid);
}

function buildPipePath(scene, pts, radius = 0.1, color = 0x0284c7, opacity = 0.72) {
  const vecs = pts.map(([x, y, z]) => new THREE.Vector3(x, y, z));
  const path = new THREE.CurvePath();
  for (let i = 0; i < vecs.length - 1; i++) {
    path.add(new THREE.LineCurve3(vecs[i], vecs[i + 1]));
  }
  const geo = new THREE.TubeGeometry(path, Math.max(12, vecs.length * 6), radius, 10, false);
  const mat = new THREE.MeshStandardMaterial({ color, roughness: 0.25, metalness: 0.3, transparent: opacity < 1, opacity });
  const mesh = new THREE.Mesh(geo, mat);
  mesh.castShadow = true;
  scene.add(mesh);
  return { path, mesh };
}

function createFlowParticles(scene, path, count, color, size = 0.13) {
  const geo = new THREE.SphereGeometry(size, 10, 10);
  const mat = new THREE.MeshBasicMaterial({ color });
  const items = [];
  for (let i = 0; i < count; i++) {
    const m = new THREE.Mesh(geo, mat);
    scene.add(m);
    items.push({ mesh: m, t: i / count, path });
  }
  return items;
}

// =====================================================================
// 1. WATER USAGE 3D DIGITAL TWIN (WaterTwin3D)
// =====================================================================
class WaterTwin3D {
  constructor(canvas, pinsEl) {
    this.canvas = canvas;
    this.pinsEl = pinsEl;
    this.scene = new THREE.Scene();
    this.camera = new THREE.PerspectiveCamera(38, 16 / 9, 0.5, 120);
    this.camera.position.set(13, 12.5, 15.5);
    this.renderer = makeRenderer(canvas);
    this.controls = new OrbitControls(this.camera, canvas);
    this.controls.enableDamping = true;
    this.controls.dampingFactor = 0.07;
    this.controls.maxPolarAngle = Math.PI * 0.47;
    this.controls.minDistance = 8;
    this.controls.maxDistance = 34;
    this.controls.autoRotate = true;
    this.controls.autoRotateSpeed = 0.55;
    this.controls.target.set(0, 1.3, 0);

    this.clock = new THREE.Clock();
    this.streams = {}; // key -> { particles, active }
    this.pumps = [];
    this.waterSurface = null;
    this.anchors = [];
    this.data = null;

    addStudioLights(this.scene);
    addFloorPad(this.scene, 18.5, 11.5, 0xe8f0f8);
    this.buildPlant();
    this.resize();
    window.addEventListener('resize', () => this.resize());
    this.animate();
  }

  buildPlant() {
    const steelMat = new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.3, metalness: 0.7 });
    const tankBlueMat = new THREE.MeshStandardMaterial({ color: 0x1d4ed8, roughness: 0.28, metalness: 0.15 });
    const filterMat = new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.25, metalness: 0.2 });
    const darkMat = new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.4, metalness: 0.5 });

    // --- 1. Inlet Valve Skid (Left: Kawasan MTR-04, OJI MTR-07, Project MTR-05) ---
    const addMeterUnit = (x, z, color, id) => {
      const base = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.25, 0.9), darkMat);
      base.position.set(x, 0.125, z); base.castShadow = true;
      this.scene.add(base);
      const body = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.32, 0.42, 18), new THREE.MeshStandardMaterial({ color, roughness: 0.25, metalness: 0.45 }));
      body.position.set(x, 0.48, z); body.castShadow = true;
      this.scene.add(body);
      const dial = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.24, 0.06, 18), new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.2 }));
      dial.position.set(x, 0.72, z);
      this.scene.add(dial);
      this.anchors.push({ id, pos: new THREE.Vector3(x, 1.35, z) });
    };

    addMeterUnit(-7.6, -2.4, 0x0284c7, 'MTR-04'); // Kawasan
    addMeterUnit(-7.6, 0.3,  0xdc2626, 'MTR-07'); // OJI
    addMeterUnit(-7.2, 3.3,  0xd97706, 'MTR-05'); // Project

    // --- 2. 3x Tall FRP Media Filter Columns ---
    [-4.8, -3.7, -2.6].forEach((fx) => {
      const col = new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.42, 2.8, 22), filterMat);
      col.position.set(fx, 1.55, -1.2); col.castShadow = true;
      this.scene.add(col);
      const cap = new THREE.Mesh(new THREE.SphereGeometry(0.42, 18, 12, 0, Math.PI * 2, 0, Math.PI / 2), steelMat);
      cap.position.set(fx, 2.95, -1.2);
      this.scene.add(cap);
      const base = new THREE.Mesh(new THREE.CylinderGeometry(0.46, 0.48, 0.25, 18), darkMat);
      base.position.set(fx, 0.125, -1.2);
      this.scene.add(base);
    });

    // --- 3. 12T Translucent Ground Water Tank (Center-Left) ---
    const gtWallMat = new THREE.MeshStandardMaterial({ color: 0xcbd5e1, roughness: 0.35, metalness: 0.15, transparent: true, opacity: 0.42 });
    const gtBox = new THREE.Mesh(new THREE.BoxGeometry(2.8, 1.9, 3.0), gtWallMat);
    gtBox.position.set(-0.3, 0.95, 0.4);
    this.scene.add(gtBox);
    const gtFrame = new THREE.LineSegments(
      new THREE.EdgesGeometry(new THREE.BoxGeometry(2.82, 1.92, 3.02)),
      new THREE.LineBasicMaterial({ color: 0x0284c7 })
    );
    gtFrame.position.copy(gtBox.position);
    this.scene.add(gtFrame);
    // Animated translucent cyan water volume inside 12T tank
    const waterMat = new THREE.MeshStandardMaterial({ color: 0x38bdf8, roughness: 0.12, metalness: 0.1, transparent: true, opacity: 0.72 });
    this.waterSurface = new THREE.Mesh(new THREE.BoxGeometry(2.62, 1.35, 2.82), waterMat);
    this.waterSurface.position.set(-0.3, 0.72, 0.4);
    this.scene.add(this.waterSurface);

    // --- 4. Elevated Steel Tower + 4x Royal-Blue Penguin 2T Roof Tanks ---
    const deck = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.2, 4.6), steelMat);
    deck.position.set(3.2, 2.1, -0.4); deck.castShadow = true; deck.receiveShadow = true;
    this.scene.add(deck);
    [[-2, -2], [2, -2], [-2, 2], [2, 2]].forEach(([dx, dz]) => {
      const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 2.1, 10), steelMat);
      leg.position.set(3.2 + dx, 1.05, -0.4 + dz);
      this.scene.add(leg);
    });
    [[2.15, -1.5], [4.25, -1.5], [2.15, 0.7], [4.25, 0.7]].forEach(([tx, tz]) => {
      const body = new THREE.Mesh(new THREE.CylinderGeometry(0.82, 0.85, 1.85, 24), tankBlueMat);
      body.position.set(tx, 3.12, tz); body.castShadow = true;
      this.scene.add(body);
      const dome = new THREE.Mesh(new THREE.SphereGeometry(0.82, 20, 12, 0, Math.PI * 2, 0, Math.PI / 2), tankBlueMat);
      dome.position.set(tx, 4.04, tz);
      this.scene.add(dome);
      const lid = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.28, 0.16, 16), darkMat);
      lid.position.set(tx, 4.86, tz);
      this.scene.add(lid);
    });

    // --- 5. Booster Pumps (spinning impellers!) ---
    [[-5.9, -1.2], [1.4, -0.8], [1.4, 0.8]].forEach(([px, pz]) => {
      const motor = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.24, 0.65, 16), darkMat);
      motor.rotation.z = Math.PI / 2;
      motor.position.set(px, 0.35, pz); motor.castShadow = true;
      this.scene.add(motor);
      const imp = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.42, 0.08), new THREE.MeshStandardMaterial({ color: 0x38bdf8, emissive: 0x0284c7, emissiveIntensity: 0.4 }));
      imp.position.set(px + 0.36, 0.35, pz);
      this.scene.add(imp);
      this.pumps.push(imp);
    });

    // --- 6. Right Sub-Meter Distribution Manifold (WTP, WTRO, Boiler, Mess) ---
    addMeterUnit(7.4, -3.2, 0x0ea5e9, 'MTR-03'); // WTP
    addMeterUnit(7.4, -1.0, 0x14b8a6, 'MTR-01'); // WTRO
    addMeterUnit(7.4,  1.2, 0xf97316, 'MTR-02'); // Boiler
    addMeterUnit(7.4,  3.4, 0x6366f1, 'MTR-06'); // Mess project

    // --- 7. 3D Pipes + Animated Water Droplet Streams ---
    const pKaw = buildPipePath(this.scene, [[-8.6, 0.45, -2.4], [-7.6, 0.45, -2.4], [-6.0, 0.45, -1.2], [-4.8, 3.25, -1.2], [-2.6, 3.25, -1.2], [-1.5, 1.5, 0.4]], 0.09, 0x0284c7);
    const pOji = buildPipePath(this.scene, [[-8.6, 0.45, 0.3], [-7.6, 0.45, 0.3], [-6.0, 0.45, -1.2]], 0.09, 0xef4444);
    const pPrj = buildPipePath(this.scene, [[-7.6, 0.45, -2.4], [-7.6, 0.45, 3.3], [-6.2, 0.45, 3.3]], 0.08, 0xf59e0b);
    const pUp  = buildPipePath(this.scene, [[1.0, 0.5, 0.4], [1.4, 0.5, -0.8], [1.4, 4.9, -1.5], [4.25, 4.9, -1.5]], 0.09, 0x0ea5e9);
    const pOut1 = buildPipePath(this.scene, [[4.9, 2.35, -1.5], [6.1, 2.35, -1.5], [6.1, 0.45, -3.2], [7.4, 0.45, -3.2]], 0.08, 0x0ea5e9);
    const pOut2 = buildPipePath(this.scene, [[6.1, 1.4, -1.5], [6.1, 0.45, -1.0], [7.4, 0.45, -1.0]], 0.08, 0x14b8a6);
    const pOut3 = buildPipePath(this.scene, [[4.9, 2.35, 0.7], [6.1, 2.35, 0.7], [6.1, 0.45, 1.2], [7.4, 0.45, 1.2]], 0.08, 0xf97316);
    const pOut4 = buildPipePath(this.scene, [[6.1, 1.2, 0.7], [6.1, 0.45, 3.4], [7.4, 0.45, 3.4]], 0.08, 0x6366f1);

    this.streams = {
      'MTR-04': { particles: [...createFlowParticles(this.scene, pKaw.path, 10, 0x38bdf8), ...createFlowParticles(this.scene, pUp.path, 7, 0x38bdf8)], active: true },
      'MTR-07': { particles: createFlowParticles(this.scene, pOji.path, 5, 0xfca5a5), active: true },
      'MTR-05': { particles: createFlowParticles(this.scene, pPrj.path, 5, 0xfcd34d), active: true },
      'MTR-03': { particles: createFlowParticles(this.scene, pOut1.path, 6, 0x7dd3fc), active: true },
      'MTR-01': { particles: createFlowParticles(this.scene, pOut2.path, 5, 0x5eead4), active: true },
      'MTR-02': { particles: createFlowParticles(this.scene, pOut3.path, 6, 0xfdba74), active: true },
      'MTR-06': { particles: createFlowParticles(this.scene, pOut4.path, 6, 0xc4b5fd), active: true },
    };
  }

  update(d) {
    this.data = d;
    if (!d) return;
    const pm = d.summary?.per_meter || {};
    const lastDay = (d.daily || []).length ? d.daily[d.daily.length - 1] : {};
    const meters = d.meters || [];

    Object.keys(this.streams).forEach((id) => {
      const dayVal = Number(lastDay[id] || 0);
      const monVal = Number(pm[id] || 0);
      this.streams[id].active = dayVal > 0 || monVal > 0;
    });

    if (this.pinsEl) {
      this.pinsEl.innerHTML = this.anchors.map((a) => {
        const m = meters.find((x) => x.id === a.id);
        if (!m) return '';
        const dec = m.decimals ?? 2;
        const dVal = Number(lastDay[a.id] || 0);
        const mVal = Number(pm[a.id] || 0);
        const flowing = dVal > 0;
        const fNum = (v, n) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: n, maximumFractionDigits: n });
        return `<div class="scada3d-pin ${flowing ? 'pin-on' : 'pin-idle'}" data-pin-id="${a.id}">
          <div class="p-head"><span>${m.name}</span><span class="p-dot ${flowing ? 'on' : 'off'}">${flowing ? 'FLOW' : 'IDLE'}</span></div>
          <div class="p-val">${fNum(m.last_reading_m3, dec)} <small>m³</small></div>
          <div class="p-sub">Bln: ${fNum(mVal, 1)} · <strong>+${fNum(dVal, dec)}</strong></div>
        </div>`;
      }).join('');
    }
  }

  setView(mode) {
    if (mode === 'iso') { this.camera.position.set(13, 12.5, 15.5); this.controls.target.set(0, 1.3, 0); }
    else if (mode === 'top') { this.camera.position.set(0, 22, 0.1); this.controls.target.set(0, 0, 0); }
    else if (mode === 'spin') { this.controls.autoRotate = !this.controls.autoRotate; }
    this.controls.update();
  }

  resize() {
    const p = this.canvas.parentElement;
    if (!p || p.clientWidth < 10) return;
    this.camera.aspect = p.clientWidth / p.clientHeight;
    this.camera.updateProjectionMatrix();
    this.renderer.setSize(p.clientWidth, p.clientHeight, false);
  }

  projectPins() {
    if (!this.pinsEl) return;
    const w = this.canvas.clientWidth, h = this.canvas.clientHeight;
    if (w < 20) return;
    const v = new THREE.Vector3();
    this.anchors.forEach((a) => {
      const el = this.pinsEl.querySelector(`[data-pin-id="${a.id}"]`);
      if (!el) return;
      v.copy(a.pos).project(this.camera);
      if (v.z > 1) { el.style.opacity = '0'; return; }
      el.style.opacity = '1';
      el.style.left = `${((v.x * 0.5 + 0.5) * w).toFixed(1)}px`;
      el.style.top = `${((-v.y * 0.5 + 0.5) * h).toFixed(1)}px`;
    });
  }

  animate() {
    requestAnimationFrame(() => this.animate());
    if (document.hidden) return;
    const sec = document.getElementById('view-water');
    const pane = document.getElementById('wu-pane-dash');
    if (!sec || !sec.classList.contains('active') || !pane || !pane.classList.contains('active')) return;

    const dt = Math.min(0.05, this.clock.getDelta());
    const t = this.clock.elapsedTime;
    this.controls.update();

    // Gentle sloshing water surface inside 12T ground tank
    if (this.waterSurface) {
      this.waterSurface.position.y = 0.72 + Math.sin(t * 2.2) * 0.04;
    }

    // Spin pumps only if any water inlet is flowing!
    const anyFlow = Object.values(this.streams).some((s) => s.active);
    if (anyFlow) {
      this.pumps.forEach((p) => { p.rotation.x += dt * 9; });
    }

    // Stream droplets along active pipes; hide/freeze on stopped branches!
    Object.values(this.streams).forEach((s) => {
      s.particles.forEach((p) => {
        p.mesh.visible = s.active;
        if (!s.active) return;
        p.t = (p.t + dt * 0.28) % 1;
        p.path.getPointAt(p.t, p.mesh.position);
      });
    });

    this.renderer.render(this.scene, this.camera);
    this.projectPins();
  }
}

// =====================================================================
// 2. ENERGY & PLTS 3D DIGITAL TWIN (EnergyTwin3D)
// =====================================================================
class EnergyTwin3D {
  constructor(canvas, pinsEl) {
    this.canvas = canvas;
    this.pinsEl = pinsEl;
    this.scene = new THREE.Scene();
    this.camera = new THREE.PerspectiveCamera(38, 16 / 9, 0.5, 120);
    this.camera.position.set(13.5, 12.5, 16.5);
    this.renderer = makeRenderer(canvas);
    this.controls = new OrbitControls(this.camera, canvas);
    this.controls.enableDamping = true;
    this.controls.dampingFactor = 0.07;
    this.controls.maxPolarAngle = Math.PI * 0.47;
    this.controls.minDistance = 8;
    this.controls.maxDistance = 36;
    this.controls.autoRotate = true;
    this.controls.autoRotateSpeed = 0.5;
    this.controls.target.set(0.5, 1.3, 0);

    this.clock = new THREE.Clock();
    this.streams = {};
    this.groupBars = {};
    this.groupBeacons = {};
    this.anchors = [];
    this.data = null;

    addStudioLights(this.scene);
    addFloorPad(this.scene, 20, 12, 0xe4ecf5);
    this.buildSubstation();
    this.resize();
    window.addEventListener('resize', () => this.resize());
    this.animate();
  }

  buildSubstation() {
    const cabMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.35, metalness: 0.55 });
    const lightCabMat = new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.3, metalness: 0.25 });
    const copperMat = new THREE.MeshStandardMaterial({ color: 0xd97706, roughness: 0.25, metalness: 0.85 });
    const solarMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.12, metalness: 0.75, emissive: 0x0369a1, emissiveIntensity: 0.18 });

    // --- 1. PLN 20kV CUBICAL & Main Transformer (Back-Left) ---
    const cub = new THREE.Mesh(new THREE.BoxGeometry(2.2, 2.6, 1.8), cabMat);
    cub.position.set(-7.2, 1.3, -2.5); cub.castShadow = true;
    this.scene.add(cub);
    // 3 Ceramic HV Bushings on top
    [-0.55, 0, 0.55].forEach((bx) => {
      const bush = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.13, 0.75, 12), copperMat);
      bush.position.set(-7.2 + bx, 2.95, -2.5);
      this.scene.add(bush);
    });
    this.anchors.push({ id: 'CUBICAL', group: 1, pos: new THREE.Vector3(-7.2, 3.6, -2.5) });

    // --- 2. PLTS Solar Rooftop Array (Front-Left) ---
    const frameMat = new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.3, metalness: 0.7 });
    [-3.4, -1.6].forEach((sz, idx) => {
      const panel = new THREE.Mesh(new THREE.BoxGeometry(3.2, 0.1, 1.4), solarMat);
      panel.position.set(-6.8, 1.15, 2.2 + idx * 1.65);
      panel.rotation.x = 0.32;
      panel.castShadow = true;
      this.scene.add(panel);
      const stand = new THREE.Mesh(new THREE.BoxGeometry(2.8, 0.85, 0.14), frameMat);
      stand.position.set(-6.8, 0.42, 2.2 + idx * 1.65);
      this.scene.add(stand);
    });
    this.anchors.push({ id: 'PLTS', group: 1, pos: new THREE.Vector3(-6.8, 2.35, 3.0) });

    // --- 3. LVMDP-1 & LVMDP-2 Main Switchgear Cabinets (Center) ---
    const addLvmdp = (x, z, id) => {
      const box = new THREE.Mesh(new THREE.BoxGeometry(1.7, 2.5, 2.4), lightCabMat);
      box.position.set(x, 1.25, z); box.castShadow = true;
      this.scene.add(box);
      const strip = new THREE.Mesh(new THREE.BoxGeometry(1.74, 0.12, 2.44), new THREE.MeshBasicMaterial({ color: 0x0284c7 }));
      strip.position.set(x, 2.38, z);
      this.scene.add(strip);
      this.anchors.push({ id, group: 1, pos: new THREE.Vector3(x, 2.95, z) });
    };
    addLvmdp(-1.6, -2.1, 'LVMDP1');
    addLvmdp(-1.6,  1.9, 'LVMDP2');

    // --- 4. 7x Load Group Cubicles (EM 2 .. EM 8) with Dynamic 3D Energy Height Bars! ---
    const grpSpec = [
      { g: 2, x: 3.2, z: -3.6, col: 0x4f46e5 }, // EM 2 HVAC
      { g: 3, x: 3.2, z: -1.2, col: 0x0284c7 }, // EM 3 Injeksi & Piovan
      { g: 4, x: 3.2, z:  1.2, col: 0x0d9488 }, // EM 4 Produksi
      { g: 5, x: 3.2, z:  3.6, col: 0x7c3aed }, // EM 5 Kompresor
      { g: 6, x: 6.8, z: -2.4, col: 0x64748b }, // EM 6 Kantor
      { g: 7, x: 6.8, z:  0.0, col: 0xd97706 }, // EM 7 Steril & Numedik
      { g: 8, x: 6.8, z:  2.4, col: 0x0369a1 }, // EM 8 Utilitas
    ];

    grpSpec.forEach(({ g, x, z, col }) => {
      const base = new THREE.Mesh(new THREE.BoxGeometry(1.8, 0.75, 1.6), cabMat);
      base.position.set(x, 0.375, z); base.castShadow = true;
      this.scene.add(base);
      // Dynamic 3D glowing translucent load bar rising from top of cubicle
      const barMat = new THREE.MeshStandardMaterial({ color: col, emissive: col, emissiveIntensity: 0.25, roughness: 0.2, transparent: true, opacity: 0.88 });
      const bar = new THREE.Mesh(new THREE.BoxGeometry(1.35, 1.0, 1.15), barMat);
      bar.position.set(x, 1.25, z); bar.castShadow = true;
      this.scene.add(bar);
      this.groupBars[g] = bar;
      // Maintenance amber beacon
      const bcn = new THREE.Mesh(new THREE.SphereGeometry(0.16, 12, 12), new THREE.MeshBasicMaterial({ color: 0xf59e0b }));
      bcn.position.set(x + 0.7, 0.88, z + 0.6);
      bcn.visible = false;
      this.scene.add(bcn);
      this.groupBeacons[g] = bcn;
      this.anchors.push({ id: `EM_${g}`, group: g, pos: new THREE.Vector3(x, 2.8, z) });
    });

    // --- 5. Overhead 3D Busbars & Animated Electric Pulse Particles ---
    const pCub1 = buildPipePath(this.scene, [[-6.1, 2.2, -2.5], [-4.2, 2.2, -2.5], [-2.4, 2.2, -2.1]], 0.09, 0x0284c7);
    const pCub2 = buildPipePath(this.scene, [[-4.2, 2.2, -2.5], [-4.2, 2.2, 1.9], [-2.4, 2.2, 1.9]], 0.09, 0x0284c7);
    const pPlts = buildPipePath(this.scene, [[-5.2, 1.2, 2.8], [-3.8, 1.2, 2.8], [-3.8, 2.45, -1.6], [-2.4, 2.45, -1.6]], 0.08, 0x10b981);
    const pSpine = buildPipePath(this.scene, [[-0.7, 2.2, -2.1], [0.8, 2.2, -2.1], [0.8, 2.2, 3.6]], 0.09, 0x0ea5e9);
    const pRow2 = buildPipePath(this.scene, [[0.8, 2.2, 0.0], [5.1, 2.2, 0.0], [5.1, 2.2, -2.4], [5.1, 2.2, 2.4]], 0.08, 0x38bdf8);

    this.streams = {
      cub1:  { particles: createFlowParticles(this.scene, pCub1.path, 5, 0x38bdf8, 0.14), active: true },
      cub2:  { particles: createFlowParticles(this.scene, pCub2.path, 6, 0x38bdf8, 0.14), active: true },
      plts:  { particles: createFlowParticles(this.scene, pPlts.path, 7, 0x34d399, 0.14), active: true },
      spine: { particles: createFlowParticles(this.scene, pSpine.path, 9, 0x7dd3fc, 0.13), active: true },
      row2:  { particles: createFlowParticles(this.scene, pRow2.path, 7, 0x7dd3fc, 0.12), active: true },
    };
  }

  update(d) {
    this.data = d;
    if (!d) return;
    const meters = d.meters || [];
    const byId = Object.fromEntries(meters.map((m) => [m.id, m]));
    const groups = d.em_groups || [];
    const maxKwh = Math.max(1, ...groups.filter((g) => g.group >= 2).map((g) => g.month_kwh || 0));

    // Scale 3D glowing height bars on EM 2..8 proportional to real kWh load!
    Object.values(this.groupBars).forEach(bar=>{bar.visible=false;});
    Object.values(this.groupBeacons).forEach(beacon=>{beacon.visible=false;});
    groups.forEach((g) => {
      const bar = this.groupBars[g.group];
      if (bar) {
        bar.visible=g.month_kwh!=null;
        const h = Math.max(0.35, Math.min(3.0, 0.4 + ((g.month_kwh || 0) / maxKwh) * 2.5));
        bar.scale.y = h;
        bar.position.y = 0.75 + h / 2;
        const anc = this.anchors.find((a) => a.id === `EM_${g.group}`);
        if (anc) anc.pos.y = 0.75 + h + 0.55;
      }
      if (this.groupBeacons[g.group]) {
        this.groupBeacons[g.group].visible = g.maintenance > 0;
      }
    });

    this.streams.cub1.active = (byId.LVMDP1?.last_hourly_kw || 0) > 0;
    this.streams.cub2.active = (byId.LVMDP2?.last_hourly_kw || 0) > 0;
    this.streams.plts.active = (byId.PLTS?.last_hourly_kw || 0) > 0;
    this.streams.spine.active = this.streams.cub1.active || this.streams.cub2.active;
    this.streams.row2.active = this.streams.spine.active;

    if (this.pinsEl) {
      const f = (v) => v==null?'--':Number(v).toLocaleString('id-ID',{maximumFractionDigits:0});
      this.pinsEl.innerHTML = this.anchors.map((a) => {
        if (a.id === 'CUBICAL') {
          const m = byId.CUBICAL || {};
          const c=d.cubical?.status!=='OFFLINE'?d.cubical:null;
          return `<div class="scada3d-pin pin-on" data-pin-id="CUBICAL" data-en-g="1">
            <div class="p-head"><span>⚡ CUBICAL 20kV</span><span class="p-dot on">PLN</span></div>
            <div class="p-val">${f(c ? c.last_raw : m.cubical_raw)} <small>RAW</small></div>
            <div class="p-sub">Bln: ${f(c?.billing?.kwh ?? c?.month_kwh)} kWh* · Estimasi</div>
          </div>`;
        }
        if (a.id === 'PLTS') {
          const m = byId.PLTS || {};
          return `<div class="scada3d-pin pin-solar" data-pin-id="PLTS" data-en-g="1">
            <div class="p-head"><span>☀ PLTS SOLAR</span><span class="p-dot solar">${d.summary?.solar_pct==null?"--":d.summary.solar_pct.toFixed(2)}%</span></div>
            <div class="p-val">${f(m.last_hourly_kw)} <small>kW</small></div>
            <div class="p-sub">Bln: ${f(d.summary?.plts_kwh)} kWh</div>
          </div>`;
        }
        if (a.id === 'LVMDP1' || a.id === 'LVMDP2') {
          const m = byId[a.id] || {};
          return `<div class="scada3d-pin pin-on" data-pin-id="${a.id}" data-en-g="1">
            <div class="p-head"><span>${a.id}</span><span class="p-dot on">${m.em_code || ''}</span></div>
            <div class="p-val">${f(m.last_hourly_kw)} <small>kW</small></div>
            <div class="p-sub">Bln: ${f(m.month_kwh)} kWh</div>
          </div>`;
        }
        const g = groups.find((x) => `EM_${x.group}` === a.id);
        if (!g) return '';
        const gm=meters.filter(m=>Number(m.em_group)===g.group);const gKw=gm.length&&gm.every(m=>m.last_hourly_kw!=null)?gm.reduce((s,m)=>s+m.last_hourly_kw,0):null;
        return `<div class="scada3d-pin ${g.maintenance > 0 ? 'pin-warn' : 'pin-on'}" data-pin-id="${a.id}" data-en-g="${g.group}" style="cursor:pointer;">
          <div class="p-head"><span>${g.code} · ${g.name}</span><span class="p-dot ${g.maintenance > 0 ? 'warn' : 'on'}">${g.maintenance > 0 ? `${g.maintenance} M` : `${g.operational} O`}</span></div>
          <div class="p-val">${gKw != null ? `${f(gKw)} <small>kW</small>` : `${f(g.month_kwh)} <small>kWh</small>`}</div>
          <div class="p-sub">${g.month_kwh != null ? `Bln: ${f(g.month_kwh)} kWh${g.partial?' · Parsial':''}` : 'Belum ada data'}</div>
        </div>`;
      }).join('');
    }
  }

  setView(mode) {
    if (mode === 'iso') { this.camera.position.set(13.5, 12.5, 16.5); this.controls.target.set(0.5, 1.3, 0); }
    else if (mode === 'top') { this.camera.position.set(0.5, 24, 0.1); this.controls.target.set(0.5, 0, 0); }
    else if (mode === 'spin') { this.controls.autoRotate = !this.controls.autoRotate; }
    this.controls.update();
  }

  resize() {
    const p = this.canvas.parentElement;
    if (!p || p.clientWidth < 10) return;
    this.camera.aspect = p.clientWidth / p.clientHeight;
    this.camera.updateProjectionMatrix();
    this.renderer.setSize(p.clientWidth, p.clientHeight, false);
  }

  projectPins() {
    if (!this.pinsEl) return;
    const w = this.canvas.clientWidth, h = this.canvas.clientHeight;
    if (w < 20) return;
    const v = new THREE.Vector3();
    this.anchors.forEach((a) => {
      const el = this.pinsEl.querySelector(`[data-pin-id="${a.id}"]`);
      if (!el) return;
      v.copy(a.pos).project(this.camera);
      if (v.z > 1) { el.style.opacity = '0'; return; }
      el.style.opacity = '1';
      el.style.left = `${((v.x * 0.5 + 0.5) * w).toFixed(1)}px`;
      el.style.top = `${((-v.y * 0.5 + 0.5) * h).toFixed(1)}px`;
    });
  }

  animate() {
    requestAnimationFrame(() => this.animate());
    if (document.hidden) return;
    const sec = document.getElementById('view-energy');
    if (!sec || !sec.classList.contains('active')) return;

    const dt = Math.min(0.05, this.clock.getDelta());
    const t = this.clock.elapsedTime;
    this.controls.update();

    // Pulse maintenance beacons gently
    Object.values(this.groupBeacons).forEach((b) => {
      if (b.visible) b.scale.setScalar(0.85 + 0.25 * Math.sin(t * 5));
    });

    // Stream glowing electric pulses along active busbars
    Object.values(this.streams).forEach((s) => {
      s.particles.forEach((p) => {
        p.mesh.visible = s.active;
        if (!s.active) return;
        p.t = (p.t + dt * 0.36) % 1;
        p.path.getPointAt(p.t, p.mesh.position);
      });
    });

    this.renderer.render(this.scene, this.camera);
    this.projectPins();
  }
}

// =====================================================================
// AUTO-INIT & GLOBAL HOOKS
// =====================================================================
let water3d = null;
let energy3d = null;

window.updateWater3D = (d) => {
  const cv = document.getElementById('canvas-water-3d');
  const pins = document.getElementById('pins-water-3d');
  if (!cv || !pins) return;
  if (!water3d) water3d = new WaterTwin3D(cv, pins);
  water3d.resize();
  water3d.update(d);
};

window.updateEnergy3D = (d) => {
  const cv = document.getElementById('canvas-energy-3d');
  const pins = document.getElementById('pins-energy-3d');
  if (!cv || !pins) return;
  if (!energy3d) energy3d = new EnergyTwin3D(cv, pins);
  energy3d.resize();
  energy3d.update(d);
};

window.setWater3DView = (m) => water3d?.setView(m);
window.setEnergy3DView = (m) => energy3d?.setView(m);
