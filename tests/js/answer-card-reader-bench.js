/**
 * Bench of the paper card reader (assets/answer_card/card_reader_worker.js), in Node:
 *
 *     node tests/js/answer-card-reader-bench.js
 *
 * It draws synthetic classrooms - cards of every number held on every side, leaning, seen in
 * perspective, blurred, noisy, badly lit, a thumb on the margin, a dark jumper behind - and reads
 * them with the very file the browser runs. It fails (exit 1) when a card is read as something it is
 * not, when a picture without a card gives one, or when too many cards are missed.
 *
 * The deck is read from App\Service\AnswerCard\AnswerCardDeck itself, so that a card changed there and
 * nowhere else is caught here. What it cannot say is how a real camera behaves in a real room.
 */
'use strict';

const fs = require('fs');
const path = require('path');

const root = path.join(__dirname, '..', '..');
new Function(fs.readFileSync(path.join(root, 'assets/answer_card/card_reader_worker.js'), 'utf8'))();
const reader = globalThis.AnswerCardReader;
const php = fs.readFileSync(path.join(root, 'src/Service/AnswerCard/AnswerCardDeck.php'), 'utf8');
const codes = php.match(/PATTERNS = \[([\s\S]*?)\]/)[1].match(/\d+/g).map(Number);
reader.setDeck(codes);

let seed = 7;
const random = () => {
    seed = (seed + 0x6D2B79F5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;

    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};
const between = (a, b) => a + (b - a) * random();
const failures = [];

/** The printed card: 1 is black, 0 white, on a square of side 1 whose pattern takes 68 %. */
function ink(number, u, v) {
    const m = 0.16;
    const x = Math.floor((u - m) / 0.68 * 7);
    const y = Math.floor((v - m) / 0.68 * 7);
    if (x < 0 || y < 0 || x > 6 || y > 6) {
        return 0;
    }

    return 0 === x || 0 === y || 6 === x || 6 === y ? 1 : (codes[number - 1] >> ((y - 1) * 5 + x - 1)) & 1;
}

function drawCard(image, w, h, card) {
    const cos = Math.cos(card.roll), sin = Math.sin(card.roll);
    const cosYaw = Math.cos(card.yaw), sinYaw = Math.sin(card.yaw);
    const cosPitch = Math.cos(card.pitch), sinPitch = Math.sin(card.pitch);
    const distance = 6;
    // Inverse mapping: a pixel to the ray that crosses the card's plane.
    const xAxis = [cos * cosYaw, sin * cosPitch + cos * sinYaw * sinPitch, sin * sinPitch - cos * sinYaw * cosPitch];
    const yAxis = [-sin * cosYaw, cos * cosPitch - sin * sinYaw * sinPitch, cos * sinPitch + sin * sinYaw * cosPitch];
    const normal = [xAxis[1] * yAxis[2] - xAxis[2] * yAxis[1], xAxis[2] * yAxis[0] - xAxis[0] * yAxis[2], xAxis[0] * yAxis[1] - xAxis[1] * yAxis[0]];
    const reach = Math.ceil(card.size * 0.95);
    for (let py = Math.max(0, Math.floor(card.y - reach)); py < Math.min(h, card.y + reach); py++) {
        for (let px = Math.max(0, Math.floor(card.x - reach)); px < Math.min(w, card.x + reach); px++) {
            let light = 0, covered = 0;
            for (let s = 0; s < 9; s++) {
                const dx = (px + (s % 3 + 0.5) / 3 - card.x) / card.size;
                const dy = (py + (Math.floor(s / 3) + 0.5) / 3 - card.y) / card.size;
                const ray = [dx / distance, dy / distance, 1];
                const t = normal[2] * distance / (normal[0] * ray[0] + normal[1] * ray[1] + normal[2]);
                const p = [ray[0] * t, ray[1] * t, t - distance];
                const u = p[0] * xAxis[0] + p[1] * xAxis[1] + p[2] * xAxis[2] + 0.5;
                const v = p[0] * yAxis[0] + p[1] * yAxis[1] + p[2] * yAxis[2] + 0.5;
                if (u < 0 || v < 0 || u > 1 || v > 1) {
                    continue;
                }
                covered++;
                // Two thumbs hold the bottom corners, over the white and not over the pattern.
                const thumb = card.thumbs && Math.hypot(Math.min(u - 0.06, 0.94 - u, 0) || (u < 0.5 ? u - 0.05 : 0.95 - u), v - 0.97) < 0.12;
                light += thumb ? 150 : 1 === ink(card.number, u, v) ? 38 : 225;
            }
            if (covered > 0) {
                const i = py * w + px;
                image[i] = image[i] * (1 - covered / 9) + light / 9;
            }
        }
    }
}

function clutter(w, h) {
    const image = new Float32Array(w * h).fill(165);
    for (let n = 0; n < 240; n++) {
        const x0 = Math.floor(random() * w), y0 = Math.floor(random() * h);
        const bw = Math.floor(between(6, w / 9)), bh = Math.floor(between(6, h / 6)), tone = between(20, 235);
        const checks = random() < 0.2 ? Math.floor(between(3, 14)) : 0;
        for (let y = y0; y < Math.min(h, y0 + bh); y++) {
            for (let x = x0; x < Math.min(w, x0 + bw); x++) {
                image[y * w + x] = checks && (Math.floor(x / checks) + Math.floor(y / checks)) % 2 ? 255 - tone : tone;
            }
        }
    }

    return image;
}

/** What a camera adds: uneven light, blur, noise. */
function photograph(image, w, h, { blur, noise, dim }) {
    let current = image;
    for (let round = 0; round < 2 && blur > 0; round++) {
        for (const step of [1, w]) {
            const next = new Float32Array(current.length);
            const side = blur / (1 + 2 * blur);
            for (let i = 0; i < current.length; i++) {
                next[i] = current[i] * (1 - 2 * side) + (current[i - step] ?? current[i]) * side + (current[i + step] ?? current[i]) * side;
            }
            current = next;
        }
    }
    const grey = new Uint8Array(w * h);
    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const light = dim * (0.65 + 0.35 * x / w);
            grey[y * w + x] = Math.max(0, Math.min(255, current[y * w + x] * light + (random() + random() + random() - 1.5) * noise));
        }
    }

    return grey;
}

