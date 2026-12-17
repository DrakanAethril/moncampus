import WidgetController from '../class_board/widget_controller.js';

// QR code of the virtual board: the code of the address typed under it, drawn by the platform. Its
// title and whether the address shows arrive from the gear panel through configure().
/* stimulusFetch: 'lazy' */
export default class extends WidgetController {
    static targets = ['image', 'empty', 'input', 'title'];

    setup() {
        this.configure();
    }

    configure() {
        const { url = '', title = '', showLink = true } = this.config;
        this.titleTarget.textContent = title;
        this.titleTarget.hidden = title.trim() === '';
        // Without an address there is nothing to hide, and no other place to type one.
        this.inputTarget.hidden = !showLink && url !== '';
    }

    change() {
        const url = this.inputTarget.value.trim();
        this.store({ url });
        this.imageTarget.hidden = url === '';
        this.emptyTarget.hidden = url !== '';
        if (url !== '') {
            this.imageTarget.src = `${this.imageTarget.dataset.url}?${new URLSearchParams({ text: url })}`;
        }
        this.configure();
    }
}
