import WidgetController from '../class_board/widget_controller.js';

// Texte of the virtual board: rich text written on the board itself. The server sanitizes it on
// save (app.class_board_text); the page only keeps what is typed. The typeface, the size and the
// colour of the whole text arrive from the gear panel through configure(); a word's own look is
// written into the text by the bar, as plain tags - <b>, <i>, <u>, <strike>, <font size color> -
// which is what the sanitizer keeps: an inline style would not survive the save.
const SMALLEST = 1;
const LARGEST = 7;
// The level of a text that has none of its own, in the seven app.css draws.
const NORMAL = 3;
const WHOLE_STEP = 1.15;

/* stimulusFetch: 'lazy' */
export default class extends WidgetController {
    static targets = ['editor', 'free', 'bar', 'format'];

    setup() {
        this.range = null;
        this.onSelection = () => this.selectionChanged();
        this.onFocus = () => setTimeout(() => this.focusChanged());
        document.addEventListener('selectionchange', this.onSelection);
        this.element.addEventListener('focusin', this.onFocus);
        this.element.addEventListener('focusout', this.onFocus);
        this.configure();
    }

    configure() {
        const { font = 'source-sans', color = '', size = 100 } = this.config;
        this.editorTarget.dataset.font = font;
        this.editorTarget.style.setProperty('--cb-text-size', String(size / 100));
        if (color) {
            this.editorTarget.style.setProperty('--cb-text-color', color);
        } else {
            this.editorTarget.style.removeProperty('--cb-text-color');
        }
        const slider = this.element.querySelector('input[name="size"]');
        if (slider) {
            slider.value = String(size);
        }

        // A colour picked freely belongs to no swatch: the free one wears it and is the current one.
        let listed = false;
        this.element.querySelectorAll('input[type="radio"][name="color"]').forEach((radio) => {
            radio.checked = radio.value === color;
            listed ||= radio.checked;
        });
        if (this.hasFreeTarget) {
            this.freeTarget.classList.toggle('is-current', !listed);
            this.freeTarget.style.background = listed ? '' : color;
        }
    }

    edit() {
        clearTimeout(this.pending);
        this.pending = setTimeout(() => this.store({ html: this.editorTarget.innerHTML }), 400);
    }

    // ------------------------------------------------------------------ the bar

    focusChanged() {
        const active = document.activeElement;
        this.element.classList.toggle('is-editing', this.editorTarget.contains(active) || this.barTarget.contains(active));
    }

    selectionChanged() {
        const selection = document.getSelection();
        if (!selection.rangeCount || !this.editorTarget.contains(selection.anchorNode) || !this.editorTarget.contains(selection.focusNode)) {
            return;
        }
        this.range = selection.getRangeAt(0).cloneRange();
        this.showFormats();
    }

    showFormats() {
        this.formatTargets.forEach((button) => {
            button.setAttribute('aria-pressed', String(document.queryCommandState(button.dataset.command)));
        });
    }

    keepSelection(event) {
        event.preventDefault();
    }

    format(event) {
        this.command(event.currentTarget.dataset.command);
    }

    colour(event) {
        this.command('foreColor', event.params.color ?? event.currentTarget.value);
    }

    clear() {
        this.command('removeFormat');
    }

    resize({ params: { step } }) {
        if (!this.range || this.range.collapsed) {
            const size = Math.round((this.config.size ?? 100) * WHOLE_STEP ** step);
            this.store({ size: Math.min(500, Math.max(50, size)) });
            this.configure();
            return;
        }
        const level = Math.min(LARGEST, Math.max(SMALLEST, this.level() + step));
        this.command('fontSize', String(level));
    }

    // The size of the first character selected. Read from the tags: the browser's own answer is
    // computed from pixels, which app.css decides here.
    level() {
        let node = this.range.startContainer;
        if (node.nodeType === Node.TEXT_NODE && this.range.startOffset === node.length && node !== this.range.endContainer) {
            // A selection often starts at the very end of the text before it.
            const walker = document.createTreeWalker(this.editorTarget, NodeFilter.SHOW_TEXT);
            walker.currentNode = node;
            node = walker.nextNode() ?? node;
        } else if (node.nodeType === Node.ELEMENT_NODE) {
            node = node.childNodes[this.range.startOffset] ?? node;
            while (node.firstChild) {
                node = node.firstChild;
            }
        }
        const element = node.nodeType === Node.ELEMENT_NODE ? node : node.parentElement;
        const font = element.closest('font[size]');
        return font && this.editorTarget.contains(font) ? parseInt(font.getAttribute('size'), 10) || NORMAL : NORMAL;
    }

    command(name, value = null) {
        this.editorTarget.focus();
        if (this.range) {
            const selection = document.getSelection();
            selection.removeAllRanges();
            selection.addRange(this.range);
        }
        document.execCommand('styleWithCSS', false, false);
        document.execCommand(name, false, value);
        this.showFormats();
        this.edit();
    }

    teardown() {
        clearTimeout(this.pending);
        document.removeEventListener('selectionchange', this.onSelection);
        this.element.removeEventListener('focusin', this.onFocus);
        this.element.removeEventListener('focusout', this.onFocus);
    }
}
