// Reorder the actual form controls: request order is also storefront order.
(() => {
    const editor = document.querySelector('[data-footer-editor]');
    if (!editor) return;
    let counter = 0;
    const fillNames = (fragment, token, id) => {
        for (const input of fragment.querySelectorAll('[name]')) {
            input.name = input.name.split(token).join(id);
        }
        for (const child of fragment.querySelectorAll('template')) fillNames(child.content, token, id);
    };
    editor.addEventListener('change', event => {
        if (!event.target.matches('[data-footer-source]')) return;
        const row = event.target.closest('[data-footer-row]');
        const configured = event.target.selectedOptions[0]?.dataset.hasMenu === '1';
        row.querySelector('[data-custom-footer-links]').hidden = configured;
        row.querySelector('[data-footer-menu-note]').hidden = !configured;
    });
    editor.addEventListener('click', event => {
        const button = event.target.closest('button[type=button]');
        if (!button || button.matches(':disabled')) return;
        const repeat = button.closest('[data-footer-repeater]');
        if (!repeat) return;
        const rows = repeat.querySelector(':scope > [data-footer-rows]');
        if (button.hasAttribute('data-add-footer-row')) {
            const fragment = repeat.querySelector(':scope > template').content.cloneNode(true);
            fillNames(fragment, repeat.dataset.footerRepeater, 'new_' + Date.now() + '_' + (++counter));
            rows.append(fragment);
            rows.lastElementChild?.querySelector('input:not([type=hidden]),select,button')?.focus();
            return;
        }
        const row = button.closest('[data-footer-row]');
        if (!row || row.parentElement !== rows) return;
        if (button.dataset.rowAction === 'remove') {
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next?.querySelector('input:not([type=hidden]),button') || repeat.querySelector(':scope > [data-add-footer-row]'))?.focus();
        } else if (button.dataset.rowAction === 'up' && row.previousElementSibling) {
            rows.insertBefore(row, row.previousElementSibling);
            button.focus();
        } else if (button.dataset.rowAction === 'down' && row.nextElementSibling) {
            rows.insertBefore(row.nextElementSibling, row);
            button.focus();
        }
    });
})();
