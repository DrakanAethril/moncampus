import { Controller } from '@hotwired/stimulus';

// « Partager » a wall with classes (templates/wall/_share_fields.html.twig): the class is chosen
// first, its Options and groups appear after. A chosen class always names somebody - the whole
// class unless it is narrowed - and an unchosen one posts nothing.
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['pick', 'subset'];

    // A page restored by the browser or by Turbo brings its ticks back, not what they had unfolded.
    connect() {
        this.pickTargets.forEach((pick) => {
            this.subsetOf(pick).hidden = !pick.checked;
        });
    }

    pick({ currentTarget: pick }) {
        const subset = this.subsetOf(pick);
        const whole = subset.querySelector('[data-whole]');

        subset.hidden = !pick.checked;
        subset.querySelectorAll('input').forEach((input) => {
            input.checked = pick.checked && input === whole;
        });
    }

    // « Toute la classe » and a part of it exclude each other. With nothing left ticked the class
    // goes back to whole, or is no longer chosen when its owner may not add it whole any more.
    narrow({ currentTarget: subset, target }) {
        const whole = subset.querySelector('[data-whole]');
        const parts = [...subset.querySelectorAll('input:not([data-whole])')];

        if (target === whole && whole.checked) {
            parts.forEach((input) => { input.checked = false; });
        } else if (whole && target !== whole && target.checked) {
            whole.checked = false;
        }
        if (whole?.checked || parts.some((input) => input.checked)) {
            return;
        }
        if (whole) {
            whole.checked = true;
        } else {
            this.pickTargets.find((pick) => pick.dataset.class === subset.dataset.class).checked = false;
            subset.hidden = true;
        }
    }

    subsetOf(pick) {
        return this.subsetTargets.find((subset) => subset.dataset.class === pick.dataset.class);
    }
}
