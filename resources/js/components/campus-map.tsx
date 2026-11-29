import { LocateFixed, MapPin } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import type { WalkingAreas } from '@/lib/campus-route';
import { cn } from '@/lib/utils';

export type CampusMapPoint = {
    id: number;
    name: string;
    description: string | null;
    x: number;
    y: number;
};

// World-space footprint of the campus plot, in arbitrary Three.js units.
// CampusLocation.x/y are still stored as a 0-100 percent across this plot,
// so the database and the admin picker don't care whether the scene behind
// them is flat SVG or a real 3D world.
// Proportions follow the printed Aemilianum College site plan (north = top),
// including the frontage road along the bottom edge.
export const SITE_WIDTH = 16;
export const SITE_DEPTH = 12.8;

function percentToWorld(x: number, y: number) {
    return {
        x: (x / 100) * SITE_WIDTH - SITE_WIDTH / 2,
        z: (y / 100) * SITE_DEPTH - SITE_DEPTH / 2,
    };
}

function worldToPercent(x: number, z: number) {
    return {
        x: Math.min(
            100,
            Math.max(0, ((x + SITE_WIDTH / 2) / SITE_WIDTH) * 100),
        ),
        y: Math.min(
            100,
            Math.max(0, ((z + SITE_DEPTH / 2) / SITE_DEPTH) * 100),
        ),
    };
}

/** Someone else on the map, e.g. a phone showing its location (staff dashboard). */
export type CampusMapPerson = {
    id: number;
    x: number;
    y: number;
    label: string;
    kind: 'student' | 'personnel' | 'visitor';
};

const PERSON_COLORS: Record<CampusMapPerson['kind'], string> = {
    student: 'bg-emerald-500',
    personnel: 'bg-violet-500',
    visitor: 'bg-amber-500',
};

/**
 * First-person camera: standing at a map spot, facing a scene direction
 * (a unit x/z vector; see GeoProjector.headingToWorld).
 */
export type FirstPersonView = {
    x: number;
    y: number;
    forward: { x: number; z: number };
};

// Overview camera, viewed from the main gate side like the printed map.
const OVERVIEW_POSITION = new THREE.Vector3(0, 13, 13);
const OVERVIEW_TARGET = new THREE.Vector3(0, 0.6, 0);
const OVERVIEW_FOV = 45;
// How much of the map box the whole campus fills in the overview, across
// and up and down. Fitted to the box, so it looks the same on any screen.
const OVERVIEW_FILL_X = 0.98;
const OVERVIEW_FILL_Y = 0.9;
// Sits the campus a little below the middle (screen units, -1 to 1): room
// above for the "Use my location" button; only the road at the front is cut.
const OVERVIEW_SHIFT_Y = -0.2;
// Height of the tallest roofs and palm tops, for fitting the view.
const SCENE_TOP = 1.8;

/**
 * The overview camera spot and aim point that make the whole campus fill
 * the map box: same viewing angle as the printed map, moved closer or
 * further and re-aimed so the campus sits in the middle.
 */
function fitOverview(aspect: number): {
    position: THREE.Vector3;
    target: THREE.Vector3;
} {
    const camera = new THREE.PerspectiveCamera(OVERVIEW_FOV, aspect, 0.05, 200);
    const direction = OVERVIEW_POSITION.clone()
        .sub(OVERVIEW_TARGET)
        .normalize();
    const corners: THREE.Vector3[] = [];

    for (const x of [-SITE_WIDTH / 2, SITE_WIDTH / 2]) {
        for (const y of [0, SCENE_TOP]) {
            for (const z of [-SITE_DEPTH / 2, SITE_DEPTH / 2]) {
                corners.push(new THREE.Vector3(x, y, z));
            }
        }
    }

    const target = OVERVIEW_TARGET.clone();
    const place = (distance: number) => {
        camera.position.copy(target).addScaledVector(direction, distance);
        camera.lookAt(target);
        camera.updateMatrixWorld();
        camera.updateProjectionMatrix();

        let minX = Infinity;
        let maxX = -Infinity;
        let minY = Infinity;
        let maxY = -Infinity;

        for (const corner of corners) {
            const p = corner.clone().project(camera);
            minX = Math.min(minX, p.x);
            maxX = Math.max(maxX, p.x);
            minY = Math.min(minY, p.y);
            maxY = Math.max(maxY, p.y);
        }

        return { minX, maxX, minY, maxY };
    };

    let distance = OVERVIEW_POSITION.distanceTo(OVERVIEW_TARGET);

    // A few rounds: fit the size, then slide the aim so the campus is
    // centred (the near edge looks bigger than the far one).
    for (let round = 0; round < 4; round++) {
        let near = 2;
        let far = 80;

        for (let i = 0; i < 30; i++) {
            const mid = (near + far) / 2;
            const box = place(mid);
            const fits =
                box.maxX - box.minX <= 2 * OVERVIEW_FILL_X &&
                box.maxY - box.minY <= 2 * OVERVIEW_FILL_Y;

            if (fits) {
                far = mid;
            } else {
                near = mid;
            }
        }

        distance = far;

        // How far off-centre the campus sits, and how that changes when the
        // aim slides toward the viewer; one Newton step re-centres it. The
        // view looks straight down the gate side, so only up/down matters.
        const offset = (box: ReturnType<typeof place>) =>
            (box.maxY + box.minY) / 2;
        const before = offset(place(distance));
        target.z += 0.1;
        const slope = (offset(place(distance)) - before) / 0.1;
        target.z -= 0.1;

        if (Math.abs(slope) > 1e-6) {
            target.z -= (before - OVERVIEW_SHIFT_Y) / slope;
        }
    }

    return {
        position: target.clone().addScaledVector(direction, distance),
        target,
    };
}

// A storey is 0.8 units (about 3 m), so eye level (~1.6 m) is about 0.42.
const EYE_HEIGHT = 0.42;
const FIRST_PERSON_FOV = 70;
// Slight downward glance, like looking ahead while walking.
const FIRST_PERSON_PITCH = -0.08;
// Per-frame easing toward the latest GPS spot and heading. GPS jumps a few
// metres between fixes; easing turns that into a walk rather than a jolt.
const POSITION_EASING = 0.06;
const TURN_EASING = 0.15;
// Degrees turned per pixel when dragging to look around.
const DRAG_DEGREES_PER_PIXEL = 0.25;

// Navigation camera, Waze style: behind and above the walker, looking ahead.
const FOLLOW_FOV = 55;
const FOLLOW_BACK = 1.7;
const FOLLOW_HEIGHT = 2.1;
const FOLLOW_AHEAD = 0.9;
const FOLLOW_DISTANCE = Math.hypot(FOLLOW_BACK, FOLLOW_HEIGHT);
const FOLLOW_PITCH = Math.atan2(FOLLOW_HEIGHT, FOLLOW_BACK);
// Free look around the walker: drag swings the camera a full 360°, up/down
// tilts, pinch or scroll zooms. It drifts back behind the walker once left
// alone, the way Waze recentres.
const ORBIT_RADIANS_PER_PIXEL = 0.008;
const ORBIT_MIN_PITCH = 0.2;
const ORBIT_MAX_PITCH = 1.5;
const ORBIT_MIN_DISTANCE = 0.9;
const ORBIT_MAX_DISTANCE = 8;
const RECENTER_DELAY_MS = 5000;
const RECENTER_EASING = 0.08;

const ROUTE_COLOR = 0x2563eb;
const ROUTE_WIDTH = 0.11;
// Just above the paved patches, so the line doesn't flicker into them.
const ROUTE_HEIGHT = 0.03;

/** A flat ribbon along the route, with round joints so bends look smooth. */
function createRouteGeometry(points: { x: number; z: number }[]) {
    const positions: number[] = [];
    const half = ROUTE_WIDTH / 2;
    const y = ROUTE_HEIGHT;

    for (let i = 1; i < points.length; i++) {
        const a = points[i - 1];
        const b = points[i];
        const length = Math.hypot(b.x - a.x, b.z - a.z);

        if (length === 0) {
            continue;
        }

        const nx = (-(b.z - a.z) / length) * half;
        const nz = ((b.x - a.x) / length) * half;

        positions.push(
            a.x + nx,
            y,
            a.z + nz,
            a.x - nx,
            y,
            a.z - nz,
            b.x + nx,
            y,
            b.z + nz,
            b.x + nx,
            y,
            b.z + nz,
            a.x - nx,
            y,
            a.z - nz,
            b.x - nx,
            y,
            b.z - nz,
        );
    }

    const segments = 10;

    for (const point of points) {
        for (let k = 0; k < segments; k++) {
            const t0 = (k / segments) * Math.PI * 2;
            const t1 = ((k + 1) / segments) * Math.PI * 2;
            positions.push(
                point.x,
                y,
                point.z,
                point.x + Math.cos(t1) * half,
                y,
                point.z + Math.sin(t1) * half,
                point.x + Math.cos(t0) * half,
                y,
                point.z + Math.sin(t0) * half,
            );
        }
    }

    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute(
        'position',
        new THREE.Float32BufferAttribute(positions, 3),
    );

    return geometry;
}

/** Blue navigation arrow with a white rim, lying flat and pointing along -z. */
function createWalkerMarker() {
    const arrow = (scale: number) => {
        const shape = new THREE.Shape();
        shape.moveTo(0, 0.2 * scale);
        shape.lineTo(0.14 * scale, -0.14 * scale);
        shape.lineTo(0, -0.06 * scale);
        shape.lineTo(-0.14 * scale, -0.14 * scale);
        shape.closePath();

        const geometry = new THREE.ShapeGeometry(shape);
        geometry.rotateX(-Math.PI / 2);

        return geometry;
    };

    const rimGeometry = arrow(1.3);
    const bodyGeometry = arrow(1);
    const rimMaterial = new THREE.MeshBasicMaterial({ color: 0xffffff });
    const bodyMaterial = new THREE.MeshBasicMaterial({ color: ROUTE_COLOR });

    const group = new THREE.Group();
    const rim = new THREE.Mesh(rimGeometry, rimMaterial);
    const body = new THREE.Mesh(bodyGeometry, bodyMaterial);
    body.position.y = 0.005;
    group.add(rim, body);
    group.visible = false;

    return {
        group,
        disposables: [rimGeometry, bodyGeometry, rimMaterial, bodyMaterial],
    };
}

