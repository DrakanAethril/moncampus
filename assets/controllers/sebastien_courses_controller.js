import { Controller } from '@hotwired/stimulus';

const SECONDS_PER_CARD = 7;
// The field of grains on each page (assets/online_course/grains.js). On a parcours' page the word
// forms at the top right, in the room between the header and the list, and stays there; behind a
// course or its quiz there is no word at all, so that nothing competes with the reading.
const GRAINS = {
    roam: { mode: 'roam' },
    fixed: { mode: 'fixed', focus: [0.46, 0.52], maxWordPx: 190, fillW: 0.98, formEase: 0.035 },
    ambient: { mode: 'fixed' },
};
const HEADER_HEIGHT = 96;

/**
 * Sébastien's own public course page (templates/online_course/sebastien/): the grains behind it and,
 * on its first page, the search, the formation filter, the sort and the belt of cards.
 *
 * Every card and row is in the page as the server drew it; filtering takes the elements out and puts
 * them back, so what is not shown is not there for a screen reader or the keyboard either.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['grains', 'divider', 'search', 'chip', 'belt', 'slide', 'empty', 'count', 'sort', 'list', 'row', 'groupTemplate'];

    static values = { grains: Object, debug: Boolean };

    connect() {
        if (this.hasBeltTarget) {
            // Read once: from here on the lists hold only what the search keeps.
            this.slides = [...this.slideTargets];
            this.rows = [...this.rowTargets];
            this.grid = this.listTarget.querySelector('.grid');
            this.formation = '';
            this.order = 'az';
            this.opened = new Set();
            this.refresh();
        }

        this.startGrains();
    }

    disconnect() {
        this.gone = true;
        window.removeEventListener('resize', this.onResize);
        this.field?.destroy();
    }

    filter({ currentTarget }) {
        this.formation = currentTarget.dataset.formation;
        this.press(this.chipTargets, currentTarget);
        this.refresh();
    }

    sort({ currentTarget }) {
        this.order = currentTarget.dataset.value;
        this.press(this.sortTargets, currentTarget);
        this.refresh();
    }

    toggle({ currentTarget }) {
        const { formation } = currentTarget.closest('.group').dataset;
        const open = !this.opened.has(formation);
        this.opened[open ? 'add' : 'delete'](formation);
        this.fold(currentTarget, open);
    }

    refresh() {
        const needle = this.plain(this.searchTarget.value.trim());
        const kept = this.rows.filter((row) => (this.formation === '' || this.formationsOf(row).includes(this.formation))
            && this.plain(row.dataset.search).includes(needle));

        this.drawBelt(kept, needle !== '' || this.formation !== '');
        this.countTarget.textContent = this.countTarget.dataset.pattern.replace('%count%', kept.length);
        if (this.order === 'az') {
            this.grid.replaceChildren(...kept);
            this.listTarget.replaceChildren(this.grid);
        } else {
            this.listTarget.replaceChildren(...this.groups(kept));
        }
    }

    /** The belt goes round only when it shows everything, and holds its cards twice to loop unseen. */
    drawBelt(kept, narrowed) {
        const slugs = new Set(kept.map((row) => row.dataset.parcours));
        const shown = this.slides.filter((slide) => slugs.has(slide.dataset.parcours));
        this.beltTarget.replaceChildren(...shown);
        this.emptyTarget.hidden = shown.length > 0;

        const moving = !narrowed && this.beltTarget.offsetWidth > this.beltTarget.parentElement.clientWidth;
        this.beltTarget.classList.toggle('is-moving', moving);
        if (moving) {
            this.beltTarget.style.setProperty('--belt-duration', `${shown.length * SECONDS_PER_CARD}s`);
            this.beltTarget.append(...shown.map((slide) => this.duplicate(slide)));
        }
    }

    duplicate(slide) {
        const copy = slide.cloneNode(true);
        copy.removeAttribute('data-sebastien-courses-target');
        copy.dataset.duplicate = 'true';
        copy.setAttribute('aria-hidden', 'true');
        copy.tabIndex = -1;

        return copy;
    }

    /** One group per formation, closed until asked for; a parcours of two formations is in both. */
    groups(kept) {
        const formations = this.chipTargets.map((chip) => chip.dataset.formation).filter((formation) => formation !== '');

        return formations.flatMap((formation) => {
            const rows = kept.filter((row) => this.formationsOf(row).includes(formation));
            if (rows.length === 0) {
                return [];
            }

            const group = this.groupTemplateTarget.content.firstElementChild.cloneNode(true);
            const toggle = group.querySelector('.group__toggle');
            const body = group.querySelector('.group__body');
            const courses = rows.reduce((total, row) => total + Number(row.dataset.courses), 0);
            group.dataset.formation = formation;
            body.id = `formation-${formation}`;
            toggle.setAttribute('aria-controls', body.id);
            group.querySelector('.group__label').textContent = formation;
            group.querySelector('.group__meta').textContent = this.groupTemplateTarget.dataset.pattern
                .replace('%parcours%', rows.length).replace('%courses%', courses);
            body.firstElementChild.append(...rows.map((row) => {
                const copy = row.cloneNode(true);
                copy.removeAttribute('data-sebastien-courses-target');

                return copy;
            }));
            this.fold(toggle, this.opened.has(formation));

            return [group];
        });
    }

    fold(toggle, open) {
        toggle.setAttribute('aria-expanded', String(open));
        toggle.nextElementSibling.hidden = !open;
    }

    press(buttons, pressed) {
        buttons.forEach((button) => button.setAttribute('aria-pressed', String(button === pressed)));
    }

    formationsOf(row) {
        return JSON.parse(row.dataset.formations);
    }

    /** Neither case nor accents matter to the search. */
    plain(text) {
        return text.normalize('NFD').replace(/\p{Mn}/gu, '').toLowerCase();
    }

    async startGrains() {
        const { mode, words } = this.grainsValue;

        // On demand: 650 kB of scenery must not hold the page back, nor break it by not coming.
        let modules;
        try {
            modules = await Promise.all([import('three'), import('../online_course/grains.js')]);
        } catch {
            return;
        }
        if (this.gone) {
            return;
        }

        const [three, { GrainsField }] = modules;
        const seed = this.debugValue ? new URLSearchParams(window.location.search).get('seed') : null;
        this.field = new GrainsField(three, this.grainsTarget, {
            ...GRAINS[mode],
            ...this.zone(),
            words,
            seed: seed === null ? null : Number(seed),
            onWord: (index) => this.slides?.forEach((slide, rank) => {
                this.element.querySelectorAll(`.slide[data-parcours="${slide.dataset.parcours}"]`).forEach((card) => card.classList.toggle('is-current', rank === index));
            }),
            // For the design kit's browser tests, on a development machine only.
            onState: this.debugValue ? (state) => { window.__grains = state; } : null,
        });
        if (this.hasDividerTarget) {
            this.onResize = () => this.field.set(this.zone());
            window.addEventListener('resize', this.onResize);
        }
    }

    /** Between the header and the line above the courses, as tall as this parcours' text makes it. */
    zone() {
        if (!this.hasDividerTarget) {
            return {};
        }

        const bottom = this.dividerTarget.getBoundingClientRect().bottom - this.element.getBoundingClientRect().top;

        return { focusPx: [HEADER_HEIGHT, Math.max(120, bottom - HEADER_HEIGHT)] };
    }
}
