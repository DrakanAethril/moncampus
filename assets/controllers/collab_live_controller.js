import { Controller } from '@hotwired/stimulus';

/**
 * A share's follow-up (design/validated/collaborative-office-documents.md §9). The hub says only
 * « something moved » on the share's private topic - a save, a freeze, who is in; the page then asks
 * for its own reading of the copies' cards, at most once every two seconds.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static values = { hub: String, topic: String, url: String };

    connect() {
        if (!this.hubValue) return;

        const url = new URL(this.hubValue);
        url.searchParams.append('topic', this.topicValue);
        this.source = new EventSource(url, { withCredentials: true });
        this.source.onmessage = () => this.#refreshSoon();
        this.source.onopen = () => {
            if (this.wasLost) this.#refreshSoon();
            this.wasLost = false;
        };
        this.source.onerror = () => {
            this.wasLost = true;
        };
    }

    disconnect() {
        this.source?.close();
        clearTimeout(this.timer);
    }

    #refreshSoon() {
        if (this.timer) return;
        this.timer = setTimeout(async () => {
            await this.#refresh();
            this.timer = null;
        }, 2000);
    }

    async #refresh() {
        try {
            const response = await fetch(this.urlValue, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) return;
            const html = await response.text();
            // Somebody about to press a button in a card is not moved under their finger.
            if (this.element.contains(document.activeElement) && document.activeElement.closest('form')) return;
            this.element.innerHTML = html;
        } catch {
            // The cards on screen stay; the next signal asks again.
        }
    }
}
