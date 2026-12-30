// =====================================================================
// PT ONEJECT INDONESIA — INTERACTIVE 3D WEBGL FACILITY DIGITAL TWIN
// Built with Three.js + OrbitControls (360° Rotate / Pan / Zoom)
// 3 Actual Floors:
//   L3: Main Production (Assembly Syringe P1, P2, Assembly Needle — modeled from actual 3D CAD)
//   L2: Mezzanine & Skybridge (Dialyzer, IV Catheter, Office L2 A Mezz, Office L2 B Skybridge, Director)
//   L1: Ground Lobby & Blood Bag (Reception Lobby, Office L1, Blood Bag Cleanroom)
// =====================================================================
import * as THREE from './vendor/three/three.module.js';
import { OrbitControls } from './vendor/three/OrbitControls.js';
import { GLTFLoader } from './vendor/three/GLTFLoader.js';
import { mergeGeometries } from './vendor/three/BufferGeometryUtils.js';

class OnejectTwin3D {
  constructor(canvas, pinsContainer) {
    this.canvas = canvas;
    this.pinsContainer = pinsContainer;
    this.currentFloor = 3;
    this.showAirflow = true;
    this.showMesh = false;
    this.autoOrbit = true;
    this.isUserDragging = false;
    this.latestData = null;

    this.scene = new THREE.Scene();
    this.camera = new THREE.PerspectiveCamera(36, 16 / 9, 0.5, 220);
    this.camera.position.set(27, 24, 31);

    this.renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
    this.renderer.shadowMap.enabled = true;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
    this.renderer.toneMappingExposure = 0.94;

    this.controls = new OrbitControls(this.camera, canvas);
    this.controls.enableDamping = true;
    this.controls.dampingFactor = 0.06;
    this.controls.maxPolarAngle = Math.PI / 2.15;
    this.controls.minPolarAngle = 0.18;
    this.controls.minDistance = 12;
    this.controls.maxDistance = 62;
    this.controls.target.set(0, 0.4, 0);
    this.controls.autoRotate = true;
    this.controls.autoRotateSpeed = 0.75;

    this.controls.addEventListener('start', () => {
      this.isUserDragging = true;
      this.autoOrbit = false;
      this.controls.autoRotate = false;
      const btn = document.getElementById('twin-btn-orbit');
      if (btn) btn.classList.remove('active');
    });
    this.controls.addEventListener('end', () => {
      this.isUserDragging = false;
    });

    this.setupEnvironment();
    this.setupLights();
    this.floorGroups = {};
    this.fanMeshes = [];
    this.airflowParticles = [];
    this.statusLeds = [];
    this.alarmGlows = {};
    this.meshArcsGroup = new THREE.Group();
    this.scene.add(this.meshArcsGroup);

    this.roomAnchors = {
      3: [
        // Phase 1 (Left Side)
        { id: 'Injection_Phase_1',        label: 'Injection P1',  pos: new THREE.Vector3(-6.2, 2.2, -7.6) },
        { id: 'Assembly_Needle',          label: 'Needle P1',     pos: new THREE.Vector3(-4.5, 2.2, -1.0) },
        { id: 'Assembly_Syringe_Phase_1', label: 'Syringe P1',    pos: new THREE.Vector3(-5.4, 2.2, 5.0) },
        // Phase 2 (Right Side)
        { id: 'Injection_Phase_2',        label: 'Injection P2',  pos: new THREE.Vector3(5.6, 2.2, -7.6) },
        { id: 'BCT_Phase_2',              label: 'BCT (ASSY WEGO)',     pos: new THREE.Vector3(5.2, 2.2, -1.0) },
        { id: 'Assembly_Syringe_Phase_2', label: 'Syringe P2',    pos: new THREE.Vector3(5.4, 2.2, 5.0) },
      ],
      2: [
        { id: 'Dialyzer', label: 'DIALYZER', pos: new THREE.Vector3(-6.2, 2.4, -4.4) },
      ],
      1: [
        { id: 'Blood_Bag', label: 'BB1', pos: new THREE.Vector3(-7.4, 2.4, -3.8) },
        { id: 'Blood_Bag_2', label: 'BB2', pos: new THREE.Vector3(0.4, 2.4, -3.8) },
        { id: 'Blood_Bag_3', label: 'BB3', pos: new THREE.Vector3(8.0, 2.4, -3.8) },
        { id: 'IV_Catheter', label: 'UB', pos: new THREE.Vector3(7.2, 2.2, 4.8) },
      ],
    };

    this.buildAllFloors();
    this.glbLoader = new GLTFLoader();
    this.glbLoaded = {};
    this.glbLoading = { 3: true }; // Floor 3 uses actual SketchUp .glb directly — never flash procedural fallback!
    this.glbGroups = {};
    if (this.floorGroups[3]) this.floorGroups[3].visible = false;
    this.bindGlbTools();

    this.setFloor(3);
    this.applyTheme();
    this.tryLoadFloorGLB(3, 'floor-3.glb', true);

    this.clock = new THREE.Clock();
    this.resizeObserver = new ResizeObserver(() => this.resize());
    if (canvas.parentElement) this.resizeObserver.observe(canvas.parentElement);
    this.resize();
    this.animate();
  }

  applyTheme() {
    const isLight = document.body.classList.contains('theme-light');
    this.scene.background = new THREE.Color(isLight ? 0xe8eff7 : 0x0b0f17);
    this.scene.fog = new THREE.Fog(isLight ? 0xe8eff7 : 0x0b0f17, 48, 120);
  }

  setupEnvironment() {
    // High-contrast Studio Cleanroom Environment Map so blue epoxy & SUS316L stainless SHINE like real pharma!
    const pmrem = new THREE.PMREMGenerator(this.renderer);
    const envScene = new THREE.Scene();
    envScene.background = new THREE.Color(0x334155);
    const whiteSoft = new THREE.MeshBasicMaterial({ color: 0xffffff });
    const cyanSoft = new THREE.MeshBasicMaterial({ color: 0xbae6fd });
    // Bright overhead cleanroom HEPA/LED light panels (creates glossy floor & stainless reflections)
    for (let i = -3; i <= 3; i++) {
      const strip = new THREE.Mesh(new THREE.PlaneGeometry(2.8, 22), i % 2 === 0 ? whiteSoft : cyanSoft);
      strip.position.set(i * 4.5, 11, 0);
      strip.rotation.x = Math.PI / 2;
      envScene.add(strip);
    }
    const side1 = new THREE.Mesh(new THREE.PlaneGeometry(28, 12), new THREE.MeshBasicMaterial({ color: 0x38bdf8 }));
    side1.position.set(18, 4, 0);
    side1.rotation.y = -Math.PI / 2;
    envScene.add(side1);
    const side2 = new THREE.Mesh(new THREE.PlaneGeometry(28, 12), new THREE.MeshBasicMaterial({ color: 0xe0f2fe }));
    side2.position.set(-18, 4, 0);
    side2.rotation.y = Math.PI / 2;
    envScene.add(side2);

    this.scene.environment = pmrem.fromScene(envScene, 0.03).texture;
    pmrem.dispose();

    // Procedural Rich Pharma Cleanroom Blue Epoxy Texture (True SRGBColorSpace so ACES doesn't wash it out!)
    const tc = document.createElement('canvas');
    tc.width = 512; tc.height = 512;
    const tctx = tc.getContext('2d');
    const bgGrad = tctx.createLinearGradient(0, 0, 512, 512);
    bgGrad.addColorStop(0, '#0ea5e9');
    bgGrad.addColorStop(0.5, '#22b8f0');
    bgGrad.addColorStop(1, '#0284c7');
    tctx.fillStyle = bgGrad;
    tctx.fillRect(0, 0, 512, 512);
    tctx.strokeStyle = 'rgba(255,255,255,0.22)';
    tctx.lineWidth = 2;
    for (let p = 0; p <= 512; p += 128) {
      tctx.beginPath(); tctx.moveTo(p, 0); tctx.lineTo(p, 512); tctx.stroke();
      tctx.beginPath(); tctx.moveTo(0, p); tctx.lineTo(512, p); tctx.stroke();
    }
    this.cleanFloorTex = new THREE.CanvasTexture(tc);
    this.cleanFloorTex.colorSpace = THREE.SRGBColorSpace;
    this.cleanFloorTex.wrapS = this.cleanFloorTex.wrapT = THREE.RepeatWrapping;
    this.cleanFloorTex.repeat.set(7, 5);

    // Shared High-Spec Industrial Materials (SUS316L Brushed Mirror Stainless + Acrylic Enclosure + HMI Screen)
    this.matStainless = new THREE.MeshPhysicalMaterial({
      color: 0xf1f5f9,
      metalness: 0.92,
      roughness: 0.14,
      clearcoat: 0.65,
      clearcoatRoughness: 0.08,
      envMapIntensity: 1.9,
    });
    this.matStainlessDark = new THREE.MeshPhysicalMaterial({
      color: 0x94a3b8,
      metalness: 0.88,
      roughness: 0.22,
      envMapIntensity: 1.5,
    });
    this.matGlassEnclosure = new THREE.MeshPhysicalMaterial({
      color: 0xdff6ff,
      transparent: true,
      opacity: 0.34,
      roughness: 0.06,
      metalness: 0.08,
      clearcoat: 1.0,
      envMapIntensity: 1.6,
    });
    this.matHmiScreen = new THREE.MeshBasicMaterial({ color: 0x38bdf8 });
  }

