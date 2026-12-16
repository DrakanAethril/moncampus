/**
 * The respondent's screens of a feedback (design/validated/feedback.md §5): the welcome, one screen
 * per element, the messages. One drawing for the public page (feedback_respond_controller.js) and
 * for the editor's preview (feedback_editor_controller.js), so that the second cannot lie about the
 * first.
 *
 * It holds the answers and the step, and knows nothing of the network: `onSend` is called with the
 * answers after the last question, and whoever is listening decides what to show next.
 *
 * Every choice is a real radio button or checkbox under its drawing: the keyboard, the screen
 * reader and the form semantics are the browser's. A change patches the screen in place rather than
 * drawing it again, so the focus never moves by itself.
 */

const CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
const STAR = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9z"/></svg>';
const BACK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
const WAVE = '<svg viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 10V6C17-1 33-1 50 5S83 11 100 4V10z"/></svg>';
const DRIP = '<svg viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 0H100V4C83 11 67 9 50 5S17-1 0 6z"/></svg>';

const line = (paths) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
export const MESSAGE_ICONS = {
    check: line('<path d="M5 12.5l4.5 4.5L19 7.5"/>'),
    clock: line('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    person: line('<circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0115 0"/>'),
    lock: line('<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>'),
    network: line('<path d="M3 3l18 18M5 12.5a10 10 0 013-2M19 12.5a10 10 0 00-6-3M8.5 16a5 5 0 017 0M12 20h.01"/>'),
    refresh: line('<path d="M20 11a8 8 0 10-2.3 6.3M20 5v6h-6"/>'),
};

export const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => `&#${char.charCodeAt(0)};`);
export const fill = (text, parameters) => Object.entries(parameters).reduce((result, [key, value]) => result.replaceAll(`%${key}%`, value), text);

/** How long each kind takes to answer, in seconds - « environ une minute » is computed, never typed. */
const SECONDS = { rating: 8, stars: 6, choice: 8, multi: 12, top: 18, text: 30 };
export const minutesOf = (elements) => Math.max(1, Math.round(elements.reduce((sum, element) => sum + SECONDS[element.type], 0) / 60));

const shuffled = (list) => {
    const copy = [...list];
    for (let i = copy.length - 1; i > 0; i -= 1) {
        const j = Math.floor(Math.random() * (i + 1));
        [copy[i], copy[j]] = [copy[j], copy[i]];
    }

    return copy;
};

export default class Questionnaire {
    /**
     * @param {HTMLElement} root
     * @param {{texts: Object, logoUrl: string, doc: Object, onSend: Function, onChange?: Function, shuffle?: boolean}} options
     */
    constructor(root, options) {
        this.root = root;
        this.options = options;
        this.texts = options.texts;
        this.doc = options.doc;
        this.answers = {};
        this.orders = {};
        this.root.classList.add('cm-fb');
        this.root.tabIndex = -1;
        this.root.innerHTML = `<div class="cm-fb__level">${WAVE}</div><div class="cm-fb__screen"></div>`;
        this.level = this.root.firstElementChild;
        this.screen = this.root.lastElementChild;
        this.step = this.firstStep();

        this.listeners = {
            click: (event) => this.#click(event),
            change: (event) => this.#change(event),
            input: (event) => this.#input(event),
            keydown: (event) => this.#keydown(event),
        };
        Object.entries(this.listeners).forEach(([type, listener]) => this.root.addEventListener(type, listener));
    }

    destroy() {
        Object.entries(this.listeners).forEach(([type, listener]) => this.root.removeEventListener(type, listener));
    }

    firstStep() {
        return this.doc.welcomeEnabled ? -1 : 0;
    }