/** Shortest signed difference between two angles, in radians. */
function angleDelta(from: number, to: number) {
    return Math.atan2(Math.sin(to - from), Math.cos(to - from));
}

type GridBox = { col: number; row: number; w: number; d: number };

function gridCenter({ col, row, w, d }: GridBox) {
    return {
        x: col - SITE_WIDTH / 2 + w / 2,
        z: row - SITE_DEPTH / 2 + d / 2,
    };
}

// Colours sampled from the ACI virtual tour photos: granite-wash beige
// walls, flat concrete roof slabs, open corridors with green window grilles.
const WALL_COLOR = '#cdbfa3';
const PLAIN_WALL_COLOR = 0xd8cdb6;
const ROOF_COLOR = 0xa8a59c;
const GYM_ROOF_COLOR = 0xb8b24c; // yellow-green roof beside the chapel
const WALKWAY_ROOF_COLOR = 0x8d8a82;

// One wall-texture tile covers one corridor bay across one storey.
const BAY_WIDTH = 0.45;
const STOREY_HEIGHT = 0.8;

type Building = GridBox & {
    h: number;
    /** Open-corridor classroom facade; otherwise a plain wall. */
    corridors?: boolean;
    wall?: number;
    roof?: number;
    /** Outward-facing walls that get the hooded-window facade instead. */
    exterior?: Face[];
};

type Face = 'east' | 'west' | 'south' | 'north';

// BoxGeometry material index for each wall: +x, -x, +z, -z
const FACE_INDEX: Record<Face, number> = {
    east: 0,
    west: 1,
    south: 4,
    north: 5,
};

const BUILDINGS: Building[] = [
    // ACI Gymnasium two-storey north annex (the hall itself is buildGym)
    {
        col: 2.9,
        row: 3.9,
        w: 2.5,
        d: 0.86,
        h: 1.6,
        wall: 0xe3d5a8,
        roof: GYM_ROOF_COLOR,
    },
    // Convent
    { col: 7.63, row: 3.92, w: 1.36, d: 1.02, h: 1.6, corridors: true },
    // Main Building — high school wing, central block, college wing.
    // Corridors face the courtyards; outer walls have hooded windows.
    {
        col: 7.93,
        row: 5.05,
        w: 7.7,
        d: 1.07,
        h: 1.6,
        corridors: true,
        exterior: ['north', 'east'],
    },
    { col: 10.0, row: 6.12, w: 1.3, d: 2.16, h: 1.6, corridors: true },
    {
        col: 8.26,
        row: 8.28,
        w: 7.74,
        d: 1.06,
        h: 1.6,
        corridors: true,
        exterior: ['south', 'east'],
    },
    // Quadrangle stage
    { col: 12.07, row: 7.8, w: 1.47, d: 0.48, h: 0.5 },
    // AIT Building — two wings joined by a spine, annex to the south
    { col: 9.24, row: 0.05, w: 3.24, d: 0.57, h: 0.8, corridors: true },
    { col: 8.61, row: 1.08, w: 3.89, d: 0.59, h: 0.8, corridors: true },
    { col: 10.1, row: 0.62, w: 0.6, d: 1.53, h: 0.8, corridors: true },
    { col: 9.67, row: 2.15, w: 1.93, d: 1.13, h: 0.8, corridors: true },
    // Automotive Laboratory
    { col: 13.8, row: 3.28, w: 2.12, d: 0.32, h: 0.8, corridors: true },
    { col: 13.97, row: 3.6, w: 1.2, d: 0.6, h: 1 },
    // Canteen, garage, restrooms
    { col: 15.4, row: 4.07, w: 0.5, d: 0.8, h: 0.7 },
    { col: 9.18, row: 3.66, w: 0.54, d: 0.41, h: 0.6 },
    { col: 9.72, row: 4.44, w: 0.65, d: 0.57, h: 0.6 },
];

// Covered walks: low, thin roofs linking the gate and the AIT Building.
const WALKWAYS: GridBox[] = [
    { col: 8.37, row: 9.68, w: 0.24, d: 2.37 },
    { col: 10.38, row: 3.28, w: 0.18, d: 1.77 },
];

const PATCHES: (GridBox & { color: number })[] = [
    { col: 0, row: 12.1, w: SITE_WIDTH, d: 0.7, color: 0x4b5563 }, // road to Sorsogon City proper
    { col: 6.96, row: 9.36, w: 1.41, d: 2.74, color: 0x8b8e92 }, // main driveway
    { col: 2.8, row: 9.4, w: 3.6, d: 2.7, color: 0x8b8e92 }, // lot between the gym and College of Law
    { col: 6.4, row: 9.36, w: 0.56, d: 1.5, color: 0x7d8084 }, // parking space
    { col: 11.36, row: 6.12, w: 3.3, d: 2.16, color: 0x7d8084 }, // ACI quadrangle (asphalt)
    { col: 11.7, row: 6.56, w: 1.96, d: 1.08, color: 0x93969a }, // volleyball court
    { col: 9.0, row: 9.73, w: 3.88, d: 1.99, color: 0x6fae4f }, // soccer field
    { col: 13.4, row: 10.05, w: 1.33, d: 1.77, color: 0x9ca3af }, // basketball court
];

// Broad shade trees, as drawn on the printed map.
const TREES: { col: number; row: number }[] = [
    { col: 11.37, row: 4.6 },
    { col: 14.5, row: 4.57 },
    { col: 15.43, row: 7.26 },
    // Row of trees along the main driveway median
    { col: 7.66, row: 9.78 },
    { col: 7.66, row: 10.32 },
    { col: 7.66, row: 10.8 },
    { col: 7.66, row: 11.4 },
];

// Coconut palms line the campus edges in the tour photos.
const PALMS: { col: number; row: number }[] = [
    { col: 0.5, row: 1 },
    { col: 2.2, row: 0.5 },
    { col: 4, row: 0.8 },
    { col: 5.8, row: 0.4 },
    { col: 7.4, row: 0.9 },
    { col: 0.6, row: 3 },
    { col: 0.9, row: 5.2 },
    { col: 1.1, row: 7.4 },
    { col: 15.6, row: 0.8 },
    { col: 15.2, row: 2.2 },
    { col: 15.6, row: 5.9 },
    { col: 15.6, row: 10.3 },
    { col: 15.3, row: 11.4 },
    { col: 13.3, row: 1.9 },
];

/** A one-bay, one-storey tile of the open-corridor classroom facade. */
function createCorridorTexture() {
    const size = 128;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d')!;

    // Granite-wash wall with a speckled finish
    ctx.fillStyle = WALL_COLOR;
    ctx.fillRect(0, 0, size, size);

    for (let i = 0; i < 900; i++) {
        const shade = Math.random() < 0.5 ? 0 : 255;
        ctx.fillStyle = `rgba(${shade},${shade},${shade},0.08)`;
        ctx.fillRect(Math.random() * size, Math.random() * size, 1.5, 1.5);
    }

    // Floor slab edge
    ctx.fillStyle = '#dcd9d1';
    ctx.fillRect(0, 0, size, 20);

    // Shaded corridor opening between the columns, above the parapet
    ctx.fillStyle = '#4a4843';
    ctx.fillRect(16, 20, size - 32, 58);

    // Green window grille on the classroom wall behind
    ctx.fillStyle = '#2f5d46';
    ctx.fillRect(42, 30, 52, 40);
    ctx.strokeStyle = '#1d3b2c';
    ctx.lineWidth = 2;

    for (let x = 42; x <= 94; x += 13) {
        ctx.beginPath();
        ctx.moveTo(x, 30);
        ctx.lineTo(x, 70);
        ctx.stroke();
    }

    // Square columns at each end of the bay
    ctx.fillStyle = '#bfb193';
    ctx.fillRect(0, 20, 16, size - 20);
    ctx.fillRect(size - 16, 20, 16, size - 20);

    // Parapet coping
    ctx.fillStyle = '#d6cbb2';
    ctx.fillRect(16, 78, size - 32, 5);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = 4;

    return texture;
}

type Disposable = THREE.BufferGeometry | THREE.Material | THREE.Texture;

/** Returns a helper that adds a shadowed mesh and tracks its geometry. */
function meshAdder(scene: THREE.Object3D, disposables: Disposable[]) {
    return function add(
        geo: THREE.BufferGeometry,
        mat: THREE.Material | THREE.Material[],
        x: number,
        y: number,
        z: number,
    ) {
        const mesh = new THREE.Mesh(geo, mat);
        mesh.position.set(x, y, z);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        scene.add(mesh);
        disposables.push(geo);

        return mesh;
    };
}

/** Scales a box's wall UVs so the facade tile repeats per bay and storey. */
function tileWallUVs(
    geo: THREE.BoxGeometry,
    { w, h, d }: { w: number; h: number; d: number },
    bayWidth = BAY_WIDTH,
    storeyHeight = STOREY_HEIGHT,
) {
    const uv = geo.attributes.uv;
    // BoxGeometry face order: +x, -x, +y, -y, +z, -z (4 vertices each)
    const faceSizes: [number, number][] = [
        [d, h],
        [d, h],
        [w, d],
        [w, d],
        [w, h],
        [w, h],
    ];

    faceSizes.forEach(([fw, fh], face) => {
        const repeatU = Math.max(1, Math.round(fw / bayWidth));
        const repeatV = Math.max(1, Math.round(fh / storeyHeight));

        for (let i = face * 4; i < face * 4 + 4; i++) {
            uv.setXY(i, uv.getX(i) * repeatU, uv.getY(i) * repeatV);
        }
    });

    uv.needsUpdate = true;
}

// St. Jerome Emiliani Chapel footprint; its entrance faces south.
const CHAPEL: GridBox = { col: 6.33, row: 6.24, w: 1.66, d: 3.1 };