  addGlossyCleanFloor(parent, w, d, x, z) {
    // Rich Mirror-Glossy Pharma Cleanroom Blue Epoxy Floor + Yellow ISO Safety Perimeter Marking!
    const mat = new THREE.MeshPhysicalMaterial({
      color: 0x38bdf8,
      map: this.cleanFloorTex,
      emissive: 0x0369a1,
      emissiveIntensity: 0.16,
      roughness: 0.13,
      metalness: 0.08,
      clearcoat: 1.0,
      clearcoatRoughness: 0.06,
      envMapIntensity: 1.25,
    });
    const m = new THREE.Mesh(new THREE.BoxGeometry(w, 0.08, d), mat);
    m.position.set(x, 0.04, z);
    m.receiveShadow = true;
    parent.add(m);

    // Crisp Yellow ISO Cleanroom Safety Walkway Marking Lines around the cleanroom floor
    const yMat = new THREE.MeshBasicMaterial({ color: 0xfacc15, transparent: true, opacity: 0.82 });
    const inset = 0.55;
    const lw = 0.08;
    [
      [w - inset * 2, lw, x, z - d / 2 + inset],
      [w - inset * 2, lw, x, z + d / 2 - inset],
      [lw, d - inset * 2, x - w / 2 + inset, z],
      [lw, d - inset * 2, x + w / 2 - inset, z],
    ].forEach(([bw, bd, bx, bz]) => {
      const line = new THREE.Mesh(new THREE.BoxGeometry(bw, 0.015, bd), yMat);
      line.position.set(bx, 0.09, bz);
      parent.add(line);
    });
    return m;
  }

  addLedLightStrip(parent, x1, z1, x2, z2, y = 2.45) {
    const dx = x2 - x1, dz = z2 - z1;
    const len = Math.hypot(dx, dz);
    const mat = new THREE.MeshBasicMaterial({ color: 0xe0f7ff });
    const strip = new THREE.Mesh(new THREE.BoxGeometry(len, 0.08, 0.16), mat);
    strip.position.set((x1 + x2) / 2, y, (z1 + z2) / 2);
    strip.rotation.y = -Math.atan2(dz, dx);
    parent.add(strip);
  }

  setupLights() {
    const hemi = new THREE.HemisphereLight(0xeef6ff, 0x1e293b, 0.78);
    this.scene.add(hemi);

    const dir = new THREE.DirectionalLight(0xffffff, 1.38);
    dir.position.set(20, 34, 18);
    dir.castShadow = true;
    dir.shadow.mapSize.width = 2048;
    dir.shadow.mapSize.height = 2048;
    dir.shadow.camera.near = 5;
    dir.shadow.camera.far = 90;
    const d = 20;
    dir.shadow.camera.left = -d;
    dir.shadow.camera.right = d;
    dir.shadow.camera.top = d;
    dir.shadow.camera.bottom = -d;
    dir.shadow.bias = -0.0005;
    dir.shadow.normalBias = 0.025;
    this.scene.add(dir);

    const fill = new THREE.DirectionalLight(0x7dd3fc, 0.35);
    fill.position.set(-20, 14, -18);
    this.scene.add(fill);

    // Subtle ground architectural grid
    const grid = new THREE.GridHelper(64, 32, 0x64748b, 0x334155);
    grid.position.y = -0.26;
    grid.material.opacity = 0.18;
    grid.material.transparent = true;
    this.scene.add(grid);
  }