function classroom(w, h, size, conditions) {
    const image = clutter(w, h);
    const cards = [];
    const cell = size * 1.55;
    const columns = Math.floor(w / cell), rowsCount = Math.floor(h / cell);
    const numbers = Array.from({ length: 40 }, (_, i) => i + 1).sort(() => random() - 0.5);
    for (let n = 0; n < Math.min(40, columns * rowsCount); n++) {
        const side = Math.floor(random() * 4);
        const card = {
            number: numbers[n], side, size, thumbs: conditions.thumbs,
            x: (n % columns + 0.5) * w / columns, y: (Math.floor(n / columns) + 0.5) * h / rowsCount,
            // Side `side` up: the card turned that many quarters anticlockwise, plus a natural lean.
            roll: -side * Math.PI / 2 + between(-conditions.lean, conditions.lean),
            yaw: between(-conditions.turn, conditions.turn), pitch: between(-conditions.turn, conditions.turn),
        };
        // The jumper behind the card, sometimes nearly black.
        const tone = between(15, 120), half = size * 0.72;
        for (let y = Math.max(0, Math.floor(card.y - half)); y < Math.min(h, card.y + half); y++) {
            for (let x = Math.max(0, Math.floor(card.x - half)); x < Math.min(w, card.x + half); x++) {
                image[y * w + x] = tone;
            }
        }
        drawCard(image, w, h, card);
        cards.push(card);
    }

    return { grey: photograph(image, w, h, conditions), cards };
}

