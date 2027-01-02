/* National-number lengths are rendered by Laravel from its authoritative country master + metadata. */
(() => {
    function init(control) {
        if (control.dataset.phoneReady) return;
        const dial = control.querySelector('[data-phone-dial]');
        const field = control.querySelector('[data-phone-local]');
        const full = control.querySelector('[data-phone-full]');
        if (!dial || !field) return;
        control.dataset.phoneReady = '1';
        const hint = document.getElementById(field.id + '-hint');
        const prefixText = control.querySelector('[data-phone-prefix-text]');
        // One measured, untruncated face for the native, quote and checkout pickers.
        // Keep the full country choices in the actual select and its searchable menu.
        const showPrefix = () => {
            if (!prefixText) return;
            const selected = dial.selectedOptions[0];
            const text = selected?.dataset.dial
                ? [selected.dataset.flag, selected.dataset.dial].filter(Boolean).join(' ')
                : selected?.textContent.trim() || 'Select';
            if (prefixText.textContent !== text) prefixText.textContent = text;
        };
        dial.addEventListener('np-select-sync', showPrefix);
        control.closest('form')?.addEventListener('reset', () => requestAnimationFrame(sync));
        const sync = () => {
            showPrefix();
            const option = dial.selectedOptions[0];
            const sizes = (option?.dataset.lengths || '').split(',').map(Number).filter(Number.isInteger).filter(n => n > 0);
            const digits = field.value;
            if (option?.value === 'keep') {
                const error = !digits || digits === option.dataset.savedDigits ? '' : 'Select a country calling code for the new number.';
                field.pattern = '[0-9]*'; field.removeAttribute('maxlength');
                if (full) full.value = ''; // server obtains the unchanged value from the authenticated record
                field.setCustomValidity(error);
                if (hint) hint.textContent = field.dataset.phoneTouched ? error : '';
                return error;
            }
            const message = !digits ? '' : !option || !sizes.length ? 'Select an available country calling code.' :
                !/^[0-9]+$/.test(digits) || !sizes.includes(digits.length) ?
                    'For ' + option.dataset.countryName + ', enter ' + sizes.join(' / ') + ' digits after ' + option.dataset.dial + '.' : '';
            field.pattern = sizes.length ? sizes.map(n => '[0-9]{' + n + '}').join('|') : '(?!)';
            if (sizes.length) field.maxLength = Math.max(...sizes);
            if (full) full.value = digits && option ? option.dataset.dial + ' ' + digits : '';
            field.setCustomValidity(message);
            // Preserve quiet initial layout; show the specific reason after interaction.
            if (hint) hint.textContent = field.dataset.phoneTouched ? message : '';
            return message;
        };
        const allowInsertion = (event, content) => {
            if (!content) return;
            const length = field.value.length - ((field.selectionEnd ?? 0) - (field.selectionStart ?? 0)) + content.length;
            // Reject an overlong paste, rather than silently saving a different, truncated number.
            if (/[^0-9]/.test(content) || (field.maxLength >= 0 && length > field.maxLength)) event.preventDefault();
        };
        field.addEventListener('beforeinput', e => allowInsertion(e, e.data));
        field.addEventListener('paste', e => allowInsertion(e, e.clipboardData?.getData('text')));
        field.addEventListener('input', () => { field.value = field.value.replace(/[^0-9]/g, ''); sync(); });
        field.addEventListener('blur', () => { field.dataset.phoneTouched = '1'; sync(); });
        dial.addEventListener('change', () => { field.dataset.phoneTouched = '1'; sync(); });
        if (full) full.addEventListener('change', (event) => {
            delete full.dataset.phoneQueued;
            const raw = full.value.trim();
            const digits = raw.replace(/[^0-9]/g, '');
            const options = Array.from(dial.options).sort((a,b) => (b.dataset.dial?.length || 0) - (a.dataset.dial?.length || 0));
            const matchesPrefix = o => o?.dataset.dial && ('+' + digits).startsWith(o.dataset.dial);
            const exactChoice = options.find(o => o.value === event.detail?.phoneChoice && matchesPrefix(o));
            const match = raw.startsWith('+') && (exactChoice || options.find(matchesPrefix));
            if (match) { dial.value = match.value; dial.dispatchEvent(new Event('np-select-sync')); }
            field.value = match ? digits.slice(match.dataset.dial.length - 1) : (control.hasAttribute('data-region-phone') ? '' : digits);
            sync();
        });
        control.closest('form')?.addEventListener('submit', event => {
            if (field.disabled) return;
            field.dataset.phoneTouched = '1';
            sync();
            if (!field.validity.valid) {
                event.preventDefault(); event.stopImmediatePropagation(); field.reportValidity(); field.focus();
            }
        }, true);
        // Saved-address selection may run before this deferred script initializes.
        if (full?.dataset.phoneQueued && dial.value !== 'keep') full.dispatchEvent(new Event('change'));
        else sync();
    }
    function boot() { document.querySelectorAll('[data-phone-control]').forEach(init); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
