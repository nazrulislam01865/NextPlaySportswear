// Keep the complete desktop navigation steady. Retain compact behavior on phones.
export function setupSmartStorefrontHeader() {
    const header = document.querySelector('[data-np-header-chrome]');
    if (!header || header.dataset.npStickyBound) return;
    header.dataset.npStickyBound = '1';

    const syncHeaderHeight = () => {
        document.documentElement.style.setProperty('--np-header-actual-height', Math.ceil(header.getBoundingClientRect().height) + 'px');
    };
    syncHeaderHeight();
    if ('ResizeObserver' in window) new ResizeObserver(syncHeaderHeight).observe(header);
    addEventListener('resize', syncHeaderHeight, { passive: true });

    let lastY = Math.max(0, window.scrollY);
    let frame = 0;
    let resizeFrame = 0;
    const compact = 'is-compact';
    const desktop = window.matchMedia('(min-width:981px)');
    const openSurface = () =>
        header.contains(document.activeElement) ||
        !!header.querySelector('[aria-expanded="true"], dialog[open], details[open], [data-nph-menu][open]');
    // Desktop: hide the announcement + logo/search rows on scroll down and keep only the
    // navigation row stuck. The header keeps its in-flow height (it is translated, not
    // resized), so the page below never jumps.
    const navOnly = 'is-nav-only';
    const navRow = header.querySelector('[data-nph-nav]');
    const hideableRows = () => [...header.children].filter(el => navRow && el !== navRow && !el.contains(navRow) && el.matches('.np-utility-bar, .np-head-row'));
    const setNavOnly = value => {
        value = Boolean(value && desktop.matches && navRow);
        if (value === header.classList.contains(navOnly)) return;
        if (value) {
            header.style.setProperty('--np-header-hide-offset', Math.floor(navRow.offsetTop) + 'px');
        }
        header.classList.toggle(navOnly, value);
        hideableRows().forEach(el => { if (value) el.setAttribute('inert', ''); else el.removeAttribute('inert'); });
    };
    const setCompact = value => {
        value = Boolean(value && !desktop.matches);
        if (value === header.classList.contains(compact)) return;
        header.classList.toggle(compact, value);
        // Changing in-flow header height can move the scroll anchor. Do not
        // interpret that browser adjustment as another user scroll direction.
        cancelAnimationFrame(resizeFrame);
        resizeFrame = requestAnimationFrame(() => {
            lastY = Math.max(0, window.scrollY);
            resizeFrame = 0;
        });
    };
    const update = () => {
        frame = 0;
        const y = Math.max(0, window.scrollY);
        const delta = y - lastY;
        if (desktop.matches) {
            setCompact(false);
            if (y < 120 || delta < -4) setNavOnly(false);
            else if (delta > 4 && !openSurface()) setNavOnly(true);
            if (Math.abs(delta) > 4 || y < 120) lastY = y;
            return;
        }
        setNavOnly(false);
        if (resizeFrame) { lastY = y; return; }
        if (y < 70 || delta < -5) setCompact(false);
        else if (y > 105 && delta > 5 && !openSurface()) setCompact(true);
        if (Math.abs(delta) > 5 || y < 70) lastY = y;
    };
    addEventListener('scroll', () => {
        if (!frame) frame = requestAnimationFrame(update);
    }, { passive: true });
    // Mobile browser toolbars resize the height while you scroll. That is
    // not a layout breakpoint; expanding here made the utility row flash.
    let lastWidth = document.documentElement.clientWidth;
    addEventListener('resize', () => {
        const width = document.documentElement.clientWidth;
        if (width === lastWidth) return;
        lastWidth = width;
        setCompact(false);
        setNavOnly(false);
        lastY = Math.max(0, window.scrollY);
    }, { passive: true });
    desktop.addEventListener('change', () => { setCompact(false); setNavOnly(false); });
    addEventListener('pageshow', () => { setCompact(false); setNavOnly(false); lastY = Math.max(0, window.scrollY); });
    header.addEventListener('focusin', event => {
        // Search/account icon in compact mode must remain accessible; for
        // keyboard entry into the header, restore the navigation row first.
        if (event.target.matches(':focus-visible')) { setCompact(false); setNavOnly(false); }
    });
    document.addEventListener('np:header-surface', () => {
        if (openSurface()) { setCompact(false); setNavOnly(false); }
    });
}
