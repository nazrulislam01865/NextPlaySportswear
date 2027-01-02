/* The links still navigate without JavaScript. With JS each opens the real
 * account/Wishlist/cart panel; regular links within panels navigate as usual. */
const setupHeaderActions = (row) => {
    if (row.dataset.actionsReady) return;
    row.dataset.actionsReady = 'true';
    const actions = [...row.querySelectorAll('[data-header-action]')];
    const search = row.querySelector('[data-storefront-search-suggest]');
    let current = null;
    const panelFor = (action) => document.getElementById(action.getAttribute('aria-controls'));
    // CSS anchors each panel below its own link. Only shift it away from that
    // position when the edge of the viewport would otherwise cut it off.
    const fitOpenPanel = () => {
        if (!current) return;
        const panel = panelFor(current);
        const bounds = panel.getBoundingClientRect();
        const edge = 12;
        const preferredLeft = current.getBoundingClientRect().right - bounds.width;
        const lastLeft = document.documentElement.clientWidth - edge - bounds.width;
        const left = Math.max(edge, Math.min(preferredLeft, lastLeft));
        panel.style.setProperty('--np-head-panel-shift', `${left - preferredLeft}px`);
        panel.style.setProperty('--np-head-panel-room', `${Math.max(0, window.innerHeight - bounds.top - edge)}px`);
    };
    let frame = 0;
    const scheduleFit = () => {
        if (!current || frame) return;
        frame = requestAnimationFrame(() => { frame = 0; fitOpenPanel(); });
    };
    window.addEventListener('resize', scheduleFit, {passive:true});
    window.addEventListener('scroll', scheduleFit, {passive:true});
    // Wishlist previews can populate asynchronously, and late fonts or a
    // compact header can resize the trigger/panel without resizing the window.
    const sizeObserver = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(scheduleFit) : null;
    sizeObserver?.observe(row);
    const close = (restoreFocus = false) => {
        if (!current) return;
        const action = current;
        current = null;
        const panel = panelFor(action);
        if (panel) {
            sizeObserver?.unobserve(panel);
            sizeObserver?.unobserve(action);
            panel.hidden = true;
        }
        action.setAttribute('aria-expanded', 'false');
        if (restoreFocus) action.focus({preventScroll:true});
    };
    const announce = (surface) => document.dispatchEvent(new CustomEvent('np:header-surface', {detail:{surface}}));
    actions.forEach((action) => {
        const panel = panelFor(action);
        if (!panel) return;
        action.setAttribute('role', 'button');
        action.addEventListener('click', (event) => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (current === action) { close(); return; }
            close();
            announce('actions');
            current = action;
            action.setAttribute('aria-expanded','true');
            panel.hidden = false;
            sizeObserver?.observe(action);
            sizeObserver?.observe(panel);
            fitOpenPanel();
        });
        action.addEventListener('keydown', (e) => {
            if (e.key === ' ') { e.preventDefault(); action.click(); }
        });
    });
    search?.addEventListener('focusin', () => { close(); announce('header-search'); });
    const outside = ({target}) => {
        if (current && !(current.contains(target) || panelFor(current)?.contains(target))) close();
    };
    document.addEventListener('np:header-surface', (e) => { if (e.detail?.surface !== 'actions') close(); });
    document.addEventListener('pointerdown', outside);
    document.addEventListener('focusin', outside);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && current) { event.preventDefault(); close(true); }
    });
    const mobile = window.matchMedia('(max-width:980px)');
    mobile.addEventListener('change', () => close());
    const searchInput = search?.querySelector('input[type="search"]');
    const widePlaceholder = searchInput?.placeholder;
    const placeholder = () => {
        if (searchInput) searchInput.placeholder = mobile.matches ? (searchInput.dataset?.mobilePlaceholder || widePlaceholder) : widePlaceholder;
    };
    placeholder();
    mobile.addEventListener('change', placeholder);
};
document.querySelectorAll('[data-header-main-row]').forEach(setupHeaderActions);
