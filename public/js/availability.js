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

    const renderRooms = (groups) => {
        const hasAvailableRoom = groups.some((group) => Array.isArray(group.rooms) && group.rooms.length > 0);
        waitlistPanel.hidden = hasAvailableRoom;
        if (!hasAvailableRoom && lastSearch !== null) {
            waitlistPanel.querySelector('[data-waitlist-checkin]')?.setAttribute('value', lastSearch.check_in);
            waitlistPanel.querySelector('[data-waitlist-checkout]')?.setAttribute('value', lastSearch.check_out);
            waitlistPanel.querySelector('[data-waitlist-guests]')?.setAttribute('value', lastSearch.guests);
        }
        if (!hasAvailableRoom) {
            setState(text('Nuk u gjetën dhoma për kriteret e zgjedhura.', 'No rooms match the selected criteria.'));
            return;
        }

        const grid = document.createElement('div');
        grid.className = 'room-grid';
        groups.forEach((group) => {
            const rooms = Array.isArray(group.rooms) ? group.rooms : [];
            if (rooms.length === 0) return;
            const roomTypeName = english && group.room_type_name_en ? group.room_type_name_en : group.room_type_name;
            const groupTitle = document.createElement('h2');
            groupTitle.className = 'room-grid__group-title';
            groupTitle.textContent = `${roomTypeName} · ${rooms.length} ${text('dhoma të disponueshme', 'rooms available')}`;
            grid.append(groupTitle);
            rooms.forEach((room) => {
                const card = document.createElement('article');
                card.className = 'room-card room-card--available';

                const image = document.createElement('img');
                image.className = 'room-card__image';
                image.src = group.image_url || '/images/room-placeholder.svg';
                image.alt = roomTypeName;
                image.width = 900;
                image.height = 600;
                image.loading = 'lazy';
                image.decoding = 'async';
                const heading = document.createElement('h2');
                heading.textContent = `${text('Dhoma', 'Room')} ${room.number} · ${roomTypeName}`;

                const location = document.createElement('p');
                location.textContent = `${text('Kati', 'Floor')} ${room.floor}`;
                const details = document.createElement('p');
                details.textContent = `${text('Kapaciteti', 'Capacity')}: ${group.capacity} ${group.capacity === 1 ? text('mysafir', 'guest') : text('mysafirë', 'guests')}`;
                const price = document.createElement('p');
                const firstNightRate = group.nightly_rates?.[0]?.rate || group.base_price;
                price.textContent = `${firstNightRate} € / ${text('natë', 'night')}`;
                const total = document.createElement('p');
                total.textContent = `${group.nights} ${text('netë', 'nights')} · ${text('Gjithsej', 'Total')} ${group.total_amount} €${group.discount_label ? ` · ${text('Zbritje', 'Discount')}: ${group.discount_label}` : ''}`;
                const availability = document.createElement('p');
                availability.className = 'room-card__availability';
                availability.textContent = `${rooms.length} ${text('dhoma të disponueshme', 'rooms available')}`;

                const bookingQuery = new URLSearchParams({
                    room_id: String(room.room_id),
                    room_type_id: String(group.room_type_id),
                    check_in: form.elements.check_in.value,
                    check_out: form.elements.check_out.value,
                    guests: form.elements.guests.value,
                });
                const book = document.createElement('a');
                book.className = 'button';
                book.href = `/reservations/create?${bookingQuery}`;
                book.textContent = text('Rezervo këtë dhomë', 'Book this room');
                card.append(image, heading, location, details, price, availability, total, book);
                grid.append(card);
            });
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
            const response = await fetch(`/api/availability/free-rooms?${query}`, {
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
