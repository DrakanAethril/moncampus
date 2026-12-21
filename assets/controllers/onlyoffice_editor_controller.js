import { Controller } from '@hotwired/stimulus';

/**
 * The OnlyOffice editor of a collaborative document, full page
 * (design/validated/collaborative-office-documents.md §4.2, §9).
 *
 * The configuration is asked of Formatool at every opening - signed, with the mode the voter reads
 * now - and never kept: the address of the file it carries lives ten minutes. The hub then says
 * only « something moved » on the file's private topic (a save, a freeze, a reopening, who is in);
 * the page asks for its configuration again and opens the editor afresh **only when the mode
 * changed** - reopening it for a mere save would throw its writer out mid-sentence.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['placeholder', 'message', 'online', 'state'];

    static values = {
        configUrl: String,
        apiUrl: String,
        hub: String,
        topic: String,
        mode: String,
        unavailable: String,
        online: String,
    };

    async connect() {
        if (!this.apiUrlValue) {
            return;
        }

        try {
            await this.#loadApi();
        } catch {
            this.#fail();
            return;
        }

        await this.#open();
        this.#listen();
    }

    disconnect() {
        this.source?.close();
        clearTimeout(this.timer);
        this.#destroy();
    }

    #loadApi() {
        if (window.DocsAPI) {
            return Promise.resolve();
        }

        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = this.apiUrlValue;
            script.async = true;
            script.onload = () => (window.DocsAPI ? resolve() : reject(new Error('DocsAPI missing')));
            script.onerror = () => reject(new Error('api.js did not load'));
            document.head.appendChild(script);
        });
    }

    async #fetchConfig() {
        const response = await fetch(this.configUrlValue, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (404 === response.status) {
            // No longer anybody's to open (the share closed, the class left): back to where one came from.
            window.location.reload();
            return null;
        }
        if (!response.ok) {
            throw new Error(`editor-config answered ${response.status}`);
        }

        return response.json();
    }

    async #open() {
        let answer;
        try {
            answer = await this.#fetchConfig();
        } catch {
            this.#fail();
            return;
        }
        if (!answer) {
            return;
        }

        this.#showPresence(answer.connected);
        this.#start(answer);
    }

    #start(answer) {
        this.#destroy();
        if (!this.hasPlaceholderTarget) {
            const placeholder = document.createElement('div');
            placeholder.id = 'cm-cd-onlyoffice';
            placeholder.dataset.onlyofficeEditorTarget = 'placeholder';
            this.element.querySelector('.cm-cd-editor__frame').prepend(placeholder);
        }

        this.currentMode = answer.mode;
        this.messageTarget.hidden = true;

        try {
            this.editor = new window.DocsAPI.DocEditor(this.placeholderTarget.id, {
                ...answer.config,
                width: '100%',
                height: '100%',
                type: window.matchMedia('(max-width: 700px)').matches ? 'mobile' : 'desktop',
                events: {
                    onError: () => {},
                },
            });
        } catch {
            this.#fail();
        }
    }

    #destroy() {
        try {
            this.editor?.destroyEditor();
        } catch {
            // Already gone with its frame.
        }
        this.editor = null;
    }

    #listen() {
        if (!this.hubValue || !this.topicValue) {
            return;
        }

        const url = new URL(this.hubValue);
        url.searchParams.append('topic', this.topicValue);
        this.source = new EventSource(url, { withCredentials: true });
        this.source.onmessage = () => this.#refreshSoon();
        // The hub replays nothing: whatever moved while the stream was down is asked for again.
        this.source.onopen = () => {
            if (this.wasLost) this.#refreshSoon();
            this.wasLost = false;
        };
        this.source.onerror = () => {
            this.wasLost = true;
        };
    }

    #refreshSoon() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.#refresh(), 1500);
    }

    async #refresh() {
        let answer;
        try {
            answer = await this.#fetchConfig();
        } catch {
            return;
        }
        if (!answer) {
            return;
        }

        this.#showPresence(answer.connected);
        if (answer.mode !== this.currentMode) {
            // Frozen, reopened: the bar's date belongs to the old mode - the page is drawn again whole.
            window.location.reload();
        }
    }

    #showPresence(names) {
        if (!this.hasOnlineTarget) {
            return;
        }
        this.onlineTarget.textContent = Array.isArray(names) && names.length > 0 ? this.onlineValue.replace('%names%', names.join(', ')) : '';
    }

    #fail() {
        this.#destroy();
        this.messageTarget.hidden = false;
    }
}
