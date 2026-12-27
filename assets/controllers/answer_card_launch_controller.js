import { Controller } from '@hotwired/stimulus';

/**
 * « Cartes réponses », the two ways to launch: the lots and the matières follow the class, and the
 * settings of the marks only show for a graded session. The server checks all of it again.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['program', 'batch', 'topic', 'grading', 'template', 'quizHint'];

    static values = { choices: Object, each: String, groups: String, groupCount: String, shared: String, later: String };

    connect() {
        // A browser gives a form back as it was left: the page follows what is ticked.
        this.element.querySelectorAll('input[name="graded"]:checked').forEach((input) => this.#showGrading(input));
        this.programTargets.forEach((select) => this.#fill(select));
        this.quizChanged();
    }

    classChanged({ currentTarget }) {
        this.#fill(currentTarget);
    }

    gradedChanged({ currentTarget }) {
        this.#showGrading(currentTarget);
    }

    quizChanged() {
        if (!this.hasQuizHintTarget) return;
        const hint = this.quizHintTarget;
        const count = JSON.parse(hint.dataset.counts)[this.templateTarget.value];
        hint.textContent = !count ? '' : (count.playable === count.total ? hint.dataset.all : hint.dataset.some).replace('__COUNT__', count.playable).replace('__TOTAL__', count.total);
    }

    #showGrading(input) {
        const grading = this.gradingTargets.find((target) => target.closest('form') === input.form);
        grading.hidden = input.value !== '1';
    }

    #fill(program) {
        const choice = this.choicesValue[program.value];
        if (!choice) return;
        const inForm = (target) => target.form === program.form;
        const batch = this.batchTargets.find(inForm);
        const chosen = batch.value;
        const group = document.createElement('optgroup');
        group.label = this.groupsValue;
        const batches = Object.values(choice.batches);
        group.append(...batches.map(({ id, name, groups, by }) => new Option(
            `${name} (${this.groupCountValue.replace('__COUNT__', groups)}${by ? `, ${this.sharedValue.replace('__NAME__', by)}` : ''})`, id, false, String(id) === chosen,
        )));
        batch.replaceChildren(new Option(this.eachValue, ''), ...(batches.length ? [group] : []));

        const topic = this.topicTargets.find(inForm);
        const topicChosen = topic.value;
        topic.replaceChildren(new Option(this.laterValue, ''), ...Object.values(choice.topics).map(({ id, name }) => new Option(name, id, false, String(id) === topicChosen)));
    }
}
