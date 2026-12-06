(() => {
    const form = document.querySelector('[data-event-inquiry]');
    if (!form) return;

    const space = form.querySelector('[name="space_id"]');
    const starts = form.querySelector('[name="starts_at"]');
    const ends = form.querySelector('[name="ends_at"]');
    const status = form.querySelector('[data-event-availability]');
    const controls = [space, starts, ends];
    let timer = 0;
    let request = null;
    let currentState = 'idle';

    const message = (key) => form.dataset[key] || '';
    const setStatus = (state, text) => {
        currentState = state;
        status.dataset.state = state;
        status.textContent = text;
    };

    const check = async () => {
        window.clearTimeout(timer);
        request?.abort();
        if (!space.value || !starts.value || !ends.value) {
            setStatus('idle', form.dataset.chooseDates || '');
            return;
        }
        if (starts.value >= ends.value) {
            setStatus('invalid', message('invalid'));
            return;
        }

        setStatus('checking', message('checking'));
        const controller = new AbortController();
        request = controller;
        const query = new URLSearchParams({
            space_id: space.value,
            starts_at: starts.value,
            ends_at: ends.value,
        });

        try {
            const response = await fetch(`/events/availability?${query}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            const result = await response.json();
            if (!response.ok && response.status !== 422) throw new Error('availability');
            if (result.available) {
                setStatus('available', message('available'));
            } else {
                const reason = result.reason === 'occupied' ? 'occupied'
                    : result.reason === 'blocked' ? 'blocked'
                        : result.reason === 'inactive' ? 'inactive' : 'invalid';
                setStatus(reason, message(reason));
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                setStatus('unknown', form.dataset.unavailable || '');
            }
        }
    };

    controls.forEach((control) => control.addEventListener('change', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(check, 180);
    }));

    form.addEventListener('submit', (event) => {
        if (['occupied', 'blocked', 'inactive', 'invalid'].includes(currentState)) {
            event.preventDefault();
            status.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    if (space.value && starts.value && ends.value) check();
})();
