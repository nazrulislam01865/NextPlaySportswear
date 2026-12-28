(() => {
    'use strict';
    const bind = () => {
        document.querySelectorAll('[data-direct-invoice-payment]').forEach(form => {
            const agreement = form.querySelector('[data-direct-invoice-agreement]');
            const submit = form.querySelector('[data-direct-invoice-submit]');
            if (!agreement || !submit) return;
            const update = () => {
                submit.disabled = !agreement.checked || form.getAttribute('aria-busy') === 'true';
            };
            agreement.addEventListener('change', update);
            form.addEventListener('submit', event => {
                if (!agreement.checked || form.getAttribute('aria-busy') === 'true') {
                    event.preventDefault();
                    return;
                }
                form.setAttribute('aria-busy', 'true');
                submit.disabled = true;
            });
            window.addEventListener('pageshow', () => {
                form.removeAttribute('aria-busy');
                update();
            });
            update();
        });
        document.querySelectorAll('[data-direct-invoice-print]').forEach(button => {
            button.addEventListener('click', () => window.print());
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind, { once: true });
    } else {
        bind();
    }
})();
