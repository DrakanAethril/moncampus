/**
 * Reads the paper cards of « Cartes réponses » in one camera frame (design/validated/answer-cards.md).
 *
 * A classic worker, on purpose without a single import: a worker has no importmap, so an imported
 * module would be asked at an address AssetMapper never serves. The page gives it the deck once
 * ({type: 'deck'}) then one frame at a time ({type: 'frame'}), and it answers what it reads:
 * {number, side, corners}. **The picture never leaves the device** - only card numbers do, and the
 * page sends those.
 *
 * A card is a 7 x 7 grid: a black ring one module thick around 5 x 5 modules, printed on white. The
 * road from a frame to a card:
 *   1. grey levels, then dark / light against the mean of the neighbourhood (integral image);
 *   2. dark pixels grouped by runs, each group's outline reduced to its four corners;
 *   3. the 49 modules read through the perspective, the ring and the white margin checked;
 *   4. the 25 modules compared with the forty cards in their four orientations: two cards differ by
 *      eight modules at least, so two misread ones are still the right card;
 *   5. the printed side that points up is the answer.
 *
 * tests/js/answer-card-reader-bench.js runs this file in Node on synthetic classrooms.
 */
(function (scope) {
    'use strict';

    const MODULES = 7;
    const PAYLOAD = 5;
    const MAX_ERRORS = 2;
    const MIN_LIKENESS = 0.75;
    // Past this lean, two sides are almost as high as each other: nobody can say which letter is up.
    const MAX_TILT = 38 * Math.PI / 180;
    // How much darker than its neighbourhood a pixel must be. Each frame uses one of the two, so
    // that a card one setting misses (a finger on the margin, a dark jumper behind) gets the other.
    const THRESHOLDS = [0.13, 0.32];

    let deck = [];

    function rotateClockwise(code) {
        let out = 0;
        for (let row = 0; row < PAYLOAD; row++) {
            for (let col = 0; col < PAYLOAD; col++) {
                if (code >> (row * PAYLOAD + col) & 1) {
                    out |= 1 << (col * PAYLOAD + (PAYLOAD - 1 - row));
                }
            }
        }

        return out >>> 0;
    }

    /** @param {number[]} codes the 25-bit payload of each card, card 1 first */
    function setDeck(codes) {
        deck = [];
        codes.forEach((code, index) => {
            let turned = code >>> 0;
            for (let turns = 0; turns < 4; turns++) {
                deck.push({ number: index + 1, turns, code: turned });
                turned = rotateClockwise(turned);
            }
        });
    }

    function popcount(value) {
        let bits = value - ((value >>> 1) & 0x55555555);
        bits = (bits & 0x33333333) + ((bits >>> 2) & 0x33333333);

        return (((bits + (bits >>> 4)) & 0x0F0F0F0F) * 0x01010101) >>> 24;
    }

    /**
     * The card these 25 modules are, or null. Judged on both readings of them: as bits, at most
     * MAX_ERRORS misread; and as shades, because a module the noise tipped just over the middle
     * weighs little there when one plainly of the other colour weighs a lot.
     *
     * @param {Float32Array} shades how much lighter (+) or darker (-) than the middle each module is
     */
    function match(shades) {
        let code = 0;
        let energy = 0;
        for (let i = 0; i < shades.length; i++) {
            energy += shades[i] * shades[i];
            if (shades[i] < 0) {
                code |= 1 << i;
            }
        }
        let best = null;
        let likeness = 0;
        for (const card of deck) {
            if (popcount(card.code ^ code) > MAX_ERRORS) {
                continue;
            }
            let sum = 0;
            for (let i = 0; i < shades.length; i++) {
                sum += card.code >> i & 1 ? -shades[i] : shades[i];
            }
            if (sum > likeness) {
                likeness = sum;
                best = card;
            }
        }

        return likeness > MIN_LIKENESS * Math.sqrt(energy * shades.length) ? best : null;
    }

    function toGrey(rgba, width, height) {
        const grey = new Uint8Array(width * height);
        for (let i = 0, j = 0; i < grey.length; i++, j += 4) {
            grey[i] = (rgba[j] * 77 + rgba[j + 1] * 150 + rgba[j + 2] * 29) >> 8;
        }

        return grey;
    }

    /** A picture three times smaller, for the cards so close that their ring is wider than a window. */
    function shrink(grey, width, height, by) {
        const w = Math.floor(width / by);
        const h = Math.floor(height / by);
        const out = new Uint8Array(w * h);
        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
                let sum = 0;
                for (let dy = 0; dy < by; dy++) {
                    const row = (y * by + dy) * width + x * by;
                    for (let dx = 0; dx < by; dx++) {
                        sum += grey[row + dx];
                    }
                }
                out[y * w + x] = sum / (by * by);
            }
        }

        return { grey: out, width: w, height: h };
    }

    /**
     * The dark pixels as horizontal runs, grouped by union-find. Runs rather than pixels: a
     * classroom at 2560 x 1440 holds some hundred thousand of them where it holds four million pixels.
     */
    function darkRuns(grey, width, height, ratio) {
        const half = Math.max(10, Math.round(width / 64));
        const stride = width + 1;
        const integral = new Uint32Array(stride * (height + 1));
        for (let y = 0; y < height; y++) {
            let line = 0;
            for (let x = 0; x < width; x++) {
                line += grey[y * width + x];
                integral[(y + 1) * stride + x + 1] = integral[y * stride + x + 1] + line;
            }
        }

        let capacity = 1 << 16;
        let rows = new Uint16Array(capacity);
        let from = new Uint16Array(capacity);
        let to = new Uint16Array(capacity);
        let parent = new Int32Array(capacity);
        let count = 0;
        const find = (i) => {
            while (parent[i] !== i) {
                parent[i] = parent[parent[i]];
                i = parent[i];
            }

            return i;
        };
        const grow = () => {
            capacity *= 2;
            const copy = (Type, source) => {
                const target = new Type(capacity);
                target.set(source);

                return target;
            };
            rows = copy(Uint16Array, rows);
            from = copy(Uint16Array, from);
            to = copy(Uint16Array, to);
            parent = copy(Int32Array, parent);
        };

        const keep = 1 - ratio;
        let previousStart = 0;
        let previousEnd = 0;
        for (let y = 0; y < height; y++) {
            const top = Math.max(0, y - half);
            const bottom = Math.min(height, y + half + 1);
            const topRow = top * stride;
            const bottomRow = bottom * stride;
            const line = y * width;
            const rowStart = count;
            let cursor = previousStart;
            let start = -1;
            for (let x = 0; x <= width; x++) {
                let dark = false;
                if (x < width) {
                    const left = x > half ? x - half : 0;
                    const right = x + half + 1 < width ? x + half + 1 : width;
                    const sum = integral[bottomRow + right] - integral[topRow + right] - integral[bottomRow + left] + integral[topRow + left];
                    dark = grey[line + x] * (right - left) * (bottom - top) < sum * keep;
                }
                if (dark) {
                    if (start < 0) {
                        start = x;
                    }
                } else if (start >= 0) {
                    if (count === capacity) {
                        grow();
                    }
                    rows[count] = y;
                    from[count] = start;
                    to[count] = x - 1;
                    parent[count] = count;
                    while (cursor < previousEnd && to[cursor] < start) {
                        cursor++;
                    }
                    for (let k = cursor; k < previousEnd && from[k] < x; k++) {
                        const a = find(k);
                        const b = find(count);
                        if (a !== b) {
                            parent[Math.max(a, b)] = Math.min(a, b);
                        }
                    }
                    count++;
                    start = -1;
                }
            }
            previousStart = rowStart;
            previousEnd = count;
        }

        return { rows, from, to, count, find };
    }

    /** The outline of every group that could be a card: for each row and column, its two extremes. */
    function outlines(runs, width, height) {
        const boxes = new Map();
        for (let i = 0; i < runs.count; i++) {
            const root = runs.find(i);
            let box = boxes.get(root);
            if (undefined === box) {
                box = { x0: runs.from[i], x1: runs.to[i], y0: runs.rows[i], y1: runs.rows[i], area: 0 };
                boxes.set(root, box);
            }
            if (runs.from[i] < box.x0) { box.x0 = runs.from[i]; }
            if (runs.to[i] > box.x1) { box.x1 = runs.to[i]; }
            box.y1 = runs.rows[i];
            box.area += runs.to[i] - runs.from[i] + 1;
        }

        const kept = new Map();
        for (const [root, box] of boxes) {
            const w = box.x1 - box.x0 + 1;
            const h = box.y1 - box.y0 + 1;
            const fill = box.area / (w * h);
            if (w < 13 || h < 13 || w > width * 0.9 || h > height * 0.95 || w > h * 3 || h > w * 3 || fill < 0.2 || fill > 0.97) {
                continue;
            }
            box.left = new Int32Array(h).fill(1 << 30);
            box.right = new Int32Array(h).fill(-1);
            box.high = new Int32Array(w).fill(1 << 30);
            box.low = new Int32Array(w).fill(-1);
            kept.set(root, box);
        }
        for (let i = 0; i < runs.count; i++) {
            const box = kept.get(runs.find(i));
            if (undefined === box) {
                continue;
            }
            const y = runs.rows[i];
            const row = y - box.y0;
            if (runs.from[i] < box.left[row]) { box.left[row] = runs.from[i]; }
            if (runs.to[i] > box.right[row]) { box.right[row] = runs.to[i]; }
            for (let x = runs.from[i] - box.x0; x <= runs.to[i] - box.x0; x++) {
                if (y < box.high[x]) { box.high[x] = y; }
                box.low[x] = y;
            }
        }

        return kept.values();
    }

    /** Andrew's monotone chain; the points are pixel edges, so that a card's corner is not cut. */
    function hullOf(points) {
        points.sort((a, b) => a[0] - b[0] || a[1] - b[1]);
        const half = (list) => {
            const chain = [];
            for (const p of list) {
                while (chain.length > 1) {
                    const a = chain[chain.length - 2];
                    const b = chain[chain.length - 1];
                    if ((b[0] - a[0]) * (p[1] - a[1]) - (b[1] - a[1]) * (p[0] - a[0]) > 0) {
                        break;
                    }
                    chain.pop();
                }
                chain.push(p);
            }
            chain.pop();

            return chain;
        };

        return half(points).concat(half(points.slice().reverse()));
    }

    function areaOf(polygon) {
        let twice = 0;
        for (let i = 0; i < polygon.length; i++) {
            const a = polygon[i];
            const b = polygon[(i + 1) % polygon.length];
            twice += a[0] * b[1] - b[0] * a[1];
        }

        return Math.abs(twice) / 2;
    }

    function triangle(a, b, c) {
        return Math.abs((b[0] - a[0]) * (c[1] - a[1]) - (b[1] - a[1]) * (c[0] - a[0]));
    }

    /** The largest quadrilateral drawn on the hull: its corners, clockwise on screen. */
    function largestQuad(hull) {
        // A blurred outline makes a hull of many tiny sides: keep one point in n, corners survive.
        const step = Math.ceil(hull.length / 48);
        const h = step > 1 ? hull.filter((_, i) => 0 === i % step) : hull;
        const n = h.length;
        if (n < 4) {
            return null;
        }
        let best = 0;
        let quad = null;
        for (let a = 0; a < n - 2; a++) {
            let b = a + 1;
            let d = a + 3;
            for (let c = a + 2; c < n; c++) {
                while (b + 1 < c && triangle(h[a], h[b + 1], h[c]) >= triangle(h[a], h[b], h[c])) {
                    b++;
                }
                if (d <= c) {
                    d = c + 1;
                }
                while (d + 1 < n + a && triangle(h[a], h[c], h[(d + 1) % n]) >= triangle(h[a], h[c], h[d % n])) {
                    d++;
                }
                if (d >= n + a) {
                    break;
                }
                const area = triangle(h[a], h[b], h[c]) + triangle(h[a], h[c], h[d % n]);
                if (area > best) {
                    best = area;
                    quad = [h[a], h[b], h[c], h[d % n]];
                }
            }
        }

        return null === quad ? null : { corners: quad, area: best / 2 };
    }

    /**
     * Each side refitted on the outline points that lie along it: the corners then come from whole
     * edges rather than from four pixels, which is what makes a far card readable.
     */
    function refine(corners, points) {
        const lines = [];
        for (let i = 0; i < 4; i++) {
            const a = corners[i];
            const b = corners[(i + 1) % 4];
            const dx = b[0] - a[0];
            const dy = b[1] - a[1];
            const length = Math.hypot(dx, dy);
            if (length < 6) {
                return null;
            }
            const reach = Math.max(1.3, length * 0.045);
            let n = 0, sx = 0, sy = 0, sxx = 0, syy = 0, sxy = 0;
            for (const p of points) {
                const along = ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / (length * length);
                const away = Math.abs((p[0] - a[0]) * dy - (p[1] - a[1]) * dx) / length;
                if (along > 0.1 && along < 0.9 && away < reach) {
                    n++; sx += p[0]; sy += p[1]; sxx += p[0] * p[0]; syy += p[1] * p[1]; sxy += p[0] * p[1];
                }
            }
            if (n < 5) {
                lines.push({ x: a[0], y: a[1], dx: dx / length, dy: dy / length });
                continue;
            }
            const mx = sx / n;
            const my = sy / n;
            const angle = 0.5 * Math.atan2(2 * (sxy / n - mx * my), sxx / n - mx * mx - (syy / n - my * my));
            lines.push({ x: mx, y: my, dx: Math.cos(angle), dy: Math.sin(angle) });
        }

        const out = [];
        for (let i = 0; i < 4; i++) {
            const p = lines[(i + 3) % 4];
            const q = lines[i];
            const cross = p.dx * q.dy - p.dy * q.dx;
            if (Math.abs(cross) < 0.2) {
                return null;
            }
            const t = ((q.x - p.x) * q.dy - (q.y - p.y) * q.dx) / cross;
            const corner = [p.x + t * p.dx, p.y + t * p.dy];
            if (Math.hypot(corner[0] - corners[i][0], corner[1] - corners[i][1]) > 0.2 * Math.hypot(corners[(i + 1) % 4][0] - corners[i][0], corners[(i + 1) % 4][1] - corners[i][1]) + 3) {
                return null;
            }
            out.push(corner);
        }

        return out;
    }

    /** The projection of the unit square onto four corners (Heckbert's closed form). */
    function projection(c) {
        const [p0, p1, p2, p3] = c;
        const dx1 = p1[0] - p2[0], dx2 = p3[0] - p2[0], sx = p0[0] - p1[0] + p2[0] - p3[0];
        const dy1 = p1[1] - p2[1], dy2 = p3[1] - p2[1], sy = p0[1] - p1[1] + p2[1] - p3[1];
        const det = dx1 * dy2 - dx2 * dy1;
        if (Math.abs(det) < 1e-6) {
            return null;
        }
        const g = (sx * dy2 - dx2 * sy) / det;
        const h = (dx1 * sy - sx * dy1) / det;
        const a = p1[0] - p0[0] + g * p1[0], b = p3[0] - p0[0] + h * p3[0];
        const d = p1[1] - p0[1] + g * p1[1], e = p3[1] - p0[1] + h * p3[1];

        return (u, v) => {
            const w = g * u + h * v + 1;

            return [(a * u + b * v + p0[0]) / w, (d * u + e * v + p0[1]) / w];
        };
    }

    function readModules(image, corners) {
        const { grey, width, height } = image;
        const project = projection(corners);
        if (null === project) {
            return null;
        }
        // Outline points are pixel edges; pixel (x, y) covers [x, x + 1[, hence the half pixel.
        const at = (u, v) => {
            const p = project(u / MODULES, v / MODULES);
            const x = p[0] - 0.5;
            const y = p[1] - 0.5;
            const xi = Math.floor(x);
            const yi = Math.floor(y);
            if (xi < 0 || yi < 0 || xi + 1 >= width || yi + 1 >= height) {
                return -1;
            }
            const fx = x - xi;
            const fy = y - yi;
            const i = yi * width + xi;

            return (grey[i] * (1 - fx) + grey[i + 1] * fx) * (1 - fy) + (grey[i + width] * (1 - fx) + grey[i + width + 1] * fx) * fy;
        };

        let margin = 0;
        const outside = [];
        for (let i = 0; i < MODULES; i++) {
            for (const [u, v] of [[i + 0.5, -0.7], [i + 0.5, MODULES + 0.7], [-0.7, i + 0.5], [MODULES + 0.7, i + 0.5]]) {
                const value = at(u, v);
                if (value >= 0) {
                    outside.push(value);
                    margin += value;
                }
            }
        }
        if (outside.length < 20) {
            return null;
        }
        margin /= outside.length;

        const values = new Float32Array(MODULES * MODULES);
        let ring = 0;
        for (let row = 0; row < MODULES; row++) {
            for (let col = 0; col < MODULES; col++) {
                let sum = 0;
                for (const dv of [0.32, 0.5, 0.68]) {
                    for (const du of [0.32, 0.5, 0.68]) {
                        const value = at(col + du, row + dv);
                        if (value < 0) {
                            return null;
                        }
                        sum += value;
                    }
                }
                values[row * MODULES + col] = sum / 9;
                if (0 === row || 0 === col || MODULES - 1 === row || MODULES - 1 === col) {
                    ring += sum / 9;
                }
            }
        }
        ring /= 24;
        if (margin - ring < 22) {
            return null;
        }

        const middle = (margin + ring) / 2;
        let brokenRing = 0;
        for (let i = 0; i < MODULES * MODULES; i++) {
            const row = Math.floor(i / MODULES);
            const col = i % MODULES;
            if ((0 === row || 0 === col || MODULES - 1 === row || MODULES - 1 === col) && values[i] > middle) {
                brokenRing++;
            }
        }
        // Two modules of ring and a quarter of the margin may hide under a finger or a shadow.
        if (brokenRing > 2 || outside.filter((value) => value < middle).length > outside.length * 0.28) {
            return null;
        }

        const reach = (margin - ring) / 2;
        const shades = new Float32Array(PAYLOAD * PAYLOAD);
        for (let row = 0; row < PAYLOAD; row++) {
            for (let col = 0; col < PAYLOAD; col++) {
                const i = (row + 1) * MODULES + col + 1;
                // A module as small as the blur takes the colour of its neighbours: give it back.
                const sharp = values[i] + 0.25 * (4 * values[i] - values[i - 1] - values[i + 1] - values[i - MODULES] - values[i + MODULES]);
                shades[row * PAYLOAD + col] = Math.max(-1, Math.min(1, (sharp - middle) / reach));
            }
        }

        return shades;
    }

    /**
     * Which printed side points up: 0 the top, 1 the right, 2 the bottom, 3 the left - or null when
     * the card leans too much to tell.
     */
    function sideUp(corners, turns) {
        const cx = (corners[0][0] + corners[1][0] + corners[2][0] + corners[3][0]) / 4;
        const cy = (corners[0][1] + corners[1][1] + corners[2][1] + corners[3][1]) / 4;
        let best = null;
        let lean = MAX_TILT;
        for (let i = 0; i < 4; i++) {
            const a = corners[i];
            const b = corners[(i + 1) % 4];
            const tilt = Math.abs(Math.atan2((a[0] + b[0]) / 2 - cx, cy - (a[1] + b[1]) / 2));
            if (tilt < lean) {
                lean = tilt;
                best = i;
            }
        }

        // The pattern was matched after `turns` quarter turns clockwise: what is seen on side i was
        // printed `turns` sides before.
        return null === best ? null : (best - turns + 4) % 4;
    }

    function readImage(image, ratio, scale, found) {
        const runs = darkRuns(image.grey, image.width, image.height, ratio);
        for (const box of outlines(runs, image.width, image.height)) {
            const points = [];
            for (let row = 0; row < box.left.length; row++) {
                if (box.right[row] >= 0) {
                    points.push([box.left[row], box.y0 + row + 0.5], [box.right[row] + 1, box.y0 + row + 0.5]);
                }
            }
            for (let col = 0; col < box.high.length; col++) {
                if (box.low[col] >= 0) {
                    points.push([box.x0 + col + 0.5, box.high[col]], [box.x0 + col + 0.5, box.low[col] + 1]);
                }
            }
            const hull = hullOf(points.slice());
            const quad = largestQuad(hull);
            // Noise bites into the outline of a far card: a pixel weighs more there than on a near one.
            if (null === quad || quad.area < 120 || quad.area < areaOf(hull) * (0.9 - 2.6 / Math.sqrt(quad.area))) {
                continue;
            }
            for (const corners of [refine(quad.corners, points), quad.corners]) {
                if (null === corners) {
                    continue;
                }
                const shades = readModules(image, corners);
                const card = null === shades ? null : match(shades);
                if (null !== card) {
                    if (!found.has(card.number)) {
                        found.set(card.number, {
                            number: card.number,
                            side: sideUp(corners, card.turns),
                            corners: corners.map((p) => [p[0] * scale, p[1] * scale]),
                        });
                    }
                    break;
                }
            }
        }
    }

    /**
     * @param {Uint8Array} grey
     *
     * @return {{number: number, side: ?number, corners: number[][]}[]}
     */
    function read(grey, width, height, pass) {
        const found = new Map();
        const ratio = THRESHOLDS[pass % THRESHOLDS.length];
        readImage({ grey, width, height }, ratio, 1, found);
        if (width >= 900) {
            readImage(shrink(grey, width, height, 3), ratio, 3, found);
        }

        return [...found.values()];
    }

    let pass = 0;
    scope.AnswerCardReader = { setDeck, toGrey, read };

    if ('function' === typeof scope.postMessage && 'undefined' === typeof scope.document) {
        scope.onmessage = (event) => {
            const message = event.data;
            if ('deck' === message.type) {
                setDeck(message.codes);

                return;
            }
            const started = Date.now();
            const grey = toGrey(new Uint8ClampedArray(message.pixels), message.width, message.height);
            const cards = read(grey, message.width, message.height, pass++);
            // The buffer goes back with the answer, to be filled again: no garbage at every frame.
            scope.postMessage({ cards, elapsed: Date.now() - started, width: message.width, height: message.height, pixels: message.pixels }, [message.pixels]);
        };
    }
})('undefined' === typeof self ? globalThis : self);
