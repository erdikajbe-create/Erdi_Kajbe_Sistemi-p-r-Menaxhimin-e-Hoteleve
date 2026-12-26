document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('#reservation-search');
    if (!form) return;
    const english = document.documentElement.lang === 'en';
    const input = form.querySelector('[name="q"]');
    const clear = form.querySelector('.clear-search');
    const status = form.querySelector('.search-status');
    const results = document.querySelector('#reservation-results');
    let timer;
    let request;
    const search = async () => {
        if (request) request.abort();
        request = new AbortController();
        status.textContent = english ? 'Searching…' : 'Duke kërkuar…';
        results.setAttribute('aria-busy', 'true');
        const query = new URLSearchParams(new FormData(form));
        history.replaceState(null, '', `/reservations?${query.toString()}`);
        try {
            const response = await fetch(form.action + '?' + query, { signal: request.signal });
            if (!response.ok) throw new Error('Kërkimi dështoi.');
            // Keep permissions, translations, CSRF tokens and decision controls identical to the initial page.
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updated = page.querySelector('#reservation-results');
            if (!updated) throw new Error('Kërkimi dështoi.');
            const exportLink = document.getElementById('reservation-export');
            if (exportLink) exportLink.href = '/reservations/export.csv?' + query;
            results.replaceChildren(...updated.childNodes);
            status.textContent = results.querySelectorAll('tbody tr').length + (english ? ' bookings on this page.' : ' rezervime në këtë faqe.');
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = english ? 'Search failed. Press Enter to retry.' : 'Kërkimi dështoi. Shtypni Enter për ta provuar sërish.';
        } finally {
            results.removeAttribute('aria-busy');
        }
    };
    input.addEventListener('input', () => {
        clear.hidden = input.value === '';
        clearTimeout(timer);
        timer = setTimeout(search, 300);
    });
    clear.addEventListener('click', () => { input.value = ''; clear.hidden = true; search(); input.focus(); });
    form.querySelectorAll('select, input[type="date"]').forEach((control) => control.addEventListener('change', search));
    form.addEventListener('submit', (event) => { event.preventDefault(); clearTimeout(timer); search(); });
});
