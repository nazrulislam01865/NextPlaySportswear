/** NAV-01 mobile drill-down: every destination is a server-rendered real link.
 * Native modal supplies inert background; explicit focus restoration also covers
 * Back, viewport changes and the browser's back/forward page cache. */
function initializeDrawer() {
    const dialog = document.querySelector('dialog[data-np-drawer]');
    const toggle = document.querySelector('[data-np-drawer-toggle]');
    if (!dialog || !toggle || dialog.dataset.initialized) return;
    const viewport = window.matchMedia('(max-width: 980px)');
    const body = dialog.querySelector('.nph-drawer__body');
    const closer = dialog.querySelector('[data-np-drawer-close]');
    const panels = new Map([...dialog.querySelectorAll('[data-drawer-panel]')]
        .map(element => [element.dataset.drawerPanel, element]));
    if (!body || !closer || !panels.has('root')) return;
    dialog.dataset.initialized = '1';
    let current = 'root';
    let path = [];
    let outsideDown = false;
    const reset = () => {
        panels.forEach((el,key) => el.hidden = key !== 'root');
        dialog.querySelectorAll('[data-drawer-forward][aria-expanded="true"]').forEach(el => el.setAttribute('aria-expanded','false'));
        current = 'root'; path = []; body.scrollTop = 0;
    };
    const close = () => { if (dialog.open) dialog.close(); };
    const onClose = () => {
        toggle.setAttribute('aria-expanded','false');
        document.documentElement.classList.remove('nph-drawer-open');
        reset();
        if (viewport.matches && toggle.isConnected) toggle.focus({preventScroll:true});
    };
    toggle.addEventListener('click', () => {
        if (!viewport.matches || dialog.open) return;
        document.dispatchEvent(new CustomEvent('np:header-surface', {detail:{surface:'drawer'}}));
        reset(); dialog.showModal(); toggle.setAttribute('aria-expanded','true');
        document.documentElement.classList.add('nph-drawer-open');
        closer.focus({preventScroll:true});
    });
    document.addEventListener('np:header-surface', e => { if (dialog.open && e.detail?.surface !== 'drawer') close(); });
    closer.addEventListener('click',close);
    dialog.addEventListener('close',onClose);
    dialog.addEventListener('click', event => {
        const forward = event.target.closest('[data-drawer-forward]');
        if (forward) {
            const key = forward.dataset.drawerForward;
            if (!panels.has(key) || panels.get(current)?.contains(forward) !== true) return;
            path.push({key:current, trigger:forward, scroll:body.scrollTop});
            forward.setAttribute('aria-expanded','true');
            panels.get(current).hidden = true;
            current = key; const next = panels.get(key); next.hidden = false;
            body.scrollTop = 0; next.querySelector('[data-drawer-back]')?.focus({preventScroll:true});
        } else if (event.target.closest('[data-drawer-back]') && path.length) {
            const previous = path.pop();
            panels.get(current).hidden = true; current = previous.key; panels.get(current).hidden = false;
            previous.trigger.setAttribute('aria-expanded','false');
            body.scrollTop = previous.scroll; previous.trigger.focus({preventScroll:true});
        } else if (event.target.closest('a[href]')) close();
    });
    // Only a complete tap on the scrim dismisses. Do not treat a swipe that
    // starts inside the drawer and ends on the scrim as a dismissal.
    const outside = event => {
        const r = dialog.getBoundingClientRect();
        return event.target === dialog && (event.clientX < r.left || event.clientX >= r.right || event.clientY < r.top || event.clientY >= r.bottom);
    };
    dialog.addEventListener('pointerdown', e => { outsideDown = outside(e); });
    dialog.addEventListener('pointercancel', () => { outsideDown = false; });
    dialog.addEventListener('pointerup', e => { if (outsideDown && outside(e)) close(); outsideDown = false; });
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const focusable = [...dialog.querySelectorAll('button:not(:disabled),input:not(:disabled),a[href]')].filter(el => el.getClientRects().length > 0 && el.tabIndex >= 0);
        if (!focusable.length) return;
        const first = focusable[0], last = focusable.at(-1);
        if (event.shiftKey && document.activeElement === first) {event.preventDefault(); last.focus();}
        else if (!event.shiftKey && document.activeElement === last) {event.preventDefault(); first.focus();}
    });
    viewport.addEventListener('change', e => { if (!e.matches) close(); });
    window.addEventListener('pagehide', close);
    window.addEventListener('pageshow', event => { if (event.persisted && dialog.open) close(); });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',initializeDrawer,{once:true});
else initializeDrawer();
