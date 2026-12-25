/*
 * The field of grains behind Sébastien's own public course page: nine thousand points of light that
 * gather into words, drawn with Three.js on a canvas filling `container` (which must be positioned).
 *
 *   const field = new GrainsField(THREE, container, { words: ['PHP', 'Git'] });
 *   field.set({ focusPx: [96, 256] });
 *   field.destroy();
 *
 * It is scenery: without WebGL the canvas goes away and the container's own background stays. With
 * « reduce motion » one still image is drawn, the word already formed. Nothing moves in a hidden tab.
 */
const DEFAULTS = {
    words: [], // none: the grains only float, and never gather
    count: 9000,
    mode: 'roam', // 'roam': one word after another, placed at random; 'fixed': the first word, held and centred
    focus: [0.02, 0.96], // where words may go, across: [left, width], fractions of the container
    focusPx: [90, 700], // and down: [top, height] in pixels
    maxWordPx: 170, // a word's greatest height, for a 230px body
    fillW: 0.62, // the greatest share of the zone's width a word takes
    holdMs: 4200, // a formed word
    scatterMs: 1200, // between two words
    formEase: 0.07, // how fast grains reach their word, per frame
    seed: null, // a number makes chance reproducible
    onWord: null, // (index) at each new word
    onState: null, // (state) whenever it changes, for the tests
};

