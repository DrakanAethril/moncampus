import { Controller } from '@hotwired/stimulus';

/**
 * A feedback's results and its projected screen, as people answer. The hub says one thing - how many
 * have answered, and that something moved (App\Service\Feedback\FeedbackLiveNotifier); the results page
 * then asks for its own reading, the projected screen only writes the number.
 *
 * A room answers within the same minute: the page is asked at most once every two seconds.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['results', 'count'];

    static values = { mercureUrl: String, topic: String, resultsUrl: String, one: String, many: String };

    connect() {
        if (!this.mercureUrlValue) return;

        const url = new URL(this.mercureUrlValue);
        url.searchParams.append('topic', this.topicValue);
        this.source = new EventSource(url, { withCredentials: true });
        this.source.onmessage = (event) => this.#moved(JSON.parse(event.data));
        // The hub replays nothing: what was said while the stream was down is asked for again.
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

    #moved({ responses }) {
        this.countTargets.forEach((count) => {
            count.textContent = (responses > 1 ? this.manyValue : this.oneValue).replace('%count%', responses);
        });
        this.#refreshSoon();
    }

    #refreshSoon() {
        if (!this.hasResultsTarget || this.timer) return;
        this.timer = setTimeout(async () => {
            await this.#refresh();
            this.timer = null;
        }, 2000);
    }

    async #refresh() {
        try {
            const response = await fetch(this.resultsUrlValue, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) return;
            const html = await response.text();

            // Somebody about to press « Masquer » is not moved under their finger.
            if (this.resultsTarget.contains(document.activeElement) && document.activeElement.closest('form')) return;
            const open = [...this.resultsTarget.querySelectorAll('details[open]')].map((details) => details.id);
            this.resultsTarget.innerHTML = html;
            open.forEach((id) => {
                const details = document.getElementById(id);
                if (details) details.open = true;
            });
        } catch {
            // The figures on screen stay; the next answer asks again.
        }
    }
}
