import { Controller } from '@hotwired/stimulus';

/**
 * A question of the quiz on Sébastien's own public course page
 * (templates/online_course/sebastien/test_question.html.twig): the choices of a QCM, posted under
 * the passation's own `answers[]`, and « Valider », which does nothing until something is answered.
 *
 * It sits around the form, not on it: the form already carries the controller of the types that are
 * not a QCM, and what those write in it is read here once they have handled the click.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['form', 'option', 'fields', 'submit'];
    static values = { blankLabel: String };

    connect() {
        this.isSingle = this.optionTargets[0]?.getAttribute('role') === 'radio';
        this.nameSlots();
        this.refresh();
    }

    /**
     * An empty slot is an empty button: a pair's slot is named after the line it answers, a blank
     * after its rank, each followed by what is placed in it.
     */
    nameSlots() {
        this.element.querySelectorAll('.cm-match__row').forEach((row, index) => {
            const left = row.querySelector('.cm-match__left');
            const slot = row.querySelector('.cm-match__slot');
            left.id = `quiz-pair-${index}`;
            slot.id = `quiz-slot-${index}`;
            slot.setAttribute('aria-labelledby', `${left.id} ${slot.id}`);
        });
        this.element.querySelectorAll('.cm-blank-slot').forEach((slot, index) => {
            const name = document.createElement('span');
            name.id = `quiz-blank-name-${index}`;
            name.hidden = true;
            name.textContent = this.blankLabelValue.replace('__NUMBER__', index + 1);
            this.element.append(name);
            slot.id = `quiz-blank-${index}`;
            slot.setAttribute('aria-labelledby', `${name.id} ${slot.id}`);
        });
    }

    toggle({ currentTarget }) {
        currentTarget.setAttribute('aria-checked', String(!this.isChecked(currentTarget)));
    }

    pick({ currentTarget }) {
        this.optionTargets.forEach((option) => option.setAttribute('aria-checked', String(option === currentTarget)));
    }

    /** The arrows go from one radio to the next and choose it, as they do in the browser's own. */
    move(event) {
        const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
        if (!step) {
            return;
        }

        event.preventDefault();
        const options = this.optionTargets;
        const next = options[(options.indexOf(event.currentTarget) + step + options.length) % options.length];
        next.focus();
        next.click();
    }

    refresh() {
        const checked = this.optionTargets.filter((option) => this.isChecked(option));
        if (this.hasFieldsTarget) {
            this.fieldsTarget.replaceChildren(...checked.map((option) => {
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'answers[]';
                field.value = option.value;

                return field;
            }));
        }
        if (this.isSingle) {
            // One stop for the Tab key: the chosen radio, or the first while none is.
            const stop = checked[0] ?? this.optionTargets[0];
            this.optionTargets.forEach((option) => { option.tabIndex = option === stop ? 0 : -1; });
        }

        this.submitTarget.setAttribute('aria-disabled', String(!this.isAnswered()));
    }

    validate(event) {
        if (!this.isAnswered()) {
            event.preventDefault();
        }
    }

    isAnswered() {
        return [...new FormData(this.formTarget)].some(([name, value]) => !['_token', 'index'].includes(name) && value.trim() !== '');
    }

    isChecked(option) {
        return option.getAttribute('aria-checked') === 'true';
    }
}
