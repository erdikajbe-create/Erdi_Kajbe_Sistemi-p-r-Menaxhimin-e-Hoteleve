(() => {
    const dialog = document.querySelector('#rejection-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const preset = form.querySelector('select');
    const reason = form.querySelector('textarea');
    const notice = form.querySelector('[data-notice]');
    const send = form.querySelector('[type="submit"]');
    const update = () => {
        form.querySelector('[data-counter]').textContent = reason.value.length + ' / 500';
        send.disabled = !reason.value.trim();
    };

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-reject-url]');
        if (!button) return;
        form.reset();
        form.action = button.dataset.rejectUrl;
        reason.lang = button.dataset.lang;
        notice.textContent = notice.dataset[reason.lang];
        form.querySelector('[data-reference]').textContent = button.dataset.reference;
        update();
        dialog.showModal();
        preset.focus();
    });
    preset.addEventListener('change', () => {
        reason.value = preset.selectedOptions[0].dataset[reason.lang] || '';
        update();
        reason.focus();
    });
    reason.addEventListener('input', update);
    form.querySelector('[data-dismiss]').addEventListener('click', () => dialog.close());
    document.addEventListener('submit', event => {
        if (event.target !== form && !event.target.matches('[data-decision-confirm]')) return;
        const submit = event.target.querySelector('[type="submit"]');
        if (submit.disabled) event.preventDefault();
        else submit.disabled = true;
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-decision-confirm] button').forEach(button => button.disabled = false);
        update();
    });
})();
