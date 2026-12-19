// Ndihma të vogla për format: butoni çaktivizohet pas dërgimit (pa dërgim të dyfishtë)
// dhe fushat e mysafirit të ri fshihen kur zgjidhet një mysafir ekzistues.
(function () {
    'use strict';

    const pending = new Map();
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
        if (pending.has(form) || (form.dataset.confirm && !window.confirm(form.dataset.confirm))) {
            event.preventDefault();
            return;
        }
        if (!form.hasAttribute('data-submit-once')) return;
        const button = event.submitter || form.querySelector('button[type="submit"]');
        if (!button) return;
        pending.set(form, { button, label: button.textContent });
        // A named submitter must remain enabled until the browser builds the payload.
        if (!button.name) button.disabled = true;
        if (button.dataset.loadingText) button.textContent = button.dataset.loadingText;
    });

    window.addEventListener('pageshow', () => {
        pending.forEach(({ button, label }) => {
            button.disabled = false;
            if (button.dataset.loadingText) button.textContent = label;
        });
        pending.clear();
    });

    const guestSelect = document.getElementById('guest_id');
    const newGuest = document.querySelector('[data-new-guest]');
    if (guestSelect && newGuest) {
        const toggle = () => {
            newGuest.hidden = guestSelect.value !== 'new';
            newGuest.querySelectorAll('input').forEach(input => { input.disabled = newGuest.hidden; });
        };
        guestSelect.addEventListener('change', toggle);
        toggle();
    }

    document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
        const input = document.getElementById(toggle.dataset.passwordToggle);
        if (!input) return;
        toggle.addEventListener('click', () => {
            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            toggle.textContent = visible ? '◉' : '◎';
            toggle.setAttribute('aria-label', visible ? 'Shfaq fjalëkalimin' : 'Fshih fjalëkalimin');
            toggle.title = visible ? 'Shfaq fjalëkalimin' : 'Fshih fjalëkalimin';
        });
    });
})();