    /** The answers as they are sent: by element id, an incomplete Top X being no answer at all. */
    payload() {
        const payload = {};
        this.doc.elements.forEach((element) => {
            const value = this.answers[element.id];
            if (this.#isDone(element, value)) payload[element.id] = value;
        });

        return payload;
    }

    /** Takes back a draft - minus what the questionnaire no longer has. */
    restore({ step, answers, orders }) {
        this.doc.elements.forEach((element) => {
            const value = answers?.[element.id];
            if (value === undefined) return;
            const ids = (element.options ?? []).map((option) => option.id);
            this.answers[element.id] = Array.isArray(value) ? value.filter((id) => ids.includes(id)) : value;
            const order = orders?.[element.id];
            if (order && order.length === ids.length && order.every((id) => ids.includes(id))) this.orders[element.id] = order;
        });
        this.step = Math.max(this.firstStep(), Math.min(this.doc.elements.length - 1, Number.isInteger(step) ? step : this.firstStep()));
    }

    /** Draws the step it is on. `focus` is for a step the person asked for, never for a first load. */
    draw(focus = false) {
        const element = this.doc.elements[this.step];
        if (this.step < 0) this.#drawWelcome();
        else if (element) this.#drawQuestion(element);
        if (focus) (this.screen.querySelector('textarea') ?? this.root).focus({ preventScroll: true });
    }

    go(step, focus = false) {
        this.step = step;
        this.draw(focus);
        this.options.onChange?.();
    }

    /**
     * A message screen: not yet open, closed, thank you, no network… `html` is already escaped.
     * `focus` is off for the editor's preview, drawn while somebody types elsewhere.
     */
    message({ level = 12, icon = 'check', title, html, button = '', action = null, focus = true }) {
        this.messageAction = action;
        this.#setLevel(level);
        this.screen.innerHTML = `${this.#logo()}
            <div class="cm-fb__body"><div class="cm-fb__mid">
                <span class="cm-fb__medal">${MESSAGE_ICONS[icon]}</span>
                <h1 class="cm-fb__title">${escapeHtml(title)}</h1>
                <div class="cm-fb__text" role="status">${html}</div>
            </div></div>
            ${button ? `<div class="cm-fb__foot"><button type="button" class="cm-fb__go" data-go="message">${escapeHtml(button)}</button></div>` : ''}`;
        if (focus) this.root.focus({ preventScroll: true });
    }

    /** « Envoi… »: the button says so and takes no second tap. */
    sending(isSending) {
        const button = this.screen.querySelector('.cm-fb__go');
        if (!button) return;
        button.disabled = isSending;
        if (isSending) button.textContent = this.texts.sending;
    }

    #logo() {
        return `<div class="cm-fb__plate"><img src="${escapeHtml(this.options.logoUrl)}" alt="${escapeHtml(this.texts.logoAlt)}" width="300" height="164">${DRIP}</div>`;
    }

