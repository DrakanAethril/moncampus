/**
 * The camera that reads the paper cards of « Cartes réponses »: opens it, hands its frames one at a
 * time to card_reader_worker.js, and gives back what was read. The pictures stay in this page.
 */
const MAX_SIDE = 2560;
const SLOW_SIDE = 1920;
const SLOW_MS = 260;

export class CardCamera {
    /**
     * @param {HTMLVideoElement} video
     * @param {string} workerUrl
     * @param {number[]} patterns the deck, card 1 first
     * @param {(cards: {number: number, side: ?number, corners: number[][]}[], width: number, height: number) => void} onCards
     */
    constructor(video, workerUrl, patterns, onCards) {
        this.video = video;
        this.onCards = onCards;
        this.maxSide = MAX_SIDE;
        this.slowFrames = 0;
        this.reading = false;
        this.busy = false;
        this.canvas = document.createElement('canvas');
        this.context = this.canvas.getContext('2d', { willReadFrequently: true });
        this.worker = new Worker(workerUrl);
        this.worker.postMessage({ type: 'deck', codes: patterns });
        this.worker.onmessage = (event) => this.#read(event.data);
        this.worker.onerror = () => { this.busy = false; };
    }

    /** Opens the camera at the back, or the one named. Throws what getUserMedia throws. */
    async open(deviceId = null) {
        this.#closeStream();
        const size = { width: { ideal: MAX_SIDE }, height: { ideal: 1440 } };
        const stream = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: deviceId ? { ...size, deviceId: { exact: deviceId } } : { ...size, facingMode: { ideal: 'environment' } },
        });
        // The page was left while the person was answering the browser's question.
        if (this.closed) {
            stream.getTracks().forEach((track) => track.stop());
            return;
        }
        this.stream = stream;
        this.video.srcObject = stream;
        await this.video.play();
    }

    get live() {
        return this.stream?.getVideoTracks()[0]?.readyState === 'live';
    }

    get deviceId() {
        return this.stream?.getVideoTracks()[0]?.getSettings().deviceId ?? null;
    }

    /** Frames are only looked at while cards are being read: the rest of the time the phone rests. */
    set active(active) {
        this.reading = active;
        if (active) this.#next();
    }

    close() {
        this.closed = true;
        this.reading = false;
        cancelAnimationFrame(this.frame);
        this.#closeStream();
        this.worker.terminate();
    }

    #closeStream() {
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        this.video.srcObject = null;
    }

    #next() {
        cancelAnimationFrame(this.frame);
        if (this.reading && !this.closed) this.frame = requestAnimationFrame(() => this.#send());
    }

    #send() {
        const { videoWidth, videoHeight } = this.video;
        if (this.busy) return;
        if (!videoWidth || !this.live) {
            this.#next();
            return;
        }
        const scale = Math.min(1, this.maxSide / Math.max(videoWidth, videoHeight));
        const width = Math.round(videoWidth * scale);
        const height = Math.round(videoHeight * scale);
        if (this.canvas.width !== width || this.canvas.height !== height) {
            this.canvas.width = width;
            this.canvas.height = height;
        }
        this.context.drawImage(this.video, 0, 0, width, height);
        const pixels = this.context.getImageData(0, 0, width, height).data.buffer;
        this.busy = true;
        this.worker.postMessage({ type: 'frame', pixels, width, height }, [pixels]);
    }

    #read({ cards, elapsed, width, height }) {
        this.busy = false;
        // A phone that cannot follow reads smaller pictures: more of them is worth more than detail.
        this.slowFrames = elapsed > SLOW_MS ? this.slowFrames + 1 : 0;
        if (this.slowFrames >= 5) this.maxSide = SLOW_SIDE;
        if (this.reading) this.onCards(cards, width, height);
        this.#next();
    }
}
