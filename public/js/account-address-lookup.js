/* No third-party geocoding or sample data. Only this customer's saved addresses
   are present, and lookup never changes the recipient or their contact details. */
(() => {
    const form = document.querySelector('[data-account-address-form]');
    if (!form || form.dataset.lookupReady) return;
    form.dataset.lookupReady = '1';
    const postcode = form.querySelector('[data-address-find]');
    const country = form.querySelector('[data-geo-country]');
    const options = [...form.querySelector('[data-address-find-options]').content.querySelectorAll('option')];
    const results = form.querySelector('[data-address-find-results]');
    const status = form.querySelector('[data-address-find-status]');
    const normalized = text => text.toUpperCase().replace(/[\s-]+/g, '');
    const clear = () => { results.replaceChildren(); results.hidden = true; status.textContent = ''; };
    const apply = item => {
        const data = item.dataset;
        for (const [key, value] of Object.entries({address_line_1: data.line1, address_line_2: data.line2, city: data.city, postal_code: data.postal})) {
            form.elements.namedItem(key).value = value || '';
        }
        const stateInput = form.querySelector('[data-geo-region-input]');
        const stateSelect = form.querySelector('[data-geo-region-select]');
        stateInput.value = data.state || '';
        if (data.state && ![...stateSelect.options].some(option => option.value === data.state)) {
            stateSelect.add(new Option(data.state, data.state));
        }
        stateSelect.value = data.state || '';
        status.textContent = 'Saved address filled in. Review the details before saving.';
    };
    const search = () => {
        clear();
        const code = normalized(postcode.value);
        if (!code) { status.textContent = 'Enter a postcode or ZIP code first.'; postcode.focus(); return; }
        const matches = options.filter(item => item.dataset.country === country.value && normalized(item.dataset.postal) === code);
        if (!matches.length) { status.textContent = 'No saved address matches. Enter your address below.'; return; }
        if (matches.length === 1) { apply(matches[0]); return; }
        results.add(new Option('Choose an address', ''));
        for (const item of matches) results.add(new Option(item.textContent, item.value));
        results.hidden = false;
        status.textContent = 'Choose a matching address.';
        results.focus();
    };
    form.querySelector('[data-address-find-button]').addEventListener('click', search);
    postcode.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); search(); } });
    postcode.addEventListener('input', clear);
    country.addEventListener('change', clear);
    results.addEventListener('change', () => {
        const item = options.find(option => option.value === results.value);
        if (item && item.dataset.country === country.value) apply(item);
    });
})();
