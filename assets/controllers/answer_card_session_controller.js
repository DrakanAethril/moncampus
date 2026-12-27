import { Controller } from '@hotwired/stimulus';
import { CardCamera } from '../answer_card/camera.js';

/**
 * A « Cartes réponses » session, on the page the class sees and on the phone that reads the cards
 * (design/validated/answer-cards.md). The server holds every rule and draws every fragment; this
 * controller sends gestures, swaps in the answer, and turns what the camera sees into votes.
 *
 * Each gesture names the question and the vote it was made on, so a late one changes nothing. A card
 * counts after two identical reads: one frame is not proof. The reader looks at every other frame its
 * own way, so the two reads are close in time rather than consecutive.
 */
const SAME_READ_MS = 1600;
const SEND_EVERY_MS = 300;
const DRAWN_MS = 380;
const POLL_MS = 4000;
const CONFIRM_MS = 4000;
const LETTERS = 'ABCD';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['stage', 'steps', 'controls', 'screen', 'phone', 'reader', 'video', 'overlay', 'cameraMessage', 'cameraRetry', 'cameraPick', 'names', 'webcam', 'offline', 'number', 'letter', 'missing'];

    static values = { stateUrl: String, actUrl: String, indexUrl: String, csrf: String, mercureUrl: String, topic: String, workerUrl: String, deck: Object, state: Object, messages: Object };

    connect() {
        this.state = this.stateValue;
        this.sides = this.deckValue.sides;
        this.reads = new Map();
        this.sent = new Map();
        this.queue = new Map();
        // The projected page never colours a card right or wrong: the class is looking.
        this.projected = this.hasStageTarget;

        this.pointerDown = () => { this.pressing = true; };
        this.pointerUp = () => setTimeout(() => {
            this.pressing = false;
            if (this.waitingControls !== undefined) this.#drawControls(this.waitingControls);
        }, 60);
        this.visible = () => this.#visibilityChanged();
        this.controlsTarget.addEventListener('pointerdown', this.pointerDown);
        window.addEventListener('pointerup', this.pointerUp);
        window.addEventListener('pointercancel', this.pointerUp);
        document.addEventListener('visibilitychange', this.visible);

        this.#listen();
        this.sender = setInterval(() => this.#sendReads(), SEND_EVERY_MS);
        this.poller = setInterval(() => {
            if (!document.hidden && this.source?.readyState !== EventSource.OPEN) this.#refresh();
        }, POLL_MS);
        this.#stayAwake();
        if (!this.readerTarget.hidden) this.#startCamera();
    }

    disconnect() {
        this.gone = true;
        clearInterval(this.sender);
        clearInterval(this.poller);
        clearTimeout(this.confirmTimer);
        this.source?.close();
        this.camera?.close();
        this.wakeLock?.release?.().catch(() => {});
        this.controlsTarget.removeEventListener('pointerdown', this.pointerDown);
        window.removeEventListener('pointerup', this.pointerUp);
        window.removeEventListener('pointercancel', this.pointerUp);
        document.removeEventListener('visibilitychange', this.visible);
    }

    // ------------------------------------------------------------------ gestures

    act({ currentTarget }) {
        this.#act(currentTarget.dataset.act, JSON.parse(currentTarget.dataset.params || '{}'));
    }

    async toggleNames() {
        const on = this.namesTarget.getAttribute('aria-pressed') !== 'true';
        if (await this.#act('names', { on })) this.namesTarget.setAttribute('aria-pressed', String(on));
    }

    /** Two clicks: the button says what the second one does. */
    end({ currentTarget }) {
        if (currentTarget.dataset.armed) {
            this.#act('end');
            return;
        }
        const label = currentTarget.textContent;
        currentTarget.dataset.armed = '1';
        currentTarget.textContent = currentTarget.dataset.confirm;
        this.confirmTimer = setTimeout(() => {
            delete currentTarget.dataset.armed;
            currentTarget.textContent = label;
        }, CONFIRM_MS);
    }

    openLetter({ currentTarget }) {
        const letter = Number(currentTarget.dataset.letter);
        this.opened = this.opened === letter ? null : letter;
        this.#showLetter();
    }

    async fullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen();
            return;
        }
        if (this.screenTarget.classList.contains('is-full')) {
            this.screenTarget.classList.remove('is-full');
            return;
        }
        try {
            await this.screenTarget.requestFullscreen();
        } catch {
            // No such thing on an iPhone, or refused: the page is covered instead, a click ends it.
            this.screenTarget.classList.add('is-full');
            this.screenTarget.addEventListener('click', () => this.screenTarget.classList.remove('is-full'), { once: true });
        }
    }

    async toggleWebcam() {
        const on = this.readerTarget.hidden;
        this.webcamTarget.setAttribute('aria-pressed', String(on));
        this.readerTarget.hidden = !on;
        this.phoneTarget.hidden = on;
        if (!on) {
            this.camera?.close();
            this.camera = null;
            return;
        }
        this.#startCamera();
        await this.#refresh(true);
    }

    // ------------------------------------------------------------------ talking with the server

    async #act(action, params = {}) {
        const { position, round } = this.state;
        const data = await this.#ask(this.actUrlValue, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ ...params, action, position, round, controls: !this.readerTarget.hidden, _token: this.csrfValue }),
        });
        if (data) this.#apply(data);

        return data !== null;
    }

    async #refresh(force = false) {
        if (this.refreshing) {
            this.askAgain = true;
            return;
        }
        this.refreshing = true;
        const data = await this.#ask(`${this.stateUrlValue}${this.readerTarget.hidden ? '' : '?controls=1'}`, { headers: { Accept: 'application/json' } });
        this.refreshing = false;
        if (data) this.#apply(data, force);
        if (this.askAgain) {
            this.askAgain = false;
            this.#refresh();
        }
    }

    /** Null when the network lost it: the warning shows, and whoever asked tries again. */
    async #ask(url, options) {
        let response;
        try {
            response = await fetch(url, options);
        } catch {
            this.offlineTarget.hidden = false;
            return null;
        }
        if (this.gone) return null;
        if (response.status === 404) {
            this.#leave(this.indexUrlValue);
            return null;
        }
        // Signed out meanwhile, or a token of an older session: the page itself knows what to say.
        if (response.redirected || response.status === 401 || response.status === 403) {
            this.#leave(window.location.href);
            return null;
        }
        this.offlineTarget.hidden = response.ok;

        return response.ok ? response.json() : null;
    }

    #apply(data, force = false) {
        if (this.gone) return;
        if (data.url) {
            this.#leave(data.url);
            return;
        }
        // Two answers may cross: the older one says nothing any more.
        if (data.revision < this.state.revision) return;
        const moved = data.position !== this.state.position || data.round !== this.state.round;
        const phase = data.phase !== this.state.phase;
        const news = force || data.revision !== this.state.revision;
        this.state = { revision: data.revision, position: data.position, round: data.round, phase: data.phase, options: data.options, right: data.right };
        if (moved || phase) this.#forgetReads();
        if (moved) this.opened = null;
        if (this.camera) this.camera.active = data.phase === 'scan';
        if (!news) return;

        if (this.hasStageTarget) this.stageTarget.innerHTML = data.stage;
        if (this.hasStepsTarget) this.stepsTarget.innerHTML = data.steps;
        if (this.hasNumberTarget) this.numberTarget.textContent = this.numberTarget.dataset.one.replace('__N__', data.position + 1);
        if (data.controls !== null) this.#drawControls(data.controls);
    }

    /** Never under a finger: a button replaced between press and release loses its click. */
    #drawControls(html) {
        if (this.pressing) {
            this.waitingControls = html;
            return;
        }
        this.waitingControls = undefined;
        const focused = this.controlsTarget.contains(document.activeElement) ? document.activeElement : null;
        const place = focused?.dataset.act ? `[data-act="${focused.dataset.act}"]` : focused?.dataset.letter ? `[data-letter="${focused.dataset.letter}"]` : null;
        const wasOpen = this.hasMissingTarget && this.missingTarget.open;
        this.controlsTarget.innerHTML = html;
        if (wasOpen && this.hasMissingTarget) this.missingTarget.open = true;
        if (place) this.controlsTarget.querySelector(place)?.focus({ preventScroll: true });
        this.#showLetter();
    }

    #showLetter() {
        this.letterTargets.forEach((panel, rank) => { panel.hidden = rank !== this.opened; });
        this.controlsTarget.querySelectorAll('[data-letter]').forEach((button) => button.setAttribute('aria-expanded', String(Number(button.dataset.letter) === this.opened)));
    }

    #listen() {
        if (!this.mercureUrlValue) return;
        const url = new URL(this.mercureUrlValue, window.location.href);
        url.searchParams.append('topic', this.topicValue);
        this.source = new EventSource(url, { withCredentials: true });
        this.source.onmessage = (event) => {
            if (JSON.parse(event.data).revision !== this.state.revision) this.#refresh();
        };
        // The hub replays nothing: what was said while the stream was down is asked for.
        this.source.onopen = () => this.#refresh();
    }

    #leave(url) {
        this.gone = true;
        this.camera?.close();
        window.location.assign(url);
    }

    #visibilityChanged() {
        if (document.hidden) return;
        this.#stayAwake();
        this.#refresh();
        // A phone takes the camera back from a page put aside.
        if (this.camera && !this.camera.live && !this.readerTarget.hidden) this.#startCamera();
    }

    async #stayAwake() {
        try {
            this.wakeLock = await navigator.wakeLock?.request('screen');
        } catch {
            this.wakeLock = null;
        }
    }

    // ------------------------------------------------------------------ the camera

    retryCamera() {
        this.#startCamera();
    }

    pickCamera() {
        this.#startCamera(this.cameraPickTarget.value);
    }

    async #startCamera(deviceId = null) {
        this.#say(this.messagesValue.starting);
        this.cameraRetryTarget.hidden = true;
        this.camera?.close();
        const camera = new CardCamera(this.videoTarget, this.workerUrlValue, this.deckValue.patterns, (cards, width, height) => this.#seen(cards, width, height));
        this.camera = camera;
        try {
            if (!navigator.mediaDevices?.getUserMedia) throw new DOMException('', 'NotFoundError');
            await camera.open(deviceId);
        } catch (error) {
            // Replaced by another camera, or the page left, while this one was opening.
            if (this.camera !== camera || camera.closed) return;
            const reason = { NotAllowedError: 'refused', SecurityError: 'refused', NotReadableError: 'busy', AbortError: 'busy' }[error.name] ?? 'none';
            this.#say(this.messagesValue[reason]);
            this.cameraRetryTarget.hidden = false;
            return;
        }
        if (this.camera !== camera) return;
        this.#say('');
        camera.active = this.state.phase === 'scan';
        this.#listCameras();
    }

    #say(message) {
        this.cameraMessageTarget.textContent = message;
        this.cameraMessageTarget.hidden = message === '';
    }

    async #listCameras() {
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput' && device.deviceId);
        this.cameraPickTarget.hidden = devices.length < 2;
        this.cameraPickTarget.replaceChildren(...devices.map((device, index) => new Option(device.label || `${index + 1}`, device.deviceId, false, device.deviceId === this.camera?.deviceId)));
    }

    #seen(cards, width, height) {
        const now = performance.now();
        for (const card of cards) {
            const option = card.side === null ? -1 : LETTERS.indexOf(this.sides[card.number - 1][card.side]);
            const playable = option >= 0 && option < this.state.options;
            const before = this.reads.get(card.number);
            const twice = playable && before?.option === option && now - before.at < SAME_READ_MS;
            this.reads.set(card.number, { option: playable ? option : -1, at: now, corners: card.corners, confirmed: twice });
            if (twice && this.sent.get(card.number) !== option) this.queue.set(card.number, option);
        }
        this.#draw(width, height, now);
    }

    async #sendReads() {
        if (this.sending || this.queue.size === 0 || this.state.phase !== 'scan') return;
        const batch = [...this.queue];
        this.queue.clear();
        this.sending = true;
        batch.forEach(([card, option]) => this.sent.set(card, option));
        const { position, round } = this.state;
        const arrived = await this.#act('read', { reads: batch.map(([card, option]) => ({ card, option })) });
        this.sending = false;
        // Lost on the way: read again, unless the class has moved on.
        if (!arrived && position === this.state.position && round === this.state.round) batch.forEach(([card]) => this.sent.delete(card));
    }

    #forgetReads() {
        this.reads.clear();
        this.sent.clear();
        this.queue.clear();
        const canvas = this.overlayTarget;
        canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
    }

    /** Frames the cards over the picture, which the page shows whole in its box (object-fit: contain). */
    #draw(width, height, now) {
        const canvas = this.overlayTarget;
        const ratio = window.devicePixelRatio || 1;
        const boxWidth = Math.round(canvas.clientWidth * ratio);
        const boxHeight = Math.round(canvas.clientHeight * ratio);
        if (canvas.width !== boxWidth || canvas.height !== boxHeight) {
            canvas.width = boxWidth;
            canvas.height = boxHeight;
        }
        const scale = Math.min(boxWidth / width, boxHeight / height);
        const left = (boxWidth - width * scale) / 2;
        const top = (boxHeight - height * scale) / 2;
        const context = canvas.getContext('2d');
        context.clearRect(0, 0, boxWidth, boxHeight);
        for (const read of this.reads.values()) {
            if (now - read.at > DRAWN_MS || read.option < 0) continue;
            const points = read.corners.map(([x, y]) => [left + x * scale, top + y * scale]);
            const colour = !read.confirmed ? '#f2a51d' : this.projected || this.state.right === null ? '#1f7ed0' : read.option === this.state.right ? '#1f9d5b' : '#d1452f';
            context.beginPath();
            points.forEach(([x, y], index) => (index ? context.lineTo(x, y) : context.moveTo(x, y)));
            context.closePath();
            context.lineWidth = 3.5 * ratio;
            context.strokeStyle = colour;
            context.setLineDash(read.confirmed ? [] : [7 * ratio, 5 * ratio]);
            context.stroke();
            if (!read.confirmed || this.projected) continue;
            const x = Math.max(...points.map((point) => point[0]));
            const y = Math.min(...points.map((point) => point[1]));
            const radius = 10 * ratio;
            context.setLineDash([]);
            context.beginPath();
            context.arc(x, y, radius, 0, 2 * Math.PI);
            context.fillStyle = colour;
            context.fill();
            context.fillStyle = '#fff';
            context.font = `700 ${13 * ratio}px sans-serif`;
            context.textAlign = 'center';
            context.textBaseline = 'middle';
            context.fillText(LETTERS[read.option], x, y + ratio);
        }
    }
}
