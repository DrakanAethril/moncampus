import { Controller } from '@hotwired/stimulus';

/**
 * « Convertir en notes », on a session's report: the server draws the dialog, computes the marks again
 * at each setting, and refuses with the same dialog (422). A success names the page to go to.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['dialog'];

    async open({ currentTarget }) {
        const html = await this.#fetch(currentTarget.dataset.url);
        if (html === null) return;
        this.dialogTarget.innerHTML = html;
        this.dialogTarget.showModal();
        this.dialogTarget.scrollTop = 0;
    }

    preview({ target, currentTarget }) {
        // These change no mark.
        if (['name', 'date', 'topic', 'coefficient'].includes(target.name)) return;
        this.#post(currentTarget, true);
    }

    submit(event) {
        event.preventDefault();
        this.#post(event.currentTarget, false);
    }

    close() {
        this.dialogTarget.close();
    }

    backdrop({ target }) {
        if (target === this.dialogTarget) this.close();
    }

    confirmDelete(event) {
        const button = event.currentTarget;
        if (button.dataset.armed) return;
        event.preventDefault();
        const label = button.textContent;
        button.dataset.armed = '1';
        button.textContent = button.dataset.confirm;
        setTimeout(() => {
            delete button.dataset.armed;
            button.textContent = label;
        }, 4000);
    }

    async #post(form, preview) {
        const body = new FormData(form);
        if (preview) {
            body.set('preview', '1');
        } else if (this.sending) {
            return;
        }
        this.sending = !preview;
        const asked = (this.asked = (this.asked ?? 0) + 1);
        const html = await this.#fetch(form.action, { method: 'POST', body });
        this.sending = false;
        // A later answer has already been asked for, or the dialog is closed.
        if (html === null || asked !== this.asked || !this.dialogTarget.open) return;

        const focused = document.activeElement;
        const place = focused?.name ? `[name="${CSS.escape(focused.name)}"]${focused.type === 'radio' ? `[value="${CSS.escape(focused.value)}"]` : ''}` : null;
        const top = this.dialogTarget.scrollTop;
        this.dialogTarget.innerHTML = html;
        this.dialogTarget.scrollTop = top;
        if (place) this.dialogTarget.querySelector(place)?.focus({ preventScroll: true });
        this.dialogTarget.querySelector('[role=alert]')?.scrollIntoView({ block: 'center' });
    }

    async #fetch(url, options = {}) {
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, ...options });
            const next = response.status === 201 ? response.headers.get('Location') : response.redirected ? response.url : null;
            if (next !== null) {
                window.Turbo ? window.Turbo.visit(next, { action: 'replace' }) : window.location.assign(next);
                return null;
            }

            return response.ok || response.status === 422 ? response.text() : null;
        } catch {
            return null;
        }
    }
}