function mulberry32(a) {
    return function () {
        a |= 0; a = a + 0x6D2B79F5 | 0;
        let t = Math.imul(a ^ a >>> 15, 1 | a);
        t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
        return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
}

export class GrainsField {
    constructor(three, container, opts) {
        this.three = three;
        this.box = container;
        this.o = Object.assign({}, DEFAULTS, opts || {});
        this.tw = 200;
        this.rnd = this.o.seed == null ? Math.random : mulberry32(this.o.seed);
        this.cv = document.createElement('canvas');
        this.cv.setAttribute('aria-hidden', 'true');
        this.cv.setAttribute('data-testid', 'grains-canvas');
        Object.assign(this.cv.style, { position: 'absolute', inset: '0', width: '100%', height: '100%', display: 'block', pointerEvents: 'none' });
        container.appendChild(this.cv);
        const fontReady = (document.fonts && document.fonts.load) ? document.fonts.load('italic 600 200px Fraunces').catch(() => null) : Promise.resolve();
        Promise.race([fontReady, new Promise((r) => setTimeout(r, 1500))]).then(() => {
            if (this.dead) return;
            try { this.setup(); }
            catch { // No WebGL.
                this.renderer = null; this.cv.remove();
                this.o.onState?.({ ready: false, unsupported: true });
            }
        });
    }

    /** Moves the zone the words may take; the grains go on from where they are. */
    set(patch) {
        this.o = Object.assign({}, this.o, patch);
        if (!this.renderer) return;
        this.roamFor = -1; this.resize(); this.publish();
    }

    destroy() {
        this.dead = true; cancelAnimationFrame(this.raf);
        if (this.ro) this.ro.disconnect();
        if (this.mq) this.mq.removeEventListener('change', this.onMotion);
        document.removeEventListener('visibilitychange', this.onMotion);
        if (this.renderer) this.renderer.dispose();
        this.cv.remove();
    }

    setup() {
        const T = this.three, N = this.N = this.o.count, R = this.rnd;
        const r = this.renderer = new T.WebGLRenderer({ canvas: this.cv, antialias: false, alpha: true });
        r.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        this.scene = new T.Scene();
        this.cam = new T.PerspectiveCamera(50, 1, 1, 5000); this.cam.position.set(0, 0, 900); this.cam.lookAt(0, 0, 0);
        this.pos = new Float32Array(N * 3); this.home = new Float32Array(N * 3); this.tgt = new Float32Array(N * 3);
        this.hn = new Float32Array(N * 3); this.seedArr = new Float32Array(N);
        const size = new Float32Array(N), tint = new Float32Array(N);
        for (let i = 0; i < N; i++) {
            this.hn[i * 3] = R() - .5; this.hn[i * 3 + 1] = R() - .5; this.hn[i * 3 + 2] = -1000 + R() * 1150;
            size[i] = 1.3 + R() * 2.7; tint[i] = R() < .22 ? 1 : 0; this.seedArr[i] = R() * 6.283;
        }
        const g = this.geo = new T.BufferGeometry();
        g.setAttribute('position', new T.BufferAttribute(this.pos, 3));
        this.size0 = size.slice(); this.size = size;
        g.setAttribute('aSize', new T.BufferAttribute(size, 1));
        g.setAttribute('aTint', new T.BufferAttribute(tint, 1));
        const m = new T.ShaderMaterial({
            transparent: true, depthWrite: false, blending: T.AdditiveBlending,
            uniforms: { uPx: { value: r.getPixelRatio() } },
            vertexShader: 'attribute float aSize;attribute float aTint;uniform float uPx;varying float vT;varying float vA;void main(){vec4 mv=modelViewMatrix*vec4(position,1.0);gl_Position=projectionMatrix*mv;gl_PointSize=aSize*uPx*(900.0/-mv.z);vT=aTint;vA=clamp(1.25-(-mv.z-600.0)/1300.0,0.12,1.0);}',
            fragmentShader: 'varying float vT;varying float vA;void main(){float d=length(gl_PointCoord-0.5);float a=smoothstep(0.5,0.05,d)*vA;vec3 c=mix(vec3(0.914,0.769,0.416),vec3(0.62,0.74,1.0),vT);gl_FragColor=vec4(c,a*0.85);}'
        });
        this.scene.add(new T.Points(g, m));
        this.ro = new ResizeObserver(() => this.resize()); this.ro.observe(this.box);
        this.mq = window.matchMedia('(prefers-reduced-motion: reduce)');
        this.onMotion = () => this.applyMotion();
        this.mq.addEventListener('change', this.onMotion); document.addEventListener('visibilitychange', this.onMotion);
        this.first = true; this.resize();
        this.showWord(0);
        this.applyMotion();
    }

    resize() {
        const w = this.box.clientWidth, h = this.box.clientHeight; if (!w || !h || !this.renderer) return;
        this.boxH = h; this.renderer.setSize(w, h, false); this.cam.aspect = w / h; this.cam.updateProjectionMatrix();
        this.visH = 2 * 900 * Math.tan(25 * Math.PI / 180); this.visW = this.visH * w / h;
        for (let i = 0; i < this.N; i++) {
            const j = i * 3, z = this.hn[j + 2], s = (900 - z) / 900;
            this.home[j] = this.hn[j] * this.visW * 1.15 * s; this.home[j + 1] = this.hn[j + 1] * this.visH * 1.15 * s; this.home[j + 2] = z;
            if (this.first) { this.pos[j] = this.home[j]; this.pos[j + 1] = this.home[j + 1]; this.pos[j + 2] = z; }
        }
        this.first = false;
        const fc = [this.o.focus[0], this.o.focusPx[0] / h, this.o.focus[1], this.o.focusPx[1] / h];
        this.fc = { cx: (fc[0] + fc[2] / 2 - .5) * this.visW, cy: (.5 - (fc[1] + fc[3] / 2)) * this.visH, w: fc[2] * this.visW, h: fc[3] * this.visH };
        if (this.pts) this.assign();
        if (this.still) this.renderStill();
    }

    sample(word) {
        const W = 1400, H = 320, c = document.createElement('canvas'); c.width = W; c.height = H;
        const x = c.getContext('2d'); x.fillStyle = '#fff'; x.font = 'italic 600 230px Fraunces, Georgia, serif'; x.textAlign = 'center'; x.textBaseline = 'middle';
        const tw = Math.max(x.measureText(word).width, 200); x.fillText(word, W / 2, 165);
        const d = x.getImageData(0, 0, W, H).data, pts = [];
        for (let y = 0; y < H; y += 3) for (let X = 0; X < W; X += 3) if (d[(y * W + X) * 4 + 3] > 140) pts.push([(X - W / 2) / tw, (165 - y) / tw]);
        for (let i = pts.length - 1; i > 0; i--) { const j = this.rnd() * (i + 1) | 0; const t = pts[i]; pts[i] = pts[j]; pts[j] = t; }
        this.tw = tw; return pts;
    }

    assign() {
        const F = this.fc, o = this.o, R = this.rnd;
        const capH = o.maxWordPx * this.visH / this.boxH;
        const ww = Math.min(F.w * o.fillW, 1000, capH * this.tw / 230);
        let sx = F.cx, sy = F.cy, mx = 0, my = 0;
        if (o.mode === 'roam') {
            const hw = ww / 2 + 40, hh = ww * 120 / this.tw + 20;
            const x0 = F.cx - F.w / 2 + hw, x1 = F.cx + F.w / 2 - hw, y0 = F.cy - F.h / 2 + hh, y1 = F.cy + F.h / 2 - hh;
            const cx = (v) => x1 < x0 ? F.cx : Math.max(x0, Math.min(x1, v)), cy = (v) => y1 < y0 ? F.cy : Math.max(y0, Math.min(y1, v));
            if (this.roamFor !== this.cur) {
                this.roamFor = this.cur;
                this.rx = cx(x0 + R() * (x1 - x0)); this.ry = cy(y0 + R() * (y1 - y0));
                const a = R() * 6.283, d = 160 + R() * 240;
                this.ex = cx(this.rx + Math.cos(a) * d); this.ey = cy(this.ry + Math.sin(a) * d);
            }
            sx = this.rx; sy = this.ry; mx = this.ex - this.rx; my = this.ey - this.ry;
        }
        if (this.still) { mx = 0; my = 0; }
        this.mv = [mx, my];
        this.k = Math.min(this.pts.length, (this.N * .75) | 0);
        const wordPx = ww * this.boxH / this.visH, sk = Math.max(.5, Math.min(1, wordPx / 900));
        for (let i = 0; i < this.N; i++) this.size[i] = (i < this.k && this.phase === 'form') ? Math.max(1, this.size0[i] * .62 * sk) : this.size0[i];
        this.geo.attributes.aSize.needsUpdate = true;
        for (let i = 0; i < this.N; i++) {
            const j = i * 3;
            if (i < this.k && this.phase === 'form') { const p = this.pts[i]; this.tgt[j] = sx + p[0] * ww; this.tgt[j + 1] = sy + p[1] * ww; this.tgt[j + 2] = (R() - .5) * 30; }
            else { this.tgt[j] = this.home[j]; this.tgt[j + 1] = this.home[j + 1]; this.tgt[j + 2] = this.home[j + 2]; }
        }
        // The word's box, in the container's pixels.
        const k = this.boxH / this.visH, hpx = ww * 230 / this.tw * k;
        this.wordRect = this.pts.length === 0 ? null : { cx: (sx + this.visW / 2) * k, cy: (this.visH / 2 - sy) * k, w: ww * k, h: hpx };
    }

    showWord(i) {
        this.cur = i; this.pts = this.o.words.length === 0 ? [] : this.sample(this.o.words[i]);
        this.dx = 0; this.dy = 0; this.phase = 'form'; this.t0 = performance.now(); this.assign();
        if (this.o.onWord) this.o.onWord(i);
        if (this.still) this.renderStill();
        this.publish();
    }

    applyMotion() {
        cancelAnimationFrame(this.raf); this.raf = 0;
        this.still = this.mq.matches;
        if (this.still) { this.phase = 'form'; this.assign(); this.renderStill(); }
        else if (!document.hidden) {
            // Back from a hidden tab, the word under way starts its hold again rather than jump.
            this.t0 = performance.now(); this.phase = 'form'; this.assign();
            this.raf = requestAnimationFrame((t) => this.loop(t));
        }
        this.publish();
    }

    renderStill() {
        if (!this.renderer) return;
        this.pos.set(this.tgt); this.geo.attributes.position.needsUpdate = true;
        this.renderer.render(this.scene, this.cam);
    }

    loop(now) {
        if (this.dead || this.still) return;
        const o = this.o, el = now - this.t0, hold = o.mode === 'fixed' || o.words.length === 0, H = o.holdMs;
        if (!hold) {
            if (this.phase === 'form' && el > H) { this.phase = 'scatter'; this.assign(); this.publish(); }
            if (el > H + o.scatterMs) this.showWord((this.cur + 1) % o.words.length);
            if (this.phase === 'form') { const q = Math.min(1, el / H), e = q * q * (3 - 2 * q); this.dx = this.mv[0] * e; this.dy = this.mv[1] * e; }
        } else if (this.phase !== 'form') { this.phase = 'form'; this.assign(); this.publish(); }
        const fe = o.formEase, t = now * .001, P = this.pos, G = this.tgt, S = this.seedArr, k = this.k, form = this.phase === 'form';
        for (let i = 0; i < this.N; i++) {
            const j = i * 3, inWord = form && i < k;
            const amp = inWord ? 1.5 : 22, e = inWord ? fe : .022, s = S[i];
            const tx = G[j] + (inWord ? this.dx : 0) + Math.sin(t * .6 + s) * amp;
            const ty = G[j + 1] + (inWord ? this.dy : 0) + Math.cos(t * .5 + s * 1.3) * amp;
            P[j] += (tx - P[j]) * e; P[j + 1] += (ty - P[j + 1]) * e; P[j + 2] += (G[j + 2] - P[j + 2]) * e;
        }
        this.geo.attributes.position.needsUpdate = true;
        this.renderer.render(this.scene, this.cam);
        this.raf = requestAnimationFrame((tt) => this.loop(tt));
    }

    publish() {
        this.o.onState?.({
            ready: !!this.renderer, word: this.o.words[this.cur], index: this.cur, phase: this.phase, mode: this.o.mode, ambient: this.o.words.length === 0,
            still: !!this.still, formEase: this.o.formEase, wordRect: this.wordRect ? { ...this.wordRect } : null, count: this.N,
        });
    }
}
