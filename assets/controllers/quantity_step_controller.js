import { Controller } from '@hotwired/stimulus';

/*
 * The - / + buttons around the quantity field. The step follows the unit, as on the freezer list:
 * grams and millilitres go by 100, percents by 25, anything else by 1.
 */
const STEPS = { grams: 100, milliliters: 100, percents: 25 };

export default class extends Controller {
    static targets = ['input', 'unit'];

    up() {
        this.#change(1);
    }

    down() {
        this.#change(-1);
    }

    #change(direction) {
        const step = STEPS[this.hasUnitTarget ? this.unitTarget.value : ''] ?? 1;
        const current = parseInt(this.inputTarget.value, 10) || 0;
        this.inputTarget.value = String(Math.max(0, current + direction * step));
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }
}
