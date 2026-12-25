/* The native details/summary disclosure remains usable without JavaScript.
   Enhance it with mouse intent, mutually exclusive header surfaces and
   keyboard focus return. All destinations and images are rendered by Blade. */
export function bindDesktopNavigation(nav) {
    if (!nav || nav.dataset.nphBound) return;
    nav.dataset.nphBound = '1';
    const menus = [...nav.querySelectorAll('[data-nph-menu]')];
    const desktop = window.matchMedia('(min-width:981px)');
    let openTimer, closeTimer;
    let hoverPreview = null;
    const stop = () => {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        openTimer = closeTimer = undefined;
    };
    const closeOthers = (keep = null) => {
        menus.forEach(menu => {
            if (menu !== keep && menu.open) menu.open = false;
        });
    };
    const syncHeight = () => {
        if (menus.some(menu => menu.open)) {
            nav.style.setProperty('--nph-menu-top', Math.max(0, Math.ceil(nav.getBoundingClientRect().bottom)) + 'px');
        }
    };
    const show = menu => {
        stop();
        closeOthers(menu);
        hoverPreview = null;
        menu.open = true;
        syncHeight();
        document.dispatchEvent(new CustomEvent('np:header-surface', {detail:{surface:'menu'}}));
    };
    const dismiss = () => {
        stop();
        hoverPreview = null;
        closeOthers();
    };
    const leaveMenu = () => {
        clearTimeout(openTimer);
        const visible = menus.find(item => item.open);
        // The hover target and the visible menu may differ during a switch.
        if (visible && !visible.querySelector('.nph-menu__panel')?.contains(document.activeElement)) {
            closeTimer ??= setTimeout(dismiss, 330);
        }
    };
    menus.forEach(menu => {
        const trigger = menu.querySelector('summary');
        const panel = menu.querySelector('.nph-menu__panel');
        if (!trigger || !panel) return;
        trigger.setAttribute('aria-expanded', String(menu.open));
        menu.addEventListener('toggle', () => trigger.setAttribute('aria-expanded', String(menu.open)));
        trigger.addEventListener('click', event => {
            event.preventDefault();
            // A pointer click confirms a hover preview; only the next click
            // toggles it shut. Keyboard/assistive activation toggles normally.
            if (menu.open && hoverPreview === menu && event.detail > 0) {
                stop();
                hoverPreview = null;
                return;
            }
            if (menu.open) dismiss(); else show(menu);
        });
        trigger.addEventListener('keydown', event => {
            if (event.key !== 'ArrowDown') return;
            event.preventDefault(); show(menu);
            panel.querySelector('a[href]')?.focus({preventScroll:true});
        });
        menu.addEventListener('pointerenter', event => {
            if (event.pointerType !== 'mouse' || !desktop.matches) return;
            stop();
            if (menu.open) return;
            openTimer = setTimeout(() => {
                show(menu);
                hoverPreview = menu;
            }, 350);
        });
        menu.addEventListener('pointerleave', event => {
            if (event.pointerType !== 'mouse') return;
            leaveMenu();
        });
        menu.addEventListener('focusout', event => {
            if (event.relatedTarget && !menu.contains(event.relatedTarget)) {
                stop(); menu.open = false;
            }
        });
        panel.addEventListener('pointerenter', stop);
        // Scrolling a tall menu must not race a pending hover-close timer.
        panel.addEventListener('wheel', stop, { passive: true });
        panel.addEventListener('scroll', stop, { passive: true });
        panel.addEventListener('focusin', stop);
    });
    // A hit-test change (e.g. opening/reflowing a native details) can retarget
    // the mouse without delivering leave to its old box. Do not fire a stale
    // hover timer after the pointer has moved onto the page or another header row.
    document.addEventListener('pointerover', event => {
        if (event.pointerType !== 'mouse' || !desktop.matches) return;
        if (!nav.contains(event.target) || !event.target.closest('[data-nph-menu]')) leaveMenu();
    });
    document.addEventListener('pointerdown', event => {
        if (!nav.contains(event.target) || !event.target.closest('[data-nph-menu]')) dismiss();
    });
    document.addEventListener('np:header-surface', event => {
        if (event.detail?.surface !== 'menu') dismiss();
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const active = menus.find(menu => menu.open);
        const returnFocus = active && active.contains(document.activeElement);
        dismiss();
        if (returnFocus) active.querySelector('summary')?.focus({preventScroll:true});
    });
    function useFallback(image) {
        if (!image.matches?.('img[data-nph-category-photo]')) return;
        image.hidden = true;
        // Stop the shared product/category-card shimmer even on an early failure.
        const media = image.closest('[data-card-image-loader]');
        media?.classList.remove('is-loading');
        media?.classList.add('is-loaded');
        const fallback = image.nextElementSibling;
        if (fallback) fallback.hidden = false;
    }
    const header = nav.closest('header') ?? nav;
    header.addEventListener('error', event => useFallback(event.target), true);
    header.querySelectorAll('img[data-nph-category-photo]').forEach(img => {
        if (img.complete && !img.naturalWidth) useFallback(img);
    });
    desktop.addEventListener('change', () => { if (!desktop.matches) dismiss(); });
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(syncHeight).observe(header);
    window.addEventListener('resize', syncHeight, {passive:true});
    window.addEventListener('scroll', syncHeight, {passive:true});
}
const init = () => document.querySelectorAll('[data-nph-nav]').forEach(bindDesktopNavigation);
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
else init();
