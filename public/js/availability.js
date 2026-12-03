const form = document.querySelector('[data-availability-form]');
const english = document.documentElement.lang === 'en';
const text = (albanian, translated) => english ? translated : albanian;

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
            errors.check_in = text('Zgjidhni datën e mbërritjes.', 'Choose your check-in date.');
        } else if (values.check_in < todayValue) {
            errors.check_in = text('Data e mbërritjes nuk mund të jetë në të kaluarën.', 'Check-in cannot be in the past.');
        }

        if (!values.check_out) {
            errors.check_out = text('Zgjidhni datën e largimit.', 'Choose your check-out date.');
        } else if (values.check_in && values.check_out <= values.check_in) {
            errors.check_out = text('Data e largimit duhet të jetë pas datës së mbërritjes.', 'Check-out must be after check-in.');
        }

        const guests = Number(values.guests);
        if (!Number.isInteger(guests) || guests < 1 || guests > 6) {
            errors.guests = text('Numri i mysafirëve duhet të jetë nga 1 deri në 6.', 'Guests must be between 1 and 6.');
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
            setState(text('Nuk u gjetën dhoma për kriteret e zgjedhura.', 'No rooms match the selected criteria.'));
            return;
        }

        const grid = document.createElement('div');
        grid.className = 'room-grid';
        rooms.forEach((room) => {
            const card = document.createElement('article');
            card.className = 'room-card';
            card.classList.add(room.is_available ? 'room-card--available' : 'room-card--unavailable');

            const image = document.createElement('img');
            image.className = 'room-card__image';
            image.src = room.image_url || '/images/room-placeholder.svg';
            const roomTypeName = english && room.room_type_name_en ? room.room_type_name_en : room.room_type_name;
            image.alt = roomTypeName;
            image.width = 900;
            image.height = 600;
            image.loading = 'lazy';
            image.decoding = 'async';
            const heading = document.createElement('h2');
            heading.textContent = roomTypeName;

            const details = document.createElement('p');
            details.textContent = `${text('Deri në', 'Up to')} ${room.capacity} ${room.capacity === 1 ? text('mysafir', 'guest') : text('mysafirë', 'guests')}`;

            const price = document.createElement('p');
            const firstNightRate = room.nightly_rates?.[0]?.rate || room.base_price;
            price.textContent = `${firstNightRate} € / ${text('natë', 'night')}`;

            const total = document.createElement('p');
            total.textContent = `${room.nights} ${text('netë', 'nights')} · ${text('Gjithsej', 'Total')} ${room.total_amount} €${room.discount_label ? ` · ${text('Zbritje', 'Discount')}: ${room.discount_label}` : ''}`;

            const rateBreakdown = document.createElement('p');
            rateBreakdown.className = 'muted room-card__price-breakdown';
            rateBreakdown.textContent = (room.nightly_rates || []).map((night) => {
                const rule = night.rule_name ? ` · ${night.rule_name}` : '';
                return `${night.date}: ${night.rate} €${rule}`;
            }).join(' | ');

            const availability = document.createElement('p');
            availability.className = 'room-card__availability';
            availability.textContent = room.is_available
                ? `${room.available_count} ${text('dhoma të disponueshme', 'rooms available')}`
                : text('Nuk disponohet për këto data', 'Not available for these dates');

            const bookingQuery = new URLSearchParams({
                room_type_id: String(room.room_type_id),
                check_in: form.elements.check_in.value,
                check_out: form.elements.check_out.value,
                guests: form.elements.guests.value,
            });
            if (room.is_available) {
                const book = document.createElement('a');
                book.className = 'button';
                book.href = `/reservations/create?${bookingQuery}`;
                book.textContent = text('Rezervo këtë lloj dhome', 'Book this room type');
                card.append(image, heading, availability, details, price, rateBreakdown, total, book);
            } else {
                card.append(image, heading, availability, details, price, rateBreakdown, total);
            }
            grid.append(card);
        });

        results.replaceChildren(grid);
    };

    const search = async (values) => {
        clearErrors();
        retryButton.hidden = true;
        searchButton.disabled = true;
        searchButton.textContent = text('Duke kërkuar…', 'Searching…');
        setState(text('Duke kërkuar…', 'Searching…'));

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
                setState(text('Kontrolloni fushat e shënuara.', 'Check the highlighted fields.'));
                return;
            }

            if (!response.ok || !Array.isArray(payload.data)) {
                throw new Error(text('Kërkimi dështoi.', 'Availability search failed.'));
            }

            renderRooms(payload.data);
        } catch {
            setState(text('Kërkimi dështoi. Provo përsëri.', 'Search failed. Please try again.'));
            retryButton.hidden = false;
        } finally {
            searchButton.disabled = false;
            searchButton.textContent = text('Kërko', 'Search');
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
            setState(text('Kontrolloni fushat e shënuara.', 'Check the highlighted fields.'));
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
