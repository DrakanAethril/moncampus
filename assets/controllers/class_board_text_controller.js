import WidgetController from '../class_board/widget_controller.js';

// Texte of the virtual board: rich text written on the board itself. The server sanitizes it on
// save with the library's sanitizer; the page only keeps what is typed. The typeface and the colour
// arrive from the gear panel through configure().
/* stimulusFetch: 'lazy' */
export default class extends WidgetController {
    static targets = ['editor', 'free'];

    setup() {
        this.configure();
    }

    configure() {
        const { font = 'source-sans', color = '' } = this.config;
        this.editorTarget.dataset.font = font;
        if (color) {
            this.editorTarget.style.setProperty('--cb-text-color', color);
        } else {
            this.editorTarget.style.removeProperty('--cb-text-color');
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

    teardown() {
        clearTimeout(this.pending);
    }
}
