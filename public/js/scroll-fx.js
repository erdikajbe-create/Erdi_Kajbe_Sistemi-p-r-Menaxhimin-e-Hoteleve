/* Public-only motion controller. Application scripts and form behavior stay untouched. */
(() => {
    const root = document.documentElement;
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const finePointer = window.matchMedia('(pointer: fine)').matches && window.innerWidth >= 900;
    const supportsViewTimeline = CSS.supports?.('animation-timeline: view()') ?? false;
    const supportsScrollTimeline = CSS.supports?.('animation-timeline: scroll()') ?? false;
    const progress = document.createElement('div');
    progress.className = 'fx-progress';
    progress.setAttribute('aria-hidden', 'true');
    document.body.append(progress);
    const header = document.querySelector('.site-header');
    let previousScrollY = window.scrollY;

    const revealSelectors = [
        '.bluejay-gallery__grid img', '.public-room-grid > .public-room-card',
        '.public-room-amenities li', '.public-room-gallery img',
        '.public-room-detail__hero > img', '.availability-results .room-card',
    ];
    revealSelectors.forEach((selector) => document.querySelectorAll(selector).forEach((element) => {
        if (selector.includes('gallery__grid img') || selector.includes('public-room-gallery img') || selector.includes('detail__hero')) {
            element.dataset.fx = 'clip-reveal';
        } else if (!element.dataset.fx) {
            element.dataset.fx = 'fade-up';
        }
    }));
    document.querySelectorAll('.bluejay-gallery__grid img').forEach((image, index) => {
        image.dataset.parallax = String([0.09, -0.13, 0.07, -0.1, 0.15][index % 5]);
    });
    document.querySelectorAll('.public-room-card__image-link img').forEach((image) => { image.dataset.parallax = '0.07'; });
    document.querySelectorAll('.public-room-gallery img, .public-room-detail__hero > img').forEach((image) => { image.dataset.parallax = '0.1'; });
    document.querySelectorAll('.bluejay-faq__group-mark, .luxe-hero__counter').forEach((marker) => { marker.dataset.fx = 'driven'; });

    const grids = document.querySelectorAll('.bluejay-room-grid, .bluejay-review-grid, .bluejay-service-grid, .bluejay-gallery__grid, .public-room-grid, .public-room-gallery, .public-room-amenities ul, .availability-results');
    grids.forEach((grid) => Array.from(grid.children).forEach((item, index) => {
        item.style.setProperty('--fx-index', String(index));
        if (!item.dataset.fx && !item.hasAttribute('data-reveal')) item.dataset.fx = 'fade-up';
        item.style.setProperty('--fx-delay', `${index * 90}ms`);
        item.style.setProperty('--fx-stack-offset', `${index * 0.8}rem`);
        item.style.setProperty('--fx-stack-scale', String(1 - index * 0.018));
    }));

    document.querySelectorAll('.luxe-hero__grain, .luxe-hero__shade').forEach((element, index) => {
        element.dataset.parallax = index === 0 ? '0.035' : '-0.025';
        if (supportsViewTimeline && finePointer && !reduceMotion && element.dataset.fx !== 'clip-reveal') {
            element.dataset.fxParallaxNative = '';
            element.style.setProperty('--fx-native-from', `${index === 0 ? 10 : -8}px`);
            element.style.setProperty('--fx-native-to', `${index === 0 ? -10 : 8}px`);
        }
    });
    document.querySelectorAll('[data-parallax]').forEach((element) => {
        const speed = Number(element.dataset.parallax) || 0;
        if (supportsViewTimeline && finePointer && !reduceMotion && element.dataset.fx !== 'clip-reveal') {
            element.dataset.fxParallaxNative = '';
            element.style.setProperty('--fx-native-from', `${speed * 180}px`);
            element.style.setProperty('--fx-native-to', `${speed * -180}px`);
        }
    });

    const animated = Array.from(document.querySelectorAll('[data-fx]'));
    if (reduceMotion) {
        animated.forEach((element) => element.classList.add('fx-visible'));
        document.querySelectorAll('[data-reveal]').forEach((element) => element.classList.add('is-visible'));
        return;
    }

    const triggered = animated.filter((element) => ['fade-up', 'fade-left', 'fade-right', 'scale-in'].includes(element.dataset.fx));
    let revealObserver = null;
    if (supportsViewTimeline) {
        triggered.forEach((element) => element.classList.add('fx-visible'));
    } else if ('IntersectionObserver' in window) {
        revealObserver = new IntersectionObserver((entries, observer) => entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('fx-visible');
                observer.unobserve(entry.target);
            }
        }), { threshold: 0.12, rootMargin: '0px 0px -28px 0px' });
        triggered.forEach((element) => revealObserver.observe(element));
    } else {
        triggered.forEach((element) => element.classList.add('fx-visible'));
    }

    const countUp = (element) => {
        if (element.dataset.counted === 'true') return;
        element.dataset.counted = 'true';
        const finalText = element.dataset.countUp || element.textContent.trim();
        const finalValue = Number(finalText.replace(',', '.'));
        if (!Number.isFinite(finalValue)) return;
        const decimals = (finalText.split(/[.,]/)[1] || '').length;
        const start = performance.now();
        const duration = 1100;
        const tick = (now) => {
            const t = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - t, 3);
            element.textContent = (finalValue * eased).toFixed(decimals).replace('.', ',');
            if (t < 1) requestAnimationFrame(tick);
            else element.textContent = finalText;
        };
        requestAnimationFrame(tick);
    };
    const counters = document.querySelectorAll('[data-count-up]');
    if ('IntersectionObserver' in window) {
        const counterObserver = new IntersectionObserver((entries, observer) => entries.forEach((entry) => {
            if (entry.isIntersecting) { countUp(entry.target); observer.unobserve(entry.target); }
        }), { threshold: 0.6 });
        counters.forEach((element) => counterObserver.observe(element));
    }
    document.querySelectorAll('[data-star-fill]').forEach((stars) => {
        const text = stars.textContent.trim();
        if (!text || stars.children.length) return;
        stars.replaceChildren(...Array.from(text).map((star, index) => {
            const piece = document.createElement('span');
            piece.dataset.star = '';
            piece.setAttribute('aria-hidden', 'true');
            piece.style.setProperty('--fx-index', String(index));
            piece.style.setProperty('--fx-star-delay', `${index * 90}ms`);
            piece.textContent = star;
            return piece;
        }));
    });

    const driven = Array.from(document.querySelectorAll('[data-fx="clip-reveal"], [data-parallax], [data-fx="driven"]'));
    const metrics = new Map();
    const measure = (element) => {
        const rect = element.getBoundingClientRect();
        metrics.set(element, { top: rect.top + window.scrollY, height: Math.max(1, rect.height) });
    };
    driven.forEach(measure);
    const resizeObserver = 'ResizeObserver' in window ? new ResizeObserver(() => driven.forEach(measure)) : null;
    driven.forEach((element) => resizeObserver?.observe(element));

    let framePending = false;
    const updateScrollState = () => {
        const y = window.scrollY;
        const maxScroll = Math.max(1, root.scrollHeight - window.innerHeight);
        if (!supportsScrollTimeline) root.style.setProperty('--fx-scroll-progress', String(Math.max(0, Math.min(1, y / maxScroll))));
        if (header) {
            if (!header.classList.contains('site-header--home')) header.classList.toggle('is-scrolled', y > 24);
            if (!reduceMotion && y > 180 && Math.abs(y - previousScrollY) > 5 && !header.classList.contains('ui-menu-open')) {
                header.classList.toggle('ui-header-hidden', y > previousScrollY);
            } else if (y <= 180 || y < previousScrollY) {
                header.classList.remove('ui-header-hidden');
            }
        }
        previousScrollY = y;
        if (finePointer) driven.forEach((element) => {
            const rect = metrics.get(element);
            if (!rect) return;
            const p = Math.max(0, Math.min(1, (y + window.innerHeight - rect.top) / (window.innerHeight + rect.height)));
            element.style.setProperty('--fx-p', String(p));
            element.style.setProperty('--fx-layer-two', String(Math.max(0, Math.min(1, (p - 0.2) * 4))));
            element.style.setProperty('--fx-layer-three', String(Math.max(0, Math.min(1, (p - 0.58) * 4))));
            if (element.matches('.bluejay-faq__group-mark, .luxe-hero__counter')) {
                element.style.setProperty('--fx-glow', `rgb(52 180 143 / ${p})`);
            }
            if (element.dataset.fx === 'clip-reveal' && !supportsViewTimeline) element.classList.toggle('fx-visible', p > 0.015);
            const speed = Number(element.dataset.parallax) || 0;
            if (speed && !element.hasAttribute('data-fx-parallax-native')) {
                element.style.setProperty('--fx-parallax-y', `${(0.5 - p) * speed * 180}px`);
            }
        });
        framePending = false;
    };
    const requestUpdate = () => {
        if (framePending) return;
        framePending = true;
        requestAnimationFrame(updateScrollState);
    };
    window.addEventListener('scroll', requestUpdate, { passive: true });
    window.addEventListener('resize', () => { driven.forEach(measure); requestUpdate(); }, { passive: true });
    window.addEventListener('load', () => { driven.forEach(measure); requestUpdate(); }, { once: true });
    document.fonts?.ready.then(() => { driven.forEach(measure); requestUpdate(); });
    requestUpdate();

    const results = document.querySelector('[data-results]');
    if (results && 'MutationObserver' in window) {
        const resultsObserver = new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => {
            if (!(node instanceof Element)) return;
            const cards = [node, ...node.querySelectorAll('.room-card')].filter((element) => element.matches('.room-card'));
            cards.forEach((card, index) => {
                card.dataset.fx = 'fade-up';
                card.style.setProperty('--fx-index', String(index));
                if (!supportsViewTimeline && 'IntersectionObserver' in window) revealObserver.observe(card);
                else card.classList.add('fx-visible');
            });
        })));
        resultsObserver.observe(results, { childList: true, subtree: true });
    }

    root.classList.add('fx-ready');
})();