  // ---- Geometry Helpers ----
  addBox(parent, w, h, d, x, y, z, color, opts = {}) {
    const mat = new THREE.MeshStandardMaterial({
      color,
      roughness: opts.roughness ?? 0.55,
      metalness: opts.metalness ?? 0.1,
      transparent: opts.transparent ?? false,
      opacity: opts.opacity ?? 1,
      emissive: opts.emissive ?? 0x000000,
      emissiveIntensity: opts.emissiveIntensity ?? 0,
    });
    const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat);
    m.position.set(x, y, z);
    m.castShadow = opts.castShadow ?? true;
    m.receiveShadow = opts.receiveShadow ?? true;
    parent.add(m);
    return m;
  }

  addWall(parent, x1, z1, x2, z2, height = 2.6, thickness = 0.24, glass = false) {
    const dx = x2 - x1, dz = z2 - z1;
    const len = Math.hypot(dx, dz);
    const cx = (x1 + x2) / 2, cz = (z1 + z2) / 2;
    const ang = -Math.atan2(dz, dx);
    const mat = glass
      ? new THREE.MeshPhysicalMaterial({ color: 0xbae6fd, transparent: true, opacity: 0.32, roughness: 0.1, metalness: 0.05 })
      : new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.72, metalness: 0.05 });
    const mesh = new THREE.Mesh(new THREE.BoxGeometry(len, height, thickness), mat);
    mesh.position.set(cx, height / 2, cz);
    mesh.rotation.y = ang;
    mesh.castShadow = !glass;
    mesh.receiveShadow = true;
    parent.add(mesh);
    return mesh;
  }

  addAhuFan(parent, x, y, z, rotY = 0) {
    const group = new THREE.Group();
    group.position.set(x, y, z);
    group.rotation.y = rotY;
    // Silver AHU duct housing
    this.addBox(group, 1.5, 1.1, 1.2, 0, 0, 0, 0xcbd5e1, { metalness: 0.45, roughness: 0.35 });
    // Spinning 4-blade impeller
    const blades = new THREE.Group();
    blades.position.set(0.78, 0, 0);
    const bladeMat = new THREE.MeshStandardMaterial({ color: 0x0ea5e9, emissive: 0x0284c7, emissiveIntensity: 0.35, metalness: 0.3, roughness: 0.3 });
    for (let i = 0; i < 4; i++) {
      const b = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.75, 0.18), bladeMat);
      b.rotation.x = (i * Math.PI) / 2;
      blades.add(b);
    }
    group.add(blades);
    parent.add(group);
    this.fanMeshes.push(blades);
  }

  addAirflowStream(parent, startVec, endVec, count = 14) {
    const geo = new THREE.SphereGeometry(0.11, 8, 8);
    const mat = new THREE.MeshBasicMaterial({ color: 0x38bdf8, transparent: true, opacity: 0.78 });
    const streamGroup = new THREE.Group();
    for (let i = 0; i < count; i++) {
      const p = new THREE.Mesh(geo, mat);
      const t = i / count;
      p.position.lerpVectors(startVec, endVec, t);
      streamGroup.add(p);
      this.airflowParticles.push({ mesh: p, start: startVec.clone(), end: endVec.clone(), t, speed: 0.24 + (i % 3) * 0.03, group: streamGroup });
    }
    parent.add(streamGroup);
  }

  addAlarmFloorOverlay(parent, roomId, x, z, w, d) {
    const mat = new THREE.MeshBasicMaterial({ color: 0xef4444, transparent: true, opacity: 0, depthWrite: false });
    const plane = new THREE.Mesh(new THREE.PlaneGeometry(w, d), mat);
    plane.rotation.x = -Math.PI / 2;
    plane.position.set(x, 0.08, z);
    parent.add(plane);
    this.alarmGlows[roomId] = plane;
  }

  addDeskCluster(parent, x, z, countX = 2, countZ = 2) {
    for (let ix = 0; ix < countX; ix++) {
      for (let iz = 0; iz < countZ; iz++) {
        const dx = x + ix * 2.1, dz = z + iz * 1.9;
        this.addBox(parent, 1.4, 0.08, 0.75, dx, 0.72, dz, 0xe2e8f0, { roughness: 0.4 });
        this.addBox(parent, 0.08, 0.72, 0.68, dx - 0.62, 0.36, dz, 0x64748b);
        this.addBox(parent, 0.08, 0.72, 0.68, dx + 0.62, 0.36, dz, 0x64748b);
        // Monitor
        this.addBox(parent, 0.55, 0.34, 0.05, dx, 1.0, dz - 0.18, 0x1e293b, { emissive: 0x38bdf8, emissiveIntensity: 0.28 });
        // Chair
        this.addBox(parent, 0.45, 0.45, 0.45, dx, 0.35, dz + 0.58, 0x334155);
      }
    }
  }

  addAssemblyMachine(parent, x, z, accentColor = 0x3b82f6) {
    // Detailed SUS316L Stainless Steel Cleanroom Machine (NOT a plain box!)
    // 4 tubular stainless legs + lower chassis + upper acrylic cleanroom enclosure with chrome corner posts + HMI touchscreen + rotary hopper
    const g = new THREE.Group();
    g.position.set(x, 0, z);
    // 4 stainless tubular legs
    [[-0.58, -0.38], [0.58, -0.38], [-0.58, 0.38], [0.58, 0.38]].forEach(([lx, lz]) => {
      const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.25, 8), this.matStainlessDark);
      leg.position.set(lx, 0.125, lz); g.add(leg);
    });
    // Brushed SUS316L stainless steel main cabinet
    const base = new THREE.Mesh(new THREE.BoxGeometry(1.36, 0.62, 0.9), this.matStainless);
    base.position.set(0, 0.56, 0); base.castShadow = true; base.receiveShadow = true; g.add(base);
    // Glowing blue HMI touchscreen control panel on front face
    const hmi = new THREE.Mesh(new THREE.BoxGeometry(0.28, 0.2, 0.03), this.matHmiScreen);
    hmi.position.set(-0.36, 0.66, 0.46); g.add(hmi);
    // Framed transparent glass cleanroom safety enclosure with 4 stainless corner posts
    const glass = new THREE.Mesh(new THREE.BoxGeometry(1.16, 0.72, 0.76), this.matGlassEnclosure);
    glass.position.set(0, 1.24, 0); g.add(glass);
    [[-0.58, -0.38], [0.58, -0.38], [-0.58, 0.38], [0.58, 0.38]].forEach(([px, pz]) => {
      const post = new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.76, 0.05), this.matStainless);
      post.position.set(px, 1.24, pz); g.add(post);
    });
    // Top brushed stainless header cap + subtle blue machine accent trim
    const cap = new THREE.Mesh(new THREE.BoxGeometry(1.22, 0.09, 0.82), this.matStainless);
    cap.position.set(0, 1.64, 0); cap.castShadow = true; g.add(cap);
    const trim = new THREE.Mesh(new THREE.BoxGeometry(1.24, 0.05, 0.84), new THREE.MeshPhysicalMaterial({ color: accentColor, metalness: 0.3, roughness: 0.2, clearcoat: 1.0 }));
    trim.position.set(0, 1.58, 0); g.add(trim);
    // Inner stainless precision mechanism & domed cylindrical hopper tank beside machine
    const innerCyl = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.22, 0.45, 14), this.matStainlessDark);
    innerCyl.position.set(0.12, 1.12, 0); g.add(innerCyl);
    const hopper = new THREE.Mesh(new THREE.CylinderGeometry(0.26, 0.2, 0.78, 16), this.matStainless);
    hopper.position.set(0.86, 0.56, 0); hopper.castShadow = true; g.add(hopper);
    const dome = new THREE.Mesh(new THREE.SphereGeometry(0.26, 14, 10, 0, Math.PI * 2, 0, Math.PI / 2), this.matStainless);
    dome.position.set(0.86, 0.95, 0); g.add(dome);
    // Live Green Run-Status Tower LED
    const led = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.045, 0.24, 10), new THREE.MeshBasicMaterial({ color: 0x22c55e }));
    led.position.set(-0.48, 1.8, -0.3); g.add(led);
    this.statusLeds.push(led);
    parent.add(g);
  }

  buildAllFloors() {
    // ===============================================================
    // FLOOR 3: MAIN PRODUCTION — 1-to-1 EXACT LAYOUT FROM ACTUAL 3D CAD
    // Rendered with Glossy Shining ISO-7 Cleanroom Epoxy, Brushed Stainless,
    // Translucent Glass Enclosures & Sterile Cleanroom LED Ceiling Strips!
    // ===============================================================
    const g3 = new THREE.Group();
    const steelMat = new THREE.MeshPhysicalMaterial({ color: 0xe2e8f0, metalness: 0.8, roughness: 0.2, clearcoat: 0.4, envMapIntensity: 1.35 });
    const whiteMachMat = new THREE.MeshPhysicalMaterial({ color: 0xf8fafc, metalness: 0.25, roughness: 0.22, clearcoat: 0.85, envMapIntensity: 1.25 });
    const blueHoodMat = new THREE.MeshPhysicalMaterial({ color: 0x3b82f6, metalness: 0.2, roughness: 0.14, clearcoat: 1.0, clearcoatRoughness: 0.08, transparent: true, opacity: 0.86, envMapIntensity: 1.45 });
    const cyanBeltMat = new THREE.MeshPhysicalMaterial({ color: 0x14b8a6, metalness: 0.25, roughness: 0.2, clearcoat: 0.9, emissive: 0x0d9488, emissiveIntensity: 0.15 });
    const glassHoodMat = new THREE.MeshPhysicalMaterial({ color: 0xbae6fd, transparent: true, opacity: 0.36, roughness: 0.08, metalness: 0.1, clearcoat: 1.0, envMapIntensity: 1.5 });
    const greenMoldMat = new THREE.MeshPhysicalMaterial({ color: 0x16a34a, metalness: 0.25, roughness: 0.16, clearcoat: 1.0, envMapIntensity: 1.35 });
    const blueMoldMat = new THREE.MeshPhysicalMaterial({ color: 0x60a5fa, metalness: 0.28, roughness: 0.18, clearcoat: 1.0, envMapIntensity: 1.35 });
    const darkBaseMat = new THREE.MeshStandardMaterial({ color: 0x64748b, metalness: 0.55, roughness: 0.35 });

    // Base concrete slab + Glossy Shining ISO-7 Epoxy Floor (28 x 18 matching CAD proportions)
    this.addBox(g3, 28.4, 0.4, 18.4, 0, -0.2, 0, 0x94a3b8, { castShadow: false });
    this.addGlossyCleanFloor(g3, 28.0, 18.0, 0, 0);

    // Outer Perimeter Walls (Exact footprint)
    this.addWall(g3, -14.0, -9.0, 14.0, -9.0, 2.6);
    this.addWall(g3, -14.0, 9.0, 14.0, 9.0, 1.0, 0.22, true);
    this.addWall(g3, -14.0, -9.0, -14.0, 9.0, 2.6);
    this.addWall(g3, 14.0, -9.0, 14.0, 9.0, 2.2);

    // Sterile Cleanroom LED Light Strips along main hall ceilings
    this.addLedLightStrip(g3, -13.4, -8.8, 10.8, -8.8, 2.48);
    this.addLedLightStrip(g3, -9.8, -4.0, 12.2, -4.0, 2.32);
    this.addLedLightStrip(g3, -9.8, 0.65, 12.2, 0.65, 2.25);
    this.addLedLightStrip(g3, -9.8, 6.45, 12.2, 6.45, 2.15);

    // ---- 1. LEFT CORRIDOR & 6 GOWNING / AIRLOCK ROOMS (Exact match to CAD left edge) ----
    this.addWall(g3, -12.9, -4.2, -12.9, 9.0, 2.3);
    this.addWall(g3, -10.3, -4.2, -10.3, 9.0, 2.4);
    [-4.2, -2.5, -0.8, 1.3, 3.2, 5.1, 7.0].forEach((z) => {
      this.addWall(g3, -12.9, z, -10.3, z, 2.2);
    });
    // Tall white airlock pass-through / cabinet in gowning room 3
    this.addBox(g3, 0.85, 1.65, 1.5, -10.9, 0.83, 0.2, 0xf8fafc, { roughness: 0.25 });

    // ---- 2. BACK MOLDING HALLS (Exact 5 Green + Blue Molding Machine Rows!) ----
    this.addWall(g3, -14.0, -4.2, 14.0, -4.2, 2.45); // South wall of molding bays
    this.addWall(g3, 0.4, -9.0, 0.4, -4.2, 2.45);    // Center wall between Left & Right Molding
    this.addWall(g3, 11.2, -9.0, 11.2, -4.2, 2.45);  // Far-right utility/airlock room
    this.addWall(g3, 11.2, -5.8, 12.8, -5.8, 2.2);   // Inner alcove wall

    const addMoldingUnit = (x, z, isGreen) => {
      const base = new THREE.Mesh(new THREE.BoxGeometry(0.68, 0.44, 1.65), this.matStainlessDark);
      base.position.set(x, 0.22, z); base.castShadow = true; g3.add(base);
      const top = new THREE.Mesh(new THREE.BoxGeometry(0.62, 0.56, 1.02), isGreen ? greenMoldMat : blueMoldMat);
      top.position.set(x, 0.72, z - 0.16); top.castShadow = true; g3.add(top);
      // Mirror SUS316L stainless steel clamping unit + conical resin hopper
      const clamp = new THREE.Mesh(new THREE.BoxGeometry(0.56, 0.5, 0.5), this.matStainless);
      clamp.position.set(x, 0.68, z + 0.52); clamp.castShadow = true; g3.add(clamp);
      const hopper = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.08, 0.42, 12), this.matStainless);
      hopper.position.set(x, 1.2, z - 0.42); g3.add(hopper);
    };

    // Left Molding Bay: 3 green + 10 blue (top row), 2 green + 10 blue (bottom row)
    for (let i = 0; i < 13; i++) {
      addMoldingUnit(-12.8 + i * 0.98, -7.6, i < 3);
      if (i !== 2) addMoldingUnit(-12.8 + i * 0.98, -5.4, i < 2);
    }
    // Right Molding Bay: 10 blue (top row) + 10 blue (bottom row)
    for (let i = 0; i < 10; i++) {
      addMoldingUnit(1.25 + i * 0.98, -7.6, false);
      addMoldingUnit(1.25 + i * 0.98, -5.4, false);
    }

    // ---- 3. UPPER-MIDDLE TRANSFER CORRIDOR + CENTRAL AIRLOCK ----
    this.addWall(g3, -10.3, -2.7, 1.4, -2.7, 2.3);
    this.addWall(g3, -0.6, -4.2, -0.6, -2.7, 2.3);
    this.addWall(g3, 1.4, -4.2, 1.4, -2.7, 2.3);
    // Staging cabinets in upper-left corridor
    this.addBox(g3, 0.9, 0.85, 0.7, -7.2, 0.43, -3.5, 0xf8fafc, { roughness: 0.3 });
    this.addBox(g3, 1.2, 0.75, 0.7, -4.6, 0.38, -3.5, 0xf8fafc, { roughness: 0.3 });
    this.addBox(g3, 0.95, 0.85, 0.85, -2.1, 0.43, -3.5, 0xf8fafc, { roughness: 0.3 });

    // ---- 4. MIDDLE-LEFT HALL & MIDDLE-RIGHT HALL (ASSEMBLY NEEDLE) ----
    this.addWall(g3, 0.9, -2.7, 0.9, 6.6, 2.35);     // Vertical spine dividing Left & Right halves!
    this.addWall(g3, -10.3, 0.5, 12.6, 0.5, 2.3);    // Horizontal wall above Syringe P1 & P2
    this.addWall(g3, 12.6, -4.2, 12.6, 6.6, 2.3);    // Right-side perimeter corridor wall
    this.addWall(g3, 10.6, -0.9, 12.6, -0.9, 2.1);   // Small alcove on middle-right

    // Middle-left equipment (L-shaped inspection benches + central linear stainless machine)
    this.addBox(g3, 2.4, 0.85, 0.75, -8.5, 0.43, -2.0, 0xcbd5e1, { metalness: 0.5 });
    this.addBox(g3, 2.2, 0.85, 0.75, -8.6, 0.43, -0.4, 0xcbd5e1, { metalness: 0.5 });
    const midLine = new THREE.Mesh(new THREE.BoxGeometry(4.6, 0.88, 0.85), steelMat);
    midLine.position.set(-2.2, 0.44, -0.7); midLine.castShadow = true; g3.add(midLine);

    // Middle-right (ASSEMBLY NEEDLE): 3x3 QA desks + 2 Iconic Octagonal Glass Rotary Cells!
    for (let r = 0; r < 3; r++) {
      for (let c = 0; c < 3; c++) {
        this.addBox(g3, 0.55, 0.65, 0.45, 6.6 + c * 0.82, 0.33, -3.1 + r * 0.72, 0xe2e8f0, { roughness: 0.4 });
      }
    }
    [3.8, 7.6].forEach((rx) => {
      // Octagonal rotary assembly index table + translucent cleanroom glass enclosure
      const rot = new THREE.Mesh(new THREE.CylinderGeometry(0.92, 0.92, 0.88, 8), steelMat);
      rot.position.set(rx, 0.44, -1.1); rot.castShadow = true; g3.add(rot);
      const rotGlass = new THREE.Mesh(new THREE.CylinderGeometry(0.86, 0.86, 0.78, 8), glassHoodMat);
      rotGlass.position.set(rx, 1.27, -1.1); g3.add(rotGlass);
      // Adjacent rectangular glass cleanroom hood
      const rectGlass = new THREE.Mesh(new THREE.BoxGeometry(0.95, 1.35, 1.85), glassHoodMat);
      rectGlass.position.set(rx + 1.45, 0.68, -0.8); g3.add(rectGlass);
      const rectBase = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.65, 1.8), whiteMachMat);
      rectBase.position.set(rx + 1.45, 0.33, -0.8); g3.add(rectBase);
    });

    // ---- 5. FRONT-LEFT HALL: ASSEMBLY SYRINGE PHASE 1 (Exact 8 Blue Stations + Bowls + Cyan Conveyors!) ----
    this.addWall(g3, -10.3, 6.6, 12.6, 6.6, 2.15, 0.2, true); // Front glass corridor wall

    const addSyringeStation = (x, z) => {
      // Actual SUS316L Stainless Steel Syringe Assembly Cell with glass doors, stainless corner frame, rotary bowls & HMI!
      const b = new THREE.Mesh(new THREE.BoxGeometry(0.96, 0.64, 1.12), this.matStainless);
      b.position.set(x, 0.36, z); b.castShadow = true; g3.add(b);
      const h = new THREE.Mesh(new THREE.BoxGeometry(0.88, 0.72, 0.94), this.matGlassEnclosure);
      h.position.set(x, 1.04, z); g3.add(h);
      const cap = new THREE.Mesh(new THREE.BoxGeometry(0.94, 0.08, 1.0), this.matStainless);
      cap.position.set(x, 1.42, z); cap.castShadow = true; g3.add(cap);
      const accent = new THREE.Mesh(new THREE.BoxGeometry(0.95, 0.05, 1.01), blueHoodMat);
      accent.position.set(x, 1.37, z); g3.add(accent);
      const hmi = new THREE.Mesh(new THREE.BoxGeometry(0.22, 0.16, 0.03), this.matHmiScreen);
      hmi.position.set(x - 0.22, 0.48, z + 0.57); g3.add(hmi);
      // Front & rear SUS316L mirror-stainless rotary feeder bowls
      const f1 = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.22, 0.72, 16), this.matStainless);
      f1.position.set(x + 0.1, 0.42, z - 0.88); f1.castShadow = true; g3.add(f1);
      const f2 = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.22, 0.72, 16), this.matStainless);
      f2.position.set(x - 0.1, 0.42, z + 0.88); f2.castShadow = true; g3.add(f2);
      // Live green status LED beacon
      const led = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.22, 8), new THREE.MeshBasicMaterial({ color: 0x22c55e }));
      led.position.set(x - 0.36, 1.56, z - 0.36); g3.add(led);
      this.statusLeds.push(led);
    };

    // 8 automated syringe assembly stations across Phase 1
    for (let i = 0; i < 8; i++) {
      addSyringeStation(-9.2 + i * 1.32, 2.35);
    }
    // Lower Phase 1: 3 linear white packing lines + 2 iconic CYAN conveyor lines + 2 blue packing units
    [-9.2, -8.0, -6.5].forEach((lx) => {
      const m = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.78, 1.95), whiteMachMat);
      m.position.set(lx, 0.39, 5.2); m.castShadow = true; g3.add(m);
    });
    [-4.2, -2.9].forEach((cx) => {
      const base = new THREE.Mesh(new THREE.BoxGeometry(0.68, 0.52, 2.05), steelMat);
      base.position.set(cx, 0.26, 5.2); g3.add(base);
      const belt = new THREE.Mesh(new THREE.BoxGeometry(0.52, 0.1, 1.95), cyanBeltMat);
      belt.position.set(cx, 0.56, 5.2); g3.add(belt);
    });
    [-0.9, 0.2].forEach((bx) => {
      const b = new THREE.Mesh(new THREE.BoxGeometry(0.82, 0.82, 1.55), blueHoodMat);
      b.position.set(bx, 0.41, 5.2); b.castShadow = true; g3.add(b);
    });

    // ---- 6. FRONT-RIGHT HALL: ASSEMBLY SYRINGE PHASE 2 (Exact 8 Blue Stations + 4 Linear Packers!) ----
    for (let i = 0; i < 8; i++) {
      addSyringeStation(1.95 + i * 1.32, 2.35 + (i > 4 ? 0.35 : 0));
    }
    // 4 parallel white linear blister/packing machines + right blue cell
    [3.1, 4.2, 5.3, 6.4].forEach((lx) => {
      const m = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.78, 1.95), whiteMachMat);
      m.position.set(lx, 0.39, 5.2); m.castShadow = true; g3.add(m);
    });
    addSyringeStation(9.2, 5.1);
    const farPack = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.8, 1.95), whiteMachMat);
    farPack.position.set(11.8, 0.4, 5.2); g3.add(farPack);

    // ---- 7. FRONT CORRIDOR: PALLETIZING CONVEYOR EXIT & PASS-THROUGH TABLES ----
    const exitBelt = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.42, 1.6), cyanBeltMat);
    exitBelt.position.set(-9.4, 0.21, 7.6); g3.add(exitBelt);
    this.addBox(g3, 0.95, 0.65, 0.95, -9.9, 0.33, 8.2, 0xb45309, { roughness: 0.65 }); // Finished goods pallet
    [-8.1, -4.2, -2.9, -1.6].forEach((tx) => {
      this.addBox(g3, 0.7, 0.58, 0.45, tx, 0.29, 7.0, 0x94a3b8, { metalness: 0.4 });
    });

    // AHU Fans & Cool Airflow on Floor 3
    this.addAhuFan(g3, -14.8, 1.4, 3.2);
    this.addAhuFan(g3, -14.8, 1.4, -1.5);
    this.addAirflowStream(g3, new THREE.Vector3(-10.0, 1.75, 3.2), new THREE.Vector3(12.2, 1.75, 3.2), 18);
    this.addAirflowStream(g3, new THREE.Vector3(-10.0, 1.75, -1.4), new THREE.Vector3(12.2, 1.75, -1.4), 14);

    this.addAlarmFloorOverlay(g3, 'Assembly_Syringe_Phase_1', -4.6, 3.6, 11.2, 6.0);
    this.addAlarmFloorOverlay(g3, 'Assembly_Syringe_Phase_2', 6.8, 3.6, 11.4, 6.0);
    this.addAlarmFloorOverlay(g3, 'Assembly_Needle', 6.8, -1.1, 11.4, 3.1);

    this.floorGroups[3] = g3;
    this.scene.add(g3);

    // ===============================================================
    // FLOOR 2: MEZZANINE, SKYBRIDGE, DIRECTOR, DIALYZER & IV CATHETER
    // ===============================================================
    const g2 = new THREE.Group();
    this.addBox(g2, 28, 0.4, 18, 0, -0.2, 0, 0x94a3b8, { castShadow: false });
    // Back half: Glossy Sterile Cleanrooms (Dialyzer + IV Catheter)
    this.addGlossyCleanFloor(g2, 27.4, 9.2, 0, -4.1);
    this.addLedLightStrip(g2, -13.0, -8.5, 13.0, -8.5, 2.55);
    // Central glass corridor
    this.addBox(g2, 27.4, 0.06, 2.2, 0, 0.03, 1.4, 0xe2e8f0, { roughness: 0.25, metalness: 0.1, castShadow: false });
    // Front half: Warm Offices (Mezzanine, Director, Skybridge)
    this.addBox(g2, 27.4, 0.06, 6.2, 0, 0.03, 5.6, 0xf3ece0, { roughness: 0.45, castShadow: false });

    // Outer Walls
    this.addWall(g2, -13.7, -8.7, 13.7, -8.7, 2.7);
    this.addWall(g2, -13.7, 8.7, 13.7, 8.7, 1.1, 0.24, true);
    this.addWall(g2, -13.7, -8.7, -13.7, 8.7, 2.7);
    this.addWall(g2, 13.7, -8.7, 13.7, 8.7, 2.2);

    // Dividers
    this.addWall(g2, 0.2, -8.7, 0.2, 0.3, 2.5); // Dialyzer | IV Catheter
    this.addWall(g2, -13.7, 0.3, 13.7, 0.3, 2.2, 0.18, true); // Glass corridor north
    this.addWall(g2, -13.7, 2.5, 13.7, 2.5, 2.2, 0.18, true); // Glass corridor south
    this.addWall(g2, -3.2, 2.5, -3.2, 8.7, 2.3, 0.18, true);  // Office L2 A | Director
    this.addWall(g2, 3.6, 2.5, 3.6, 8.7, 2.3, 0.18, true);    // Director | Office L2 B

    // DIALYZER (Back-Left — 3 parallel SUS316L mirror-stainless automated assembly lines with glass hoods!)
    this.addWall(g2, -10.5, -8.7, -10.5, 0.3, 2.3); // Sanitary gowning room on far left
    for (let row = 0; row < 3; row++) {
      const rz = -6.8 + row * 2.6;
      const lineBase = new THREE.Mesh(new THREE.BoxGeometry(7.6, 0.76, 1.0), this.matStainless);
      lineBase.position.set(-5.2, 0.42, rz); lineBase.castShadow = true; g2.add(lineBase);
      const lineGlass = new THREE.Mesh(new THREE.BoxGeometry(6.4, 0.58, 0.86), this.matGlassEnclosure);
      lineGlass.position.set(-4.8, 1.08, rz); g2.add(lineGlass);
      const lineCap = new THREE.Mesh(new THREE.BoxGeometry(6.5, 0.08, 0.9), this.matStainless);
      lineCap.position.set(-4.8, 1.4, rz); g2.add(lineCap);
      const head = new THREE.Mesh(new THREE.BoxGeometry(1.1, 1.25, 0.92), this.matStainless);
      head.position.set(-8.4, 0.66, rz); head.castShadow = true; g2.add(head);
      const hmi = new THREE.Mesh(new THREE.BoxGeometry(0.28, 0.2, 0.03), this.matHmiScreen);
      hmi.position.set(-8.4, 0.95, rz + 0.48); g2.add(hmi);
    }
    const glueDryer = new THREE.Mesh(new THREE.BoxGeometry(0.9, 1.05, 5.2), this.matStainlessDark);
    glueDryer.position.set(-0.7, 0.55, -4.4); glueDryer.castShadow = true; g2.add(glueDryer);

    // IV CATHETER (Back-Right — cleanroom precision benches)
    for (let i = 0; i < 3; i++) {
      this.addAssemblyMachine(g2, 3.0 + i * 3.4, -5.8, 0x0284c7);
      this.addBox(g2, 2.2, 0.8, 0.9, 3.0 + i * 3.4, 0.4, -2.2, 0xe2e8f0, { metalness: 0.4 });
    }

    // OFFICE L2 A - MEZZANINE (Front-Left)
    this.addDeskCluster(g2, -10.2, 4.4, 3, 2);

    // DIRECTOR OFFICE (Front-Center — executive conference table)
    this.addBox(g2, 3.4, 0.1, 1.6, 0.2, 0.74, 5.6, 0x78350f, { roughness: 0.35 });
    this.addBox(g2, 1.6, 0.72, 0.7, 0.2, 0.36, 5.6, 0x1e293b);
    for (let i = -1; i <= 1; i++) {
      this.addBox(g2, 0.48, 0.52, 0.48, 0.2 + i * 1.0, 0.38, 4.4, 0x334155);
      this.addBox(g2, 0.48, 0.52, 0.48, 0.2 + i * 1.0, 0.38, 6.8, 0x334155);
    }

    // OFFICE L2 B - SKYBRIDGE (Front-Right)
    this.addDeskCluster(g2, 5.6, 4.4, 3, 2);

    // AHU Fans & Cool Airflow on Floor 2
    this.addAhuFan(g2, -14.5, 1.2, -4.2);
    this.addAirflowStream(g2, new THREE.Vector3(-12.5, 1.7, -4.2), new THREE.Vector3(11.5, 1.7, -4.2), 16);

    this.addAlarmFloorOverlay(g2, 'Dialyzer', -5.2, -4.2, 10.2, 8.6);
    // IVD mapped to 1F; 2F geometry retained.
    this.addAlarmFloorOverlay(g2, 'Office_Lt2_A', -8.4, 5.6, 10.0, 5.8);
    this.addAlarmFloorOverlay(g2, 'Ruang_Director', 0.2, 5.6, 6.4, 5.8);
    this.addAlarmFloorOverlay(g2, 'Office_Lt2_B', 8.6, 5.6, 9.6, 5.8);

    this.floorGroups[2] = g2;
    this.scene.add(g2);

    // ===============================================================
    // FLOOR 1: GROUND LOBBY, OFFICE LEVEL 1 & BLOOD BAG CLEANROOM
    // ===============================================================
    const g1 = new THREE.Group();
    this.addBox(g1, 28, 0.4, 18, 0, -0.2, 0, 0x94a3b8, { castShadow: false });
    // Back half: Glossy Sterile Blood Bag Cleanroom
    this.addGlossyCleanFloor(g1, 27.4, 9.8, 0, -3.8);
    this.addLedLightStrip(g1, -13.0, -8.5, 13.0, -8.5, 2.55);
    // Front-Left: Main Reception Lobby (Polished marble-gray)
    this.addBox(g1, 13.6, 0.06, 7.6, -6.9, 0.03, 4.9, 0xe2e8f0, { roughness: 0.22, metalness: 0.1, castShadow: false });
    // Front-Right: Office Level 1 (Near Lobby)
    this.addBox(g1, 13.8, 0.06, 7.6, 6.8, 0.03, 4.9, 0xf3ece0, { roughness: 0.55, castShadow: false });

    // Outer Walls
    this.addWall(g1, -13.7, -8.7, 13.7, -8.7, 2.7);
    this.addWall(g1, -13.7, 8.7, 13.7, 8.7, 1.1, 0.24, true);
    this.addWall(g1, -13.7, -8.7, -13.7, 8.7, 2.7);
    this.addWall(g1, 13.7, -8.7, 13.7, 8.7, 2.2);

    // Interior Dividers
    this.addWall(g1, -13.7, 1.1, 13.7, 1.1, 2.4, 0.2, true); // Glass corridor between Blood Bag & Lobby/Office
    this.addWall(g1, 0.0, 1.1, 0.0, 8.7, 2.3, 0.18, true);   // Glass wall between Main Lobby & Office L1

    // BLOOD BAG CLEANROOM (Back half — gowning + stainless medical bag sealing lines)
    this.addWall(g1, -9.2, -8.7, -9.2, 1.1, 2.4); // Gowning airlock
    for (let i = 0; i < 4; i++) {
      this.addAssemblyMachine(g1, -5.8 + i * 4.5, -5.6, 0x0ea5e9);
      this.addBox(g1, 3.0, 0.8, 1.1, -5.8 + i * 4.5, 0.4, -1.8, 0xe2e8f0, { metalness: 0.4 });
    }

    // MAIN LOBBY (Front-Left — Reception desk + lounge + 3D stairs to Floor 2)
    this.addBox(g1, 4.2, 1.05, 0.9, -7.8, 0.53, 4.2, 0x0284c7, { roughness: 0.3 }); // Oneject blue reception desk
    this.addBox(g1, 4.4, 0.08, 1.0, -7.8, 1.08, 4.2, 0xf8fafc);
    // Lounge sofas
    this.addBox(g1, 2.6, 0.55, 0.9, -8.2, 0.28, 7.1, 0x475569);
    this.addBox(g1, 1.2, 0.35, 0.7, -8.2, 0.18, 5.9, 0xcbd5e1);
    // Architectural Staircase to Floor 2
    for (let s = 0; s < 8; s++) {
      this.addBox(g1, 2.2, 0.22, 0.45, -2.4, 0.12 + s * 0.26, 6.8 - s * 0.45, 0xcbd5e1);
    }

    // OFFICE LEVEL 1 (Front-Right, adjacent to Lobby)
    this.addDeskCluster(g1, 2.6, 3.8, 4, 2);

    // AHU Fan & Cool Airflow on Floor 1
    this.addAhuFan(g1, -14.5, 1.2, -3.8);
    this.addAirflowStream(g1, new THREE.Vector3(-12.5, 1.7, -3.8), new THREE.Vector3(11.5, 1.7, -3.8), 16);

    this.addAlarmFloorOverlay(g1, 'Blood_Bag', 2.0, -3.8, 22.0, 9.2);
    this.addAlarmFloorOverlay(g1, 'IV_Catheter', 6.8, 4.9, 13.0, 7.0);

    this.floorGroups[1] = g1;
    this.scene.add(g1);
  }

  openGlbCacheDB() {
    return new Promise((resolve) => {
      if (!window.indexedDB) return resolve(null);
      try {
        const req = indexedDB.open('oneject-bms-glb-cache', 1);
        req.onupgradeneeded = () => {
          if (!req.result.objectStoreNames.contains('models')) {
            req.result.createObjectStore('models');
          }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => resolve(null);
      } catch { resolve(null); }
    });
  }

  async getCachedGlb(key) {
    const db = await this.openGlbCacheDB();
    if (!db) return null;
    return new Promise((resolve) => {
      try {
        const tx = db.transaction('models', 'readonly');
        const req = tx.objectStore('models').get(key);
        req.onsuccess = () => resolve(req.result || null);
        req.onerror = () => resolve(null);
      } catch { resolve(null); }
    });
  }

  async putCachedGlb(key, buf) {
    const db = await this.openGlbCacheDB();
    if (!db) return;
    return new Promise((resolve) => {
      try {
        const tx = db.transaction('models', 'readwrite');
        tx.objectStore('models').put(buf, key);
        tx.oncomplete = () => resolve();
        tx.onerror = () => resolve();
      } catch { resolve(); }
    });
  }

  async tryLoadFloorGLB(floorNum, fileName, required = false) {
    const cacheKey = `${fileName}::v2`;
    const badge = document.getElementById('twin-floor-badge');
    this.glbLoading[floorNum] = true;
    if (this.floorGroups[floorNum]) this.floorGroups[floorNum].visible = false;
    if (floorNum === this.currentFloor && badge) badge.textContent = `Loading ${floorNum}F GLB...`;

    const parseAndMount = (arrayBuffer, sourceLabel) => {
      this.glbLoader.parse(
        arrayBuffer,
        '',
        (gltf) => {
          this.glbLoading[floorNum] = false;
          this.mountGlbToFloor(floorNum, gltf.scene, sourceLabel);
        },
        (err) => {
          console.warn(`[3D GLB] Parse failed for ${sourceLabel}:`, err);
          this.glbLoading[floorNum] = false;
          if (this.floorGroups[floorNum] && floorNum === this.currentFloor) {
            this.floorGroups[floorNum].visible = true;
          }
        }
      );
    };

    // 1) Instant local IndexedDB cache hit (~0.25s, zero network download on every reload!)
    const cachedBuf = await this.getCachedGlb(cacheKey);
    if (cachedBuf && cachedBuf.byteLength > 1024) {
      if (floorNum === this.currentFloor && badge) badge.textContent = `Rendering ${floorNum}F GLB (Cached)...`;
      return parseAndMount(cachedBuf, `${fileName} (cached)`);
    }

    // 2) First-time download: try fastest gzip stream first, no wasted HEAD round-trip!
    const candidates = [];
    if (window.location.port === '8088') {
      // Fast Node.js in-memory gzip stream (~76ms) -> fallback to Laravel pre-gzipped route -> raw static
      candidates.push(`${window.location.protocol}//${window.location.hostname}:8089/models/${fileName}`);
      candidates.push(`/api/model/${fileName}`);
      candidates.push(`/models/${fileName}`);
    } else {
      candidates.push(`/models/${fileName}`);
    }

    for (const targetUrl of candidates) {
      try {
        const ctrl = new AbortController();
        const isCrossPort = targetUrl.includes(':8089') && window.location.port === '8088';
        const timer = isCrossPort ? setTimeout(() => ctrl.abort(), 3500) : null;
        const res = await fetch(targetUrl, { signal: ctrl.signal });
        if (timer) clearTimeout(timer);
        if (!res.ok) continue;

        const total = Number(res.headers.get('content-length')) || 0;
        let arrayBuffer;
        if (res.body && res.body.getReader) {
          const reader = res.body.getReader();
          const chunks = [];
          let loaded = 0;
          while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            chunks.push(value);
            loaded += value.byteLength;
            if (floorNum === this.currentFloor && badge) {
              const pct = total > 0 ? Math.min(99, Math.round((loaded / total) * 100)) : Math.min(99, Math.round((loaded / 18353148) * 100));
              badge.textContent = `Loading ${floorNum}F GLB... ${pct}%`;
            }
          }
          const combined = new Uint8Array(loaded);
          let off = 0;
          for (const c of chunks) { combined.set(c, off); off += c.byteLength; }
          arrayBuffer = combined.buffer;
        } else {
          arrayBuffer = await res.arrayBuffer();
        }

        // Save to IndexedDB asynchronously for instant future reloads
        this.putCachedGlb(cacheKey, arrayBuffer).catch(() => {});
        if (floorNum === this.currentFloor && badge) badge.textContent = `Rendering ${floorNum}F GLB...`;
        return parseAndMount(arrayBuffer, targetUrl);
      } catch (e) {
        console.warn(`[3D GLB] Fetch attempt failed (${targetUrl}):`, e.message);
      }
    }

    this.glbLoading[floorNum] = false;
    if (!required && this.floorGroups[floorNum] && floorNum === this.currentFloor) {
      this.floorGroups[floorNum].visible = true;
    } else if (this.floorGroups[floorNum] && floorNum === this.currentFloor) {
      this.floorGroups[floorNum].visible = true;
    }
  }

  mountGlbToFloor(floorNum, rawModel, sourceLabel = 'custom.glb') {
    const fl = Number(floorNum);
    // Remove previous GLB if replacing
    if (this.glbGroups[fl]) {
      this.scene.remove(this.glbGroups[fl]);
    }

    // Auto-scale proportionally to fit our 28-unit architectural stage & center flush on y=0
    const box = new THREE.Box3().setFromObject(rawModel);
    const size = new THREE.Vector3();
    const center = new THREE.Vector3();
    box.getSize(size);
    box.getCenter(center);

    const maxHoriz = Math.max(size.x, size.z, 0.001);
    const scale = 28.0 / maxHoriz;
    rawModel.scale.setScalar(scale);

    // Recompute bounds after scaling to center dead-on (0, 0, 0) sitting on y = 0
    const scaledBox = new THREE.Box3().setFromObject(rawModel);
    const scaledCenter = new THREE.Vector3();
    scaledBox.getCenter(scaledCenter);
    rawModel.position.x -= scaledCenter.x;
    rawModel.position.z -= scaledCenter.z;
    rawModel.position.y -= scaledBox.min.y;
    rawModel.updateMatrixWorld(true);

    // Count meshes to keep 60 FPS smooth on large SketchUp CAD exports (e.g. 2700+ meshes)
    let meshCount = 0;
    rawModel.traverse((obj) => { if (obj.isMesh) meshCount++; });
    const enableShadows = meshCount < 450;

    // Rich Glossy Pharma Cleanroom Blue Epoxy Material applied ONLY to the GLB floor slab
    const glbEpoxyFloorMat = new THREE.MeshPhysicalMaterial({
      color: 0x38bdf8,
      map: this.cleanFloorTex,
      emissive: 0x075985,
      emissiveIntensity: 0.16,
      roughness: 0.22,
      metalness: 0.08,
      clearcoat: 0.85,
      clearcoatRoughness: 0.08,
      envMapIntensity: 1.15,
      side: THREE.DoubleSide,
      polygonOffset: true,
      polygonOffsetFactor: 1,
      polygonOffsetUnits: 1,
    });

    // Zone-accurate SketchUp palette for unpainted / pale-white meshes — zero geometry changes!
    const matGlbWall = new THREE.MeshStandardMaterial({
      color: 0xdbe4ee, roughness: 0.65, metalness: 0.04, side: THREE.DoubleSide,
    });
    const matMoldingGreen = new THREE.MeshStandardMaterial({
      color: 0x16c63f, roughness: 0.34, metalness: 0.14, side: THREE.DoubleSide,
    });
    const matMoldingBlue = new THREE.MeshStandardMaterial({
      color: 0x5d82ba, roughness: 0.36, metalness: 0.28, side: THREE.DoubleSide,
    });
    const matAssyBlue = new THREE.MeshStandardMaterial({
      color: 0x5b95e2, roughness: 0.36, metalness: 0.16, side: THREE.DoubleSide,
    });
    const matMachineSteel = new THREE.MeshStandardMaterial({
      color: 0x9aa9bd, roughness: 0.32, metalness: 0.58, envMapIntensity: 1.2, side: THREE.DoubleSide,
    });
    const matMachineSteelDark = new THREE.MeshStandardMaterial({
      color: 0x64748b, roughness: 0.36, metalness: 0.52, envMapIntensity: 1.1, side: THREE.DoubleSide,
    });

    const mBox = new THREE.Box3();
    const mSize = new THREE.Vector3();
    const mCenter = new THREE.Vector3();
    const tunedMats = new Set();
    let floorSlabsPainted = 0;

    // Group meshes by material to batch-merge 2,700+ draw calls -> ~50 draw calls (60 FPS butter-smooth!)
    const batches = new Map();

    rawModel.traverse((obj) => {
      if (!obj.isMesh || !obj.geometry || !obj.geometry.attributes?.position) return;

      // Detect main horizontal floor slab & spatial zone in world-space
      mBox.setFromObject(obj);
      mBox.getSize(mSize);
      mBox.getCenter(mCenter);
      const isFloorSlab = mSize.y < 0.28 && mSize.x > 11.0 && mSize.z > 9.0;

      let mat = Array.isArray(obj.material) ? obj.material[0] : obj.material;
      const origName = (mat?.name || '').trim();
      const c = mat?.color;
      const maxC = c ? Math.max(c.r, c.g, c.b) : 1;
      const minC = c ? Math.min(c.r, c.g, c.b) : 1;
      const sat = maxC > 0 ? (maxC - minC) / maxC : 0;
      const isNeutralPale = !mat || (!mat.transparent && sat < 0.16 && maxC > 0.62);
      const isUnpaintedPale = !mat || (
        !mat.map && !mat.transparent && (
          !origName || origName === 'DEFAULT' ||
          /^\[?Color[_\s]?(001|002|M00|M01|M02|M03)\]?1?$/i.test(origName) ||
          (sat < 0.12 && maxC > 0.72)
        )
      );

      // Architectural walls & vertical corner pillars (never paint these as machines)
      const isWall = (
        (Math.min(mSize.x, mSize.z) < 0.28 && mSize.y > 0.45 && Math.max(mSize.x, mSize.z) > 0.75) ||
        (mSize.y > 0.85 && mSize.x < 0.42 && mSize.z < 0.42)
      );

      if (isFloorSlab) {
        mat = glbEpoxyFloorMat;
        floorSlabsPainted++;
      } else if (isWall && isNeutralPale) {
        mat = matGlbWall;
      } else if (mCenter.z < -4.2 && mCenter.x > -13.2 && mCenter.x < 10.6 && isNeutralPale) {
        // Top-bay Injection Molding area (overrides pale white/grey SketchUp machine shells!)
        if (mCenter.x < -8.9) {
          // Far-left 5 green injection molding machines (3 top row + 2 second row)
          mat = (mSize.z > 0.45 || mSize.x > 0.45) ? matMoldingGreen : matMachineSteelDark;
        } else {
          // Remaining steel-blue injection molding machines across left & right top bays
          mat = (mSize.z > 0.45 || mSize.x > 0.45) ? matMoldingBlue : matMachineSteelDark;
        }
      } else if (isUnpaintedPale) {
        if (mCenter.z > 1.2 && mCenter.z < 8.4 && mCenter.x > -10.5 && mSize.x > 0.32 && mSize.z > 0.32 && mSize.y > 0.20) {
          // Syringe Phase 1 & Phase 2 blue assembly enclosures
          mat = matAssyBlue;
        } else {
          // Rotary feeders, conveyors, needle & QA stainless stations
          mat = matMachineSteel;
        }
      } else if (mat && !tunedMats.has(mat)) {
        tunedMats.add(mat);
        const mName = origName.toLowerCase();
        mat.side = THREE.DoubleSide;
        if (mat.map) mat.map.colorSpace = THREE.SRGBColorSpace;
        if (/stain|metal|steel|alum|corrugat|corrogat|chrome|iron/.test(mName)) {
          if (typeof mat.metalness === 'number' && !mat.metalnessMap) mat.metalness = 0.72;
          if (typeof mat.roughness === 'number' && !mat.roughnessMap) mat.roughness = 0.28;
          if ('envMapIntensity' in mat) mat.envMapIntensity = 1.25;
        } else if (mat.transparent || /glass|transluc|acrylic/.test(mName)) {
          if (typeof mat.metalness === 'number') mat.metalness = 0.08;
          if (typeof mat.roughness === 'number') mat.roughness = 0.08;
          if ('envMapIntensity' in mat) mat.envMapIntensity = 1.35;
        } else {
          // Keep original SketchUp colors rich & crisp (fix muddy 0.5 default metalness)
          if (typeof mat.metalness === 'number' && !mat.metalnessMap) mat.metalness = 0.06;
          if (typeof mat.roughness === 'number' && !mat.roughnessMap) mat.roughness = 0.48;
          if ('envMapIntensity' in mat) mat.envMapIntensity = 0.65;
        }
        mat.needsUpdate = true;
      }

      if (!mat) return;
      // Bake world transform into a clean non-indexed geometry for merging
      const g = obj.geometry.index ? obj.geometry.toNonIndexed() : obj.geometry.clone();
      g.applyMatrix4(obj.matrixWorld);
      if (!g.attributes.normal) g.computeVertexNormals();

      // Generate clean planar UVs for the blue epoxy floor slab so cleanroom tiles shine evenly
      if (isFloorSlab) {
        const posAttr = g.attributes.position;
        g.computeBoundingBox();
        const gb = g.boundingBox;
        const gx = Math.max(gb.max.x - gb.min.x, 0.001);
        const gz = Math.max(gb.max.z - gb.min.z, 0.001);
        const uvs = new Float32Array(posAttr.count * 2);
        for (let i = 0; i < posAttr.count; i++) {
          uvs[i * 2] = (posAttr.getX(i) - gb.min.x) / gx;
          uvs[i * 2 + 1] = (posAttr.getZ(i) - gb.min.z) / gz;
        }
        g.setAttribute('uv', new THREE.BufferAttribute(uvs, 2));
      }

      // Normalize attributes so mergeGeometries never fails on mismatched optional attributes
      const needsUv = !!mat.map || isFloorSlab;
      if (needsUv && !g.attributes.uv) {
        g.setAttribute('uv', new THREE.BufferAttribute(new Float32Array(g.attributes.position.count * 2), 2));
      }
      for (const attrName of Object.keys(g.attributes)) {
        if (attrName !== 'position' && attrName !== 'normal' && !(needsUv && attrName === 'uv')) {
          g.deleteAttribute(attrName);
        }
      }

      if (!batches.has(mat)) batches.set(mat, []);
      batches.get(mat).push(g);
    });

    // Build ultra-fast merged wrapper (50x fewer draw calls!) + STATIC BAKED SHADOWS (rendered once = 0 FPS cost!)
    const wrapper = new THREE.Group();
    let mergedDrawCalls = 0;
    batches.forEach((geos, mat) => {
      const isFloor = mat === glbEpoxyFloorMat;
      try {
        const merged = geos.length === 1 ? geos[0] : mergeGeometries(geos, false);
        if (merged) {
          const mesh = new THREE.Mesh(merged, mat);
          mesh.castShadow = !isFloor;
          mesh.receiveShadow = true;
          mesh.matrixAutoUpdate = false;
          mesh.updateMatrix();
          wrapper.add(mesh);
          mergedDrawCalls++;
        }
        if (geos.length > 1) geos.forEach((g) => g.dispose());
      } catch (e) {
        // Fallback if any single material batch has exotic geometry
        geos.forEach((g) => {
          const mesh = new THREE.Mesh(g, mat);
          mesh.castShadow = !isFloor;
          mesh.receiveShadow = true;
          mesh.matrixAutoUpdate = false;
          mesh.updateMatrix();
          wrapper.add(mesh);
          mergedDrawCalls++;
        });
      }
    });

    // Dispose raw unmerged geometries to free RAM/VRAM immediately
    rawModel.traverse((obj) => {
      if (obj.isMesh && obj.geometry) obj.geometry.dispose();
    });

    console.log(`[3D GLB] Optimized ${meshCount} meshes -> ${mergedDrawCalls} draw calls (60 FPS + static shadows!), blue epoxy floor slabs: ${floorSlabsPainted}`);

    wrapper.visible = fl === this.currentFloor;
    this.glbGroups[fl] = wrapper;
    this.glbLoaded[fl] = true;
    this.scene.add(wrapper);

    // Hide procedural fallback for this floor now that the real .glb is mounted
    if (this.floorGroups[fl]) this.floorGroups[fl].visible = false;
    const badge = document.getElementById('twin-floor-badge');
    if (badge && fl === this.currentFloor) badge.textContent = `Actual 3D GLB · ${mergedDrawCalls} draw calls`;
    this.setFloor(this.currentFloor);
    // Bake crisp 2048x2048 shadow map ONCE for this static 3D model (zero per-frame GPU overhead!)
    this.renderer.shadowMap.autoUpdate = false;
    this.renderer.shadowMap.needsUpdate = true;
    console.log(`[3D GLB] Mounted ${sourceLabel} on Floor ${fl} (meshes=${meshCount} -> ${mergedDrawCalls}, scale=${scale.toFixed(4)})`);
    if (typeof window.toast === 'function') {
      window.toast(`Loaded Actual 3D GLB on Floor ${fl} (${sourceLabel.split('/').pop()})`, 'ok');
    }
  }

  bindGlbTools() {
    const btn = document.getElementById('twin-btn-load-glb');
    const inp = document.getElementById('twin-glb-input');
    if (btn && inp) {
      btn.addEventListener('click', () => inp.click());
      inp.addEventListener('change', (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const blobUrl = URL.createObjectURL(file);
        this.glbLoader.load(
          blobUrl,
          (gltf) => {
            this.mountGlbToFloor(this.currentFloor, gltf.scene, file.name);
            URL.revokeObjectURL(blobUrl);
          },
          undefined,
          (err) => {
            URL.revokeObjectURL(blobUrl);
            console.error('[3D GLB] Load error:', err);
            if (typeof window.toast === 'function') window.toast('Failed to load .GLB file', 'bad');
          }
        );
        inp.value = '';
      });
    }

    // Shift + Click anywhere on the 3D model to inspect exact (x, y, z) for snapping sensor pins!
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    this.canvas.addEventListener('click', (ev) => {
      if (!ev.shiftKey) return;
      const rect = this.canvas.getBoundingClientRect();
      pointer.x = ((ev.clientX - rect.left) / rect.width) * 2 - 1;
      pointer.y = -((ev.clientY - rect.top) / rect.height) * 2 + 1;
      raycaster.setFromCamera(pointer, this.camera);
      const target = this.glbGroups[this.currentFloor] || this.floorGroups[this.currentFloor];
      if (!target) return;
      const hits = raycaster.intersectObject(target, true);
      if (hits.length) {
        const pt = hits[0].point;
        const coord = `x: ${pt.x.toFixed(1)}, y: ${(pt.y + 1.8).toFixed(1)}, z: ${pt.z.toFixed(1)}`;
        console.log(`[3D Pin Coord Floor ${this.currentFloor}]`, coord);
        if (typeof window.toast === 'function') window.toast(`3D Pin Coord (${this.currentFloor}F): ${coord}`, 'info');
      }
    });
  }

  setFloor(floorNum) {
    this.currentFloor = Number(floorNum);
    [1, 2, 3].forEach((fl) => {
      const hasGlb = !!this.glbLoaded[fl];
      const isLoadingGlb = !!this.glbLoading[fl];
      if (this.glbGroups[fl]) this.glbGroups[fl].visible = hasGlb && fl === this.currentFloor;
      if (this.floorGroups[fl]) this.floorGroups[fl].visible = !hasGlb && !isLoadingGlb && fl === this.currentFloor;
    });
    if (this.glbLoaded[this.currentFloor]) {
      this.renderer.shadowMap.autoUpdate = false;
      this.renderer.shadowMap.needsUpdate = true;
    } else {
      this.renderer.shadowMap.autoUpdate = true;
    }
    this.rebuildZigbeeMeshArcs();
    this.rebuildPins();
  }

  setCameraPreset(preset) {
    this.autoOrbit = false;
    this.controls.autoRotate = false;
    const btn = document.getElementById('twin-btn-orbit');
    if (btn) btn.classList.remove('active');
    if (preset === 'top') {
      this.camera.position.set(0, 38, 0.1);
    } else if (preset === 'front') {
      this.camera.position.set(0, 13, 36);
    } else {
      this.camera.position.set(27, 24, 31);
    }
    this.controls.target.set(0, 0.4, 0);
    this.controls.update();
  }

  toggleAutoOrbit() {
    this.autoOrbit = !this.autoOrbit;
    this.controls.autoRotate = this.autoOrbit;
    return this.autoOrbit;
  }

  setLayers({ airflow, mesh }) {
    if (typeof airflow === 'boolean') this.showAirflow = airflow;
    if (typeof mesh === 'boolean') {
      this.showMesh = mesh;
      this.rebuildZigbeeMeshArcs();
    }
  }

  rebuildZigbeeMeshArcs() {
    while (this.meshArcsGroup.children.length) {
      const c = this.meshArcsGroup.children.pop();
      c.geometry?.dispose();
      c.material?.dispose();
    }
    if (!this.showMesh) return;
    const anchors = this.roomAnchors[this.currentFloor] || [];
    const hub = new THREE.Vector3(0, 1.2, 0.8);
    // Coordinator hub glowing sphere
    const hubMesh = new THREE.Mesh(
      new THREE.SphereGeometry(0.45, 16, 16),
      new THREE.MeshBasicMaterial({ color: 0xa855f7 })
    );
    hubMesh.position.copy(hub);
    this.meshArcsGroup.add(hubMesh);

    anchors.forEach((a) => {
      const mid = new THREE.Vector3((a.pos.x + hub.x) / 2, 5.2, (a.pos.z + hub.z) / 2);
      const curve = new THREE.QuadraticBezierCurve3(a.pos.clone().setY(1.2), mid, hub);
      const pts = curve.getPoints(28);
      const geo = new THREE.BufferGeometry().setFromPoints(pts);
      const mat = new THREE.LineBasicMaterial({ color: 0x38bdf8, transparent: true, opacity: 0.85 });
      this.meshArcsGroup.add(new THREE.Line(geo, mat));
    });
  }

  updateData(d) {
    this.latestData = d;
    this.rebuildPins();
  }

  rebuildPins() {
    if (!this.pinsContainer || !this.latestData || !this.latestData.rooms) return;
    const byId = Object.fromEntries(this.latestData.rooms.map((r) => [r.id, r]));
    const anchors = this.roomAnchors[this.currentFloor] || [];

    this.pinsContainer.innerHTML = anchors.map((a) => {
      const r = byId[a.id];
      if (!r) return '';
      const isCR = r.area === 'cleanroom';
      const isAlarm = r.status === 'ALARM' || r.status === 'OFFLINE';
      const isWarn = !isAlarm && (r.status === 'WARNING' || r.needsWatch);
      const dotCol = isAlarm ? '#ef4444' : isWarn ? '#f59e0b' : '#22c55e';
      const pinCls = isAlarm ? 'pin-alarm' : isWarn ? 'pin-warn' : (isCR ? 'pin-cleanroom' : 'pin-office');
      const span = Math.max(1, r.temp_high - r.temp_low);
      const posPct = r.temp == null ? 50 : Math.min(96, Math.max(4, ((r.temp - r.temp_low) / span) * 100));

      const inv = r.ahuLive?.inverterRaw;
      const ahuRunning = isCR && r.fresh && inv != null && Number(inv)>0;
      const ahuMiniHtml = isCR ? `<div class="twin-pin-ahu ${ahuRunning ? 'ahu-on' : 'ahu-off'}">
          <svg class="twin-fan-ico" viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.2">
            <circle cx="12" cy="12" r="2.2"/>
            <path d="M12 10c0-3 2-5 3.5-4s.5 4-3.5 4zm2 2c3 0 5 2 4 3.5s-4 .5-4-3.5zm-2 2c0 3-2 5-3.5 4s-.5-4 3.5-4zm-2-2c-3 0-5-2-4-3.5s4-.5 4 3.5z"/>
          </svg>
          <span>${!r.fresh ? 'DATA STALE / OFFLINE' : inv == null ? 'VFD -- · DB' : 'VFD '+inv+' · DB'}</span>
        </div>` : '';

      return `<div class="twin-pin ${pinCls}" data-room-id="${r.id}" onclick="openRoomInspector('${r.id}')" title="${r.name} · Spec ${r.temp_low}–${r.temp_high}°C · DP ${r.dewPoint ?? '--'}°C · ${r.ahu}">
        <div class="twin-pin-card">
          <div class="twin-pin-top">
            <span class="twin-pin-head">${a.label}</span>
            <span class="twin-pin-tag">${isCR ? 'CR' : 'OFC'}</span>
          </div>
          <div class="twin-pin-vals">
            <span class="twin-pin-temp">${r.temp != null ? r.temp.toFixed(1) : '--'}°C</span>
            <span class="twin-pin-rh">${r.rh != null ? r.rh.toFixed(1) : '--'}% RH</span>
          </div>
          ${ahuMiniHtml}
          <div class="twin-pin-bar-track">
            <span class="twin-pin-bar-dot" style="left:${posPct.toFixed(0)}%;background:${dotCol};color:${dotCol};"></span>
          </div>
        </div>
        <div class="twin-pin-stem"></div>
        <div class="twin-pin-anchor" style="background:${dotCol};color:${dotCol};"></div>
      </div>`;
    }).join('');
  }

  projectPins() {
    if (!this.pinsContainer) return;
    const anchors = this.roomAnchors[this.currentFloor] || [];
    const w = this.canvas.clientWidth;
    const h = this.canvas.clientHeight;
    if (w < 20 || h < 20) return;

    const proj = new THREE.Vector3();
    anchors.forEach((a) => {
      const el = this.pinsContainer.querySelector(`.twin-pin[data-room-id="${a.id}"]`);
      if (!el) return;
      proj.copy(a.pos).project(this.camera);
      if (proj.z > 1) {
        el.style.opacity = '0';
        return;
      }
      const x = (proj.x * 0.5 + 0.5) * w;
      const y = (-proj.y * 0.5 + 0.5) * h;
      el.style.opacity = '1';
      el.style.left = `${x.toFixed(1)}px`;
      el.style.top = `${y.toFixed(1)}px`;
    });
  }

  resize() {
    const parent = this.canvas.parentElement;
    if (!parent) return;
    const w = parent.clientWidth || 800;
    const h = parent.clientHeight || 450;
    if (w < 10 || h < 10) return;
    this.camera.aspect = w / h;
    // Measure actual open 3D area (between left rail, top HUD bar, right chart column, and bottom edge)
    // so the 3D building is pixel-symmetrical top/bottom and left/right at ANY resolution or zoom!
    const stageRect = parent.getBoundingClientRect();
    const rail = document.getElementById('twin-floor-rail');
    const sideCol = document.querySelector('#view-overview .twin-side-col');
    const hudTop = document.querySelector('#view-overview .twin-hud-top');

    const leftEdge = (rail && rail.offsetWidth > 0)
      ? Math.max(0, rail.getBoundingClientRect().right - stageRect.left + 8)
      : 56;
    const rightEdge = (sideCol && sideCol.offsetWidth > 0)
      ? Math.min(w, sideCol.getBoundingClientRect().left - stageRect.left - 8)
      : w - 12;
    const topEdge = (hudTop && hudTop.offsetHeight > 0)
      ? Math.max(0, hudTop.getBoundingClientRect().bottom - stageRect.top + 8)
      : 148;
    const bottomEdge = h - 12;

    const openCenterX = (leftEdge + rightEdge) / 2;
    const openCenterY = (topEdge + bottomEdge) / 2;
    const offsetX = Math.round(w / 2 - openCenterX);
    const offsetY = Math.round(h / 2 - openCenterY);
    this.camera.setViewOffset(w, h, offsetX, offsetY, w, h);
    this.camera.updateProjectionMatrix();
    this.renderer.setSize(w, h, false);
  }

  animate() {
    requestAnimationFrame(() => this.animate());
    // Skip heavy rendering when tab is hidden or Digital Twin stage is not visible
    if (document.hidden) return;
    const stage = document.getElementById('stage-twin');
    if (!stage || !stage.classList.contains('active')) return;

    const dt = Math.min(0.05, this.clock.getDelta());
    const tNow = this.clock.elapsedTime;
    const isGlbFloor = !!this.glbLoaded[this.currentFloor];
    this.renderer.shadowMap.autoUpdate = !isGlbFloor;

    this.controls.update();

    if (!isGlbFloor) {
      // State-driven 3D AHU fan impellers & airflow particles (stops immediately when floor AHUs are OFF / 0 Hz!)
      const floorCR = this.latestData
        ? this.latestData.rooms.filter((r) => r.area === 'cleanroom' && Number(r.floor) === Number(this.currentFloor))
        : [];
      const runningCR = floorCR.filter((r) => r.fresh && r.ahuLive?.inverterRaw > 0);
      const anyAhuOn = runningCR.length > 0;
      const avgHz = runningCR.length > 0
        ? runningCR.reduce((s, r) => s + (r.ahuLive?.fanHz ?? 50), 0) / runningCR.length
        : 0;
      const speedMul = anyAhuOn ? Math.max(0.35, Math.min(1.4, (avgHz || 50) / 50)) : 0;
      if (anyAhuOn) {
        this.fanMeshes.forEach((f) => { f.rotation.x += dt * 7.5 * speedMul; });
      }
      this.airflowParticles.forEach((p) => {
        p.group.visible = this.showAirflow && anyAhuOn;
        if (!p.group.visible) return;
        p.t = (p.t + dt * p.speed * speedMul) % 1;
        p.mesh.position.lerpVectors(p.start, p.end, p.t);
        p.mesh.position.y += Math.sin(tNow * 3 + p.t * 8) * 0.08;
      });
      if (this.latestData && this.latestData.rooms) {
        this.latestData.rooms.forEach((r) => {
          const glow = this.alarmGlows[r.id];
          if (!glow) return;
          const isAl = r.status === 'ALARM' || r.status === 'OFFLINE';
          glow.material.opacity = isAl ? 0.25 + 0.22 * Math.sin(tNow * 5) : 0;
        });
      }
    }

    this.renderer.render(this.scene, this.camera);
    this.projectPins();
  }
}

window.initOnejectTwin3D = function () {
  if (window.__twin3d) return window.__twin3d;
  const canvas = document.getElementById('twin-3d-canvas');
  const pins = document.getElementById('twin-pins-layer');
  if (!canvas || !pins) return null;
  window.__twin3d = new OnejectTwin3D(canvas, pins);
  setTimeout(() => { if (window.__twin3d) window.__twin3d.resize(); }, 150);
  return window.__twin3d;
};

// Auto-bootstrap if Digital Twin tab is already active on page load
if (document.getElementById('stage-twin')?.classList.contains('active')) {
  const t = window.initOnejectTwin3D();
  if (t && window.STATE?.overview) t.updateData(window.STATE.overview);
}
