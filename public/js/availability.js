const form = document.querySelector('[data-availability-form]');

if (form) {
    const results = document.querySelector('[data-results]');
    const retryButton = document.querySelector('[data-retry]');
    const searchButton = form.querySelector('[data-search-button]');
    const waitlistPanel = document.querySelector('[data-waitlist-panel]');
    let lastSearch = null;

    const clearErrors = () => {
        form.querySelectorAll('[data-field-error]').forEach((element) => {
            element.textContent = '';
        });
    };

    const setState = (message) => {
        results.replaceChildren();
        const status = document.createElement('p');
        status.className = 'availability-message';
        status.textContent = message;
        results.append(status);
    };

    const validate = (values) => {
        const errors = {};
        const today = new Date();
        const todayValue = [
            today.getFullYear(),
            String(today.getMonth() + 1).padStart(2, '0'),
            String(today.getDate()).padStart(2, '0'),
        ].join('-');

        if (!values.check_in) {
            errors.check_in = 'Zgjidhni datën e mbërritjes.';
        } else if (values.check_in < todayValue) {
            errors.check_in = 'Data e mbërritjes nuk mund të jetë në të kaluarën.';
        }

        if (!values.check_out) {
            errors.check_out = 'Zgjidhni datën e largimit.';
        } else if (values.check_in && values.check_out <= values.check_in) {
            errors.check_out = 'Data e largimit duhet të jetë pas datës së mbërritjes.';
        }

        const guests = Number(values.guests);
        if (!Number.isInteger(guests) || guests < 1 || guests > 6) {
            errors.guests = 'Numri i mysafirëve duhet të jetë nga 1 deri në 6.';
        }

        return errors;
    };

    const renderRooms = (rooms) => {
        const hasAvailableRoom = rooms.some((room) => room.is_available);
        waitlistPanel.hidden = hasAvailableRoom;
        if (!hasAvailableRoom && lastSearch !== null) {
            waitlistPanel.querySelector('[data-waitlist-checkin]')?.setAttribute('value', lastSearch.check_in);
            waitlistPanel.querySelector('[data-waitlist-checkout]')?.setAttribute('value', lastSearch.check_out);
            waitlistPanel.querySelector('[data-waitlist-guests]')?.setAttribute('value', lastSearch.guests);
        }
        if (rooms.length === 0) {
            setState('Nuk u gjetën dhoma për kriteret e zgjedhura.');
            return;
        }

        const grid = document.createElement('div');
        grid.className = 'room-grid';
        rooms.forEach((room) => {
            const card = document.createElement('article');
            card.className = 'room-card';
            card.classList.add(room.is_available ? 'room-card--available' : 'room-card--unavailable');

            const heading = document.createElement('h2');
            heading.textContent = `Dhoma ${room.number}`;

            const details = document.createElement('p');
            details.textContent = `${room.room_type_name} · Kati ${room.floor} · Kapaciteti ${room.capacity}`;

            const price = document.createElement('p');
            const firstNightRate = room.nightly_rates?.[0]?.rate || room.base_price;
            const english = document.documentElement.lang === 'en';
            price.textContent = `${firstNightRate} € / ${english ? 'night' : 'natë'}`;

            const total = document.createElement('p');
            total.textContent = `${room.nights} ${english ? 'nights' : 'netë'} · ${english ? 'Total' : 'Gjithsej'} ${room.total_amount} €${room.discount_label ? ` · ${english ? 'Discount' : 'Zbritje'}: ${room.discount_label}` : ''}`;

            const rateBreakdown = document.createElement('p');
            rateBreakdown.className = 'muted room-card__price-breakdown';
            rateBreakdown.textContent = (room.nightly_rates || []).map((night) => {
                const rule = night.rule_name ? ` · ${night.rule_name}` : '';
                return `${night.date}: ${night.rate} €${rule}`;
            }).join(' | ');

            const availability = document.createElement('p');
            availability.className = 'room-card__availability';
            availability.textContent = room.availability_message;

            const bookingQuery = new URLSearchParams({
                room_id: String(room.id),
                check_in: form.elements.check_in.value,
                check_out: form.elements.check_out.value,
                guests: form.elements.guests.value,
            });
            if (room.is_available) {
                const book = document.createElement('a');
                book.className = 'button';
                book.href = `/reservations/create?${bookingQuery}`;
                book.textContent = 'Rezervo këtë dhomë';
                card.append(heading, availability, details, price, rateBreakdown, total, book);
            } else {
                card.append(heading, availability, details, price, rateBreakdown, total);
            }
            grid.append(card);
        });

        results.replaceChildren(grid);
    };

    const search = async (values) => {
        clearErrors();
        retryButton.hidden = true;
        searchButton.disabled = true;
        searchButton.textContent = 'Duke kërkuar…';
        setState('Duke kërkuar…');

        try {
            const query = new URLSearchParams(values);
            const response = await fetch(`/api/availability/rooms?${query}`, {
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();

            if (response.status === 422) {
                Object.entries(payload.errors || {}).forEach(([field, message]) => {
                    const error = form.querySelector(`[data-field-error="${field}"]`);
                    if (error) {
                        error.textContent = message;
                    }
                });
                setState('Kontrolloni fushat e shënuara.');
                return;
            }

            if (!response.ok || !Array.isArray(payload.data)) {
                throw new Error('Kërkimi dështoi.');
            }

            renderRooms(payload.data);
        } catch {
            setState('Kërkimi dështoi. Provo përsëri.');
            retryButton.hidden = false;
        } finally {
            searchButton.disabled = false;
            searchButton.textContent = 'Kërko';
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(form).entries());
        const errors = validate(values);
        clearErrors();

        if (Object.keys(errors).length > 0) {
            Object.entries(errors).forEach(([field, message]) => {
                const error = form.querySelector(`[data-field-error="${field}"]`);
                if (error) {
                    error.textContent = message;
                }
            });
            setState('Kontrolloni fushat e shënuara.');
            retryButton.hidden = true;
            return;
        }

        lastSearch = values;
        search(values);
    });

    retryButton.addEventListener('click', () => {
        if (lastSearch !== null) {
            search(lastSearch);
        }
    });

    const initialValues = Object.fromEntries(new FormData(form).entries());
    if (initialValues.check_in && initialValues.check_out) {
        lastSearch = initialValues;
        search(initialValues);
    }
}
