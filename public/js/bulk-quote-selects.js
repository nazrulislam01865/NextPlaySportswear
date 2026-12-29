/* Storefront selects: accessible, searchable menus. Existing native selects remain the form values. */
(() => {
    'use strict';
    const form = document.getElementById('bulk-quote-request-form')
        || document.querySelector('[data-account-controls]')
        || document.querySelector('[data-storefront-selects]');
    if (!form) return;
    const account = form.hasAttribute('data-account-controls');
    let active = null;

    const close = (instance, restoreFocus = false) => {
        if (!instance) return;
        instance.menu.hidden = true;
        instance.trigger.setAttribute('aria-expanded', 'false');
        instance.wrapper.classList.remove('is-open');
        if (active === instance) active = null;
        if (restoreFocus) instance.trigger.focus();
    };

    // Icons come from Master Data > Shipping Methods, never from local SVGs.
    function optionIcon(option) {
        const url = option?.dataset.iconUrl;
        if (!url) {
            const color = option?.dataset.color;
            if (!/^#[a-f0-9]{6}$/i.test(color || '')) return null;
            const dot = document.createElement('span');
            dot.className = 'bulk-quote-select-color-dot';
            dot.style.backgroundColor = color;
            dot.setAttribute('aria-hidden', 'true');
            return dot;
        }
        const image = document.createElement('img');
        image.className = 'bulk-quote-shipping-option-icon';
        image.src = url;
        image.width = 20;
        image.height = 20;
        image.alt = '';
        image.decoding = 'async';
        image.setAttribute('aria-hidden', 'true');
        return image;
    }
    let menuIndex = 0;
    const enhance = select => {
        // In a native My Account dialog keep the native picker. An absolutely
        // positioned list can be clipped by the scrollable modal body, and a
        // menu portaled to the document would sit below the modal top layer.
        if (account && select.closest('dialog[data-acct-modal]')) return;
        if (select.classList.contains('bulk-quote-select-native-hidden') || select.disabled || select.hidden) return;
        const index = menuIndex++;
        const wrapper = document.createElement('div');
        wrapper.className = 'bulk-quote-select-ui';
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'bulk-quote-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        const fieldLabel = () => {
            if (select.hasAttribute('aria-label')) return select.getAttribute('aria-label');
            const label = select.labels?.[0]?.cloneNode(true);
            label?.querySelectorAll('select,.bulk-quote-select-ui').forEach(el => el.remove());
            return label?.textContent.trim();
        };
        const label = (account && fieldLabel()) || select.closest('.bulk-quote-field, [data-address-geography], .npq-catalog-option')?.querySelector('label')?.textContent?.trim()
            || select.getAttribute('aria-label') || 'Choose an option';
        trigger.setAttribute('aria-label', label);
        const selectedText = document.createElement('span');
        selectedText.className = 'bulk-quote-select-value';
        const visual = select.id === 'bulk-shipping-method' || Boolean(select.closest('#npq-catalog-options'));
        const selectedWrap = document.createElement('span');
        selectedWrap.className = 'bulk-quote-select-selection';
        selectedWrap.append(selectedText);
        trigger.append(selectedWrap);

        const menu = document.createElement('div');
        menu.className = 'bulk-quote-select-menu';
        menu.id = `bulk-quote-select-menu-${index}`;
        menu.hidden = true;
        trigger.setAttribute('aria-controls', menu.id);
        const list = document.createElement('div');
        list.className = 'bulk-quote-select-list';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', label);
        const choices = () => [...select.options].filter(option => !option.disabled && !option.hidden);
        const hasSearch = choices().length > 8 || (account && select.matches('[data-geo-region-select]'));
        let filter = null;
        if (hasSearch) {
            filter = document.createElement('input');
            filter.type = 'search';
            filter.className = 'bulk-quote-select-filter';
            filter.placeholder = 'Search options…';
            filter.setAttribute('aria-label', `Search ${label}`);
            menu.append(filter);
        }
        menu.append(list);
        wrapper.append(trigger, menu);
        select.after(wrapper);
        select.classList.add('bulk-quote-select-native-hidden');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');
        const instance = { wrapper, trigger, menu, filter, list };

        function sync() {
            const option = select.selectedOptions[0];
            if (account) {
                wrapper.hidden = select.hidden;
                trigger.disabled = select.disabled;
                trigger.setAttribute('aria-label', fieldLabel() || label);
            }
            selectedText.textContent = option?.textContent?.trim() || 'Select an option';
            selectedWrap.querySelectorAll('.bulk-quote-shipping-option-icon, .bulk-quote-select-color-dot').forEach(node => node.remove());
            if (visual) { const icon = optionIcon(option); if (icon) selectedWrap.prepend(icon); }
            trigger.classList.toggle('is-placeholder', !select.value);
            trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid') || 'false');
            list.querySelectorAll('[role="option"]').forEach(button => {
                button.setAttribute('aria-selected', String(button.dataset.value === select.value));
            });
        }
        function build(query = '') {
            const term = query.trim().toLocaleLowerCase();
            list.replaceChildren();
            const matching = choices().filter(option => `${option.textContent} ${option.dataset.countryName || ''}`.toLocaleLowerCase().includes(term));
            if (!matching.length) {
                const empty = document.createElement('p');
                empty.className = 'bulk-quote-select-empty';
                empty.textContent = 'No matching options';
                list.append(empty);
                return;
            }
            matching.forEach(option => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'bulk-quote-select-option';
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(option.value === select.value));
                item.dataset.value = option.value;
                const itemText = option.dataset.countryName
                    ? `${option.textContent.trim()} · ${option.dataset.countryName}`
                    : option.textContent.trim();
                if (visual) { const icon = optionIcon(option); if (icon) item.append(icon); }
                item.append(document.createTextNode(itemText));
                item.addEventListener('click', () => {
                    if (select.dataset.fixed === 'true') return;
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    sync();
                    close(instance, true);
                });
                list.append(item);
            });
        }
        // Measuring the option list separately reserves space for a search field.
        function position() {
            const r = trigger.getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop || 0;
            const bottom = top + (viewport?.height || window.innerHeight);
            const below = Math.max(0, bottom - r.bottom - 12), above = Math.max(0, r.top - top - 12);
            const extras = (filter?.offsetHeight || 0) + (filter ? 22 : 15);
            const desired = Math.min(220, list.scrollHeight) + extras;
            const up = desired > below && above > below;
            wrapper.classList.toggle('opens-up', up);
            wrapper.style.setProperty('--menu-room', Math.max(1, Math.min(220, (up ? above : below) - extras)) + 'px');
        }
        instance.position = position;
        function open() {
            if (active && active !== instance) close(active);
            build();
            if (filter) filter.value = '';
            menu.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            wrapper.classList.add('is-open');
            active = instance;
            position();
            if (filter) filter.focus({preventScroll:true});
            else (list.querySelector('[aria-selected="true"]') || list.querySelector('button'))?.focus({preventScroll:true});
        }
        trigger.addEventListener('click', () => { if (select.dataset.fixed === 'true') return; menu.hidden ? open() : close(instance); });
        trigger.addEventListener('keydown', event => {
            if (select.dataset.fixed === 'true') return;
            if (['ArrowDown', 'ArrowUp', ' ', 'Enter'].includes(event.key) && menu.hidden) {
                event.preventDefault();
                open();
            }
            if (event.key === 'Escape') close(instance);
        });
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.preventDefault(); close(instance, true); return; }
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            const items = [...list.querySelectorAll('button')];
            if (!items.length) return;
            event.preventDefault();
            const current = items.indexOf(document.activeElement);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1
                : event.key === 'ArrowDown' ? (current + 1) % items.length : (current - 1 + items.length) % items.length;
            items[next].focus();
        });
        filter?.addEventListener('input', () => build(filter.value));
        filter?.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                list.querySelector('button')?.click();
            }
        });
        select.addEventListener('change', sync);
        if (select.hasAttribute('data-select-submit')) {
            select.addEventListener('change', () => select.form?.requestSubmit());
        }
        if (account) {
            // If constraint validation stops submission, focus the visible control.
            select.addEventListener('invalid', event => { event.preventDefault(); trigger.setAttribute('aria-invalid','true'); trigger.focus(); });
            // Geography can switch between a native text field and a fetched list
            // after first paint. Keep the real field as the only submitted value.
            if (select.matches('[data-geo-region-select]')) new MutationObserver(() => {
                if (active === instance) close(instance);
                sync();
            }).observe(select,{attributes:true,childList:true,attributeFilter:['hidden','disabled','aria-label']});
        }
        const associatedLabel = select.id ? [...form.querySelectorAll('label')].find(label => label.htmlFor === select.id) : null;
        associatedLabel?.addEventListener('click', event => { event.preventDefault(); if (menu.hidden) open(); else close(instance); });
        sync();
    };

    form.querySelectorAll('select:not([hidden]):not([disabled]):not([multiple])').forEach(enhance);
    if (account) {
        form.querySelectorAll('[data-geo-region-select]').forEach(select => {
            if (select.classList.contains('bulk-quote-select-native-hidden')) return;
            const observer = new MutationObserver(() => {
                if (select.hidden || select.disabled) return;
                observer.disconnect();
                enhance(select);
            });
            observer.observe(select,{attributes:true,attributeFilter:['hidden','disabled']});
        });
    }
    let frame = 0;
    const reposition = () => {
        if (!active || frame) return;
        frame = requestAnimationFrame(() => { frame = 0; active?.position(); });
    };
    window.addEventListener('resize', reposition, {passive:true});
    document.addEventListener('scroll', reposition, {capture:true,passive:true});
    window.visualViewport?.addEventListener('resize', reposition, {passive:true});
    window.visualViewport?.addEventListener('scroll', reposition, {passive:true});

    // Product option images are supplied by the existing catalogue details endpoint.
    // All single-select catalogue options share one dropdown, with optional master images / swatches.
    const dynamicOptions = document.getElementById('npq-catalog-options');
    if (dynamicOptions) {
        new MutationObserver(() => {
            dynamicOptions.querySelectorAll('select:not([multiple]):not(.bulk-quote-select-native-hidden)').forEach(enhance);
        }).observe(dynamicOptions, { childList: true, subtree: true });
    }

    // Opening a date calendar should never depend on clicking a tiny browser icon.
    // Keep the original native date inputs (names, values and validation) intact.
    form.querySelectorAll('.bulk-quote-date-control input[type="date"]').forEach(input => {
        const control = input.closest('.bulk-quote-date-control');
        if (!control) return;
        let openedOnPointerDown = false;
        const openCalendar = () => {
            if (input.disabled || input.readOnly || typeof input.showPicker !== 'function') return false;
            try {
                input.showPicker();
                return true;
            } catch (_) {
                return false;
            }
        };
        if (typeof input.showPicker !== 'function') {
            control.classList.add('bulk-quote-date-fallback');
        }
        control.addEventListener('pointerdown', event => {
            // Mouse: prevent the browser selecting a date segment on first click.
            // Touch devices receive user activation on release, handled by click.
            if (event.pointerType !== 'mouse' || event.button !== 0) return;
            if (openCalendar()) {
                openedOnPointerDown = true;
                event.preventDefault();
            }
        });
        control.addEventListener('click', event => {
            if (openedOnPointerDown) {
                openedOnPointerDown = false;
                return;
            }
            if (!openCalendar() && event.target !== input) {
                input.focus({ preventScroll: true });
                input.click();
            }
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ' || (event.altKey && event.key === 'ArrowDown')) {
                if (openCalendar()) event.preventDefault();
            }
        });
    });

    document.addEventListener('focusin', event => {
        if (active && !active.wrapper.contains(event.target)) close(active);
    });
    document.addEventListener('pointerdown', event => {
        if (active && !active.wrapper.contains(event.target)) close(active);
    });
})();
