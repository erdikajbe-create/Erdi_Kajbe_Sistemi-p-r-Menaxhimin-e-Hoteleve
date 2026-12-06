/* Small presentation-only interactions. Existing application controls stay untouched. */
(() => {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion && 'IntersectionObserver' in window) {
        const revealTargets = document.querySelectorAll('.page-heading, .panel, .stat, .dashboard-shortcuts > *, .detail-layout > *, .bluejay-section, .bluejay-experience, .bluejay-cta, .bluejay-room-card, .bluejay-service-card');
        const revealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08, rootMargin: '0px 0px -36px 0px' });
        revealTargets.forEach((element, index) => {
            element.classList.add('ui-reveal');
            if (element.parentElement?.classList.contains('stat-grid') || element.parentElement?.classList.contains('dashboard-shortcuts')) {
                element.style.setProperty('--ui-reveal-delay', `${Math.min(index % 5, 4) * 65}ms`);
            }
            revealObserver.observe(element);
        });
    }
    const publicHeader = document.querySelector('.site-header');
    const staffSidebar = document.querySelector('.staff-sidebar');

    if (publicHeader) {
        publicHeader.classList.add('ui-header-ready');
        const menu = publicHeader.querySelector('.site-nav');
        if (menu) {
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'ui-menu-toggle';
            toggle.setAttribute('aria-label', 'Hap menynë');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-controls', 'ui-public-menu');
            toggle.innerHTML = '<span></span><span></span><span></span>';
            menu.id = 'ui-public-menu';
            publicHeader.append(toggle);
            toggle.addEventListener('click', () => {
                const open = publicHeader.classList.toggle('ui-menu-open');
                toggle.setAttribute('aria-expanded', String(open));
                toggle.setAttribute('aria-label', open ? 'Mbyll menynë' : 'Hap menynë');
            });
            menu.addEventListener('click', (event) => {
                if (event.target.closest('a')) {
                    publicHeader.classList.remove('ui-menu-open');
                    toggle.setAttribute('aria-expanded', 'false');
                }
            });
        }

        let previousY = window.scrollY;
        let ticking = false;
        window.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(() => {
                const y = window.scrollY;
                publicHeader.classList.toggle('is-scrolled', y > 24);
                if (!reduceMotion && y > 180 && Math.abs(y - previousY) > 5 && !publicHeader.classList.contains('ui-menu-open')) {
                    publicHeader.classList.toggle('ui-header-hidden', y > previousY);
                } else if (y <= 180 || y < previousY) {
                    publicHeader.classList.remove('ui-header-hidden');
                }
                previousY = y;
                ticking = false;
            });
        }, { passive: true });
    }

    if (staffSidebar) {
        const topbar = document.querySelector('.staff-topbar');
        if (topbar) {
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'ui-staff-toggle';
            toggle.setAttribute('aria-label', 'Hap menynë e stafit');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.innerHTML = '<span></span><span></span><span></span>';
            topbar.prepend(toggle);
            const overlay = document.createElement('button');
            overlay.type = 'button';
            overlay.className = 'ui-drawer-overlay';
            overlay.setAttribute('aria-label', 'Mbyll menynë');
            document.body.append(overlay);
            const close = () => {
                document.body.classList.remove('ui-staff-menu-open');
                toggle.setAttribute('aria-expanded', 'false');
            };
            toggle.addEventListener('click', () => {
                const open = document.body.classList.toggle('ui-staff-menu-open');
                toggle.setAttribute('aria-expanded', String(open));
            });
            overlay.addEventListener('click', close);
            staffSidebar.addEventListener('click', (event) => { if (event.target.closest('a, button')) close(); });
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });
        }
    }
})();
