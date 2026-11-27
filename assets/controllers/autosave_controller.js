import { Controller } from '@hotwired/stimulus';
import { generateCsrfToken, generateCsrfHeaders } from './csrf_protection_controller.js';

/*
 * Saves the whole form in the background when a field loses focus after being changed.
 * The server answers 204 on success, 422 when the data is invalid.
 *
 * If a save fails, the form stays "dirty": the next change retries, and leaving the page asks for confirmation.
 */
export default class extends Controller {
    static targets = ['status'];
    static values = { saving: String, saved: String, error: String, invalid: String, leave: String };

    #queue = Promise.resolve();
    #dirty = false;

    connect() {
        this.beforeUnload = (event) => {
            if (this.#dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        this.beforeVisit = (event) => {
            if (this.#dirty && !window.confirm(this.leaveValue)) {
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
        // Only edits made by the user trigger a save. generateCsrfToken() fires "change" on the hidden
        // CSRF field: reacting to it would start a new save after every save, forever.
        if (event?.target instanceof HTMLInputElement && event.target.type === 'hidden') {
            return Promise.resolve();
        }

        this.#dirty = true;
        // Chain saves so two quick edits never race each other
        this.#queue = this.#queue.then(() => this.#send());

        return this.#queue;
    }

    async #send() {
        this.#setStatus(this.savingValue, 'saving');

        // Same CSRF double-submit (field + cookie) as a regular form submit: once the session has seen it,
        // Symfony requires it on every request.
        generateCsrfToken(this.element);

        try {
            const response = await fetch(this.element.action, {
                method: 'POST',
                body: new FormData(this.element),
                headers: { 'X-Requested-With': 'XMLHttpRequest', ...generateCsrfHeaders(this.element) },
                credentials: 'same-origin',
            });
            if (response.status === 422) {
                const { errors = {} } = await response.json().catch(() => ({}));
                this.#showErrors(errors);
                this.#setStatus(this.invalidValue, 'error');

                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            this.#showErrors({});
            this.#dirty = false;
            this.#setStatus(this.savedValue, 'saved');
        } catch (error) {
            console.error('Menu autosave failed', error);
            this.#setStatus(this.errorValue, 'error');
        }
    }

    /** @param {Object<string, string[]>} errors messages keyed by field id */
    #showErrors(errors) {
        this.element.querySelectorAll('.field-error').forEach((node) => node.remove());
        this.element.querySelectorAll('[aria-invalid]').forEach((field) => {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
        });

        let first = null;
        for (const [id, messages] of Object.entries(errors)) {
            const field = id && this.element.querySelector(`#${CSS.escape(id)}`);
            if (!field) {
                continue;
            }
            const message = document.createElement('p');
            message.className = 'field-error';
            message.id = `${id}-error`;
            message.textContent = messages.join(' ');
            field.after(message);
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', message.id);
            // The notes/recipe fields are folded in a <details>: unfold it
            field.closest('details')?.setAttribute('open', '');
            first ??= field;
        }

        if (first) {
            first.scrollIntoView({ behavior: 'smooth', block: 'center' });
            first.focus({ preventScroll: true });
        }
    }

    #setStatus(text, state) {
        if (!this.hasStatusTarget) {
            return;
        }
        this.statusTarget.textContent = text;
        this.statusTarget.dataset.state = state;
    }
}
