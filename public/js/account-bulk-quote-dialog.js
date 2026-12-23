// The compact first panel is a summary, not a separate or less-validated quote.
// Keep the same real File input alive until the existing submission flow succeeds.
(() => {
    const form = document.querySelector('[data-quote-dialog-form]');
    if (!form) return;
    const dialog = form.closest('dialog');
    const summary = form.querySelector('[data-quote-summary]');
    const details = form.querySelector('[data-quote-details]');
    const next = form.querySelector('[data-quote-submit]');
    const back = form.querySelector('[data-quote-back]');
    const date = form.querySelector('[data-quote-date]');
    const controls = details.querySelectorAll('input,select,textarea');
    const dateInput = date.querySelector('input');
    let confirming = false;
    function setStep(confirm, focus = true) {
        confirming = confirm;
        summary.hidden = confirm;
        details.hidden = !confirm;
        back.hidden = !confirm;
        controls.forEach(control => { control.disabled = !confirm; });
        dateInput.required = confirm;
        if (!confirm || !dateInput.value) {
            form.querySelector(confirm ? '[data-quote-confirm-date]' : '[data-quote-date-slot]').append(date);
        }
        date.querySelector('span').textContent = confirm ? 'Needed-by date for quotation *' : 'Required delivery date (optional)';
        next.disabled = confirm && next.dataset.unavailable === 'yes';
        if (focus) (confirm ? form.querySelector('[data-quote-instructions]') : form.elements.organization).focus();
    }
    setStep(false, false);
    back.addEventListener('click', () => setStep(false));
    dialog?.addEventListener('close', () => setStep(false, false));
    form.addEventListener('submit', event => {
        if (confirming) return;
        event.preventDefault();
        setStep(true);
        if (details.querySelector('.g-recaptcha') && !document.querySelector('script[src^="https://www.google.com/recaptcha/api.js"]')) {
            const api = document.createElement('script');
            api.src = 'https://www.google.com/recaptcha/api.js';
            api.async = true;
            document.head.appendChild(api);
        }
    });
})();
