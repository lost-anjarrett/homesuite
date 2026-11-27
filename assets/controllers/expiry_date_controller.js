import { Controller } from '@hotwired/stimulus';

/*
 * Picking a freezer item category sets the expiry date to today + the category's default validity,
 * and explains it in the hint ("data-template" holds the translated text with __DAYS__).
 */
export default class extends Controller {
    static targets = ['category', 'date', 'hint'];

    connect() {
        this.#showHint(this.#validity());
    }

    update() {
        const days = this.#validity();
        if (days === null) {
            return;
        }

        const date = new Date();
        date.setDate(date.getDate() + days);
        const pad = (n) => String(n).padStart(2, '0');
        this.dateTarget.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
        this.#showHint(days);
    }

    #validity() {
        const option = this.hasCategoryTarget ? this.categoryTarget.selectedOptions[0] : null;
        const days = parseInt(option?.dataset.defaultValidity ?? '', 10);

        return Number.isNaN(days) ? null : days;
    }

    #showHint(days) {
        if (!this.hasHintTarget || days === null || this.categoryTarget.disabled) {
            return;
        }
        this.hintTarget.textContent = this.hintTarget.dataset.template.replace('__DAYS__', String(days));
    }
}