const rad = (degrees) => degrees * Math.PI / 180;
const easy = { blur: 0.4, noise: 10, dim: 1, lean: rad(8), turn: rad(15), thumbs: true };
const hard = { blur: 1, noise: 26, dim: 0.55, lean: rad(20), turn: rad(32), thumbs: true };
const scenes = [
    ['card of 34 px, good light', 1920, 1080, 34, easy, 0.6],
    ['card of 45 px, good light', 1920, 1080, 45, easy, 0.97],
    ['card of 45 px, hard', 1920, 1080, 45, hard, 0.6],
    ['card of 60 px, hard', 1920, 1080, 60, hard, 0.95],
    ['card of 90 px, hard', 1920, 1080, 90, hard, 0.97],
    ['card of 180 px, hard', 1920, 1080, 180, hard, 0.97],
    ['card of 420 px, hard', 1280, 720, 420, hard, 0.95],
    ['card of 60 px, hard, 2560 px frame', 2560, 1440, 60, hard, 0.95],
];
const only = process.argv[2] ? Number(process.argv[2]) : null;
for (const [label, w, h, size, conditions, expected] of scenes) {
    if (null !== only && only !== size) {
        continue;
    }
    let seen = 0, total = 0, wrong = 0, strangers = 0, elapsed = 0, frames = 0;
    for (let round = 0; round < (size > 100 ? 6 : 2); round++) {
        const scene = classroom(w, h, size, conditions);
        const held = new Map(scene.cards.map((card) => [card.number, card.side]));
        const read = new Map();
        for (let pass = 0; pass < 2; pass++) {
            const started = performance.now();
            const found = reader.read(scene.grey, w, h, pass);
            elapsed += performance.now() - started;
            frames++;
            for (const card of found) {
                if (!held.has(card.number)) {
                    strangers++;
                } else if (null !== card.side && card.side !== held.get(card.number)) {
                    wrong++;
                } else if (null !== card.side) {
                    read.set(card.number, true);
                }
            }
        }
        seen += read.size;
        total += held.size;
    }
    const rate = seen / total;
    console.log(`${label}: ${seen}/${total} read (${Math.round(100 * rate)} %), ${wrong} wrong, ${strangers} strangers, ${Math.round(elapsed / frames)} ms a frame`);
    if (wrong > 0 || strangers > 0 || rate < expected) {
        failures.push(label);
    }
}

if (null === only) {
    let ghosts = 0;
    for (let n = 0; n < 12; n++) {
        const grey = photograph(clutter(1280, 720), 1280, 720, { blur: 0.4, noise: 20, dim: 1 });
        ghosts += reader.read(grey, 1280, 720, 0).length + reader.read(grey, 1280, 720, 1).length;
    }
    console.log(`empty rooms: ${ghosts} card(s) seen where there is none`);
    if (ghosts > 0) {
        failures.push('empty rooms');
    }

    // Two cards, whatever the way they are turned, stay eight bits apart: two misread bits are safe.
    const turn = (code) => { let out = 0; for (let r = 0; r < 5; r++) { for (let c = 0; c < 5; c++) { if (code >> (r * 5 + c) & 1) { out |= 1 << (c * 5 + 4 - r); } } } return out; };
    const bits = (x) => x.toString(2).split('1').length - 1;
    const all = codes.flatMap((code, card) => { const t = [code]; for (let i = 0; i < 3; i++) { t.push(turn(t[i])); } return t.map((c) => [card, c]); });
    let nearest = 25;
    for (let i = 0; i < all.length; i++) { for (let j = i + 1; j < all.length; j++) { nearest = Math.min(nearest, bits(all[i][1] ^ all[j][1])); } }
    console.log(`deck: ${codes.length} cards, nearest two ${nearest} bits apart`);
    if (40 !== codes.length || nearest < 8) {
        failures.push('deck');
    }
}

if (failures.length > 0) {
    console.error(`\nFAILED: ${failures.join(', ')}`);
    process.exit(1);
}
console.log('\nOK');
