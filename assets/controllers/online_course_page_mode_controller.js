import { Controller } from '@hotwired/stimulus';

/**
 * « Ma page »: the fields of the chosen mode, and those only
 * (templates/online_course/authoring/page.html.twig). Hidden fields are still sent; the server reads
 * the ones the choice uses.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['choice', 'panel'];

    connect() {
        this.refresh();
    }

    refresh() {
        const mode = this.choiceTargets.find((choice) => choice.checked)?.value;
        this.panelTargets.forEach((panel) => {
            panel.hidden = panel.dataset.mode !== mode;
        });
        // The browser would refuse a hidden field without a word; the server checks the ones that count.
        this.element.noValidate = mode !== 'platform';
    }
}