    #drawWelcome() {
        const { title, welcomeText, elements, reserved } = this.doc;
        const minutes = minutesOf(elements);
        const size = fill(elements.length > 1 ? this.texts.questions : this.texts.oneQuestion, { count: elements.length });
        const time = minutes > 1 ? fill(this.texts.minutes, { count: minutes }) : this.texts.oneMinute;
        this.#setLevel(22);
        this.screen.innerHTML = `${this.#logo()}
            <div class="cm-fb__body"><div class="cm-fb__mid">
                <h1 class="cm-fb__title">${escapeHtml(title)}</h1>
                ${welcomeText ? `<div class="cm-fb__text">${escapeHtml(welcomeText)}</div>` : ''}
                <div class="cm-fb__facts">${escapeHtml(size)}, ${escapeHtml(time)}<br>${escapeHtml(reserved ? this.texts.anonymousReserved : this.texts.anonymous)}</div>
            </div></div>
            <div class="cm-fb__foot"><span class="cm-fb__key">${escapeHtml(this.texts.keyHint)}</span><button type="button" class="cm-fb__go" data-go="next">${escapeHtml(this.texts.start)}</button></div>`;
    }

    #drawQuestion(element) {
        const { elements, reserved } = this.doc;
        const index = this.step;
        const isFirst = index === this.firstStep();
        const position = fill(this.texts.questionOf, { index: index + 1, count: elements.length });
        const value = this.answers[element.id];

        this.screen.innerHTML = `<div class="cm-fb__head">
                ${isFirst ? '' : `<button type="button" class="cm-fb__back" data-go="back" aria-label="${escapeHtml(this.texts.back)}">${BACK}</button>`}
                <div class="cm-fb__steps" role="img" aria-label="${escapeHtml(position)}">${elements.map((_, i) => `<i${i <= index ? ' class="is-on"' : ''}></i>`).join('')}</div>
            </div>
            <div class="cm-fb__body"><fieldset class="cm-fb__question cm-fb__question--${element.type}">
                <legend class="cm-fb__title">${escapeHtml(element.question || this.texts.emptyQuestion)}</legend>
                ${this.#control(element, value)}
            </fieldset></div>
            <div class="cm-fb__foot">
                ${isFirst ? `<span class="cm-fb__anonymous">${escapeHtml(reserved ? this.texts.anonymousReserved : this.texts.anonymous)}</span>` : ''}
                ${element.type === 'text' ? '' : `<span class="cm-fb__key">${escapeHtml(this.texts.keyHint)}</span>`}
                <button type="button" class="cm-fb__go" data-go="next"></button>
            </div>`;
        this.#refresh(element);
    }

    #control(element, value) {
        const name = `fb-${element.id}`;
        const optional = element.required ? '' : `${this.texts.optional} `;

        if (element.type === 'rating') {
            const values = Array.from({ length: 10 }, (_, i) => i + 1);

            return `${optional ? `<div class="cm-fb__hint">${escapeHtml(optional)}</div>` : ''}<div class="cm-fb__number" aria-hidden="true"></div>
                <div class="cm-fb__ten">${values.map((n) => `<label><input type="radio" name="${name}" value="${n}"${n === value ? ' checked' : ''}><span>${n}</span></label>`).join('')}</div>
                ${element.low || element.high ? `<div class="cm-fb__ends"><span>${element.low ? `1 : ${escapeHtml(element.low)}` : ''}</span><span>${element.high ? `10 : ${escapeHtml(element.high)}` : ''}</span></div>` : ''}`;
        }

        if (element.type === 'stars') {
            return `${optional ? `<div class="cm-fb__hint">${escapeHtml(optional)}</div>` : ''}<div class="cm-fb__stars">${element.words.map((word, i) => `<label><input type="radio" name="${name}" value="${i + 1}"${i + 1 === value ? ' checked' : ''} aria-label="${escapeHtml(fill(this.texts.starOf, { count: i + 1, word }))}"><span>${STAR}</span></label>`).join('')}</div>
                <div class="cm-fb__word" aria-hidden="true"></div>`;
        }

        if (element.type === 'text') {
            return `<div class="cm-fb__hint">${escapeHtml(optional)}${escapeHtml(this.texts.noName)}</div>
                <textarea maxlength="500" aria-label="${escapeHtml(element.question)}" placeholder="${escapeHtml(this.texts.placeholder)}">${escapeHtml(value ?? '')}</textarea>
                <div class="cm-fb__ends"><span></span><span class="cm-fb__count" aria-hidden="true"></span></div>`;
        }

        const single = element.type === 'choice';
        const picked = value ?? [];
        const hint = {
            choice: optional,
            multi: optional + (element.max ? fill(this.texts.multiMax, { count: element.max }) : this.texts.multi),
            top: optional + fill(this.texts.top, { count: element.top }),
        }[element.type];
        const twoColumns = !single || element.options.length > 3;

        return `${hint ? `<div class="cm-fb__hint" data-hint aria-live="polite">${escapeHtml(hint)}</div>` : ''}
            <div class="cm-fb__options cm-fb__options--${element.type}${twoColumns ? ' cm-fb__options--two' : ''}">${this.#optionsOf(element).map((option) => `<label>
                <input type="${single ? 'radio' : 'checkbox'}" name="${name}" value="${escapeHtml(option.id)}"${picked.includes(option.id) ? ' checked' : ''}>
                <span class="cm-fb__option"><i>${element.type === 'top' ? '' : CHECK}</i><span>${escapeHtml(option.label)}</span></span>
            </label>`).join('')}</div>`;
    }

    /** A Top X is shuffled once per person: the order of a list weighs on what is picked first. */
    #optionsOf(element) {
        if (element.type !== 'top' || this.options.shuffle === false) return element.options;
        this.orders[element.id] ??= shuffled(element.options.map((option) => option.id));

        return this.orders[element.id].map((id) => element.options.find((option) => option.id === id)).filter(Boolean);
    }

    /** Everything on the screen that follows the answer. */
    #refresh(element) {
        const value = this.answers[element.id];
        const done = this.#isDone(element, value);
        const button = this.screen.querySelector('.cm-fb__go');
        const isLast = this.step === this.doc.elements.length - 1;
        button.disabled = element.required && !done;
        button.textContent = isLast ? this.texts.send : (done || element.required ? this.texts.next : this.texts.skip);

        this.#setLevel({ rating: (value ?? 0) * 8.4, stars: (value ?? 0) * 15 }[element.type] || 7);

        if (element.type === 'rating') {
            const number = this.screen.querySelector('.cm-fb__number');
            number.textContent = value ?? '?';
            number.classList.toggle('is-empty', !value);
        } else if (element.type === 'stars') {
            this.screen.querySelectorAll('.cm-fb__stars label').forEach((label, i) => label.classList.toggle('is-on', i < (value ?? 0)));
            this.screen.querySelector('.cm-fb__word').textContent = value ? element.words[value - 1] : '';
        } else if (element.type === 'text') {
            this.screen.querySelector('.cm-fb__count').textContent = `${(value ?? '').length} / 500`;
        } else if (element.type === 'top') {
            this.screen.querySelectorAll('input').forEach((input) => {
                const rank = (value ?? []).indexOf(input.value) + 1;
                input.nextElementSibling.querySelector('i').textContent = rank || '';
                if (rank) input.setAttribute('aria-label', fill(this.texts.rank, { rank, label: input.nextElementSibling.lastElementChild.textContent }));
                else input.removeAttribute('aria-label');
            });
        }
    }

    #isDone(element, value) {
        if (element.type === 'top') return (value ?? []).length === element.top;
        if (element.type === 'choice' || element.type === 'multi') return (value ?? []).length > 0;

        return element.type === 'text' ? (value ?? '').trim() !== '' : value !== undefined;
    }

    #setLevel(level) {
        this.level.style.setProperty('--cm-fb-level', level);
    }

    #click(event) {
        const button = event.target.closest('[data-go]');
        if (!button) return;

        if (button.dataset.go === 'message') this.messageAction?.();
        else if (button.dataset.go === 'back') this.go(this.step - 1, true);
        else if (this.step === this.doc.elements.length - 1) this.options.onSend(this.payload());
        else this.go(this.step + 1, true);
    }

    #change(event) {
        const element = this.doc.elements[this.step];
        const input = event.target;
        if (!element || input.tagName !== 'INPUT') return;

        if (element.type === 'rating' || element.type === 'stars') {
            this.answers[element.id] = Number(input.value);
        } else if (element.type === 'choice') {
            this.answers[element.id] = [input.value];
        } else {
            const picks = (this.answers[element.id] ?? []).filter((id) => id !== input.value);
            const ceiling = element.type === 'top' ? element.top : element.max;
            const isFull = input.checked && ceiling && picks.length >= ceiling;
            this.screen.querySelector('[data-hint]')?.classList.toggle('is-full', Boolean(isFull));
            if (isFull) {
                // One more than asked has no effect: one is taken off first.
                input.checked = false;

                return;
            }
            this.answers[element.id] = input.checked ? [...picks, input.value] : picks;
        }
        this.#refresh(element);
        this.options.onChange?.();
    }

    #input(event) {
        const element = this.doc.elements[this.step];
        if (!element || event.target.tagName !== 'TEXTAREA') return;
        this.answers[element.id] = event.target.value;
        this.#refresh(element);
        this.options.onChange?.();
    }

    /** A digit picks (0 is 10), Enter continues - except in a text, where it is a line break. */
    #keydown(event) {
        if (event.target.tagName === 'TEXTAREA' || event.ctrlKey || event.metaKey || event.altKey) return;

        if (event.key === 'Enter' && !event.target.closest('button')) {
            event.preventDefault();
            const button = this.screen.querySelector('.cm-fb__go');
            if (button && !button.disabled) button.click();
        } else if (/^\d$/.test(event.key)) {
            const inputs = this.screen.querySelectorAll('input');
            const input = inputs[(Number(event.key) || 10) - 1];
            if (input) {
                event.preventDefault();
                input.focus({ preventScroll: true });
                input.click();
            }
        }
    }
}
