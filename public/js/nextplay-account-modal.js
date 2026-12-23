/* Shared native dialogs for the My Account forms only. The trigger's href is
   a server-rendered fallback and form POSTs are submitted normally. */
(() => {
    'use strict';
    const selector = 'dialog[data-acct-modal]';
    const triggers = new WeakMap();
    const interactive = 'a[href],button:not([disabled]),input:not([type=hidden]):not([disabled]),select:not([disabled]),textarea:not([disabled]),summary,[tabindex]';
    const focusables = dialog => Array.from(dialog.querySelectorAll(interactive))
        .filter(el => el.tabIndex >= 0 && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');

    function show(dialog, trigger) {
        if (typeof HTMLDialogElement === 'undefined' || !(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function' || dialog.open) return false;
        if (trigger) triggers.set(dialog, trigger);
        dialog.showModal();
        // Avoid popping up the mobile keyboard for a newly opened form. A
        // validation redirect, on the other hand, takes focus to its first error.
        const invalid = dialog.querySelector('[aria-invalid="true"]:not([disabled])');
        (invalid || dialog.querySelector('[data-acct-modal-close]'))?.focus({preventScroll: !invalid});
        return true;
    }
    function init() {
        document.querySelectorAll(selector).forEach(dialog => {
            if (typeof dialog.showModal !== 'function') return;
            // A deep-linked or rejected form is already open for no-JS clients.
            // Promote it to the native top layer without leaving an extra entry
            // in history; closing reverts just its server-supplied modal URL.
            if (dialog.hasAttribute('data-acct-modal-initial')) {
                dialog.removeAttribute('open');
                const trigger = Array.from(document.querySelectorAll('[data-acct-modal-open]'))
                    .find(el => el.dataset.acctModalOpen === dialog.id) || Array.from(document.querySelectorAll('a[href]'))
                    .find(el => !dialog.contains(el) && el.href.split('#')[0] === location.href.split('#')[0]);
                show(dialog, trigger);
            }
            dialog.addEventListener('close', () => {
                if (dialog.hasAttribute('data-acct-modal-initial')) {
                    dialog.removeAttribute('data-acct-modal-initial');
                    if (dialog.dataset.acctModalCloseUrl) {
                        const url = new URL(dialog.dataset.acctModalCloseUrl, location.href);
                        if (url.origin === location.origin) history.replaceState(history.state, '', url);
                    }
                }
                const trigger = triggers.get(dialog);
                if (trigger?.isConnected) trigger.focus({preventScroll: true});
                triggers.delete(dialog);
            });
            // A click that starts inside and ends outside is not a backdrop click.
            let backdropStart = false;
            const outside = e => {
                const r = dialog.getBoundingClientRect();
                return e.target === dialog && (e.clientX < r.left || e.clientX >= r.right || e.clientY < r.top || e.clientY >= r.bottom);
            };
            dialog.addEventListener('pointerdown', e => { backdropStart = outside(e); });
            dialog.addEventListener('click', e => { if (backdropStart && outside(e)) dialog.close(); backdropStart = false; });
            dialog.addEventListener('keydown', e => {
                if (e.key !== 'Tab' || e.ctrlKey || e.altKey || e.metaKey) return;
                const available = focusables(dialog), first = available[0], last = available.at(-1);
                if (first && e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (last && !e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            });
        });
        document.addEventListener('click', e => {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.altKey || e.shiftKey || !(e.target instanceof Element)) return;
            const closeButton = e.target.closest('[data-acct-modal-close]');
            const containingDialog = closeButton?.closest(selector);
            if (containingDialog?.open && typeof containingDialog.close === 'function') {
                e.preventDefault(); containingDialog.close(); return;
            }
            const trigger = e.target.closest('[data-acct-modal-open]');
            if (!trigger) return;
            const target = document.getElementById(trigger.dataset.acctModalOpen);
            if (target?.matches(selector) && show(target, trigger)) e.preventDefault();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
    else init();
})();
