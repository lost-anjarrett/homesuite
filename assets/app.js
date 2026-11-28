import './stimulus_bootstrap.js';
import { config } from '@hotwired/turbo';
import './styles/app.css';

// Show the top loading bar almost immediately (Turbo default: 500 ms)
config.drive.progressBarDelay = 100;

// Spinner on the link that was just clicked, until the next page replaces it
document.addEventListener('turbo:click', (event) => {
    event.target.closest('a')?.classList.add('is-loading');
});
// Coming back with the browser "back" button restores a cached page: clean it
document.addEventListener('turbo:before-cache', () => {
    document.querySelectorAll('a.is-loading').forEach((link) => link.classList.remove('is-loading'));
});
