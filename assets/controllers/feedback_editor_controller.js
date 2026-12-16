import { Controller } from '@hotwired/stimulus';
import Questionnaire, { escapeHtml, fill } from '../feedback/questionnaire.js';

const svg = (paths) => `<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
const ICONS = {
    rating: svg('<path d="M5 20V12M12 20V4M19 20V9"/>'),
    stars: svg('<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9z"/>'),
    choice: svg('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.5" fill="currentColor"/>'),
    multi: svg('<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12.5l3 3 5.5-6.5"/>'),
    top: svg('<path d="M4 20v-6h5v6M9 20V6h6v14M15 20v-9h5v9M3 20h18"/>'),
    text: svg('<path d="M4 6h16M4 12h16M4 18h9"/>'),
    welcome: svg('<rect x="6" y="3" width="12" height="18" rx="2.5"/><path d="M9.5 8h5M9.5 12h5"/>'),
    up: svg('<path d="M6 15l6-6 6 6"/>'),
    down: svg('<path d="M6 9l6 6 6-6"/>'),
    remove: svg('<path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13"/>'),
};
const WELCOME = -1;

/**
 * The editor of a feedback (design/validated/feedback.md §7): one page, the respondent's own screens
 * beside it, drawn by the very module that draws them on a phone.
 *
 * The document is this object until « Enregistrer » sends it whole; App\Service\Feedback\FeedbackWriter
 * reads it, and either refuses it whole - each problem lands beside its field - or says where to go.
 * Once somebody has answered (`frozen`), only the wording is offered: the server would ignore the
 * rest anyway.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['form', 'list', 'add', 'preview', 'theme', 'problem', 'audienceNote', 'summary', 'submit'];

    static values = {
        document: Object,
        labels: Object,
        texts: Object,
        logoUrl: String,
        url: String,
        token: String,
        frozen: Boolean,
        maxElements: Number,
    };

    connect() {
        this.doc = structuredClone(this.documentValue);
        this.labels = this.labelsValue;
        this.problems = {};
        this.nextKey = 1;
        this.doc.elements.forEach((element) => this.#prepare(element));
        this.selected = this.frozenValue && this.doc.elements.length ? 0 : WELCOME;

        this.preview = new Questionnaire(this.previewTarget, {
            texts: this.textsValue,
            logoUrl: this.logoUrlValue,
            doc: this.#previewDocument(),
            shuffle: false,
            onSend: () => this.#previewThanks(),
            onChange: () => {
                // The preview's own « Suivant » and « Retour » move the selection with them.
                if (this.preview.step !== this.selected) this.#select(this.preview.step);
            },
        });

        if (this.hasAddTarget) {
            this.addTarget.insertAdjacentHTML('beforeend', Object.entries(this.labels.types).map(([type, label]) => `<button type="button" class="cm-fbk-chip" data-action="feedback-editor#add" data-feedback-editor-type-param="${type}">${ICONS[type]}${escapeHtml(label)}</button>`).join(''));
        }
        this.onBeforeUnload = (event) => {
            if (this.isDirty) event.preventDefault();
        };
        window.addEventListener('beforeunload', this.onBeforeUnload);

        this.#drawList();
        this.#drawAudience();
        this.#drawPreview();
    }

    disconnect() {
        window.removeEventListener('beforeunload', this.onBeforeUnload);
        this.preview.destroy();
        this.listTarget.replaceChildren();
        if (this.hasAddTarget) this.addTarget.querySelectorAll('button').forEach((button) => button.remove());
    }

    /* ---------------------------------------------------------------- the plain fields */

    field(event) {
        const { name, type, checked, value } = event.target;
        if (!(name in this.doc)) return;
        this.doc[name] = type === 'checkbox' ? checked : value;
        this.#touched(name);

        if (name === 'welcomeEnabled') {
            this.#drawList();
            this.listTarget.querySelector('[name="welcomeEnabled"]')?.focus();
        } else if (name === 'name' || name === 'publicTitle') {
            this.#drawWelcomeHead();
        }
        if (name === 'program' || name === 'audience') this.#drawAudience();
        this.#drawPreview();
    }

    theme({ params: { theme } }) {
        this.doc.theme = theme;
        this.#touched('theme');
        this.themeTargets.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.feedbackEditorThemeParam === theme)));
        this.previewTarget.dataset.feedbackTheme = theme;
    }

    /** « Jusqu'à ce soir », « 24 heures »…: counted from the opening. */
    duration({ params: { days } }) {
        const opensAt = this.element.querySelector('[name="opensAt"]').value;
        const date = new Date(opensAt || Date.now());
        if (Number.isNaN(date.getTime())) return;
        if (days > 0) date.setDate(date.getDate() + days);
        else date.setHours(23, 59);

        const input = this.element.querySelector('[name="closesAt"]');
        const pad = (number) => String(number).padStart(2, '0');
        input.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
        this.doc.closesAt = input.value;
        this.#touched('closesAt');
    }

    /* ---------------------------------------------------------------- the elements */

    select({ params: { index } }) {
        this.#select(index);
        this.listTarget.querySelector(`[data-index="${index}"] .cm-fbk-el__pick`)?.focus({ preventScroll: true });
    }

    add({ params: { type } }) {
        if (this.doc.elements.length >= this.maxElementsValue) {
            this.#say([{ field: 'elements', message: fill(this.labels.tooMany, { limit: this.maxElementsValue }) }]);

            return;
        }
        const { low, high, words, options } = this.labels.defaults;
        const count = { choice: 2, multi: 3, top: 4 }[type] ?? 0;
        const element = {
            id: null, type, question: '', required: type !== 'text',
            low: type === 'rating' ? low : '', high: type === 'rating' ? high : '',
            words: type === 'stars' ? [...words] : [],
            options: Array.from({ length: count }, (_, i) => ({ id: '', label: fill(options, { letter: 'ABCD'[i] }) })),
            max: null, top: type === 'top' ? 3 : null,
        };
        this.#prepare(element);
        this.doc.elements.push(element);
        this.#restructured();
        this.#select(this.doc.elements.length - 1);
        this.listTarget.querySelector('[data-key="question"]')?.focus();
    }

    move({ params: { index, by } }) {
        const elements = this.doc.elements;
        [elements[index], elements[index + by]] = [elements[index + by], elements[index]];
        this.#restructured();
        this.#select(index + by);
        const row = this.listTarget.querySelector(`[data-index="${index + by}"]`);
        (row.querySelector(`[data-feedback-editor-by-param="${by}"]:not(:disabled)`) ?? row.querySelector('.cm-fbk-el__pick')).focus();
    }

    remove({ params: { index } }) {
        this.doc.elements.splice(index, 1);
        this.#restructured();
        this.#select(Math.min(index, this.doc.elements.length - 1));
        this.listTarget.querySelector('.is-open .cm-fbk-el__pick')?.focus();
    }

    /** A field of the open element. */
    edit(event) {
        const element = this.doc.elements[this.selected];
        const { key, index } = event.target.dataset;
        const { value, checked } = event.target;
        if (!element || !key) return;

        if (key === 'required') element.required = checked;
        else if (key === 'max' || key === 'top') element[key] = value === '' ? null : Number(value);
        else if (key === 'words') element.words[Number(index)] = value;
        else if (key === 'option') element.options[Number(index)].label = value;
        else if (key === 'options') {
            // One a line: a line left as it was keeps the option it named.
            const known = [...element.options];
            element.options = value.split('\n').map((line) => line.trim()).filter(Boolean).map((label) => {
                const at = known.findIndex((option) => option.label === label);

                return at >= 0 ? known.splice(at, 1)[0] : { id: '', label };
            });
            delete this.preview.answers[element.key];
        } else element[key] = value;

        if (key === 'max' || key === 'top') delete this.preview.answers[element.key];
        this.#touched(`elements.${this.selected}`);
        this.#drawHead(this.selected);
        this.#drawPreview();
    }

    /* ---------------------------------------------------------------- saving */

    async save(event) {
        event.preventDefault();
        if (this.isSaving) return;
        this.isSaving = true;
        this.submitTarget.disabled = true;
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': this.tokenValue },
                body: JSON.stringify(this.doc),
            });
            if (response.status !== 422 && !response.ok) throw new Error(String(response.status));
            const answer = await response.json();
            if (answer.url) {
                this.isDirty = false;
                window.location.assign(answer.url);

                return;
            }
            this.#say(answer.problems);
        } catch {
            this.#say([{ field: 'save', message: this.labels.saveFailed }]);
        }
        this.isSaving = false;
        this.submitTarget.disabled = false;
    }

    #say(problems) {
        this.problems = {};
        problems.forEach(({ field, message }) => {
            this.problems[field] ??= message;
        });
        this.summaryTarget.hidden = false;
        this.summaryTarget.textContent = this.problems.save ?? (problems.length > 1 ? fill(this.labels.problems, { count: problems.length }) : problems[0].message);

        const wrong = problems.map(({ field }) => field).find((field) => /^(elements\.\d+|welcomeText|publicTitle)$/.test(field));
        if (wrong) this.#select(wrong.startsWith('elements.') ? Number(wrong.split('.')[1]) : WELCOME);
        else this.#drawList();
        this.#drawProblems();
        (this.element.querySelector('[aria-invalid="true"], .cm-fbk-el.is-wrong') ?? this.summaryTarget).scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    #drawProblems() {
        this.problemTargets.forEach((paragraph) => {
            const message = this.problems[paragraph.dataset.field];
            paragraph.hidden = !message;
            paragraph.textContent = message ?? '';
            const input = this.element.querySelector(`[name="${paragraph.dataset.field}"]`);
            if (message) input?.setAttribute('aria-invalid', 'true');
            else input?.removeAttribute('aria-invalid');
        });
        if (Object.keys(this.problems).length === 0) this.summaryTarget.hidden = true;
    }

    #touched(field) {
        this.isDirty = true;
        if (!this.problems[field] && !this.problems.save) return;
        delete this.problems[field];
        delete this.problems.save;
        this.#drawProblems();
        this.listTarget.querySelector(`[data-index="${this.selected}"]`)?.classList.remove('is-wrong');
        const own = this.listTarget.querySelector('.is-open [data-own-problem]');
        if (own) own.hidden = true;
    }

    /** Added, moved or removed: the problems named ranks that are no longer theirs. */
    #restructured() {
        this.isDirty = true;
        this.problems = {};
        this.#drawProblems();
    }

    /* ---------------------------------------------------------------- drawing */

    #prepare(element) {
        element.key = `e${this.nextKey}`;
        this.nextKey += 1;
        element.options ??= [];
        element.words ??= [];
    }

    #select(index) {
        this.selected = index;
        this.#drawList();
        this.#drawPreview();
    }

    #title() {
        return this.doc.publicTitle.trim() || this.doc.name.trim() || this.labels.untitled;
    }

    #drawList() {
        this.listTarget.innerHTML = this.#welcomeRow() + this.doc.elements.map((element, index) => this.#elementRow(element, index)).join('');
    }

    #problem(field) {
        const message = this.problems[field];

        return message ? `<p class="cm-fbk-problem" data-own-problem>${escapeHtml(message)}</p>` : '';
    }

    #welcomeRow() {
        const isOpen = this.selected === WELCOME;
        const { welcomeEnabled, publicTitle, welcomeText, name } = this.doc;
        const l = this.labels;

        return `<div class="cm-fbk-el${isOpen ? ' is-open' : ''}" data-index="${WELCOME}">
            <div class="cm-fbk-el__head"><button type="button" class="cm-fbk-el__pick" aria-expanded="${isOpen}" data-action="feedback-editor#select" data-feedback-editor-index-param="${WELCOME}">
                ${ICONS.welcome}<span><span data-title>${escapeHtml(welcomeEnabled ? this.#title() : l.noWelcome)}</span><small>${escapeHtml(l.welcomeHint)}</small></span></button></div>
            ${isOpen ? `<div class="cm-fbk-el__form" data-action="input->feedback-editor#field">
                <label class="cm-fbk-check"><input type="checkbox" name="welcomeEnabled"${welcomeEnabled ? ' checked' : ''}>${escapeHtml(l.welcomeEnabled)}</label>
                <label class="cm-fbk-field"><span>${escapeHtml(l.publicTitle)}</span><input class="cm-input" name="publicTitle" maxlength="180" value="${escapeHtml(publicTitle)}" placeholder="${escapeHtml(name)}"></label>
                ${this.#problem('publicTitle')}<p class="cm-fbk-hint">${escapeHtml(l.publicTitleHint)}</p>
                ${welcomeEnabled ? `<label class="cm-fbk-field"><span>${escapeHtml(l.welcomeText)}</span><textarea class="cm-input" name="welcomeText" rows="3" maxlength="500">${escapeHtml(welcomeText)}</textarea></label>${this.#problem('welcomeText')}` : ''}
            </div>` : ''}
        </div>`;
    }

    #elementRow(element, index) {
        const isOpen = this.selected === index;
        const l = this.labels;
        const last = this.doc.elements.length - 1;
        const tool = (icon, label, action, params, disabled) => `<button type="button" class="cm-fbk-el__tool" aria-label="${escapeHtml(label)}" title="${escapeHtml(label)}" data-action="feedback-editor#${action}" data-feedback-editor-index-param="${index}" ${params}${disabled ? ' disabled' : ''}>${ICONS[icon]}</button>`;

        return `<div class="cm-fbk-el${isOpen ? ' is-open' : ''}${this.problems[`elements.${index}`] ? ' is-wrong' : ''}" data-index="${index}">
            <div class="cm-fbk-el__head"><button type="button" class="cm-fbk-el__pick" aria-expanded="${isOpen}" data-action="feedback-editor#select" data-feedback-editor-index-param="${index}">
                ${ICONS[element.type]}<span><span data-title>${escapeHtml(this.#questionOf(element))}</span><small data-kind>${escapeHtml(this.#kindOf(element))}</small></span></button>
                ${this.frozenValue ? '' : tool('up', l.moveUp, 'move', 'data-feedback-editor-by-param="-1"', index === 0)
                    + tool('down', l.moveDown, 'move', 'data-feedback-editor-by-param="1"', index === last)
                    + tool('remove', l.remove, 'remove', '', false)}</div>
            ${isOpen ? `<div class="cm-fbk-el__form" data-action="input->feedback-editor#edit">${this.#problem(`elements.${index}`)}${this.#elementFields(element)}</div>` : ''}
        </div>`;
    }

    #elementFields(element) {
        const l = this.labels;
        const input = (label, key, value, length, extra = '') => `<label class="cm-fbk-field"><span>${escapeHtml(label)}</span><input class="cm-input" data-key="${key}" maxlength="${length}" value="${escapeHtml(value)}" ${extra}></label>`;
        const select = (label, key, values, current) => `<label class="cm-fbk-field"><span>${escapeHtml(label)}</span><select class="cm-input" data-key="${key}">${values.map(([value, text]) => `<option value="${value}"${String(current ?? '') === String(value) ? ' selected' : ''}>${escapeHtml(text)}</option>`).join('')}</select></label>`;
        const fields = [input(l.question, 'question', element.question, 300)];

        if (element.type === 'rating') {
            fields.push(`<div class="cm-fbk-pair">${input(l.low, 'low', element.low, 60)}${input(l.high, 'high', element.high, 60)}</div>`);
        } else if (element.type === 'stars') {
            fields.push(`<fieldset class="cm-fbk-field"><legend>${escapeHtml(l.words)}</legend><div class="cm-fbk-words">${Array.from({ length: 5 }, (_, i) => `<input class="cm-input" data-key="words" data-index="${i}" maxlength="60" value="${escapeHtml(element.words[i] ?? '')}" aria-label="${escapeHtml(fill(l.word, { count: i + 1 }))}">`).join('')}</div></fieldset>`);
        } else if (element.type !== 'text') {
            if (!this.frozenValue && element.type === 'top') fields.push(select(l.top, 'top', [2, 3, 4, 5].map((n) => [n, n]), element.top));
            if (!this.frozenValue && element.type === 'multi') fields.push(select(l.max, 'max', [['', l.noMax], ...[2, 3, 4, 5, 6].map((n) => [n, n])], element.max));
            fields.push(this.frozenValue
                ? `<fieldset class="cm-fbk-field"><legend>${escapeHtml(l.optionsFrozen)}</legend><div class="cm-fbk-words">${element.options.map((option, i) => `<input class="cm-input" data-key="option" data-index="${i}" maxlength="120" value="${escapeHtml(option.label)}" aria-label="${escapeHtml(option.label)}">`).join('')}</div></fieldset>`
                : `<label class="cm-fbk-field"><span>${escapeHtml(l.options)}</span><textarea class="cm-input" data-key="options" rows="${Math.max(3, element.options.length + 1)}">${escapeHtml(element.options.map((option) => option.label).join('\n'))}</textarea></label>`);
        }
        if (!this.frozenValue) fields.push(`<label class="cm-fbk-check"><input type="checkbox" data-key="required"${element.required ? ' checked' : ''}>${escapeHtml(l.required)}</label>`);

        return fields.join('');
    }

    #questionOf(element) {
        return element.question.trim() || this.textsValue.emptyQuestion;
    }

    #kindOf(element) {
        const kind = element.type === 'top' ? fill(this.labels.topOf, { count: element.top }) : this.labels.types[element.type];

        return element.required ? kind : `${kind}, ${this.labels.optional}`;
    }

    /** The two lines of a row, without drawing the field being typed in again. */
    #drawHead(index) {
        const row = this.listTarget.querySelector(`[data-index="${index}"]`);
        row.querySelector('[data-title]').textContent = this.#questionOf(this.doc.elements[index]);
        row.querySelector('[data-kind]').textContent = this.#kindOf(this.doc.elements[index]);
    }

    #drawWelcomeHead() {
        const row = this.listTarget.querySelector(`[data-index="${WELCOME}"]`);
        if (this.doc.welcomeEnabled) row.querySelector('[data-title]').textContent = this.#title();
        row.querySelector('[name="publicTitle"]')?.setAttribute('placeholder', this.doc.name);
    }

    #drawAudience() {
        const select = this.element.querySelector('[name="program"]');
        const name = select.value ? select.selectedOptions[0].textContent.trim() : '';
        const isReserved = this.doc.audience === 'program';
        this.audienceNoteTarget.textContent = isReserved
            ? (name ? fill(this.labels.audienceProgram, { class: name }) : this.labels.audienceNoProgram)
            : this.labels.audienceEveryone;
    }

    #previewDocument() {
        const { doc } = this;

        return {
            title: this.#title(),
            welcomeEnabled: doc.welcomeEnabled,
            welcomeText: doc.welcomeText,
            reserved: doc.audience === 'program',
            elements: doc.elements.map((element) => ({
                ...element,
                id: element.key,
                words: Array.from({ length: 5 }, (_, i) => element.words[i] ?? ''),
                options: element.options.map((option, i) => ({ id: String(i), label: option.label })),
            })),
        };
    }

    #drawPreview() {
        const body = this.previewTarget.querySelector('.cm-fb__body');
        const at = this.preview.step;
        const top = body?.scrollTop ?? 0;
        this.preview.doc = this.#previewDocument();
        this.preview.step = Math.max(this.selected, this.preview.firstStep());
        if (this.preview.step >= this.doc.elements.length) {
            this.preview.message({ icon: 'check', level: 7, title: this.labels.emptyTitle, html: escapeHtml(this.labels.emptyText), focus: false });

            return;
        }
        this.preview.draw();
        if (at === this.preview.step) this.previewTarget.querySelector('.cm-fb__body').scrollTop = top;
    }

    #previewThanks() {
        this.preview.message({
            level: 88, icon: 'check', title: this.textsValue.thanksTitle,
            html: escapeHtml(this.doc.thanks.trim() || this.textsValue.thanksText),
            button: this.labels.previewAgain,
            action: () => {
                this.preview.answers = {};
                this.preview.go(this.preview.firstStep());
            },
        });
    }
}
