document.addEventListener('DOMContentLoaded', () => {
    const header = document.querySelector('.site-header--home');
    const updateHeader = () => header?.classList.toggle('is-scrolled', window.scrollY > 24);
    updateHeader();
    window.addEventListener('scroll', updateHeader, { passive: true });

    const scrollTrack = document.querySelector('.luxe-scroll');
    const hero = scrollTrack?.querySelector('.luxe-hero');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (scrollTrack && hero && !reduceMotion) {
        hero.classList.add('is-animating');
        let frameRequested = false;
        const smoothstep = (start, end, value) => {
            const progress = Math.max(0, Math.min(1, (value - start) / (end - start)));
            return progress * progress * (3 - 2 * progress);
        };
        const updateScene = () => {
            const bounds = scrollTrack.getBoundingClientRect();
            const travel = Math.max(1, scrollTrack.offsetHeight - window.innerHeight);
            const progress = Math.max(0, Math.min(1, -bounds.top / travel));
            const exteriorFade = smoothstep(0.08, 0.48, progress);
            const interiorFade = smoothstep(0.32, 0.68, progress);
            const stayReveal = smoothstep(0.34, 0.58, progress);
            const searchReveal = smoothstep(0.68, 0.92, progress);

            hero.style.setProperty('--exterior-zoom', `${1 + exteriorFade * 0.85}`);
            hero.style.setProperty('--exterior-fade', `${1 - exteriorFade}`);
            hero.style.setProperty('--exterior-blur', `${(1 - exteriorFade) * 0.55}px`);
            hero.style.setProperty('--interior-zoom', `${1.08 - interiorFade * 0.08}`);
            hero.style.setProperty('--interior-fade', `${interiorFade}`);
            hero.style.setProperty('--arrival-fade', `${1 - smoothstep(0.12, 0.34, progress)}`);
            hero.style.setProperty('--stay-fade', `${stayReveal}`);
            hero.style.setProperty('--search-fade', `${searchReveal}`);
            hero.style.setProperty('--story-shift', `${(1 - stayReveal) * 1.5}rem`);
            hero.style.setProperty('--search-shift', `${(1 - searchReveal) * 1.5}rem`);
            hero.classList.toggle('is-stay-active', stayReveal > 0.02);
            hero.classList.toggle('is-search-active', searchReveal > 0.02);
            frameRequested = false;
        };
        const requestSceneUpdate = () => {
            if (!frameRequested) {
                frameRequested = true;
                window.requestAnimationFrame(updateScene);
            }
        };
        updateScene();
        window.addEventListener('scroll', requestSceneUpdate, { passive: true });
        window.addEventListener('resize', requestSceneUpdate, { passive: true });
    }

    const items = document.querySelectorAll('[data-reveal]');
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries, current) => entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                current.unobserve(entry.target);
            }
        }), { threshold: 0.14 });
        items.forEach((item) => observer.observe(item));
    } else {
        items.forEach((item) => item.classList.add('is-visible'));
    }

    const date = document.querySelector('#home-check-in');
    const departure = document.querySelector('#home-check-out');
    date?.addEventListener('change', () => {
        if (!date.value) return;
        const next = new Date(`${date.value}T12:00:00`);
        next.setDate(next.getDate() + 1);
        const value = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}-${String(next.getDate()).padStart(2, '0')}`;
        departure.min = value;
        if (departure.value <= date.value) departure.value = value;
    });
});
