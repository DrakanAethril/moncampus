import { Controller } from '@hotwired/stimulus';

/** « Imprimer et attribuer les cartes »: the two cards that turn, and the fields that send at once. */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['card', 'one'];

    connect() {
        const letter = this.element.querySelector('input[name="demo"]:checked');
        if (letter) this.#turn(letter.value);
        const what = this.element.querySelector('input[name="what"]:checked');
        if (what) this.oneTarget.hidden = what.value !== 'one';
    }

    turn({ currentTarget }) {
        this.#turn(currentTarget.value);
    }

    whatChanged({ currentTarget }) {
        this.oneTarget.hidden = currentTarget.value !== 'one';
    }

    // Another class has other lots.
    classChanged({ currentTarget }) {
        currentTarget.form.elements.batch.value = '';
        currentTarget.form.requestSubmit();
    }

    filterChanged({ currentTarget }) {
        currentTarget.form.requestSubmit();
    }

    #turn(letter) {
        this.cardTargets.forEach((card) => {
            card.firstElementChild.style.transform = `rotate(${-90 * card.dataset.sides.indexOf(letter)}deg)`;
            card.querySelector('[data-letter]').textContent = letter;
        });
    }
}
