// Keep the complete desktop navigation steady. Retain compact behavior on phones.
export function setupSmartStorefrontHeader() {
    const header = document.querySelector('[data-np-header-chrome]');
    if (!header || header.dataset.npStickyBound) return;
    header.dataset.npStickyBound = '1';

    let directionAnchor = Math.max(0, window.scrollY);
    let frame = 0;
    const compact = 'is-compact';
    const desktop = window.matchMedia('(min-width:981px)');
    // A real, non-interactive flow spacer avoids margins collapsing with
    // the next page section. It is empty/hidden outside compact mode.
    const reserve = document.createElement('div');
    reserve.className = 'np-header-scroll-reserve';
    reserve.hidden = true;
    reserve.setAttribute('aria-hidden', 'true');
    header.after(reserve);
    let expandedHeight = header.getBoundingClientRect().height;
    let compactReserve = 0;
    const navOnly = 'is-nav-only';
    const navRow = header.querySelector('[data-nph-nav]');
    let publishedOffset = null;
    // How much of the header is on screen. Sticky sidebars and summaries sit
    // below this, so hiding the upper rows never leaves a blank band above them.
    const publishHeaderOffset = () => {
        const height = header.getBoundingClientRect().height;
        const hidden = header.classList.contains(navOnly) ? Math.floor(navRow.offsetTop) : 0;
        const offset = Math.max(0, Math.ceil(height - hidden));
        if (offset === publishedOffset) return;
        publishedOffset = offset;
        document.documentElement.style.setProperty('--np-header-offset', offset + 'px');
        if (typeof CustomEvent === 'function') window.dispatchEvent?.(new CustomEvent('np:header-offset', { detail: { offset } }));
    };
    const syncHeaderHeight = () => {
        const height = header.getBoundingClientRect().height;
        if (header.classList.contains(compact)) {
            // The visible header can shrink, but the space it occupies in the
            // document must not. Otherwise scroll anchoring moves the page
            // in the opposite direction and can repeatedly toggle the header.
            compactReserve = Math.max(0, expandedHeight - height);
            reserve.style.blockSize = compactReserve + 'px';
            reserve.hidden = compactReserve === 0;
        } else {
            expandedHeight = height;
            compactReserve = 0;
            reserve.hidden = true;
            reserve.style.blockSize = '';
        }
        document.documentElement.style.setProperty('--np-header-actual-height', Math.ceil(height) + 'px');
        publishHeaderOffset();
    };
    syncHeaderHeight();
    if ('ResizeObserver' in window) new ResizeObserver(syncHeaderHeight).observe(header);
    addEventListener('resize', syncHeaderHeight, { passive: true });
    const openSurface = () =>
        header.contains(document.activeElement) ||
        !!header.querySelector('[aria-expanded="true"], dialog[open], details[open], [data-nph-menu][open]');
    // A tap can leave focus on the hamburger or an action after its panel
    // closes. That is not an open surface. Keep real panels and search inputs
    // stable without freezing normal scrolling after a tap.
    const mobileSurfaceOpen = () => !!header.querySelector(
        'dialog[open], details[open], [data-header-action][aria-expanded="true"], [data-storefront-search-suggest] input:focus'
    );
    const resetDirection = () => { directionAnchor = Math.max(0, window.scrollY); };
    // Desktop: hide the announcement + logo/search rows on scroll down and keep only the
    // navigation row stuck. The header keeps its in-flow height (it is translated, not
    // resized), so the page below never jumps.
    const hideableRows = () => [...header.children].filter(el => navRow && el !== navRow && !el.contains(navRow) && el.matches('.np-utility-bar, .np-head-row'));
    const setNavOnly = value => {
        value = Boolean(value && desktop.matches && navRow);
        if (value === header.classList.contains(navOnly)) return;
        if (value) {
            header.style.setProperty('--np-header-hide-offset', Math.floor(navRow.offsetTop) + 'px');
        }
        header.classList.toggle(navOnly, value);
        resetDirection();
        publishHeaderOffset();
        hideableRows().forEach(el => { if (value) el.setAttribute('inert', ''); else el.removeAttribute('inert'); });
    };
    const setCompact = value => {
        value = Boolean(value && !desktop.matches);
        if (value === header.classList.contains(compact)) return;
        if (value) expandedHeight = header.getBoundingClientRect().height;
        header.classList.toggle(compact, value);
        // Update the reserve synchronously, before the browser paints or
        // performs its scroll-anchor adjustment.
        syncHeaderHeight();
        resetDirection();
    };
    const update = () => {
        frame = 0;
        const y = Math.max(0, window.scrollY);
        if (desktop.matches) {
            setCompact(false);
            // Small trackpad reversals must not move the entire header and
            // sticky sidebars. Count sustained travel from the last turn.
            if (header.classList.contains(navOnly)) {
                directionAnchor = Math.max(directionAnchor, y);
                if (y < 120 || directionAnchor - y >= 64) setNavOnly(false);
            } else if (y < 120 || openSurface()) {
                directionAnchor = y;
            } else {
                directionAnchor = Math.min(directionAnchor, y);
                if (y - directionAnchor >= 64) setNavOnly(true);
            }
            return;
        }
        setNavOnly(false);
        if (mobileSurfaceOpen()) { resetDirection(); return; }
        // Measure from the last turning point rather than every small
        // scroll event. Tiny reversals from touch momentum, toolbar changes
        // and overscroll must not swap the entire header.
        if (header.classList.contains(compact)) {
            directionAnchor = Math.max(directionAnchor, y);
            if (y < Math.max(70, compactReserve + 4) || directionAnchor - y >= 24) setCompact(false);
        } else {
            directionAnchor = Math.min(directionAnchor, y);
            if (y > Math.max(105, expandedHeight) && y - directionAnchor >= 24) setCompact(true);
        }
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
        resetDirection();
    }, { passive: true });
    desktop.addEventListener('change', () => { setCompact(false); setNavOnly(false); resetDirection(); });
    addEventListener('pageshow', () => { setCompact(false); setNavOnly(false); resetDirection(); });
    header.addEventListener('focusin', event => {
        // Search/account icon in compact mode must remain accessible; for
        // keyboard entry into the header, restore the navigation row first.
        if (!event.target.matches(':focus-visible')) return;
        // Native dialog autofocus and focus restoration must not resize the
        // compact header behind the drawer. Other keyboard navigation can
        // still reveal the full header (including its search input).
        if (!desktop.matches && event.target.closest('[data-np-drawer], [data-np-drawer-toggle]')) return;
        setCompact(false); setNavOnly(false);
    });
    document.addEventListener('np:header-surface', event => {
        // A desktop mega menu hangs from the navigation row (--nph-menu-top),
        // which is already visible in nav-only mode. Expanding the header here
        // moved the row away from the pointer and closed the menu. Surfaces
        // that live in the hidden rows still reveal the full header.
        if (desktop.matches && event?.detail?.surface !== 'menu' && openSurface()) setNavOnly(false);
        else resetDirection();
    });
}
