import { Controller } from '@hotwired/stimulus';

/*
 * Menu page: each meal field is saved on its own when it loses focus after a change.
 * Only that field is sent (date, meal type, field, value): two people editing the same week never
 * overwrite each other's other fields.
 *
 * Server answers 204 when saved, 422 {"error": "..."} when the value is invalid.
 * A field that could not be saved stays pending: it is sent again with the next change, and leaving the
 * page asks for confirmation.
 */
export default class extends Controller {
    static targets = ['status'];
    static values = { url: String, token: String, saving: String, saved: String, error: String, invalid: String, leave: String };

    #pending = new Set();
    #queue = Promise.resolve();

    connect() {
        this.beforeUnload = (event) => {
            if (this.#pending.size > 0) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        this.beforeVisit = (event) => {
            if (this.#pending.size > 0 && !window.confirm(this.leaveValue)) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', this.beforeUnload);
        document.addEventListener('turbo:before-visit', this.beforeVisit);
    }

    disconnect() {
        window.removeEventListener('beforeunload', this.beforeUnload);
        document.removeEventListener('turbo:before-visit', this.beforeVisit);
    }

    save(event) {
        const field = event.target;
        if (!field.dataset.field) {
            return Promise.resolve();
        }
        this.#pending.add(field);
        // One request at a time, in order: a quick second edit never overtakes the first one
        this.#queue = this.#queue.then(() => this.#flush());

        return this.#queue;
    }

    async #flush() {
        let invalid = false;
        let failed = false;

        for (const field of [...this.#pending]) {
            this.#setStatus(this.savingValue, 'saving');
            const body = new FormData();
            body.set('_token', this.tokenValue);
            body.set('date', field.dataset.date);
            body.set('type', field.dataset.type);
            body.set('field', field.dataset.field);
            body.set('value', field.value);

            try {
                const response = await fetch(this.urlValue, {
                    method: 'POST',
                    body,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (response.status === 422) {
                    const { error = '' } = await response.json().catch(() => ({}));
                    this.#showError(field, error);
                    invalid = true;
                    continue;
                }
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                this.#showError(field, null);
                this.#pending.delete(field);
            } catch (error) {
                console.error('Meal not saved', error);
                failed = true;
            }
        }

        if (failed) {
            this.#setStatus(this.errorValue, 'error');
        } else if (invalid) {
            this.#setStatus(this.invalidValue, 'error');
        } else {
            this.#setStatus(this.savedValue, 'saved');
        }
    }

    #showError(field, message) {
        const id = `${field.id}-error`;
        document.getElementById(id)?.remove();
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
        if (!message) {
            return;
        }

        const node = document.createElement('p');
        node.className = 'field-error';
        node.id = id;
        node.textContent = message;
        field.after(node);
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', id);
        field.closest('details')?.setAttribute('open', '');
        field.scrollIntoView({ behavior: 'smooth', block: 'center' });
        field.focus({ preventScroll: true });
    }

    #setStatus(text, state) {
        if (!this.hasStatusTarget) {
            return;
        }
        this.statusTarget.textContent = text;
        this.statusTarget.dataset.state = state;
    }
}
