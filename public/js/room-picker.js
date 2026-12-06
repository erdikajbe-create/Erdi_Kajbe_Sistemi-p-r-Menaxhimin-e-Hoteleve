document.addEventListener('DOMContentLoaded', () => {
    const field = document.querySelector('[data-room-picker-field]');
    const select = field?.querySelector('[data-room-picker-select]');
    const guests = field?.querySelector('[data-room-picker-guests]');
    const picker = field?.querySelector('[data-room-picker]');
    const trigger = picker?.querySelector('[data-room-picker-trigger]');
    const list = picker?.querySelector('[data-room-picker-list]');
    const selectedName = picker?.querySelector('[data-room-picker-name]');
    const selectedCapacity = picker?.querySelector('[data-room-picker-capacity]');
    const selectedImage = picker?.querySelector('[data-room-picker-selected-image]');
    if (!field || !select || !guests || !picker || !trigger || !list || !selectedName || !selectedCapacity || !selectedImage) return;

    const strings = {
        upTo: field.dataset.upTo || 'Up to',
        guest: field.dataset.guestSingular || 'guest',
        guests: field.dataset.guestPlural || 'guests',
        from: field.dataset.from || 'From',
        night: field.dataset.night || 'night',
        showAll: field.dataset.showAll || 'Show all types',
    };
    const optionNodes = Array.from(select.options);
    const options = optionNodes.map((nativeOption, index) => {
        const option = document.createElement('div');
        const isAny = nativeOption.value === '';
        const capacity = Math.max(1, Math.min(6, Number(nativeOption.dataset.capacity) || 1));
        const optionId = `home-room-type-option-${index}`;
        option.className = 'room-picker__option';
        option.id = optionId;
        option.dataset.value = nativeOption.value;
        option.dataset.capacity = String(capacity);
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', nativeOption.selected ? 'true' : 'false');
        option.style.setProperty('--room-option-index', String(index));
        option.style.animationDelay = `${Math.min(index * 24, 120)}ms`;

        const image = document.createElement('span');
        image.className = 'room-picker__option-image';
        image.setAttribute('aria-hidden', 'true');
        if (nativeOption.dataset.image) {
            const img = document.createElement('img');
            img.src = nativeOption.dataset.image;
            img.alt = '';
            img.loading = 'lazy';
            img.decoding = 'async';
            image.append(img);
        } else {
            image.textContent = '✦';
        }

        const copy = document.createElement('span');
        copy.className = 'room-picker__option-copy';
        const name = document.createElement('span');
        name.className = 'room-picker__option-name';
        name.textContent = nativeOption.textContent.trim();
        const detail = document.createElement('span');
        detail.className = 'room-picker__option-detail';
        detail.textContent = isAny
            ? strings.showAll
            : `${strings.upTo} ${capacity} ${capacity === 1 ? strings.guest : strings.guests}`;
        copy.append(name, detail);

        const price = document.createElement('span');
        price.className = 'room-picker__option-price';
        if (!isAny && nativeOption.dataset.price) {
            const from = document.createElement('span');
            from.textContent = strings.from;
            const amount = document.createElement('strong');
            amount.textContent = nativeOption.dataset.price;
            const perNight = document.createElement('span');
            perNight.textContent = ` / ${strings.night}`;
            price.append(from, amount, perNight);
        }

        const check = document.createElement('span');
        check.className = 'room-picker__check';
        check.setAttribute('aria-hidden', 'true');
        check.textContent = '✓';
        option.append(image, copy, price, check);
        option.addEventListener('click', () => choose(index));
        return { node: option, nativeOption, index, isAny, capacity };
    });
    options.forEach(({ node }) => list.append(node));

    let activeIndex = Math.max(0, optionNodes.findIndex((option) => option.selected));
    let typeBuffer = '';
    let typeBufferTimer;

    const capacityText = (capacity) => `${strings.upTo} ${capacity} ${capacity === 1 ? strings.guest : strings.guests}`;
    const syncDisplay = () => {
        const currentIndex = Math.max(0, select.selectedIndex);
        const current = options[currentIndex];
        if (!current) return;
        selectedName.textContent = current.nativeOption.textContent.trim();
        selectedCapacity.textContent = current.isAny ? strings.showAll : capacityText(current.capacity);
        selectedImage.replaceChildren();
        if (current.nativeOption.dataset.image) {
            const img = document.createElement('img');
            img.src = current.nativeOption.dataset.image;
            img.alt = '';
            img.loading = 'lazy';
            img.decoding = 'async';
            selectedImage.append(img);
        } else {
            selectedImage.textContent = '✦';
        }
        trigger.setAttribute('aria-label', `${current.nativeOption.textContent.trim()}, ${current.isAny ? strings.showAll : capacityText(current.capacity)}`);
        options.forEach(({ node, nativeOption }) => node.setAttribute('aria-selected', nativeOption.selected ? 'true' : 'false'));
        guests.value = String(current.isAny ? 1 : Math.min(current.capacity, 6));
    };

    const setActive = (index) => {
        activeIndex = (index + options.length) % options.length;
        options.forEach(({ node }, optionIndex) => node.classList.toggle('is-active', optionIndex === activeIndex));
        trigger.setAttribute('aria-activedescendant', options[activeIndex].node.id);
        options[activeIndex].node.scrollIntoView({ block: 'nearest' });
    };
    const close = (restoreFocus = false) => {
        if (list.hidden) return;
        list.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        picker.classList.remove('is-open', 'opens-up');
        trigger.removeAttribute('aria-activedescendant');
        if (restoreFocus) trigger.focus();
    };
    const open = () => {
        if (!list.hidden) return;
        list.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        picker.classList.add('is-open');
        const triggerBounds = trigger.getBoundingClientRect();
        const roomBelow = window.innerHeight - triggerBounds.bottom;
        const roomAbove = triggerBounds.top;
        const shouldOpenUp = roomBelow < Math.min(300, options.length * 70 + 20) && roomAbove > roomBelow;
        picker.classList.toggle('opens-up', shouldOpenUp);
        list.style.setProperty('--room-picker-available-height', `${Math.max(0, (shouldOpenUp ? roomAbove : roomBelow) - 12)}px`);
        const selectedIndex = Math.max(0, select.selectedIndex);
        setActive(selectedIndex);
    };
    function choose(index) {
        const chosen = options[index];
        if (!chosen) return;
        select.selectedIndex = index;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        syncDisplay();
        close(true);
        picker.classList.remove('is-selected');
        requestAnimationFrame(() => picker.classList.add('is-selected'));
        window.setTimeout(() => picker.classList.remove('is-selected'), 520);
    }

    trigger.addEventListener('click', () => (list.hidden ? open() : close()));
    trigger.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) open();
            setActive(activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Home' || event.key === 'End') {
            event.preventDefault();
            if (list.hidden) open();
            setActive(event.key === 'Home' ? 0 : options.length - 1);
        } else if ((event.key === 'Enter' || event.key === ' ') && !list.hidden) {
            event.preventDefault();
            choose(activeIndex);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close(true);
        } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey && /\S/.test(event.key)) {
            typeBuffer += event.key.toLocaleLowerCase();
            window.clearTimeout(typeBufferTimer);
            typeBufferTimer = window.setTimeout(() => { typeBuffer = ''; }, 700);
            const found = options.findIndex(({ nativeOption }) => nativeOption.textContent.trim().toLocaleLowerCase().startsWith(typeBuffer));
            if (found >= 0) {
                if (list.hidden) open();
                setActive(found);
            }
        }
    });
    select.addEventListener('change', syncDisplay);
    document.addEventListener('pointerdown', (event) => {
        if (!picker.contains(event.target)) close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Tab') close();
    });
    syncDisplay();
    select.setAttribute('aria-hidden', 'true');
    select.tabIndex = -1;
    picker.classList.add('is-enhanced');
    field.classList.add('is-enhanced');
});