/** The sign band text above the chapel's arcade. */
function createChapelSignTexture() {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 64;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#9a9790';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.font = 'bold 38px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.lineWidth = 4;
    ctx.strokeStyle = '#1e3a8a';
    ctx.strokeText('ST. JEROME EMILIANI', 256, 34);
    ctx.fillStyle = '#e0e7ff';
    ctx.fillText('ST. JEROME EMILIANI', 256, 34);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

/**
 * The chapel as seen in the tour: a triple-arched porch under a sign band,
 * with a curved concrete bell tower pierced by two round openings and
 * topped by a cross.
 */
function buildChapel(scene: THREE.Scene, disposables: Disposable[]) {
    const { w, d } = CHAPEL;
    const cx = gridCenter(CHAPEL).x;
    const front = CHAPEL.row + d - SITE_DEPTH / 2;

    const porchDepth = 0.45;
    const arcadeHeight = 0.8;
    const bandHeight = 0.22;
    const towerHeight = 1.35;
    const towerBase = arcadeHeight + bandHeight;

    const wallMat = new THREE.MeshStandardMaterial({
        color: 0xcfc8b8,
        roughness: 0.95,
    });
    const concreteMat = new THREE.MeshStandardMaterial({
        color: 0x8f8c86,
        roughness: 0.95,
    });
    const signTexture = createChapelSignTexture();
    const signMat = new THREE.MeshStandardMaterial({ map: signTexture });
    disposables.push(wallMat, concreteMat, signTexture, signMat);

    const add = meshAdder(scene, disposables);

    // Nave behind the porch
    const naveDepth = d - porchDepth;
    add(
        new THREE.BoxGeometry(w, 1.1, naveDepth),
        wallMat,
        cx,
        0.55,
        front - porchDepth - naveDepth / 2,
    );

    // Front arcade: a wall with three round-headed arches
    const arcade = new THREE.Shape();
    arcade.moveTo(-w / 2, 0);
    arcade.lineTo(w / 2, 0);
    arcade.lineTo(w / 2, arcadeHeight);
    arcade.lineTo(-w / 2, arcadeHeight);
    arcade.closePath();

    const bay = w / 3;
    const pier = 0.07;
    const radius = (bay - pier * 2) / 2;
    const springLine = arcadeHeight * 0.55;

    for (let i = 0; i < 3; i++) {
        const x0 = -w / 2 + i * bay + pier;
        const arch = new THREE.Path();
        // Start just above the ground so the hole doesn't touch the outline.
        arch.moveTo(x0, 0.02);
        arch.lineTo(x0, springLine);
        arch.absarc(x0 + radius, springLine, radius, Math.PI, 0, true);
        arch.lineTo(x0 + radius * 2, 0.02);
        arch.closePath();
        arcade.holes.push(arch);
    }

    add(
        new THREE.ExtrudeGeometry(arcade, { depth: 0.06, bevelEnabled: false }),
        wallMat,
        cx,
        0,
        front - 0.06,
    );

    // Porch roof with the sign band facing the driveway
    add(
        new THREE.BoxGeometry(w + 0.06, bandHeight, porchDepth),
        [
            concreteMat,
            concreteMat,
            concreteMat,
            concreteMat,
            signMat,
            concreteMat,
        ],
        cx,
        arcadeHeight + bandHeight / 2,
        front - porchDepth / 2,
    );

    // Bell tower: straight on the west side, sweeping out to the east
    const tower = new THREE.Shape();
    tower.moveTo(0, 0);
    tower.lineTo(0, towerHeight);
    tower.lineTo(0.34, towerHeight);
    tower.quadraticCurveTo(0.34, 0, 0.83, 0);
    tower.closePath();
    tower.holes.push(
        new THREE.Path().absarc(0.17, towerHeight - 0.2, 0.1, 0, Math.PI * 2),
        new THREE.Path().absarc(0.17, 0.35, 0.09, 0, Math.PI * 2),
    );

    const towerLeft = cx - 0.15;
    const towerZ = front - porchDepth + 0.05;
    add(
        new THREE.ExtrudeGeometry(tower, { depth: 0.2, bevelEnabled: false }),
        concreteMat,
        towerLeft,
        towerBase,
        towerZ,
    );

    // Cross rising beside the tower's west edge
    const crossX = towerLeft - 0.03;
    const crossZ = towerZ + 0.1;
    const top = towerBase + towerHeight;
    add(
        new THREE.BoxGeometry(0.03, 0.55, 0.03),
        concreteMat,
        crossX,
        top - 0.05,
        crossZ,
    );
    add(
        new THREE.BoxGeometry(0.2, 0.03, 0.03),
        concreteMat,
        crossX,
        top + 0.1,
        crossZ,
    );
}

// ACI Gymnasium main hall footprint; the gable roof ridge runs north–south.
const GYM: GridBox = { col: 1.9, row: 4.75, w: 4.1, d: 4.58 };
const GYM_WALL_COLOR = '#e3d5a8';
const GYM_BAY_WIDTH = 0.7;

/**
 * One full-height bay of the gym wall: open window band under a green
 * awning, breeze-block lattice below it, then solid wall, between pilasters.
 */
function createGymWallTexture() {
    const width = 128;
    const height = 256;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = GYM_WALL_COLOR;
    ctx.fillRect(0, 0, width, height);

    // Open window band
    ctx.fillStyle = '#2b2a26';
    ctx.fillRect(0, 20, width, 64);

    // Green awning along the top of the windows
    ctx.fillStyle = '#2f7d5a';
    ctx.fillRect(0, 16, width, 9);

    // Breeze-block lattice panel
    ctx.fillStyle = '#d6c592';
    ctx.fillRect(0, 88, width, 62);
    ctx.fillStyle = '#9a8c62';

    for (let y = 92; y < 146; y += 9) {
        for (let x = 4; x < width; x += 9) {
            ctx.fillRect(x, y, 5, 5);
        }
    }

    // Pilasters at each end of the bay
    ctx.fillStyle = '#ecdfb8';
    ctx.fillRect(0, 16, 10, height - 16);
    ctx.fillRect(width - 10, 16, 10, height - 16);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = 4;

    return texture;
}

/**
 * The gymnasium as seen in the tour: a tall hall under a low-pitched
 * yellow-green gable roof, with a one-storey wing and flat canopy along
 * its west side.
 */
function buildGym(scene: THREE.Scene, disposables: Disposable[]) {
    const { w, d } = GYM;
    const { x: cx, z: cz } = gridCenter(GYM);
    const north = GYM.row - SITE_DEPTH / 2;
    const west = GYM.col - SITE_WIDTH / 2;

    const eave = 2;
    const rise = 0.5;
    const overhang = 0.12;
    const roofThickness = 0.06;

    const wallTexture = createGymWallTexture();
    const wallMat = new THREE.MeshStandardMaterial({
        map: wallTexture,
        roughness: 0.95,
    });
    const plainMat = new THREE.MeshStandardMaterial({
        color: GYM_WALL_COLOR,
        roughness: 0.95,
    });
    const roofMat = new THREE.MeshStandardMaterial({
        color: GYM_ROOF_COLOR,
        roughness: 0.9,
    });
    disposables.push(wallTexture, wallMat, plainMat, roofMat);

    const add = meshAdder(scene, disposables);

    // Hall walls
    const hallGeo = new THREE.BoxGeometry(w, eave, d);
    tileWallUVs(hallGeo, { w, h: eave, d }, GYM_BAY_WIDTH, eave);
    add(
        hallGeo,
        [wallMat, wallMat, plainMat, plainMat, wallMat, wallMat],
        cx,
        eave / 2,
        cz,
    );

    // Gable ends: a triangular prism filling the space under the roof
    const gable = new THREE.Shape();
    gable.moveTo(-w / 2, 0);
    gable.lineTo(w / 2, 0);
    gable.lineTo(0, rise);
    gable.closePath();
    add(
        new THREE.ExtrudeGeometry(gable, { depth: d, bevelEnabled: false }),
        plainMat,
        cx,
        eave,
        north,
    );

    // Two sloped roof slabs meeting at the ridge
    const pitch = Math.atan2(rise, w / 2);
    const slabLength = (w / 2 + overhang) / Math.cos(pitch);
    const slabGeo = new THREE.BoxGeometry(
        slabLength,
        roofThickness,
        d + overhang * 2,
    );

    for (const side of [1, -1]) {
        const slab = add(
            slabGeo,
            roofMat,
            cx + side * (slabLength / 2) * Math.cos(pitch),
            eave +
                rise -
                (slabLength / 2) * Math.sin(pitch) +
                roofThickness / 2,
            cz,
        );
        slab.rotation.z = -side * pitch;
    }

    // One-storey wing with a flat yellow canopy along the west wall
    const wingWidth = 0.45;
    const wingDepth = 3.2;
    const wingZ = cz + 0.2;
    add(
        new THREE.BoxGeometry(wingWidth, 0.7, wingDepth),
        plainMat,
        west - wingWidth / 2,
        0.35,
        wingZ,
    );
    add(
        new THREE.BoxGeometry(wingWidth + 0.15, 0.06, wingDepth + 0.1),
        roofMat,
        west - (wingWidth + 0.15) / 2,
        0.73,
        wingZ,
    );
}

/**
 * One bay, one storey of the Main Building's outer wall: weathered grey
 * concrete, a deep sun hood over a gridded window, pilasters either side.
 */
function createHoodedWindowTexture() {
    const size = 128;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#8e8b84';
    ctx.fillRect(0, 0, size, size);

    // Rain streaks on the weathered concrete
    for (let i = 0; i < 14; i++) {
        ctx.fillStyle = 'rgba(40,38,34,0.08)';
        ctx.fillRect(Math.random() * size, 0, 2 + Math.random() * 4, size);
    }

    // Floor slab edge
    ctx.fillStyle = '#9c9992';
    ctx.fillRect(0, 0, size, 12);

    // Sloped sun hood and the shadow it casts
    ctx.fillStyle = '#a5a29b';
    ctx.fillRect(14, 16, size - 28, 18);
    ctx.fillStyle = '#4b4944';
    ctx.fillRect(14, 34, size - 28, 6);

    // Window with a grid of glass panes
    ctx.fillStyle = '#3d4448';
    ctx.fillRect(22, 42, size - 44, 56);
    ctx.strokeStyle = '#a3a9ac';
    ctx.lineWidth = 2;

    for (let x = 22; x <= size - 22; x += 21) {
        ctx.beginPath();
        ctx.moveTo(x, 42);
        ctx.lineTo(x, 98);
        ctx.stroke();
    }

    ctx.beginPath();
    ctx.moveTo(22, 70);
    ctx.lineTo(size - 22, 70);
    ctx.stroke();

    // Sill
    ctx.fillStyle = '#9c9992';
    ctx.fillRect(18, 98, size - 36, 5);

    // Pilasters
    ctx.fillStyle = '#85827b';
    ctx.fillRect(0, 12, 12, size - 12);
    ctx.fillRect(size - 12, 12, 12, size - 12);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = 4;

    return texture;
}

// Main entrance on the college wing's south face, toward the soccer field.
const MAIN_ENTRANCE = { col: 12.4, wallRow: 9.34 };

/** "AEMILIANUM ◉ COLLEGE" lettering on the entrance canopy. */
function createCollegeSignTexture() {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 128;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#8e8b84';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    ctx.font = 'bold 44px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.lineWidth = 3;
    ctx.strokeStyle = '#3f3d39';
    ctx.fillStyle = '#f1f1ee';

    for (const [text, x] of [
        ['AEMILIANUM', 140],
        ['COLLEGE', 400],
    ] as const) {
        ctx.strokeText(text, x, 66);
        ctx.fillText(text, x, 66);
    }

    // School seal between the words
    ctx.beginPath();
    ctx.arc(282, 64, 30, 0, Math.PI * 2);
    ctx.fillStyle = '#c9a227';
    ctx.fill();
    ctx.beginPath();
    ctx.arc(282, 64, 22, 0, Math.PI * 2);
    ctx.fillStyle = '#4d7c3a';
    ctx.fill();

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

/** Green wrought-iron bars with scrollwork, on a transparent background. */
function createIronGrilleTexture(width: number, height: number) {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d')!;

    ctx.strokeStyle = '#1f5f45';
    ctx.lineWidth = 5;
    ctx.strokeRect(2.5, 2.5, width - 5, height - 5);

    ctx.lineWidth = 3;

    for (let x = 12; x < width - 6; x += 12) {
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x, height);
        ctx.stroke();
    }

    // Scroll motifs between the bars
    ctx.lineWidth = 2;

    for (let x = 18; x < width - 6; x += 24) {
        for (let y = 20; y < height - 10; y += 40) {
            ctx.beginPath();
            ctx.ellipse(x, y, 5, 10, 0, 0, Math.PI * 2);
            ctx.stroke();
        }
    }

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

function createEntranceSignTexture() {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 64;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#f5f5f4';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.font = 'bold 40px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#dc2626';
    ctx.fillText('ENTRANCE', 128, 34);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

/**
 * The doorway under the entrance canopy: a dark stair hall behind green
 * iron double gates swung open, a grilled transom, and an ENTRANCE sign.
 */
function buildEntranceDoorway(
    scene: THREE.Scene,
    disposables: Disposable[],
    doorX: number,
    face: number,
) {
    const doorWidth = 0.3;
    const doorHeight = 0.55;
    const add = meshAdder(scene, disposables);

    const openingMat = new THREE.MeshStandardMaterial({ color: 0x1c1b19 });
    const gateTexture = createIronGrilleTexture(64, 128);
    const transomTexture = createIronGrilleTexture(192, 48);
    const grilleOptions = {
        transparent: true,
        alphaTest: 0.4,
        side: THREE.DoubleSide,
    };
    const gateMat = new THREE.MeshStandardMaterial({
        map: gateTexture,
        ...grilleOptions,
    });
    const transomMat = new THREE.MeshStandardMaterial({
        map: transomTexture,
        ...grilleOptions,
    });
    const signTexture = createEntranceSignTexture();
    const signMat = new THREE.MeshStandardMaterial({ map: signTexture });
    disposables.push(
        openingMat,
        gateTexture,
        transomTexture,
        gateMat,
        transomMat,
        signTexture,
        signMat,
    );

    // Dark opening into the stair hall
    add(
        new THREE.BoxGeometry(doorWidth, doorHeight, 0.02),
        openingMat,
        doorX,
        doorHeight / 2,
        face + 0.01,
    );

    // Grilled transom over the door, backed by the dark hall
    const transomHeight = 0.12;
    const transomY = doorHeight + 0.02 + transomHeight / 2;
    add(
        new THREE.BoxGeometry(doorWidth + 0.06, transomHeight, 0.02),
        openingMat,
        doorX,
        transomY,
        face + 0.01,
    );
    add(
        new THREE.PlaneGeometry(doorWidth + 0.06, transomHeight),
        transomMat,
        doorX,
        transomY,
        face + 0.025,
    );

    // Two gate leaves hinged at the jambs, swung outward
    const leafWidth = doorWidth / 2;
    const leafGeo = new THREE.PlaneGeometry(leafWidth, doorHeight);
    leafGeo.translate(leafWidth / 2, 0, 0); // pivot on the hinge edge

    for (const side of [-1, 1]) {
        const leaf = add(
            leafGeo,
            gateMat,
            doorX + (side * doorWidth) / 2,
            doorHeight / 2,
            face + 0.02,
        );
        // Swung out past square: left leaf toward the west, right toward
        // the east. (Rotation turns the leaf's +x toward +z, i.e. south.)
        leaf.rotation.y = side < 0 ? -Math.PI * 0.55 : -Math.PI * 0.45;
        // A plain shadow would ignore the grille's cut-outs.
        leaf.castShadow = false;
    }

    // ENTRANCE sign on the wall beside the door
    add(
        new THREE.PlaneGeometry(0.3, 0.075),
        signMat,
        doorX - doorWidth / 2 - 0.18,
        0.4,
        face + 0.005,
    );
}

/**
 * The Main Building's front entrance: a raised parapet block, a projecting
 * signed canopy on two columns, and the golden statue of St. Jerome
 * Emiliani with children on top.
 */
function buildMainEntrance(scene: THREE.Scene, disposables: Disposable[]) {
    const cx = MAIN_ENTRANCE.col - SITE_WIDTH / 2;
    const face = MAIN_ENTRANCE.wallRow - SITE_DEPTH / 2;

    const canopyBottom = 0.9;
    const canopyHeight = 0.37;
    const canopyDepth = 0.5;
    const canopyTop = canopyBottom + canopyHeight;

    const concreteMat = new THREE.MeshStandardMaterial({
        color: 0x8e8b84,
        roughness: 0.95,
    });
    const signTexture = createCollegeSignTexture();
    const signMat = new THREE.MeshStandardMaterial({ map: signTexture });
    const goldMat = new THREE.MeshStandardMaterial({
        color: 0xc9a227,
        metalness: 0.6,
        roughness: 0.4,
    });
    disposables.push(concreteMat, signTexture, signMat, goldMat);

    const add = meshAdder(scene, disposables);

    // Raised parapet block rising above the roofline
    add(
        new THREE.BoxGeometry(0.66, 1.75, 0.3),
        concreteMat,
        cx,
        0.875,
        face - 0.05,
    );

    // Signed canopy projecting over the drop-off
    add(
        new THREE.BoxGeometry(1.1, canopyHeight, canopyDepth),
        [
            concreteMat,
            concreteMat,
            concreteMat,
            concreteMat,
            signMat,
            concreteMat,
        ],
        cx,
        canopyBottom + canopyHeight / 2,
        face + canopyDepth / 2,
    );

    const columnGeo = new THREE.BoxGeometry(0.09, canopyBottom, 0.09);

    for (const side of [-1, 1]) {
        add(
            columnGeo,
            concreteMat,
            cx + side * 0.47,
            canopyBottom / 2,
            face + 0.42,
        );
    }

    buildEntranceDoorway(scene, disposables, cx - 0.3, face);

    // Statue of St. Jerome Emiliani, cross raised, with two children
    const statueZ = face + 0.12;
    add(
        new THREE.CylinderGeometry(0.03, 0.05, 0.2, 8),
        goldMat,
        cx,
        canopyTop + 0.1,
        statueZ,
    );
    add(
        new THREE.SphereGeometry(0.03, 10, 8),
        goldMat,
        cx,
        canopyTop + 0.23,
        statueZ,
    );
    add(
        new THREE.TorusGeometry(0.045, 0.006, 6, 16),
        goldMat,
        cx,
        canopyTop + 0.25,
        statueZ - 0.02,
    );
    add(
        new THREE.BoxGeometry(0.01, 0.14, 0.01),
        goldMat,
        cx - 0.07,
        canopyTop + 0.28,
        statueZ,
    );
    add(
        new THREE.BoxGeometry(0.05, 0.01, 0.01),
        goldMat,
        cx - 0.07,
        canopyTop + 0.31,
        statueZ,
    );

    const childBodyGeo = new THREE.CylinderGeometry(0.02, 0.03, 0.1, 8);
    const childHeadGeo = new THREE.SphereGeometry(0.02, 8, 6);

    for (const side of [-1, 1]) {
        add(
            childBodyGeo,
            goldMat,
            cx + side * 0.08,
            canopyTop + 0.05,
            statueZ + 0.04,
        );
        add(
            childHeadGeo,
            goldMat,
            cx + side * 0.08,
            canopyTop + 0.12,
            statueZ + 0.04,
        );
    }
}

// "I ♥ ACI" letters in a raised planter on the lawn west of the entrance.
const LOVE_ACI_SIGN = { col: 10.95, row: 9.54 };

function letterShapes() {
    const height = 0.3;

    const bar = new THREE.Shape();
    bar.moveTo(0, 0);
    bar.lineTo(0.09, 0);
    bar.lineTo(0.09, height);
    bar.lineTo(0, height);
    bar.closePath();

    // Classic bezier heart, flipped upright and scaled to letter height
    const s = 0.3 / 110;
    const p = (x: number, y: number): [number, number] => [
        (x + 30) * s,
        (95 - y) * s,
    ];
    const heart = new THREE.Shape();
    heart.moveTo(...p(25, 25));
    heart.bezierCurveTo(...p(25, 25), ...p(20, 0), ...p(0, 0));
    heart.bezierCurveTo(...p(-30, 0), ...p(-30, 35), ...p(-30, 35));
    heart.bezierCurveTo(...p(-30, 55), ...p(-10, 77), ...p(25, 95));
    heart.bezierCurveTo(...p(60, 77), ...p(80, 55), ...p(80, 35));
    heart.bezierCurveTo(...p(80, 35), ...p(80, 0), ...p(50, 0));
    heart.bezierCurveTo(...p(35, 0), ...p(25, 25), ...p(25, 25));

    const a = new THREE.Shape();
    a.moveTo(0, 0);
    a.lineTo(0.08, 0);
    a.lineTo(0.1, 0.08);
    a.lineTo(0.18, 0.08);
    a.lineTo(0.2, 0);
    a.lineTo(0.28, 0);
    a.lineTo(0.17, height);
    a.lineTo(0.11, height);
    a.closePath();
    const aHole = new THREE.Path();
    aHole.moveTo(0.115, 0.14);
    aHole.lineTo(0.165, 0.14);
    aHole.lineTo(0.14, 0.22);
    aHole.closePath();
    a.holes.push(aHole);

    // C: a thick ring open on the right
    const gap = 0.8;
    const c = new THREE.Shape();
    c.absarc(0.15, 0.15, 0.15, gap, Math.PI * 2 - gap, false);
    c.absarc(0.15, 0.15, 0.075, Math.PI * 2 - gap, gap, true);
    c.closePath();

    return [
        { shape: bar, width: 0.09, color: 0xe8d44d },
        { shape: heart, width: 0.3, color: 0xd9434e },
        { shape: a, width: 0.28, color: 0x5aa6d6 },
        { shape: c, width: 0.3, color: 0x8fd19e },
        { shape: bar, width: 0.09, color: 0xb39ddb },
    ];
}

/** The "I ♥ ACI" landmark: big painted letters on a curbed grass planter. */
function buildLoveAciSign(scene: THREE.Scene, disposables: Disposable[]) {
    const cx = LOVE_ACI_SIGN.col - SITE_WIDTH / 2;
    const cz = LOVE_ACI_SIGN.row - SITE_DEPTH / 2;
    const add = meshAdder(scene, disposables);

    const letters = letterShapes();
    const spacing = 0.05;
    const totalWidth =
        letters.reduce((sum, letter) => sum + letter.width, 0) +
        spacing * (letters.length - 1);

    // Planter: whitewashed curb with grass on top
    const curbHeight = 0.08;
    const curbMat = new THREE.MeshStandardMaterial({ color: 0xd6d3c8 });
    const grassMat = new THREE.MeshStandardMaterial({ color: 0x6fae4f });
    disposables.push(curbMat, grassMat);
    add(
        new THREE.BoxGeometry(totalWidth + 0.2, curbHeight, 0.3),
        [curbMat, curbMat, grassMat, curbMat, curbMat, curbMat],
        cx,
        curbHeight / 2,
        cz,
    );

    const depth = 0.06;
    let x = cx - totalWidth / 2;

    for (const letter of letters) {
        const mat = new THREE.MeshStandardMaterial({
            color: letter.color,
            roughness: 0.7,
        });
        disposables.push(mat);
        add(
            new THREE.ExtrudeGeometry(letter.shape, {
                depth,
                bevelEnabled: false,
                curveSegments: 16,
            }),
            mat,
            x,
            curbHeight,
            cz - depth / 2,
        );
        x += letter.width + spacing;
    }
}

// College of Law: runs north–south on the west edge of the south-west lot,
// its balconies facing east across the lot toward the gym.
const LAW_BUILDING: GridBox = { col: 1.6, row: 9.5, w: 1.2, d: 2.6 };
const LAW_WALL_COLOR = '#efe3a6';
const LAW_TRIM_COLOR = 0xe8cf3a;

/**
 * One bay, one storey of the College of Law's balcony side: yellow slab
 * edge, wooden door and curtained window behind a dark metal railing.
 */
function createLawBalconyTexture() {
    const size = 128;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = LAW_WALL_COLOR;
    ctx.fillRect(0, 0, size, size);

    // Yellow slab edge and the shaded soffit under it
    ctx.fillStyle = '#e8cf3a';
    ctx.fillRect(0, 0, size, 14);
    ctx.fillStyle = '#cbbf8a';
    ctx.fillRect(0, 14, size, 8);

    // Wooden door
    ctx.fillStyle = '#9a6a3c';
    ctx.fillRect(18, 40, 26, 88);

    // Window with green curtains
    ctx.fillStyle = '#2d3e50';
    ctx.fillRect(58, 42, 54, 40);
    ctx.fillStyle = '#3f9a55';
    ctx.fillRect(60, 60, 50, 20);

    // Dark metal balcony railing
    ctx.strokeStyle = '#3a3a3a';
    ctx.lineWidth = 3;

    for (const y of [78, 94, 110]) {
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.lineTo(size, y);
        ctx.stroke();
    }

    ctx.fillStyle = '#3a3a3a';
    ctx.fillRect(0, 76, 5, 52);
    ctx.fillRect(size - 5, 76, 5, 52);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = 4;

    return texture;
}

/** Grey stone-mosaic cladding on the end pillars. */
function createStoneMosaicTexture() {
    const size = 128;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d')!;
    const tile = 8;

    for (let y = 0; y < size; y += tile) {
        for (let x = 0; x < size; x += tile) {
            const shade = 110 + Math.floor(Math.random() * 90);
            ctx.fillStyle = `rgb(${shade},${shade},${shade + 8})`;
            ctx.fillRect(x, y, tile - 1, tile - 1);
        }
    }

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;

    return texture;
}

function createLawSignTexture() {
    const canvas = document.createElement('canvas');
    canvas.width = 1024;
    canvas.height = 48;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#e8cf3a';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.font = 'bold 34px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#3f3a1c';
    ctx.fillText('AEMILIANUM COLLEGE INC. - COLLEGE OF LAW', 512, 26);

    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

/**
 * The College of Law: two storeys of open balconies facing the lot,
 * yellow slab edges and roof fascia, stone-clad end pillars, a signboard
 * on the upper slab, and a front stair beside a red planter curb.
 */
function buildLawBuilding(scene: THREE.Scene, disposables: Disposable[]) {
    // Modelled lengthwise along local x with the balconies on local -z,
    // then the whole group is turned so the balconies face east.
    const w = LAW_BUILDING.d;
    const d = LAW_BUILDING.w;
    const cx = 0;
    const cz = 0;
    const front = -d / 2;
    const height = 1.6;

    const balconyTexture = createLawBalconyTexture();
    const stoneTexture = createStoneMosaicTexture();
    const signTexture = createLawSignTexture();
    const balconyMat = new THREE.MeshStandardMaterial({
        map: balconyTexture,
        roughness: 0.9,
    });
    const wallMat = new THREE.MeshStandardMaterial({
        color: LAW_WALL_COLOR,
        roughness: 0.9,
    });
    const trimMat = new THREE.MeshStandardMaterial({
        color: LAW_TRIM_COLOR,
        roughness: 0.8,
    });
    const stoneMat = new THREE.MeshStandardMaterial({
        map: stoneTexture,
        roughness: 0.8,
    });
    const signMat = new THREE.MeshStandardMaterial({ map: signTexture });
    const curbMat = new THREE.MeshStandardMaterial({ color: 0xc2410c });
    const stepMat = new THREE.MeshStandardMaterial({ color: 0x9c9992 });
    disposables.push(
        balconyTexture,
        stoneTexture,
        signTexture,
        balconyMat,
        wallMat,
        trimMat,
        stoneMat,
        signMat,
        curbMat,
        stepMat,
    );

    const group = new THREE.Group();
    const center = gridCenter(LAW_BUILDING);
    group.position.set(center.x, 0, center.z);
    group.rotation.y = -Math.PI / 2; // local -z (balconies) → world +x (east)
    scene.add(group);

    const add = meshAdder(group, disposables);

    // Main block, balconies on the front face
    const blockGeo = new THREE.BoxGeometry(w, height, d);
    tileWallUVs(blockGeo, { w, h: height, d });
    add(
        blockGeo,
        [wallMat, wallMat, trimMat, wallMat, wallMat, balconyMat],
        cx,
        height / 2,
        cz,
    );

    // Projecting roof slab with yellow fascia
    add(
        new THREE.BoxGeometry(w + 0.2, 0.08, d + 0.2),
        trimMat,
        cx,
        height + 0.04,
        cz - 0.05,
    );

    // Second-floor slab edge carrying the signboard
    add(
        new THREE.BoxGeometry(w, 0.07, 0.1),
        trimMat,
        cx,
        STOREY_HEIGHT,
        front - 0.05,
    );
    add(
        new THREE.PlaneGeometry(1.5, 0.05),
        signMat,
        cx - 0.2,
        STOREY_HEIGHT,
        front - 0.101,
    ).rotation.y = Math.PI; // face the front

    // Stone-clad pillars at both ends
    const pillarGeo = new THREE.BoxGeometry(0.3, height + 0.05, d + 0.1);
    tileWallUVs(pillarGeo, { w: 0.3, h: height + 0.05, d: d + 0.1 }, 0.3, 0.3);

    for (const side of [-1, 1]) {
        add(
            pillarGeo,
            stoneMat,
            cx + side * (w / 2 - 0.15),
            (height + 0.05) / 2,
            cz,
        );
    }

    // Front stair up to the ground-floor walkway
    for (let i = 0; i < 3; i++) {
        add(
            new THREE.BoxGeometry(0.5, 0.04 * (3 - i), 0.08),
            stepMat,
            cx - 0.9,
            0.02 * (3 - i),
            front - 0.04 - i * 0.08,
        );
    }

    // Red planter curb along the front
    add(
        new THREE.BoxGeometry(1.2, 0.05, 0.06),
        curbMat,
        cx + 0.45,
        0.025,
        front - 0.2,
    );
}

/** Builds the static campus scene once — the ground, buildings, trees. */
function buildScene(scene: THREE.Scene) {
    const disposables: Disposable[] = [];

    const hemi = new THREE.HemisphereLight(0xffffff, 0x4b5320, 0.75);
    const sun = new THREE.DirectionalLight(0xffffff, 1.1);
    sun.position.set(8, 14, 6);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.left = -10;
    sun.shadow.camera.right = 10;
    sun.shadow.camera.top = 10;
    sun.shadow.camera.bottom = -10;
    scene.add(hemi, sun);

    const groundGeo = new THREE.PlaneGeometry(SITE_WIDTH, SITE_DEPTH);
    const groundMat = new THREE.MeshStandardMaterial({ color: 0x9cc77f });
    const ground = new THREE.Mesh(groundGeo, groundMat);
    ground.rotation.x = -Math.PI / 2;
    ground.receiveShadow = true;
    scene.add(ground);
    disposables.push(groundGeo, groundMat);

    for (const patch of PATCHES) {
        const geo = new THREE.PlaneGeometry(patch.w, patch.d);
        const mat = new THREE.MeshStandardMaterial({ color: patch.color });
        const mesh = new THREE.Mesh(geo, mat);
        mesh.rotation.x = -Math.PI / 2;
        const { x, z } = gridCenter(patch);
        mesh.position.set(x, 0.01, z);
        mesh.receiveShadow = true;
        scene.add(mesh);
        disposables.push(geo, mat);
    }

    const corridorTexture = createCorridorTexture();
    const corridorMat = new THREE.MeshStandardMaterial({
        map: corridorTexture,
        roughness: 0.95,
    });
    const hoodedTexture = createHoodedWindowTexture();
    const hoodedMat = new THREE.MeshStandardMaterial({
        map: hoodedTexture,
        roughness: 0.95,
    });
    disposables.push(hoodedTexture, hoodedMat);
    const roofMat = new THREE.MeshStandardMaterial({
        color: ROOF_COLOR,
        roughness: 0.9,
    });
    const walkwayMat = new THREE.MeshStandardMaterial({
        color: WALKWAY_ROOF_COLOR,
    });
    const plainWallMats = new Map<number, THREE.MeshStandardMaterial>();
    const edgesMat = new THREE.LineBasicMaterial({
        color: 0x57534e,
        transparent: true,
        opacity: 0.5,
    });
    disposables.push(
        corridorTexture,
        corridorMat,
        roofMat,
        walkwayMat,
        edgesMat,
    );

    function solidMaterial(color: number) {
        let mat = plainWallMats.get(color);

        if (!mat) {
            mat = new THREE.MeshStandardMaterial({ color, roughness: 0.95 });
            plainWallMats.set(color, mat);
            disposables.push(mat);
        }

        return mat;
    }

    for (const walk of WALKWAYS) {
        const geo = new THREE.BoxGeometry(walk.w, 0.05, walk.d);
        const mesh = new THREE.Mesh(geo, walkwayMat);
        const { x, z } = gridCenter(walk);
        mesh.position.set(x, 0.35, z);
        mesh.castShadow = true;
        scene.add(mesh);
        disposables.push(geo);
    }

    for (const building of BUILDINGS) {
        const geo = new THREE.BoxGeometry(building.w, building.h, building.d);
        const wall = building.corridors
            ? corridorMat
            : solidMaterial(building.wall ?? PLAIN_WALL_COLOR);
        const roof = building.roof ? solidMaterial(building.roof) : roofMat;

        if (building.corridors) {
            tileWallUVs(geo, building);
        }

        // BoxGeometry face order: +x, -x, +y (roof), -y, +z, -z
        const faces = [wall, wall, roof, wall, wall, wall];

        for (const face of building.exterior ?? []) {
            faces[FACE_INDEX[face]] = hoodedMat;
        }

        const mesh = new THREE.Mesh(geo, faces);
        const { x, z } = gridCenter(building);
        mesh.position.set(x, building.h / 2, z);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        scene.add(mesh);
        disposables.push(geo);

        const edgesGeo = new THREE.EdgesGeometry(geo);
        const edges = new THREE.LineSegments(edgesGeo, edgesMat);
        edges.position.copy(mesh.position);
        scene.add(edges);
        disposables.push(edgesGeo);
    }

    buildGym(scene, disposables);
    buildChapel(scene, disposables);
    buildMainEntrance(scene, disposables);
    buildLoveAciSign(scene, disposables);
    buildLawBuilding(scene, disposables);

    const trunkGeo = new THREE.CylinderGeometry(0.06, 0.08, 0.5, 6);
    const trunkMat = new THREE.MeshStandardMaterial({ color: 0x7c5a3a });
    const canopyGeo = new THREE.SphereGeometry(0.35, 8, 8);
    const canopyMat = new THREE.MeshStandardMaterial({ color: 0x2f7d3a });
    disposables.push(trunkGeo, trunkMat, canopyGeo, canopyMat);

    for (const tree of TREES) {
        const x = tree.col - SITE_WIDTH / 2;
        const z = tree.row - SITE_DEPTH / 2;

        const trunk = new THREE.Mesh(trunkGeo, trunkMat);
        trunk.position.set(x, 0.25, z);
        trunk.castShadow = true;
        scene.add(trunk);

        const canopy = new THREE.Mesh(canopyGeo, canopyMat);
        canopy.position.set(x, 0.65, z);
        canopy.castShadow = true;
        scene.add(canopy);
    }

    const palmTrunkGeo = new THREE.CylinderGeometry(0.035, 0.05, 1.5, 6);
    palmTrunkGeo.translate(0, 0.75, 0);
    const palmTrunkMat = new THREE.MeshStandardMaterial({ color: 0x8b7355 });
    const frondGeo = new THREE.BoxGeometry(0.55, 0.015, 0.1);
    frondGeo.translate(0.275, 0, 0); // pivot at the crown
    const frondMat = new THREE.MeshStandardMaterial({ color: 0x3f8f3a });
    disposables.push(palmTrunkGeo, palmTrunkMat, frondGeo, frondMat);

    PALMS.forEach((palm, index) => {
        const palmGroup = new THREE.Group();
        palmGroup.position.set(
            palm.col - SITE_WIDTH / 2,
            0,
            palm.row - SITE_DEPTH / 2,
        );
        // Deterministic variety so the palms don't look cloned.
        palmGroup.rotation.y = index * 1.3;
        palmGroup.rotation.z = ((index % 3) - 1) * 0.08;
        palmGroup.scale.setScalar(0.85 + (index % 4) * 0.08);

        const trunk = new THREE.Mesh(palmTrunkGeo, palmTrunkMat);
        trunk.castShadow = true;
        palmGroup.add(trunk);

        for (let i = 0; i < 7; i++) {
            const frond = new THREE.Mesh(frondGeo, frondMat);
            frond.position.y = 1.5;
            frond.rotation.set(0, (i / 7) * Math.PI * 2, -0.45);
            frond.castShadow = true;
            palmGroup.add(frond);
        }

        scene.add(palmGroup);
    });

    return { disposables };
}

/**
 * Where people can walk, taken from the same layout the scene is drawn
 * from, so routes always match the buildings on screen.
 */
export const CAMPUS_WALKING: WalkingAreas = {
    width: SITE_WIDTH,
    depth: SITE_DEPTH,
    blocked: [
        ...BUILDINGS.filter((b) => !b.corridors),
        GYM,
        CHAPEL,
        LAW_BUILDING,
    ],
    corridors: BUILDINGS.filter((b) => b.corridors),
    // The main entrance doorway through the south wing into the quadrangle.
    passages: [{ col: MAIN_ENTRANCE.col - 0.15, row: 8.2, w: 0.3, d: 1.3 }],
    preferred: [...WALKWAYS, ...PATCHES.slice(1)],
    avoided: [PATCHES[0]],
};

export function CampusMap({
    points,
    activeId,
    onPointClick,
    onMapClick,
    previewPoint,
    userLocation,
    people,
    firstPerson,
    follow,
    route,
    onLookDrag,
    labeledPins = false,
    autoRotate = false,
    className,
}: {
    points: CampusMapPoint[];
    activeId?: number | null;
    onPointClick?: (point: CampusMapPoint) => void;
    onMapClick?: (coords: { x: number; y: number }) => void;
    previewPoint?: { x: number; y: number } | null;
    /**
     * The viewer's own position: a pulsing blue dot, or a still grey one
     * when `stale` (GPS lost; last known position). A `label` shows above
     * it, e.g. "You are here" for the kiosk's own spot.
     */
    userLocation?: {
        x: number;
        y: number;
        stale?: boolean;
        label?: string;
    } | null;
    /** Other people to show as small labelled dots. */
    people?: CampusMapPerson[];
    /** When set, the camera stands here at eye level instead of orbiting. */
    firstPerson?: FirstPersonView | null;
    /** Navigation: the camera follows from behind and above, Waze style. */
    follow?: FirstPersonView | null;
    /** Walking route to draw on the ground, in map percent. */
    route?: { x: number; y: number }[] | null;
    /** First person only: the viewer dragged to look around (degrees, + = right). */
    onLookDrag?: (deltaDegrees: number) => void;
    /** Pins as name tags (kiosk home) instead of plain red markers. */
    labeledPins?: boolean;
    /** Slowly circle the campus on its own (screen saver). Read once, on mount. */
    autoRotate?: boolean;
    className?: string;
}) {
    const containerRef = useRef<HTMLDivElement>(null);
    const pinRefs = useRef(new Map<number, HTMLButtonElement>());
    const previewRef = useRef<HTMLDivElement | null>(null);
    const userRef = useRef<HTMLDivElement | null>(null);
    const personRefs = useRef(new Map<number, HTMLDivElement>());

    // Kept in refs so the render loop and event listeners (set up once)
    // always see the latest props without tearing down the WebGL scene.
    const pointsRef = useRef(points);
    const previewPointRef = useRef(previewPoint);
    const userLocationRef = useRef(userLocation);
    const peopleRef = useRef(people);
    const firstPersonRef = useRef(firstPerson);
    const followRef = useRef(follow);
    const sceneRef = useRef<THREE.Scene | null>(null);
    const onLookDragRef = useRef(onLookDrag);
    const onPointClickRef = useRef(onPointClick);
    const onMapClickRef = useRef(onMapClick);
    const autoRotateRef = useRef(autoRotate);
    // Follow camera swung away from behind the walker; offers Recenter.
    const [freeLook, setFreeLook] = useState(false);
    const recenterRef = useRef<() => void>(() => {});

    useEffect(() => {
        pointsRef.current = points;
    }, [points]);

    useEffect(() => {
        previewPointRef.current = previewPoint;
    }, [previewPoint]);

    useEffect(() => {
        userLocationRef.current = userLocation;
    }, [userLocation]);

    useEffect(() => {
        peopleRef.current = people;
    }, [people]);

    useEffect(() => {
        firstPersonRef.current = firstPerson;
    }, [firstPerson]);

    useEffect(() => {
        followRef.current = follow;
    }, [follow]);

    useEffect(() => {
        onLookDragRef.current = onLookDrag;
    }, [onLookDrag]);

    useEffect(() => {
        onPointClickRef.current = onPointClick;
    }, [onPointClick]);

    useEffect(() => {
        onMapClickRef.current = onMapClick;
    }, [onMapClick]);

    useEffect(() => {
        const container = containerRef.current;

        if (!container) {
            return;
        }

        const scene = new THREE.Scene();
        const camera = new THREE.PerspectiveCamera(OVERVIEW_FOV, 1, 0.05, 100);
        camera.position.copy(OVERVIEW_POSITION);

        const renderer = new THREE.WebGLRenderer({
            antialias: true,
            alpha: true,
        });
        renderer.shadowMap.enabled = true;
        renderer.shadowMap.type = THREE.PCFSoftShadowMap;
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        container.appendChild(renderer.domElement);

        const controls = new OrbitControls(camera, renderer.domElement);
        controls.target.copy(OVERVIEW_TARGET);
        controls.enableDamping = true;
        controls.dampingFactor = 0.08;
        controls.enablePan = false;
        controls.minDistance = 6;
        controls.maxDistance = 40;
        controls.maxPolarAngle = Math.PI / 2 - 0.04;
        controls.autoRotate = autoRotateRef.current;
        controls.autoRotateSpeed = 0.6;

        const { disposables } = buildScene(scene);
        const walker = createWalkerMarker();
        scene.add(walker.group);
        disposables.push(...walker.disposables);
        sceneRef.current = scene;
        const raycaster = new THREE.Raycaster();

        // The overview fitted to the map box's current shape. A resize
        // re-fits it unless the visitor has turned or zoomed the map.
        let overview = fitOverview(1.6);
        let overviewTouched = false;
        controls.addEventListener('start', () => {
            overviewTouched = true;
        });

        const resize = () => {
            const w = container.clientWidth;
            const h = container.clientHeight;

            if (w === 0 || h === 0) {
                return;
            }

            camera.aspect = w / h;
            camera.updateProjectionMatrix();
            renderer.setSize(w, h);

            overview = fitOverview(w / h);

            // Controls are only on while the overview is showing.
            if (controls.enabled && !overviewTouched) {
                camera.position.copy(overview.position);
                controls.target.copy(overview.target);
                controls.update();
            }
        };

        const resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(container);
        resize();

        const project = (x: number, y: number) => {
            const { x: wx, z: wz } = percentToWorld(x, y);
            const vector = new THREE.Vector3(wx, 0, wz).project(camera);

            return {
                visible: vector.z < 1,
                left: (vector.x * 0.5 + 0.5) * container.clientWidth,
                top: (-vector.y * 0.5 + 0.5) * container.clientHeight,
            };
        };

        function positionPin(
            el: HTMLElement | null | undefined,
            x: number,
            y: number,
        ) {
            if (!el) {
                return;
            }

            const { visible, left, top } = project(x, y);
            el.style.display = visible ? '' : 'none';
            el.style.left = `${left}px`;
            el.style.top = `${top}px`;
        }

        // Camera state lives here, outside React, so it can ease every frame.
        // `focus` is the walker's smoothed position on the ground.
        let mode: 'overview' | 'first-person' | 'follow' = 'overview';
        const focus = new THREE.Vector3();
        let yaw = 0;
        // Follow camera orbit, relative to straight behind the walker.
        const orbit = {
            yaw: 0,
            pitch: FOLLOW_PITCH,
            distance: FOLLOW_DISTANCE,
        };
        let lastOrbitInput = 0;
        let orbiting = false;

        function nudgeOrbit(dYaw: number, dPitch: number, zoom: number) {
            orbit.yaw += dYaw;
            orbit.pitch = Math.min(
                ORBIT_MAX_PITCH,
                Math.max(ORBIT_MIN_PITCH, orbit.pitch + dPitch),
            );
            orbit.distance = Math.min(
                ORBIT_MAX_DISTANCE,
                Math.max(ORBIT_MIN_DISTANCE, orbit.distance * zoom),
            );
            lastOrbitInput = performance.now();

            if (!orbiting) {
                orbiting = true;
                setFreeLook(true);
            }
        }

        function resetOrbit() {
            orbit.yaw = 0;
            orbit.pitch = FOLLOW_PITCH;
            orbit.distance = FOLLOW_DISTANCE;

            if (orbiting) {
                orbiting = false;
                setFreeLook(false);
            }
        }

        recenterRef.current = () => {
            lastOrbitInput = 0;
        };

        /** Eases the orbit back behind the walker once it's been left alone. */
        function settleOrbit() {
            if (
                !orbiting ||
                performance.now() - lastOrbitInput < RECENTER_DELAY_MS
            ) {
                return;
            }

            // Unwind the long way round too, so it never spins extra turns.
            orbit.yaw = angleDelta(0, orbit.yaw) * (1 - RECENTER_EASING);
            orbit.pitch += (FOLLOW_PITCH - orbit.pitch) * RECENTER_EASING;
            orbit.distance +=
                (FOLLOW_DISTANCE - orbit.distance) * RECENTER_EASING;

            if (
                Math.abs(orbit.yaw) < 0.002 &&
                Math.abs(orbit.pitch - FOLLOW_PITCH) < 0.002 &&
                Math.abs(orbit.distance - FOLLOW_DISTANCE) < 0.005
            ) {
                resetOrbit();
            }
        }

        function updateCamera() {
            const view = followRef.current ?? firstPersonRef.current;
            const next = followRef.current
                ? 'follow'
                : firstPersonRef.current
                  ? 'first-person'
                  : 'overview';

            if (next !== 'follow') {
                resetOrbit();
            }

            if (!view || next === 'overview') {
                if (mode !== 'overview') {
                    mode = 'overview';
                    overviewTouched = false;
                    camera.fov = OVERVIEW_FOV;
                    camera.updateProjectionMatrix();
                    camera.position.copy(overview.position);
                    controls.target.copy(overview.target);
                    controls.enabled = true;
                }

                walker.group.visible = false;
                controls.update();

                return;
            }

            const spot = percentToWorld(view.x, view.y);
            const targetYaw = Math.atan2(view.forward.x, view.forward.z);

            if (mode === 'overview') {
                // Jump straight to the walker on entry, then ease from there.
                focus.set(spot.x, 0, spot.z);
                yaw = targetYaw;
                controls.enabled = false;
            } else {
                focus.x += (spot.x - focus.x) * POSITION_EASING;
                focus.z += (spot.z - focus.z) * POSITION_EASING;
                yaw += angleDelta(yaw, targetYaw) * TURN_EASING;
            }

            if (mode !== next) {
                mode = next;
                camera.fov = next === 'follow' ? FOLLOW_FOV : FIRST_PERSON_FOV;
                camera.updateProjectionMatrix();
            }

            const dirX = Math.sin(yaw);
            const dirZ = Math.cos(yaw);

            if (mode === 'first-person') {
                walker.group.visible = false;
                camera.position.set(focus.x, EYE_HEIGHT, focus.z);
                camera.lookAt(
                    focus.x + dirX,
                    EYE_HEIGHT + FIRST_PERSON_PITCH,
                    focus.z + dirZ,
                );

                return;
            }

            walker.group.visible = true;
            walker.group.position.set(focus.x, ROUTE_HEIGHT + 0.01, focus.z);
            // The arrow's tip points along -z; turn it to face `yaw`.
            walker.group.rotation.y = Math.atan2(-dirX, -dirZ);

            settleOrbit();

            // With no orbit this is exactly FOLLOW_BACK behind and
            // FOLLOW_HEIGHT up, looking FOLLOW_AHEAD past the walker.
            const camYaw = yaw + orbit.yaw;
            const camX = Math.sin(camYaw);
            const camZ = Math.cos(camYaw);
            const back = orbit.distance * Math.cos(orbit.pitch);
            const ahead = FOLLOW_AHEAD * (orbit.distance / FOLLOW_DISTANCE);

            camera.position.set(
                focus.x - camX * back,
                orbit.distance * Math.sin(orbit.pitch),
                focus.z - camZ * back,
            );
            camera.lookAt(focus.x + camX * ahead, 0, focus.z + camZ * ahead);
        }

        let raf = 0;
        function animate() {
            updateCamera();

            for (const point of pointsRef.current) {
                positionPin(pinRefs.current.get(point.id), point.x, point.y);
            }

            const preview = previewPointRef.current;

            if (preview) {
                positionPin(previewRef.current, preview.x, preview.y);
            }

            for (const person of peopleRef.current ?? []) {
                positionPin(
                    personRefs.current.get(person.id),
                    person.x,
                    person.y,
                );
            }

            const user = userLocationRef.current;

            // In first person and navigation the walker is the camera or
            // the 3D arrow, so no dot.
            if (user && !firstPersonRef.current && !followRef.current) {
                positionPin(userRef.current, user.x, user.y);
            }

            renderer.render(scene, camera);
            raf = requestAnimationFrame(animate);
        }
        animate();

        // Click-to-place: distinguish a tap from an orbit drag by movement
        // distance, then raycast onto the ground plane for the tapped spot.
        let downPos: { x: number; y: number } | null = null;
        let lastDragX: number | null = null;
        // Fingers on the canvas, for orbit drags and pinch zoom.
        const pointers = new Map<number, { x: number; y: number }>();

        const pinchSpan = () => {
            const [a, b] = [...pointers.values()];

            return Math.hypot(a.x - b.x, a.y - b.y);
        };

        function handlePointerDown(e: PointerEvent) {
            pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            // A second finger is a pinch, never a tap.
            downPos =
                pointers.size === 1 ? { x: e.clientX, y: e.clientY } : null;
            lastDragX = e.clientX;

            if (followRef.current) {
                renderer.domElement.setPointerCapture(e.pointerId);
            }
        }

        function handlePointerMove(e: PointerEvent) {
            const last = pointers.get(e.pointerId);

            // Follow camera: one finger orbits, two fingers pinch to zoom.
            // Dragging right pulls the scene right, like spinning a map.
            if (followRef.current && last) {
                if (pointers.size >= 2) {
                    const before = pinchSpan();
                    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
                    const after = pinchSpan();

                    if (before > 0 && after > 0) {
                        nudgeOrbit(0, 0, before / after);
                    }
                } else {
                    nudgeOrbit(
                        -(e.clientX - last.x) * ORBIT_RADIANS_PER_PIXEL,
                        (e.clientY - last.y) * ORBIT_RADIANS_PER_PIXEL,
                        1,
                    );
                    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
                }

                return;
            }

            if (last) {
                pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            }

            // First person without a compass: drag sideways to turn. Dragging
            // right pulls the scene right, so the view turns left.
            if (lastDragX === null || !firstPersonRef.current) {
                return;
            }

            const dx = e.clientX - lastDragX;
            lastDragX = e.clientX;

            if (dx !== 0) {
                onLookDragRef.current?.(-dx * DRAG_DEGREES_PER_PIXEL);
            }
        }

        function handleWheel(e: WheelEvent) {
            if (!followRef.current) {
                return;
            }

            e.preventDefault();
            nudgeOrbit(0, 0, Math.exp(e.deltaY * 0.001));
        }

        function handlePointerUp(e: PointerEvent) {
            pointers.delete(e.pointerId);
            lastDragX = null;

            if (!onMapClickRef.current || !downPos) {
                downPos = null;

                return;
            }

            const dx = e.clientX - downPos.x;
            const dy = e.clientY - downPos.y;
            downPos = null;

            if (Math.hypot(dx, dy) > 6) {
                return;
            }

            const rect = renderer.domElement.getBoundingClientRect();
            const ndc = new THREE.Vector2(
                ((e.clientX - rect.left) / rect.width) * 2 - 1,
                -((e.clientY - rect.top) / rect.height) * 2 + 1,
            );
            raycaster.setFromCamera(ndc, camera);
            // Hit buildings as well as the ground, so tapping a roof picks
            // that building rather than the ground behind it.
            const hit = raycaster
                .intersectObjects(scene.children, true)
                .find((h) => h.object instanceof THREE.Mesh);

            if (!hit) {
                return;
            }

            const coords = worldToPercent(hit.point.x, hit.point.z);
            onMapClickRef.current({
                x: Math.round(coords.x * 10) / 10,
                y: Math.round(coords.y * 10) / 10,
            });
        }

        renderer.domElement.addEventListener('pointerdown', handlePointerDown);
        renderer.domElement.addEventListener('pointerup', handlePointerUp);
        renderer.domElement.addEventListener('pointermove', handlePointerMove);
        renderer.domElement.addEventListener('pointercancel', handlePointerUp);
        renderer.domElement.addEventListener('wheel', handleWheel, {
            passive: false,
        });

        return () => {
            renderer.domElement.removeEventListener('wheel', handleWheel);
            cancelAnimationFrame(raf);
            resizeObserver.disconnect();
            renderer.domElement.removeEventListener(
                'pointerdown',
                handlePointerDown,
            );
            renderer.domElement.removeEventListener(
                'pointerup',
                handlePointerUp,
            );
            renderer.domElement.removeEventListener(
                'pointermove',
                handlePointerMove,
            );
            renderer.domElement.removeEventListener(
                'pointercancel',
                handlePointerUp,
            );
            controls.dispose();
            renderer.dispose();
            disposables.forEach((d) => d.dispose());
            sceneRef.current = null;
            container.removeChild(renderer.domElement);
        };
    }, []);

    useEffect(() => {
        const scene = sceneRef.current;

        if (!scene || !route || route.length < 2) {
            return;
        }

        const geometry = createRouteGeometry(
            route.map((p) => percentToWorld(p.x, p.y)),
        );
        const material = new THREE.MeshBasicMaterial({
            color: ROUTE_COLOR,
            transparent: true,
            opacity: 0.9,
            depthWrite: false,
            // Leg direction decides which way the triangles face; show both.
            side: THREE.DoubleSide,
        });
        const mesh = new THREE.Mesh(geometry, material);
        mesh.renderOrder = 1;
        scene.add(mesh);

        return () => {
            scene.remove(mesh);
            geometry.dispose();
            material.dispose();
        };
    }, [route]);

    return (
        <div
            className={cn(
                'relative aspect-[4/3] w-full overflow-hidden rounded-lg border border-sidebar-border/70 bg-sky-50 select-none dark:border-sidebar-border dark:bg-slate-950',
                // Pin placement (admin) passes previewPoint; plain taps don't.
                onMapClick &&
                    (previewPoint !== undefined
                        ? 'cursor-crosshair'
                        : 'cursor-pointer'),
                className,
            )}
        >
            <div ref={containerRef} className="absolute inset-0" />

            {points.map((point) => (
                <button
                    key={point.id}
                    type="button"
                    ref={(el) => {
                        if (el) {
                            pinRefs.current.set(point.id, el);
                        } else {
                            pinRefs.current.delete(point.id);
                        }
                    }}
                    style={{ display: 'none' }}
                    className="absolute flex -translate-x-1/2 -translate-y-full flex-col items-center"
                    onClick={(e) => {
                        e.stopPropagation();
                        onPointClick?.(point);
                    }}
                >
                    {labeledPins ? (
                        <span
                            className={cn(
                                'flex items-center gap-0.5 rounded-full border py-px pr-1.5 pl-0.5 text-[8px] leading-tight font-semibold whitespace-nowrap shadow-lg transition-transform hover:scale-105',
                                activeId === point.id
                                    ? 'scale-110 border-gold-300 bg-gold-400 text-brand-950'
                                    : 'border-white/30 bg-brand-900/90 text-white',
                            )}
                        >
                            <MapPin
                                className={cn(
                                    'size-[11px]',
                                    activeId === point.id
                                        ? 'fill-brand-900 text-gold-200'
                                        : 'fill-gold-400 text-brand-900',
                                )}
                            />
                            {point.name}
                        </span>
                    ) : (
                        <>
                            <MapPin
                                className={cn(
                                    'size-7 fill-red-500 text-red-700 drop-shadow-sm transition-transform hover:scale-110',
                                    activeId === point.id && 'scale-125',
                                )}
                            />
                            <span className="sr-only">{point.name}</span>
                        </>
                    )}
                </button>
            ))}

            {previewPoint && (
                <div
                    ref={previewRef}
                    style={{ display: 'none' }}
                    className="pointer-events-none absolute -translate-x-1/2 -translate-y-full animate-bounce"
                >
                    <MapPin className="size-7 fill-emerald-400 text-emerald-600 drop-shadow-sm" />
                </div>
            )}

            {people?.map((person) => (
                <div
                    key={person.id}
                    ref={(el) => {
                        if (el) {
                            personRefs.current.set(person.id, el);
                        } else {
                            personRefs.current.delete(person.id);
                        }
                    }}
                    style={{ display: 'none' }}
                    title={person.label}
                    className="group absolute size-3.5 -translate-x-1/2 -translate-y-1/2"
                >
                    <span
                        className={cn(
                            'absolute inset-0 animate-ping rounded-full opacity-60',
                            PERSON_COLORS[person.kind],
                        )}
                    />
                    <span
                        className={cn(
                            'relative block size-3.5 rounded-full border-2 border-white shadow-md',
                            PERSON_COLORS[person.kind],
                        )}
                    />
                    <span className="pointer-events-none absolute top-full left-1/2 mt-1 hidden -translate-x-1/2 rounded bg-background/90 px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap shadow group-hover:block">
                        {person.label}
                    </span>
                </div>
            ))}

            {follow && freeLook && (
                <button
                    type="button"
                    onClick={() => recenterRef.current()}
                    className="absolute top-1/2 right-2 flex -translate-y-1/2 items-center gap-1.5 rounded-full bg-background/95 px-3 py-2 text-sm font-semibold text-primary shadow-lg backdrop-blur transition-transform active:scale-95"
                >
                    <LocateFixed className="size-4" />
                    Recenter
                </button>
            )}

            {userLocation && !firstPerson && !follow && (
                <div
                    ref={userRef}
                    style={{ display: 'none' }}
                    className={cn(
                        'pointer-events-none absolute -translate-x-1/2 -translate-y-1/2',
                        labeledPins ? 'size-3' : 'size-4',
                    )}
                >
                    {!userLocation.stale && (
                        <span className="absolute inset-0 animate-ping rounded-full bg-sky-400 opacity-75" />
                    )}
                    <span
                        className={cn(
                            'relative block rounded-full border-2 border-white shadow-md',
                            labeledPins ? 'size-3' : 'size-4',
                            userLocation.stale ? 'bg-slate-400' : 'bg-sky-500',
                        )}
                    />
                    {userLocation.label ? (
                        <span
                            className={cn(
                                'absolute bottom-full left-1/2 -translate-x-1/2 rounded-full bg-sky-600 font-bold whitespace-nowrap text-white shadow-lg',
                                labeledPins
                                    ? 'mb-1 px-1.5 py-0.5 text-[8px] leading-tight'
                                    : 'mb-1.5 px-2.5 py-1 text-xs',
                            )}
                        >
                            {userLocation.label}
                        </span>
                    ) : (
                        <span className="sr-only">
                            {userLocation.stale
                                ? 'Your last known location'
                                : 'Your location'}
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}
