import { Controller } from '@hotwired/stimulus';

/*
 * Picking a freezer item category sets the expiry date to today + the category's default validity.
 */
export default class extends Controller {
    static targets = ['category', 'date'];

    update() {
        const option = this.categoryTarget.selectedOptions[0];
        const days = parseInt(option?.dataset.defaultValidity ?? '', 10);
        if (Number.isNaN(days)) {
            return;
        }

        const date = new Date();
        date.setDate(date.getDate() + days);
        const pad = (n) => String(n).padStart(2, '0');
        this.dateTarget.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    }
}
