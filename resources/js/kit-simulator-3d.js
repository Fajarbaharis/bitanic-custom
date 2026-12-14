import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { CSS3DRenderer, CSS3DObject } from 'three/examples/jsm/renderers/CSS3DRenderer.js';

/**
 * Procedural 3D Interactive Digital Twin for Precision Agriculture Trainer Kit V1.0.
 * Renders the angled control console, 4 lower drawers, reservoir tank, pilot lamps,
 * live CSS3D Kiosk display, and clickable 3-position selector switches (AUTO / OFF / MANUAL).
 */
export function mountKitSimulator3D(containerEl, options = {}) {
    if (!containerEl) return null;

    const callbacks = {
        onSwitchToggle: options.onSwitchToggle || (() => {}),
        onEmergencyToggle: options.onEmergencyToggle || (() => {}),
        onDrawerToggle: options.onDrawerToggle || (() => {}),
        onMonitorClick: options.onMonitorClick || (() => {}),
        onHoverChange: options.onHoverChange || (() => {}),
    };

    const state = {
        slots: {
            1: { switch_mode: 'auto', is_watering: false, valve_state: 'standby', media_name: 'Media 1' },
            2: { switch_mode: 'auto', is_watering: false, valve_state: 'standby', media_name: 'Media 2' },
            3: { switch_mode: 'auto', is_watering: false, valve_state: 'standby', media_name: 'Media 3' },
        },
        deviceCode: options.deviceCode || 'BITANIC-TK-01',
        emergencyStopped: false,
        mainPumpMode: 'on', // 'm' | 'off' | 'on'
        reservoirMl: 1450,
        openDrawers: { 1: false, 2: false, 3: false, sensor: false },
    };

    // Scene, Camera, Renderer
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(0xf1f5f9);
    scene.fog = new THREE.Fog(0xf1f5f9, 5.5, 11);

    const width = containerEl.clientWidth || 800;
    const height = containerEl.clientHeight || 540;

    const camera = new THREE.PerspectiveCamera(42, width / height, 0.05, 30);
    camera.position.set(1.55, 1.55, 2.25);

    const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    renderer.setSize(width, height);
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.05;

    containerEl.innerHTML = '';
    containerEl.style.position = 'relative';
    containerEl.appendChild(renderer.domElement);

    const cssScene = new THREE.Scene();
    const cssRenderer = new CSS3DRenderer();
    cssRenderer.setSize(width, height);
    cssRenderer.domElement.style.position = 'absolute';
    cssRenderer.domElement.style.top = '0';
    cssRenderer.domElement.style.left = '0';
    cssRenderer.domElement.style.pointerEvents = 'none';
    containerEl.appendChild(cssRenderer.domElement);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.07;
    controls.target.set(0, 0.92, 0);
    controls.minDistance = 0.36;
    controls.maxDistance = 4.6;
    controls.maxPolarAngle = Math.PI / 2 - 0.03;

    // Studio Lighting
    const hemiLight = new THREE.HemisphereLight(0xffffff, 0xcbd5e1, 0.95);
    scene.add(hemiLight);

    const keyLight = new THREE.DirectionalLight(0xffffff, 1.35);
    keyLight.position.set(2.4, 3.8, 2.8);
    keyLight.castShadow = true;
    keyLight.shadow.mapSize.width = 1024;
    keyLight.shadow.mapSize.height = 1024;
    keyLight.shadow.camera.near = 0.5;
    keyLight.shadow.camera.far = 10;
    keyLight.shadow.bias = -0.0005;
    scene.add(keyLight);

    const fillLight = new THREE.DirectionalLight(0xd1fae5, 0.45);
    fillLight.position.set(-2.5, 1.8, 1.5);
    scene.add(fillLight);

    // Lab Floor & Subtle Grid
    const floor = new THREE.Mesh(
        new THREE.PlaneGeometry(14, 14),
        new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.9, metalness: 0.05 })
    );
    floor.rotation.x = -Math.PI / 2;
    floor.receiveShadow = true;
    scene.add(floor);

    const grid = new THREE.GridHelper(10, 20, 0xcbd5e1, 0xdbeafe);
    grid.position.y = 0.001;
    grid.material.opacity = 0.45;
    grid.material.transparent = true;
    scene.add(grid);

    // Helper: crisp CanvasTexture generator
    function makeLabelTexture(text, opts = {}) {
        const w = opts.width || 512;
        const h = opts.height || 128;
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');

        ctx.fillStyle = opts.bg || '#f8fafc';
        ctx.fillRect(0, 0, w, h);

        if (opts.border) {
            ctx.strokeStyle = opts.border;
            ctx.lineWidth = 4;
            ctx.strokeRect(2, 2, w - 4, h - 4);
        }

        ctx.fillStyle = opts.color || '#0f172a';
        ctx.font = opts.font || 'bold 44px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(text, w / 2, h / 2);

        const tex = new THREE.CanvasTexture(canvas);
        tex.colorSpace = THREE.SRGBColorSpace;
        tex.anisotropy = 4;
        return tex;
    }

    // Root Trainer Kit Group
    const kitGroup = new THREE.Group();
    scene.add(kitGroup);

    const darkSteelMat = new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.5, metalness: 0.45 });
    const frameMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.45, metalness: 0.5 });
    const whitePanelMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.35, metalness: 0.08 });
    const bodyGrayMat = new THREE.MeshStandardMaterial({ color: 0xdbe2ea, roughness: 0.4, metalness: 0.2 });
    const chromeMat = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.2, metalness: 0.85 });
    const knobBlackMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.4, metalness: 0.25 });

    // 1. 4 Caster Wheels
    const wheelPositions = [
        [-0.72, -0.25],
        [0.72, -0.25],
        [-0.72, 0.25],
        [0.72, 0.25],
    ];
    wheelPositions.forEach(([wx, wz]) => {
        const wheelGroup = new THREE.Group();
        const tire = new THREE.Mesh(
            new THREE.CylinderGeometry(0.045, 0.045, 0.032, 20),
            knobBlackMat
        );
        tire.rotation.z = Math.PI / 2;
        tire.position.y = 0.045;
        tire.castShadow = true;
        wheelGroup.add(tire);

        const fork = new THREE.Mesh(
            new THREE.BoxGeometry(0.042, 0.06, 0.05),
            frameMat
        );
        fork.position.y = 0.08;
        wheelGroup.add(fork);

        wheelGroup.position.set(wx, 0, wz);
        kitGroup.add(wheelGroup);
    });

    // 2. Lower Steel Cabinet & Frame
    const cabinetBox = new THREE.Mesh(new THREE.BoxGeometry(1.56, 0.56, 0.60), darkSteelMat);
    cabinetBox.position.set(0, 0.44, 0);
    cabinetBox.castShadow = true;
    cabinetBox.receiveShadow = true;
    kitGroup.add(cabinetBox);

    // 4 Corner Vertical Legs
    [[-0.75, -0.27], [0.75, -0.27], [-0.75, 0.27], [0.75, 0.27]].forEach(([lx, lz]) => {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.64, 0.06), frameMat);
        leg.position.set(lx, 0.42, lz);
        leg.castShadow = true;
        kitGroup.add(leg);
    });

    // Emerald LED Accent Bar under Console
    const accentLedMat = new THREE.MeshStandardMaterial({
        color: 0x34d399,
        emissive: 0x10b981,
        emissiveIntensity: 0.7,
        roughness: 0.2,
    });
    const lowerStrip = new THREE.Mesh(new THREE.BoxGeometry(1.58, 0.025, 0.62), accentLedMat);
    lowerStrip.position.set(0, 0.725, 0.01);
    kitGroup.add(lowerStrip);

    // 3. 4 Lower Drawers (SENSOR, MEDIA 1, MEDIA 2, MEDIA 3)
    const drawerLabels = [
        { key: 'sensor', label: 'SENSOR', x: -0.555, slot: null },
        { key: 1, label: 'MEDIA 1', x: -0.185, slot: 1 },
        { key: 2, label: 'MEDIA 2', x: 0.185, slot: 2 },
        { key: 3, label: 'MEDIA 3', x: 0.555, slot: 3 },
    ];

    const drawerMeshes = {};
    const sprayParticles = {};
    const interactiveMeshes = [];

    drawerLabels.forEach((d) => {
        const drawerGroup = new THREE.Group();
        drawerGroup.position.set(d.x, 0.44, 0.305);

        // Drawer Tray Body (visible when slid out)
        const tray = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.32, 0.26), darkSteelMat);
        tray.position.set(0, -0.02, -0.14);
        drawerGroup.add(tray);

        // Soil bed inside Media 1..3 drawers
        if (d.slot !== null) {
            const soil = new THREE.Mesh(
                new THREE.BoxGeometry(0.28, 0.08, 0.22),
                new THREE.MeshStandardMaterial({ color: 0x452b1f, roughness: 0.95 })
            );
            soil.position.set(0, -0.06, -0.14);
            drawerGroup.add(soil);

            // Stylized green sprout inside drawer
            const plantStem = new THREE.Mesh(
                new THREE.CylinderGeometry(0.012, 0.015, 0.09, 8),
                new THREE.MeshStandardMaterial({ color: 0x16a34a, roughness: 0.6 })
            );
            plantStem.position.set(0, 0.02, -0.14);
            drawerGroup.add(plantStem);

            const leafL = new THREE.Mesh(
                new THREE.SphereGeometry(0.032, 10, 8),
                new THREE.MeshStandardMaterial({ color: 0x22c55e, roughness: 0.5 })
            );
            leafL.scale.set(1.3, 0.4, 0.8);
            leafL.position.set(-0.028, 0.055, -0.14);
            drawerGroup.add(leafL);

            const leafR = leafL.clone();
            leafR.position.x = 0.028;
            drawerGroup.add(leafR);

            // Water spray droplets when watering
            const dropGroup = new THREE.Group();
            const dropMat = new THREE.MeshStandardMaterial({
                color: 0x38bdf8,
                emissive: 0x0284c7,
                emissiveIntensity: 0.6,
                transparent: true,
                opacity: 0.85,
            });
            for (let i = 0; i < 8; i++) {
                const drop = new THREE.Mesh(new THREE.SphereGeometry(0.008, 8, 8), dropMat);
                drop.position.set((Math.random() - 0.5) * 0.18, 0.02 + Math.random() * 0.11, -0.14 + (Math.random() - 0.5) * 0.12);
                drop.userData.baseY = drop.position.y;
                drop.userData.phase = i * 0.7;
                dropGroup.add(drop);
            }
            dropGroup.visible = false;
            drawerGroup.add(dropGroup);
            sprayParticles[d.slot] = dropGroup;
        }

        // Drawer Front Face
        const faceTex = makeLabelTexture(d.label, {
            width: 384,
            height: 256,
            bg: '#e2e8f0',
            color: '#0f172a',
            border: '#cbd5e1',
            font: 'bold 42px Inter, sans-serif',
        });
        const frontFace = new THREE.Mesh(
            new THREE.BoxGeometry(0.34, 0.38, 0.025),
            [
                bodyGrayMat, bodyGrayMat, bodyGrayMat, bodyGrayMat,
                new THREE.MeshStandardMaterial({ map: faceTex, roughness: 0.35 }),
                bodyGrayMat,
            ]
        );
        frontFace.castShadow = true;
        frontFace.userData = {
            interactType: 'drawer',
            drawerKey: d.key,
            tooltip: `Klik untuk buka/tutup laci ${d.label}`,
        };
        interactiveMeshes.push(frontFace);
        drawerGroup.add(frontFace);

        // Metallic Handle
        const handleBar = new THREE.Mesh(new THREE.CylinderGeometry(0.008, 0.008, 0.13, 12), chromeMat);
        handleBar.rotation.z = Math.PI / 2;
        handleBar.position.set(0, -0.075, 0.032);
        drawerGroup.add(handleBar);

        [-0.055, 0.055].forEach((hx) => {
            const post = new THREE.Mesh(new THREE.CylinderGeometry(0.006, 0.006, 0.025, 8), chromeMat);
            post.rotation.x = Math.PI / 2;
            post.position.set(hx, -0.075, 0.02);
            drawerGroup.add(post);
        });

        kitGroup.add(drawerGroup);
        drawerMeshes[d.key] = drawerGroup;
    });

    // 4. Upper Slanted Console Group
    const consolePivot = new THREE.Group();
    consolePivot.position.set(0, 1.15, -0.03);
    consolePivot.rotation.x = -0.28; // ~16 deg upward tilt like physical kit
    kitGroup.add(consolePivot);

    // Console Enclosure Back & Sides
    const consoleShell = new THREE.Mesh(new THREE.BoxGeometry(1.62, 0.88, 0.30), bodyGrayMat);
    consoleShell.position.set(0, 0, -0.15);
    consoleShell.castShadow = true;
    consoleShell.receiveShadow = true;
    consolePivot.add(consoleShell);

    // Top Curved Canopy Hood + LED Strip
    const topHood = new THREE.Mesh(new THREE.BoxGeometry(1.64, 0.07, 0.33), bodyGrayMat);
    topHood.position.set(0, 0.45, -0.14);
    consolePivot.add(topHood);

    const topLedStrip = new THREE.Mesh(new THREE.BoxGeometry(1.58, 0.014, 0.02), accentLedMat);
    topLedStrip.position.set(0, 0.415, 0.02);
    consolePivot.add(topLedStrip);

    // Front White Acrylic Faceplate
    const faceplate = new THREE.Mesh(new THREE.BoxGeometry(1.56, 0.82, 0.018), whitePanelMat);
    faceplate.position.set(0, 0, 0.002);
    faceplate.receiveShadow = true;
    consolePivot.add(faceplate);

    // Header Title Banner ("PRECISION AGRICULTURE TRAINER KIT V1.0")
    const titlePlane = new THREE.Mesh(
        new THREE.PlaneGeometry(1.26, 0.075),
        new THREE.MeshBasicMaterial({
            map: makeLabelTexture('PRECISION AGRICULTURE TRAINER KIT V1.0', {
                width: 1024,
                height: 76,
                bg: '#f8fafc',
                color: '#0f172a',
                font: 'bold 34px Inter, sans-serif',
            }),
        })
    );
    titlePlane.position.set(0, 0.355, 0.013);
    consolePivot.add(titlePlane);

    // 5. Left Controls: EMERGENCY STOP, MCB, AV METER, LCD, SOIL SENSOR
    const eStopGroup = new THREE.Group();
    eStopGroup.position.set(-0.62, 0.21, 0.015);
    const eStopCollar = new THREE.Mesh(
        new THREE.CylinderGeometry(0.044, 0.048, 0.014, 24),
        new THREE.MeshStandardMaterial({ color: 0xfacc15, roughness: 0.35 })
    );
    eStopCollar.rotation.x = Math.PI / 2;
    eStopGroup.add(eStopCollar);

    const eStopCap = new THREE.Mesh(
        new THREE.CylinderGeometry(0.036, 0.032, 0.038, 24),
        new THREE.MeshStandardMaterial({ color: 0xdc2626, roughness: 0.3, metalness: 0.1 })
    );
    eStopCap.rotation.x = Math.PI / 2;
    eStopCap.position.z = 0.024;
    eStopCap.userData = {
        interactType: 'estop',
        tooltip: 'Klik untuk tekan/lepas Emergency Stop',
    };
    interactiveMeshes.push(eStopCap);
    eStopGroup.add(eStopCap);

    const eStopLabel = new THREE.Mesh(
        new THREE.PlaneGeometry(0.16, 0.03),
        new THREE.MeshBasicMaterial({
            map: makeLabelTexture('EMERGENCY STOP', { width: 256, height: 48, bg: '#f8fafc', color: '#0f172a', font: 'bold 22px Inter, sans-serif' }),
        })
    );
    eStopLabel.position.set(0, 0.062, 0.0);
    eStopGroup.add(eStopLabel);
    consolePivot.add(eStopGroup);

    // MCB
    const mcbGroup = new THREE.Group();
    mcbGroup.position.set(-0.62, 0.04, 0.018);
    const mcbRedPlate = new THREE.Mesh(
        new THREE.BoxGeometry(0.068, 0.115, 0.008),
        new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.4 })
    );
    mcbGroup.add(mcbRedPlate);
    const mcbBody = new THREE.Mesh(new THREE.BoxGeometry(0.052, 0.09, 0.028), whitePanelMat);
    mcbBody.position.z = 0.012;
    mcbGroup.add(mcbBody);
    const mcbSwitch = new THREE.Mesh(
        new THREE.BoxGeometry(0.026, 0.018, 0.02),
        new THREE.MeshStandardMaterial({ color: 0xea580c, roughness: 0.35 })
    );
    mcbSwitch.position.set(0, 0.008, 0.03);
    mcbGroup.add(mcbSwitch);
    const mcbLabel = new THREE.Mesh(
        new THREE.PlaneGeometry(0.09, 0.026),
        new THREE.MeshBasicMaterial({
            map: makeLabelTexture('MCB', { width: 128, height: 40, bg: '#f8fafc', color: '#0f172a', font: 'bold 26px Inter, sans-serif' }),
        })
    );
    mcbLabel.position.set(0, 0.072, -0.004);
    mcbGroup.add(mcbLabel);
    consolePivot.add(mcbGroup);

    // AV METER (Dynamic Canvas)
    const avCanvas = document.createElement('canvas');
    avCanvas.width = 160;
    avCanvas.height = 160;
    const avCtx = avCanvas.getContext('2d');
    const avTex = new THREE.CanvasTexture(avCanvas);
    avTex.colorSpace = THREE.SRGBColorSpace;

    const avBezel = new THREE.Mesh(new THREE.BoxGeometry(0.078, 0.078, 0.016), knobBlackMat);
    avBezel.position.set(-0.46, 0.21, 0.014);
    consolePivot.add(avBezel);
    const avScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.064, 0.064), new THREE.MeshBasicMaterial({ map: avTex }));
    avScreen.position.set(-0.46, 0.21, 0.023);
    consolePivot.add(avScreen);

    // LCD Module (Dynamic Canvas)
    const lcdCanvas = document.createElement('canvas');
    lcdCanvas.width = 256;
    lcdCanvas.height = 96;
    const lcdCtx = lcdCanvas.getContext('2d');
    const lcdTex = new THREE.CanvasTexture(lcdCanvas);
    lcdTex.colorSpace = THREE.SRGBColorSpace;

    const lcdFrame = new THREE.Mesh(
        new THREE.BoxGeometry(0.145, 0.064, 0.015),
        new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.4 })
    );
    lcdFrame.position.set(-0.40, 0.08, 0.014);
    consolePivot.add(lcdFrame);
    const lcdScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.125, 0.044), new THREE.MeshBasicMaterial({ map: lcdTex }));
    lcdScreen.position.set(-0.40, 0.08, 0.023);
    consolePivot.add(lcdScreen);

    // SOIL SENSOR Port
    const sensorPort = new THREE.Mesh(new THREE.BoxGeometry(0.052, 0.052, 0.016), knobBlackMat);
    sensorPort.position.set(-0.45, -0.22, 0.014);
    consolePivot.add(sensorPort);
    const sensorSocket = new THREE.Mesh(new THREE.CylinderGeometry(0.016, 0.016, 0.02, 16), chromeMat);
    sensorSocket.rotation.x = Math.PI / 2;
    sensorSocket.position.set(-0.45, -0.22, 0.022);
    consolePivot.add(sensorSocket);

    // 6. Central DISPLAY Tablet (Red Bezel + Dynamic Status Canvas)
    const displayCanvas = document.createElement('canvas');
    displayCanvas.width = 640;
    displayCanvas.height = 420;
    const displayCtx = displayCanvas.getContext('2d');
    const displayTex = new THREE.CanvasTexture(displayCanvas);
    displayTex.colorSpace = THREE.SRGBColorSpace;

    const tabletBezel = new THREE.Mesh(
        new THREE.BoxGeometry(0.46, 0.31, 0.022),
        new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.35 })
    );
    tabletBezel.position.set(-0.02, 0.14, 0.016);
    tabletBezel.castShadow = true;
    consolePivot.add(tabletBezel);

    const tabletScreen = new THREE.Mesh(
        new THREE.PlaneGeometry(0.40, 0.255),
        new THREE.MeshBasicMaterial({ map: displayTex })
    );
    tabletScreen.position.set(-0.02, 0.14, 0.028);
    tabletScreen.userData = {
        interactType: 'monitor',
        tooltip: 'Klik layar monitor untuk membuka Mode Kiosk Live',
    };
    interactiveMeshes.push(tabletScreen);
    consolePivot.add(tabletScreen);

    // Live CSS3D Kiosk iframe embedded inside the red monitor bezel
    let kioskIframe = null;
    let cssScreenObj = null;
    const KIOSK_CSS_W = 1280;
    const KIOSK_CSS_H = 816; // Matches 0.40 x 0.255 aspect ratio
    if (options.kioskUrl) {
        kioskIframe = document.createElement('iframe');
        kioskIframe.src = options.kioskUrl;
        kioskIframe.title = 'Mode Kiosk Live 3D';
        kioskIframe.style.width = `${KIOSK_CSS_W}px`;
        kioskIframe.style.height = `${KIOSK_CSS_H}px`;
        kioskIframe.style.border = '0';
        kioskIframe.style.background = '#f8fafc';
        kioskIframe.style.pointerEvents = 'none';
        kioskIframe.style.borderRadius = '4px';
        kioskIframe.style.backfaceVisibility = 'hidden';

        cssScreenObj = new CSS3DObject(kioskIframe);
        const cssScale = 0.40 / KIOSK_CSS_W;
        cssScreenObj.scale.set(cssScale, cssScale, cssScale);
        cssScene.add(cssScreenObj);
    }

    // 7. MAIN CONTROL PUMP (Right Top)
    const mainCtrlLabel = new THREE.Mesh(
        new THREE.PlaneGeometry(0.24, 0.032),
        new THREE.MeshBasicMaterial({
            map: makeLabelTexture('MAIN CONTROL PUMP', { width: 320, height: 44, bg: '#f8fafc', color: '#0f172a', font: 'bold 22px Inter, sans-serif' }),
        })
    );
    mainCtrlLabel.position.set(0.32, 0.275, 0.013);
    consolePivot.add(mainCtrlLabel);

    const powerLampMat = new THREE.MeshStandardMaterial({
        color: 0xfef08a,
        emissive: 0xf59e0b,
        emissiveIntensity: 1.5,
        roughness: 0.2,
    });
    const powerLamp = new THREE.Mesh(new THREE.SphereGeometry(0.021, 18, 18), powerLampMat);
    powerLamp.position.set(0.275, 0.215, 0.016);
    consolePivot.add(powerLamp);

    const mainPumpLampMat = new THREE.MeshStandardMaterial({
        color: 0x166534,
        emissive: 0x22c55e,
        emissiveIntensity: 0.1,
        roughness: 0.2,
    });
    const mainPumpLamp = new THREE.Mesh(new THREE.SphereGeometry(0.021, 18, 18), mainPumpLampMat);
    mainPumpLamp.position.set(0.365, 0.215, 0.016);
    consolePivot.add(mainPumpLamp);

    // Main Control Pump Knob
    const mainPumpKnobGroup = new THREE.Group();
    mainPumpKnobGroup.position.set(0.32, 0.10, 0.015);
    const mainKnobBase = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.024, 0.018, 20), knobBlackMat);
    mainKnobBase.rotation.x = Math.PI / 2;
    mainPumpKnobGroup.add(mainKnobBase);
    const mainKnobBar = new THREE.Mesh(new THREE.BoxGeometry(0.012, 0.044, 0.024), knobBlackMat);
    mainKnobBar.position.z = 0.016;
    mainPumpKnobGroup.add(mainKnobBar);
    mainPumpKnobGroup.rotation.z = -0.55; // 'ON'
    consolePivot.add(mainPumpKnobGroup);

    // 8. Transparent RESERVOIR 2000 ml Tank + Water Mesh + Tubing
    const reservoirGroup = new THREE.Group();
    reservoirGroup.position.set(0.60, 0.02, 0.11);

    const glassMat = new THREE.MeshPhysicalMaterial({
        color: 0xe0f2fe,
        transparent: true,
        opacity: 0.32,
        roughness: 0.12,
        metalness: 0.05,
        depthWrite: false,
    });
    const tankShell = new THREE.Mesh(new THREE.BoxGeometry(0.21, 0.46, 0.15), glassMat);
    tankShell.castShadow = true;
    reservoirGroup.add(tankShell);

    const tankCap = new THREE.Mesh(new THREE.BoxGeometry(0.225, 0.025, 0.165), whitePanelMat);
    tankCap.position.y = 0.24;
    reservoirGroup.add(tankCap);

    const tankBase = new THREE.Mesh(new THREE.BoxGeometry(0.225, 0.025, 0.165), whitePanelMat);
    tankBase.position.y = -0.24;
    reservoirGroup.add(tankBase);

    // Graduated scale decal on front of reservoir
    const scaleCanvas = document.createElement('canvas');
    scaleCanvas.width = 256;
    scaleCanvas.height = 512;
    const sCtx = scaleCanvas.getContext('2d');
    sCtx.clearRect(0, 0, 256, 512);
    sCtx.fillStyle = '#0f172a';
    sCtx.font = 'bold 26px Inter, sans-serif';
    sCtx.textAlign = 'center';
    sCtx.fillText('RESERVOIR', 128, 36);
    sCtx.strokeStyle = '#1e293b';
    sCtx.lineWidth = 3;
    sCtx.font = 'bold 18px JetBrains Mono, monospace';
    sCtx.textAlign = 'left';
    for (let ml = 200; ml <= 2000; ml += 100) {
        const y = 470 - ((ml - 200) / 1800) * 390;
        const isMajor = ml % 500 === 0 || ml === 2000;
        sCtx.beginPath();
        sCtx.moveTo(85, y);
        sCtx.lineTo(isMajor ? 145 : 120, y);
        sCtx.stroke();
        if (ml % 200 === 0) {
            sCtx.fillText(`${ml} ml`, 150, y + 6);
        }
    }
    const scaleTex = new THREE.CanvasTexture(scaleCanvas);
    scaleTex.colorSpace = THREE.SRGBColorSpace;
    const scalePlane = new THREE.Mesh(
        new THREE.PlaneGeometry(0.20, 0.44),
        new THREE.MeshBasicMaterial({ map: scaleTex, transparent: true })
    );
    scalePlane.position.z = 0.077;
    reservoirGroup.add(scalePlane);

    // Water volume inside tank
    const waterGeo = new THREE.BoxGeometry(0.185, 0.40, 0.125);
    const waterMat = new THREE.MeshStandardMaterial({
        color: 0x38bdf8,
        emissive: 0x0284c7,
        emissiveIntensity: 0.18,
        transparent: true,
        opacity: 0.68,
        roughness: 0.15,
    });
    const waterMesh = new THREE.Mesh(waterGeo, waterMat);
    waterMesh.position.y = -0.20;
    reservoirGroup.add(waterMesh);

    // Black water hose curving out of top cap into cabinet
    const hoseCurve = new THREE.CatmullRomCurve3([
        new THREE.Vector3(0.02, 0.25, 0.0),
        new THREE.Vector3(0.07, 0.34, 0.02),
        new THREE.Vector3(0.14, 0.10, -0.02),
        new THREE.Vector3(0.13, -0.35, -0.08),
    ]);
    const hoseMesh = new THREE.Mesh(
        new THREE.TubeGeometry(hoseCurve, 24, 0.008, 8, false),
        knobBlackMat
    );
    reservoirGroup.add(hoseMesh);
    // Disembunyikan sementara: pada revisi hardware terbaru tangki reservoir berada tertutup di bagian bawah.
    reservoirGroup.visible = false;
    consolePivot.add(reservoirGroup);

    // 9. 3 Media Control Units (SIMULASI MEDIA 1, 2, 3)
    const switchControls = {};
    const mediaXPositions = { 1: -0.34, 2: 0.0, 3: 0.34 };

    [1, 2, 3].forEach((slot) => {
        const x = mediaXPositions[slot];
        const unit = new THREE.Group();
        unit.position.set(x, -0.17, 0.013);

        // Header & Sub-labels
        const unitLabel = new THREE.Mesh(
            new THREE.PlaneGeometry(0.26, 0.045),
            new THREE.MeshBasicMaterial({
                map: makeLabelTexture(`SIMULASI MEDIA ${slot}`, {
                    width: 320,
                    height: 56,
                    bg: '#f8fafc',
                    color: '#0f172a',
                    font: 'bold 26px Inter, sans-serif',
                }),
            })
        );
        unitLabel.position.set(0, 0.095, 0.0);
        unit.add(unitLabel);

        const autoLbl = new THREE.Mesh(
            new THREE.PlaneGeometry(0.09, 0.024),
            new THREE.MeshBasicMaterial({
                map: makeLabelTexture('AUTO', { width: 128, height: 36, bg: '#f8fafc', color: '#0f172a', font: 'bold 22px Inter, sans-serif' }),
            })
        );
        autoLbl.position.set(-0.048, 0.055, 0);
        unit.add(autoLbl);

        const manLbl = new THREE.Mesh(
            new THREE.PlaneGeometry(0.09, 0.024),
            new THREE.MeshBasicMaterial({
                map: makeLabelTexture('MANUAL', { width: 140, height: 36, bg: '#f8fafc', color: '#0f172a', font: 'bold 20px Inter, sans-serif' }),
            })
        );
        manLbl.position.set(0.048, 0.055, 0);
        unit.add(manLbl);

        const posLbl = new THREE.Mesh(
            new THREE.PlaneGeometry(0.16, 0.026),
            new THREE.MeshBasicMaterial({
                map: makeLabelTexture('A     OFF     M', { width: 220, height: 36, bg: '#f8fafc', color: '#0f172a', font: 'bold 22px Inter, sans-serif' }),
            })
        );
        posLbl.position.set(0, -0.028, 0);
        unit.add(posLbl);

        // AUTO Green LED Dome
        const autoLedMat = new THREE.MeshStandardMaterial({
            color: 0x166534,
            emissive: 0x22c55e,
            emissiveIntensity: 0.1,
            roughness: 0.2,
        });
        const autoLed = new THREE.Mesh(new THREE.SphereGeometry(0.021, 18, 18), autoLedMat);
        autoLed.position.set(-0.048, 0.018, 0.005);
        unit.add(autoLed);

        // MANUAL Green/Amber LED Dome
        const manualLedMat = new THREE.MeshStandardMaterial({
            color: 0x166534,
            emissive: 0x22c55e,
            emissiveIntensity: 0.1,
            roughness: 0.2,
        });
        const manualLed = new THREE.Mesh(new THREE.SphereGeometry(0.021, 18, 18), manualLedMat);
        manualLed.position.set(0.048, 0.018, 0.005);
        unit.add(manualLed);

        // Interactive 3-Position Rotary Knob (A / OFF / M)
        const knobGroup = new THREE.Group();
        knobGroup.position.set(0, -0.078, 0.005);

        const knobCylinder = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.027, 0.018, 22), knobBlackMat);
        knobCylinder.rotation.x = Math.PI / 2;
        knobCylinder.userData = {
            interactType: 'switch',
            slot,
            tooltip: `Klik untuk putar saklar Media ${slot} (AUTO / OFF / MANUAL)`,
        };
        interactiveMeshes.push(knobCylinder);
        knobGroup.add(knobCylinder);

        const knobPointer = new THREE.Mesh(new THREE.BoxGeometry(0.012, 0.046, 0.024), knobBlackMat);
        knobPointer.position.z = 0.016;
        knobPointer.userData = {
            interactType: 'switch',
            slot,
            tooltip: `Klik untuk putar saklar Media ${slot} (AUTO / OFF / MANUAL)`,
        };
        interactiveMeshes.push(knobPointer);
        knobGroup.add(knobPointer);

        // White indicator stripe on top of knob bar
        const knobStripe = new THREE.Mesh(
            new THREE.BoxGeometry(0.004, 0.022, 0.002),
            new THREE.MeshBasicMaterial({ color: 0xf8fafc })
        );
        knobStripe.position.set(0, 0.011, 0.029);
        knobGroup.add(knobStripe);

        unit.add(knobGroup);
        consolePivot.add(unit);

        switchControls[slot] = {
            knobGroup,
            autoLedMat,
            manualLedMat,
            currentAngle: 0.66, // +38 deg = Left ('A' / AUTO)
            targetAngle: 0.66,
        };
    });

    // Dynamic Canvas Drawing Functions
    function redrawAvMeter() {
        const powered = !state.emergencyStopped;
        avCtx.fillStyle = '#020617';
        avCtx.fillRect(0, 0, 160, 160);
        avCtx.strokeStyle = '#1e293b';
        avCtx.lineWidth = 6;
        avCtx.strokeRect(3, 3, 154, 154);

        const anyWatering = isAnyDrawerWatering();
        avCtx.fillStyle = powered ? '#38bdf8' : '#475569';
        avCtx.font = 'bold 34px JetBrains Mono, monospace';
        avCtx.textAlign = 'center';
        avCtx.fillText(powered ? '220 V' : '000 V', 80, 48);
        avCtx.fillText(powered ? (anyWatering ? '1.2 A' : '0.4 A') : '0.0 A', 80, 92);
        avCtx.fillText(powered ? '50.0Hz' : '--.-Hz', 80, 134);
        avTex.needsUpdate = true;
    }

    function redrawLcd() {
        const powered = !state.emergencyStopped;
        lcdCtx.fillStyle = powered ? '#eab308' : '#334155';
        lcdCtx.fillRect(0, 0, 256, 96);
        lcdCtx.fillStyle = powered ? '#1e293b' : '#94a3b8';
        lcdCtx.font = 'bold 24px JetBrains Mono, monospace';
        lcdCtx.textAlign = 'left';
        if (!powered) {
            lcdCtx.fillText('EMERGENCY STOP', 16, 40);
            lcdCtx.fillText('SYSTEM HALTED', 16, 72);
        } else {
            const activeSlots = [1, 2, 3].filter((s) => isSlotWateringEffectively(s));
            lcdCtx.fillText(activeSlots.length ? `PUMP ON: M${activeSlots.join(',')}` : 'BITANIC KIT V1', 16, 40);
            lcdCtx.fillText(`RES: ${Math.round(state.reservoirMl)} ml`, 16, 72);
        }
        lcdTex.needsUpdate = true;
    }

    function redrawDisplayScreen() {
        const w = 640;
        const h = 420;
        displayCtx.fillStyle = '#0f172a';
        displayCtx.fillRect(0, 0, w, h);

        // Top Bar
        displayCtx.fillStyle = '#0c3c26';
        displayCtx.fillRect(0, 0, w, 58);
        displayCtx.fillStyle = '#ffffff';
        displayCtx.font = 'bold 22px Inter, sans-serif';
        displayCtx.textAlign = 'left';
        displayCtx.fillText(`BITANIC HMI · ${state.deviceCode}`, 20, 36);

        displayCtx.textAlign = 'right';
        displayCtx.fillStyle = state.emergencyStopped ? '#fca5a5' : '#86efac';
        displayCtx.font = 'bold 18px JetBrains Mono, monospace';
        displayCtx.fillText(state.emergencyStopped ? 'E-STOP ACTIVE' : 'SIMULASI AKTIF', w - 20, 36);

        // 3 Drawer Cards on HMI Tablet
        [1, 2, 3].forEach((slot, idx) => {
            const cardX = 20 + idx * 204;
            const cardY = 80;
            const cardW = 188;
            const cardH = 220;
            const s = state.slots[slot] || {};
            const mode = (s.switch_mode || 'auto').toUpperCase();
            const watering = isSlotWateringEffectively(slot);

            displayCtx.fillStyle = '#1e293b';
            displayCtx.fillRect(cardX, cardY, cardW, cardH);
            displayCtx.strokeStyle = watering ? '#22c55e' : '#334155';
            displayCtx.lineWidth = watering ? 4 : 2;
            displayCtx.strokeRect(cardX, cardY, cardW, cardH);

            displayCtx.fillStyle = '#94a3b8';
            displayCtx.font = 'bold 18px Inter, sans-serif';
            displayCtx.textAlign = 'left';
            displayCtx.fillText(`MEDIA ${slot}`, cardX + 16, cardY + 34);

            displayCtx.fillStyle = mode === 'AUTO' ? '#4ade80' : (mode === 'MANUAL' ? '#fbbf24' : '#cbd5e1');
            displayCtx.font = 'bold 22px JetBrains Mono, monospace';
            displayCtx.fillText(mode, cardX + 16, cardY + 80);

            displayCtx.fillStyle = watering ? '#38bdf8' : '#64748b';
            displayCtx.font = 'bold 18px Inter, sans-serif';
            displayCtx.fillText(watering ? 'MENYIRAM' : 'STANDBY', cardX + 16, cardY + 132);

            displayCtx.fillStyle = '#cbd5e1';
            displayCtx.font = '15px Inter, sans-serif';
            displayCtx.fillText((s.media_name || `Laci ${slot}`).slice(0, 18), cardX + 16, cardY + 185);
        });

        // Footer Reservoir Bar
        displayCtx.fillStyle = '#1e293b';
        displayCtx.fillRect(20, 322, 600, 74);
        displayCtx.fillStyle = '#cbd5e1';
        displayCtx.font = 'bold 18px Inter, sans-serif';
        displayCtx.textAlign = 'left';
        displayCtx.fillText('LEVEL RESERVOIR AIR', 36, 355);

        displayCtx.textAlign = 'right';
        displayCtx.fillStyle = '#38bdf8';
        displayCtx.font = 'bold 24px JetBrains Mono, monospace';
        displayCtx.fillText(`${Math.round(state.reservoirMl)} / 2000 ml`, 604, 356);

        displayCtx.fillStyle = '#0f172a';
        displayCtx.fillRect(36, 370, 568, 14);
        displayCtx.fillStyle = state.reservoirMl > 300 ? '#38bdf8' : '#f43f5e';
        displayCtx.fillRect(36, 370, 568 * Math.max(0, Math.min(1, state.reservoirMl / 2000)), 14);

        displayTex.needsUpdate = true;
    }

    function isSlotWateringEffectively(slot) {
        if (state.emergencyStopped || state.reservoirMl <= 0) return false;
        const s = state.slots[slot];
        if (!s) return false;
        // Hardware MANUAL switch physically turns on the solenoid on the table!
        if (s.switch_mode === 'manual') return true;
        if (s.switch_mode === 'auto' && s.is_watering) return true;
        return false;
    }

    function isAnyDrawerWatering() {
        return [1, 2, 3].some((s) => isSlotWateringEffectively(s));
    }

    function syncVisuals() {
        const powered = !state.emergencyStopped;
        powerLampMat.emissiveIntensity = powered ? 1.6 : 0.05;
        mainPumpLampMat.emissiveIntensity = powered && isAnyDrawerWatering() ? 2.2 : 0.08;

        [1, 2, 3].forEach((slot) => {
            const s = state.slots[slot];
            const ctrl = switchControls[slot];
            if (!s || !ctrl) return;

            if (s.switch_mode === 'auto') {
                ctrl.targetAngle = 0.66; // Left = 'A'
                ctrl.autoLedMat.emissiveIntensity = powered ? (s.is_watering ? 2.4 : 1.1) : 0.05;
                ctrl.manualLedMat.emissiveIntensity = 0.05;
            } else if (s.switch_mode === 'manual') {
                ctrl.targetAngle = -0.66; // Right = 'M'
                ctrl.autoLedMat.emissiveIntensity = 0.05;
                ctrl.manualLedMat.emissiveIntensity = powered ? 2.2 : 0.05;
            } else {
                ctrl.targetAngle = 0; // Center = 'OFF'
                ctrl.autoLedMat.emissiveIntensity = 0.05;
                ctrl.manualLedMat.emissiveIntensity = 0.05;
            }

            if (sprayParticles[slot]) {
                sprayParticles[slot].visible = isSlotWateringEffectively(slot);
            }
        });

        redrawAvMeter();
        redrawLcd();
        redrawDisplayScreen();
    }

    // Raycasting for Click & Hover
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let pointerDownPos = { x: 0, y: 0 };

    function getHit(clientX, clientY) {
        const rect = renderer.domElement.getBoundingClientRect();
        pointer.x = ((clientX - rect.left) / rect.width) * 2 - 1;
        pointer.y = -((clientY - rect.top) / rect.height) * 2 + 1;
        raycaster.setFromCamera(pointer, camera);
        const hits = raycaster.intersectObjects(interactiveMeshes, false);
        return hits.length ? hits[0].object : null;
    }

    function onPointerDown(e) {
        pointerDownPos = { x: e.clientX, y: e.clientY };
    }

    function onPointerUp(e) {
        const dx = e.clientX - pointerDownPos.x;
        const dy = e.clientY - pointerDownPos.y;
        if (Math.hypot(dx, dy) > 6) return; // Ignore orbit drags

        const hit = getHit(e.clientX, e.clientY);
        if (!hit) return;

        const data = hit.userData || {};
        if (data.interactType === 'switch' && data.slot) {
            callbacks.onSwitchToggle(data.slot);
        } else if (data.interactType === 'estop') {
            callbacks.onEmergencyToggle();
        } else if (data.interactType === 'monitor') {
            if (typeof callbacks.onMonitorClick === 'function') {
                callbacks.onMonitorClick();
            }
        } else if (data.interactType === 'drawer' && data.drawerKey !== undefined) {
            state.openDrawers[data.drawerKey] = !state.openDrawers[data.drawerKey];
            callbacks.onDrawerToggle(data.drawerKey, state.openDrawers[data.drawerKey]);
        }
    }

    function onPointerMove(e) {
        const hit = getHit(e.clientX, e.clientY);
        renderer.domElement.style.cursor = hit ? 'pointer' : 'grab';
        callbacks.onHoverChange(hit?.userData?.tooltip || '');
    }

    renderer.domElement.addEventListener('pointerdown', onPointerDown);
    renderer.domElement.addEventListener('pointerup', onPointerUp);
    renderer.domElement.addEventListener('pointermove', onPointerMove);

    // Camera Presets (Smooth animation)
    let camAnim = null;
    function setCameraPreset(preset) {
        const presets = {
            overview: { pos: [1.55, 1.55, 2.25], target: [0, 0.92, 0] },
            panel: { pos: [0, 1.48, 1.38], target: [0, 1.12, -0.02] },
            monitor: { pos: [-0.02, 1.31, 0.44], target: [-0.02, 1.29, -0.01] },
            reservoir: { pos: [1.35, 1.35, 1.05], target: [0.55, 1.12, 0.08] },
            drawers: { pos: [0.35, 0.65, 1.55], target: [0, 0.44, 0.15] },
        };
        const p = presets[preset] || presets.overview;
        camAnim = {
            startPos: camera.position.clone(),
            endPos: new THREE.Vector3(...p.pos),
            startTarget: controls.target.clone(),
            endTarget: new THREE.Vector3(...p.target),
            progress: 0,
        };
    }

    // Resize Observer
    const resizeObserver = new ResizeObserver(() => {
        const w = containerEl.clientWidth;
        const h = containerEl.clientHeight;
        if (!w || !h) return;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
        cssRenderer.setSize(w, h);
    });
    resizeObserver.observe(containerEl);

    const tmpScreenPos = new THREE.Vector3();
    const tmpScreenQuat = new THREE.Quaternion();
    const tmpScreenNormal = new THREE.Vector3();
    const tmpToCam = new THREE.Vector3();

    // Animation Loop
    let rafId = null;
    let lastTime = performance.now();
    let reservoirTimer = 0;

    function animate(now) {
        rafId = requestAnimationFrame(animate);
        const dt = Math.min(0.05, (now - lastTime) / 1000);
        lastTime = now;

        // Smooth camera preset transition
        if (camAnim) {
            camAnim.progress = Math.min(1, camAnim.progress + dt * 3.2);
            const t = 1 - Math.pow(1 - camAnim.progress, 3);
            camera.position.lerpVectors(camAnim.startPos, camAnim.endPos, t);
            controls.target.lerpVectors(camAnim.startTarget, camAnim.endTarget, t);
            if (camAnim.progress >= 1) camAnim = null;
        }

        // Smooth switch knob rotation
        [1, 2, 3].forEach((slot) => {
            const ctrl = switchControls[slot];
            ctrl.currentAngle += (ctrl.targetAngle - ctrl.currentAngle) * Math.min(1, dt * 14);
            ctrl.knobGroup.rotation.z = ctrl.currentAngle;
        });

        // Smooth Emergency Stop press height
        const targetEStopZ = state.emergencyStopped ? 0.012 : 0.024;
        eStopCap.position.z += (targetEStopZ - eStopCap.position.z) * Math.min(1, dt * 15);

        // Smooth drawer sliding (opened manually or slightly popped out if watering)
        drawerLabels.forEach((d) => {
            const mesh = drawerMeshes[d.key];
            const isManualOpen = Boolean(state.openDrawers[d.key]);
            const isWateringDrawer = d.slot !== null && isSlotWateringEffectively(d.slot);
            const targetZ = isManualOpen ? 0.49 : (isWateringDrawer ? 0.44 : 0.305);
            mesh.position.z += (targetZ - mesh.position.z) * Math.min(1, dt * 8);

            if (d.slot !== null && sprayParticles[d.slot] && sprayParticles[d.slot].visible) {
                sprayParticles[d.slot].children.forEach((drop) => {
                    const phase = (now * 0.004 + drop.userData.phase) % 1;
                    drop.position.y = 0.13 - phase * 0.12;
                });
            }
        });

        // Drain reservoir visually when any drawer is watering
        if (isAnyDrawerWatering() && state.reservoirMl > 0) {
            state.reservoirMl = Math.max(0, state.reservoirMl - dt * 16);
            reservoirTimer += dt;
            if (reservoirTimer >= 0.4) {
                reservoirTimer = 0;
                redrawLcd();
                redrawDisplayScreen();
            }
        }

        const ratio = Math.max(0.02, Math.min(1, state.reservoirMl / 2000));
        waterMesh.scale.y = ratio;
        waterMesh.position.y = -0.20 + (0.40 * ratio) / 2;

        controls.update();
        renderer.render(scene, camera);

        if (cssScreenObj && kioskIframe) {
            tabletScreen.updateWorldMatrix(true, false);
            tabletScreen.getWorldPosition(tmpScreenPos);
            tabletScreen.getWorldQuaternion(tmpScreenQuat);
            tmpScreenNormal.set(0, 0, 1).applyQuaternion(tmpScreenQuat).normalize();
            cssScreenObj.position.copy(tmpScreenPos).addScaledVector(tmpScreenNormal, 0.002);
            cssScreenObj.quaternion.copy(tmpScreenQuat);

            tmpToCam.subVectors(camera.position, tmpScreenPos).normalize();
            kioskIframe.style.visibility = tmpScreenNormal.dot(tmpToCam) > 0.05 ? 'visible' : 'hidden';
            cssRenderer.render(cssScene, camera);
        }
    }

    syncVisuals();
    rafId = requestAnimationFrame(animate);

    return {
        updateFromBackend(deviceState) {
            if (!deviceState) return;
            if (deviceState.device?.code) {
                state.deviceCode = deviceState.device.code;
            }
            if (deviceState.slots) {
                [1, 2, 3].forEach((slot) => {
                    const s = deviceState.slots[slot];
                    if (!s) return;
                    state.slots[slot] = {
                        switch_mode: s.switch_mode || 'auto',
                        is_watering: Boolean(s.is_watering),
                        valve_state: s.valve_state || 'standby',
                        media_name: s.media ? s.media.name : `Media ${slot}`,
                    };
                });
            }
            syncVisuals();
        },
        setEmergencyStopped(flag) {
            state.emergencyStopped = Boolean(flag);
            syncVisuals();
        },
        setKioskInteractive(enabled) {
            if (kioskIframe) {
                kioskIframe.style.pointerEvents = enabled ? 'auto' : 'none';
            }
        },
        refillReservoir() {
            state.reservoirMl = 2000;
            syncVisuals();
        },
        setCameraPreset,
        getReservoirMl() {
            return Math.round(state.reservoirMl);
        },
        destroy() {
            if (rafId) cancelAnimationFrame(rafId);
            resizeObserver.disconnect();
            renderer.domElement.removeEventListener('pointerdown', onPointerDown);
            renderer.domElement.removeEventListener('pointerup', onPointerUp);
            renderer.domElement.removeEventListener('pointermove', onPointerMove);
            controls.dispose();
            renderer.dispose();
            if (cssRenderer.domElement.parentNode) {
                cssRenderer.domElement.parentNode.removeChild(cssRenderer.domElement);
            }
        },
    };
}

window.mountKitSimulator3D = mountKitSimulator3D;
window.dispatchEvent(new Event('kit-simulator-3d:ready'));
