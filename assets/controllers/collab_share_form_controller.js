import { Controller } from '@hotwired/stimulus';

/**
 * « Partager à des élèves » (design/validated/collaborative-office-documents.md §9): shows the lots or
 * the students of the class picked, as the distribution asks - the hidden ones disabled, so that
 * only what is shown is sent - and asks the server for the preview of the copies, from the very plan
 * the share will follow.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['program', 'distribution', 'batches', 'students', 'preview'];

    static values = { previewUrl: String };

    connect() {
        this.refresh();
    }

    disconnect() {
        clearTimeout(this.timer);
        this.controllerAbort?.abort();
    }

    refresh() {
        const program = this.programTarget.value;
        const distribution = this.distributionTargets.find((input) => input.checked)?.value ?? 'whole_class';

        this.#toggle(this.batchesTargets, program, 'per_group' === distribution);
        this.#toggle(this.studentsTargets, program, 'selected_students' === distribution);

        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.#preview(), 250);
    }

    #toggle(blocks, program, wanted) {
        blocks.forEach((block) => {
            const shown = wanted && block.dataset.program === program;
            block.hidden = !shown;
            block.querySelectorAll('select, input').forEach((field) => {
                field.disabled = !shown;
            });
        });
    }

    async #preview() {
        this.controllerAbort?.abort();
        this.controllerAbort = new AbortController();

        try {
            const response = await fetch(this.previewUrlValue, {
                method: 'POST',
                body: new FormData(this.element),
                signal: this.controllerAbort.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) return;
            this.previewTarget.innerHTML = await response.text();
            this.previewTarget.classList.toggle('is-warning', null !== this.previewTarget.querySelector('[data-warning]'));
        } catch {
            // The preview is a comfort: the share itself says what it refuses.
        }
    }
}
