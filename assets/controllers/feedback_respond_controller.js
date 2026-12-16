import { Controller } from '@hotwired/stimulus';
import Questionnaire, { closingMessage, escapeHtml } from '../feedback/questionnaire.js';

/**
 * A feedback's public page (App\Controller\Feedback\PublicController): the questionnaire, kept in this
 * tab until it is sent, and the message shown in its place when there is none to answer.
 *
 * Everything is sent once, at the end. The draft lives in sessionStorage with the submission key:
 * a reload takes both back, and the same key sent twice is one response - so « Renvoyer » is always
 * safe, whatever became of the first attempt.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static values = {
        questionnaire: Object,
        texts: Object,
        // By refusal (App\Service\Feedback\FeedbackRefusal), and `recorded`: {icon, level, title, text, button, url}.
        // Without a title, the text is the author's closing message.
        messages: Object,
        // The refusal this page opens on, or nothing: the questionnaire then.
        state: String,
        logoUrl: String,
        url: String,
        storageKey: String,
        opensIn: Number,
    };

    connect() {
        this.texts = this.textsValue;
        this.fitToKeyboard = () => this.element.style.setProperty('--cm-fb-height', `${window.visualViewport.height}px`);
        window.visualViewport?.addEventListener('resize', this.fitToKeyboard);
        this.onOnline = () => {
            if (this.isOffline) this.#send();
        };
        window.addEventListener('online', this.onOnline);

        const doc = this.stateValue ? { elements: [] } : this.questionnaireValue;
        this.screens = new Questionnaire(this.element, {
            texts: this.texts,
            logoUrl: this.logoUrlValue,
            doc,
            onSend: () => this.#send(),
            onChange: () => this.#keep(),
        });

        // Asked for now: the last screen shows it, and may be the one that says the network is gone.
        this.logo = new Image();
        this.logo.src = this.logoUrlValue;

        if (this.stateValue) {
            this.#show(this.stateValue);
            if (this.stateValue === 'not_open') this.#waitForOpening();

            return;
        }

        const draft = this.#draft();
        this.key = draft?.key ?? this.#newKey();
        if (draft) this.screens.restore(draft);
        this.screens.draw();
        // The keys are listened to here, and a page opens with the focus on its body.
        this.element.focus({ preventScroll: true });
    }

    disconnect() {
        window.visualViewport?.removeEventListener('resize', this.fitToKeyboard);
        window.removeEventListener('online', this.onOnline);
        clearTimeout(this.opening);
        this.screens.destroy();
    }

    async #send() {
        if (this.isSending) return;

        const answers = this.screens.payload();
        if (Object.keys(answers).length === 0) {
            this.screens.message({
                icon: 'refresh', title: this.texts.nothingTitle, html: escapeHtml(this.texts.nothingText), button: this.texts.restart,
                action: () => this.screens.go(this.screens.firstStep(), true),
            });

            return;
        }

        this.isSending = true;
        this.screens.sending(true);
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ key: this.key, answers }),
                signal: AbortSignal.timeout?.(20000),
            });
            const answer = await response.json();
            this.isOffline = false;
            if (answer.recorded) {
                this.#forget();
                this.#show('recorded');
            } else {
                this.#refused(answer.refusal);
            }
        } catch {
            // No network, no answer in time, or an answer that is not ours (a proxy, a deployment).
            this.isOffline = true;
            this.screens.message({
                level: 60, icon: 'network', title: this.texts.offlineTitle, html: escapeHtml(this.texts.offlineText), button: this.texts.resend,
                action: () => this.#send(),
            });
        } finally {
            this.isSending = false;
        }
    }

    #refused(refusal) {
        if (refusal === 'too_many') {
            this.screens.message({
                level: 60, icon: 'clock', title: this.texts.offlineTitle, html: escapeHtml(this.texts.tooManyText), button: this.texts.resend,
                action: () => this.#send(),
            });
        } else if (refusal === 'impossible' || !this.messagesValue[refusal]) {
            this.screens.message({
                icon: 'refresh', title: this.texts.changedTitle, html: escapeHtml(this.texts.changedText), button: this.texts.restart,
                action: () => {
                    this.#forget();
                    window.location.reload();
                },
            });
        } else {
            // Signing in comes back here: the draft stays.
            if (refusal !== 'sign_in_needed') this.#forget();
            this.#show(refusal);
        }
    }

    #show(name) {
        const { icon, level, title, text, button, url } = this.messagesValue[name];
        this.screens.message({
            icon, level, ...(title ? { title, html: escapeHtml(text) } : closingMessage(text)), button,
            action: () => window.location.assign(url),
        });
    }

    /** Opens by itself at the hour - a little late rather than early, and never all at once. */
    #waitForOpening() {
        const delay = this.opensInValue + 500 + Math.random() * 2500;
        // setTimeout() counts on 32 bits: a feedback opening in a month would open now.
        this.opening = setTimeout(() => window.location.reload(), Math.min(delay, 2 ** 31 - 1));
        document.addEventListener('visibilitychange', () => {
            // A phone asleep in a pocket does not run timers.
            if (!document.hidden && Date.now() >= this.openedAt) window.location.reload();
        });
        this.openedAt = Date.now() + delay;
    }

    // A private window may refuse its storage: the questionnaire then simply does not survive a reload.
    #draft() {
        try {
            return JSON.parse(sessionStorage.getItem(this.storageKeyValue));
        } catch {
            return null;
        }
    }

    #keep() {
        const { step, answers, orders } = this.screens;
        try {
            sessionStorage.setItem(this.storageKeyValue, JSON.stringify({ key: this.key, step, answers, orders }));
        } catch { /* see #draft() */ }
    }

    #forget() {
        try {
            sessionStorage.removeItem(this.storageKeyValue);
        } catch { /* see #draft() */ }
    }

    /** crypto.randomUUID() only exists over https; getRandomValues() everywhere. */
    #newKey() {
        return Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
    }
}
