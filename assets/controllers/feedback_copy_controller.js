import { Controller } from '@hotwired/stimulus';

/**
 * « Copier le lien »: the button says it was done, then goes back to its own words. Its sibling
 * copy_value_controller.js swaps an icon instead - this one is a button with a label, beside others.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    async copy({ currentTarget: button, params: { text, done } }) {
        const label = button.querySelector('span');
        this.original ??= label.textContent;
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            return;
        }
        label.textContent = done;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { label.textContent = this.original; }, 1800);
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}
