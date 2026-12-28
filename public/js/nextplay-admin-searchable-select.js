/* Shared NextPlay admin dropdown. Progressively enhances native selects, keeping
   their name/value/GET semantics. Menus live under body to avoid panel clipping.
   Existing selectors stay client-side; opt-in remote selectors search on demand. */
(() => {
    'use strict';

    const initialize = () => {
        let active = null;
        let sequence = 0;
        const instances = new Map();
        // Private, page-local, short-lived bounded cache; no persisted customer data.
        // One open selector at a time, so pending requests are cancelled on close.
        const remoteCache = new Map();
        const remember = (key, rows) => {
            remoteCache.delete(key);
            remoteCache.set(key, { rows, expires: Date.now() + 15000 });
            while (remoteCache.size > 24) remoteCache.delete(remoteCache.keys().next().value);
        };
        const normalize = (value) => String(value ?? '').normalize('NFKD').toLocaleLowerCase().trim();

        const close = (instance, restoreFocus = false) => {
            if (!instance || instance.menu.hidden) return;
            instance.cancelRemote?.();
            instance.menu.hidden = true;
            instance.wrapper.classList.remove('is-open');
            instance.trigger.setAttribute('aria-expanded', 'false');
            if (active === instance) active = null;
            if (restoreFocus) instance.trigger.focus({ preventScroll: true });
        };

        const position = (instance) => {
            const r = instance.trigger.getBoundingClientRect();
            if (!instance.trigger.isConnected || !instance.trigger.getClientRects().length || r.bottom < 0 || r.top > window.innerHeight) {
                close(instance);
                return;
            }
            const margin = 12;
            const gap = 6;
            const desiredWidth = instance.searchable ? 358 : 260;
            const width = Math.min(window.innerWidth - margin * 2, Math.max(r.width, desiredWidth));
            const left = Math.max(margin, Math.min(r.left, window.innerWidth - width - margin));
            const below = window.innerHeight - r.bottom - gap - margin;
            const above = r.top - gap - margin;
            const flipUp = below < 240 && above > below;
            const available = Math.max(100, flipUp ? above : below);
            const maxHeight = Math.min(instance.searchable ? 420 : 340, available);

            instance.menu.style.width = `${width}px`;
            instance.menu.style.left = `${left}px`;
            instance.menu.style.maxHeight = `${maxHeight}px`;
            const visualHeight = Math.min(instance.menu.scrollHeight, maxHeight);
            instance.menu.style.top = `${flipUp ? Math.max(margin, r.top - gap - visualHeight) : r.bottom + gap}px`;
        };

        const enhance = (wrapper) => {
            if (wrapper.dataset.npSelectReady === 'true') return;
            const select = wrapper.querySelector('select');
            if (!select || select.multiple || (select.disabled && !wrapper.dataset.npSelectRemoteUrl)) return;
            wrapper.dataset.npSelectReady = 'true';

            const remoteRaw = wrapper.dataset.npSelectRemoteUrl || null;
            let remoteUrl = null;
            if (remoteRaw) {
                try {
                    const candidate = new URL(remoteRaw, location.origin);
                    if (candidate.origin === location.origin && /^https?:$/.test(candidate.protocol)) remoteUrl = candidate;
                } catch (_) { /* Never send data to an invalid or other-origin endpoint. */ }
            }
            const remote = !!remoteUrl;
            const remoteMin = Math.min(3, Math.max(2, Number(wrapper.dataset.npSelectRemoteMin) || 2));
            const remoteDelay = Math.max(300, Math.min(1000, Number(wrapper.dataset.npSelectRemoteDelay) || 350));
            const allowEmpty = wrapper.dataset.npSelectRemoteAllowEmpty === 'true';
            const searchable = remote || wrapper.dataset.npSelectSearchable === 'true';
            const label = wrapper.dataset.npSelectLabel || select.getAttribute('aria-label') || 'Select an option';
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'np-as-trigger';
            trigger.setAttribute('aria-label', label);
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            const caption = document.createElement('span');
            caption.className = 'np-as-caption';
            const arrow = document.createElement('span');
            arrow.className = 'np-as-arrow';
            arrow.setAttribute('aria-hidden', 'true');
            arrow.innerHTML = '<svg viewBox="0 0 20 20" fill="none" width="17" height="17"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
            trigger.append(caption, arrow);

            const menu = document.createElement('div');
            menu.className = 'np-as-menu';
            menu.id = `np-as-menu-${++sequence}`;
            menu.hidden = true;
            trigger.setAttribute('aria-controls', menu.id);
            const list = document.createElement('div');
            list.className = 'np-as-list';
            list.id = `${menu.id}-list`;
            list.setAttribute('role', 'listbox');
            list.setAttribute('aria-label', label);
            let search = null;
            if (searchable) {
                const searchShell = document.createElement('div');
                searchShell.className = 'np-as-search-shell';
                search = document.createElement('input');
                search.type = 'search';
                search.className = 'np-as-search';
                search.placeholder = wrapper.dataset.npSelectSearchPlaceholder || 'Search options...';
                search.autocomplete = 'off';
                search.setAttribute('aria-label', `Search ${label}`);
                search.setAttribute('aria-controls', list.id);
                searchShell.append(search);
                menu.append(searchShell);
            }
            menu.append(list);
            document.body.append(menu);
            wrapper.append(trigger);
            wrapper.classList.add('is-enhanced');
            select.tabIndex = -1;
            select.setAttribute('aria-hidden', 'true');
            if (select.required) trigger.setAttribute('aria-required', 'true');
            const syncAccessibility = () => {
                for (const attribute of ['aria-invalid', 'aria-describedby', 'aria-errormessage']) {
                    if (select.hasAttribute(attribute)) trigger.setAttribute(attribute, select.getAttribute(attribute));
                    else trigger.removeAttribute(attribute);
                }
            };
            syncAccessibility();
            const instance = { wrapper, select, trigger, caption, menu, list, search, searchable };
            instances.set(wrapper, instance);
            let remoteTimer = null;
            let remoteController = null;
            let lastTerm = null;
            let currentRecords = [];
            let currentMessage = '';
            const cancelRemote = () => {
                clearTimeout(remoteTimer);
                remoteTimer = null;
                remoteController?.abort();
                remoteController = null;
                lastTerm = null;
            };
            if (remote) instance.cancelRemote = cancelRemote;
            const setNative = (value, display) => {
                const selectedValue = String(value ?? '');
                if (remote) {
                    [...select.options].filter(option => option.value !== '' && option.value !== selectedValue).forEach(option => option.remove());
                    let option = [...select.options].find(item => item.value === selectedValue);
                    if (!option && selectedValue) {
                        option = new Option(display || selectedValue, selectedValue);
                        select.append(option);
                    } else if (option && selectedValue && display && option.textContent !== display) {
                        option.textContent = display;
                    }
                }
                select.value = selectedValue;
            };
            const syncRemoteValue = () => {
                syncAccessibility();
                if (remote) {
                    if (trigger.disabled !== select.disabled) trigger.disabled = select.disabled;
                    if (select.required && !select.disabled) trigger.setAttribute('aria-required','true');
                    else trigger.removeAttribute('aria-required');
                    if (select.disabled && !menu.hidden) close(instance);
                }
                if (remote && select.hasAttribute('data-np-select-value')) {
                    setNative(select.dataset.npSelectValue, select.dataset.npSelectCaption);
                    sync();
                }
            };

            const options = () => {
                const stack = [];
                return Array.from(select.options).filter(option => !option.hidden).map(option => {
                    const labelText = option.dataset.label || option.textContent.trim();
                    const hasDepth = option.dataset.depth !== undefined;
                    const depth = hasDepth ? Math.max(0, Math.min(20, Number(option.dataset.depth) || 0)) : 0;
                    let path = labelText;
                    if (hasDepth) {
                        stack.length = depth;
                        path = [...stack.filter(Boolean), labelText].join(' / ');
                        stack[depth] = labelText;
                        stack.length = depth + 1;
                    }
                    return { value: option.value, label: labelText, depth, path, disabled: option.disabled };
                });
            };

            const sync = () => {
                caption.textContent = select.selectedOptions[0]?.dataset.label || select.selectedOptions[0]?.textContent.trim() || select.options[0]?.textContent.trim() || 'Select';
                caption.title = caption.textContent;
                trigger.classList.toggle('is-placeholder', !select.value);
                list.querySelectorAll('[role="option"]').forEach(item => {
                    item.setAttribute('aria-selected', String(item.dataset.value === select.value));
                });
            };

            const rebuild = (query = '', records = [], message = '') => {
                const term = normalize(query);
                const all = options();
                let matches;
                if (remote) {
                    const local = all.filter(item => item.value === '' ? allowEmpty : !term);
                    const found = records.map(record => {
                        const value = String(record.value ?? record.id ?? '');
                        const labelText = String(record.label ?? record.name ?? '');
                        return { value, label: labelText, path: labelText, depth: 0, disabled: false, record };
                    }).filter(item => item.value && item.label);
                    const seen = new Set();
                    matches = [...local, ...found].filter(item => !seen.has(item.value) && seen.add(item.value));
                } else {
                    matches = term ? all.filter(item => normalize(`${item.label} ${item.path}`).includes(term)) : all;
                }
                const shown = matches.slice(0, 120);
                const fragment = document.createDocumentFragment();
                for (const item of shown) {
                    const optionButton = document.createElement('button');
                    optionButton.type = 'button';
                    optionButton.className = 'np-as-option';
                    optionButton.setAttribute('role', 'option');
                    optionButton.setAttribute('aria-selected', String(item.value === select.value));
                    optionButton.setAttribute('aria-label', item.path);
                    optionButton.dataset.value = item.value;
                    if (remote && item.record) optionButton.dataset.remoteResult = 'true';
                    optionButton.disabled = item.disabled;
                    if (item.depth && !term) optionButton.style.setProperty('--np-as-indent', `${12 + Math.min(item.depth, 5) * 11}px`);
                    const name = document.createElement('span');
                    name.className = 'np-as-option-label';
                    name.textContent = item.label;
                    optionButton.append(name);
                    if (item.path !== item.label && (term || item.value === select.value)) {
                        const trail = document.createElement('small');
                        trail.className = 'np-as-option-trail';
                        trail.textContent = item.path;
                        optionButton.append(trail);
                    }
                    optionButton.addEventListener('click', () => {
                        const changed = select.value !== item.value;
                        if (remote) {
                            setNative(item.value, item.label);
                            // A choice may be selected again without changing its value.
                            // The real record is delivered to the feature to perform its own prefill.
                            select.dispatchEvent(new CustomEvent('np-admin-select-picked', {
                                bubbles: true, detail: item.record ?? { value: item.value, label: item.label },
                            }));
                        }
                        if (changed) {
                            select.value = item.value;
                            select.dispatchEvent(new Event('input', { bubbles: true }));
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                        sync();
                        close(instance, true);
                    });
                    fragment.append(optionButton);
                }
                if (remote && message) {
                    const info = document.createElement('p');
                    info.className = 'np-as-message';
                    info.setAttribute('role', 'status');
                    info.setAttribute('aria-live', 'polite');
                    info.textContent = message;
                    fragment.append(info);
                } else if (!shown.length) {
                    const empty = document.createElement('p');
                    empty.className = 'np-as-message';
                    empty.textContent = 'No matching options';
                    fragment.append(empty);
                } else if (matches.length > shown.length) {
                    const info = document.createElement('p');
                    info.className = 'np-as-message';
                    info.textContent = `Showing ${shown.length} of ${matches.length} results. Search to narrow the list.`;
                    fragment.append(info);
                }
                list.replaceChildren(fragment);
                if (!menu.hidden) position(instance);
            };

            const searchRemote = () => {
                const term = String(search.value).normalize('NFC').trim().slice(0,100);
                if (term === lastTerm) return;
                cancelRemote();
                lastTerm = term;
                currentRecords = [];
                if (term.length < remoteMin) {
                    currentMessage = `Type at least ${remoteMin} characters to search.`;
                    rebuild(term, [], currentMessage);
                    return;
                }
                const target = new URL(remoteUrl);
                target.searchParams.set('q', term);
                const cacheKey = target.toString();
                const cached = remoteCache.get(cacheKey);
                if (cached?.expires > Date.now()) {
                    currentRecords = cached.rows;
                    currentMessage = currentRecords.length ? '' : 'No matching options.';
                    rebuild(term, currentRecords, currentMessage);
                    return;
                }
                currentMessage = 'Searching…';
                rebuild(term, [], currentMessage);
                const controller = new AbortController();
                remoteController = controller;
                remoteTimer = setTimeout(async () => {
                    try {
                        const response = await fetch(target.toString(), {
                            credentials: 'same-origin', signal: controller.signal, cache: 'no-store',
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        if (!response.ok) throw new Error('Search failed.');
                        const payload = await response.json();
                        if (controller.signal.aborted || remoteController !== controller || lastTerm !== term || menu.hidden || !wrapper.isConnected) return;
                        const rows = Array.isArray(payload.results) ? payload.results.slice(0,20).filter(record => record && typeof record === 'object') : [];
                        remember(cacheKey, rows);
                        currentRecords = rows;
                        currentMessage = rows.length ? '' : 'No matching options.';
                        rebuild(term, currentRecords, currentMessage);
                    } catch (_) {
                        if (!controller.signal.aborted && remoteController === controller && lastTerm === term && !menu.hidden) {
                            currentMessage = 'Unable to search. Change your query or reopen to try again.';
                            rebuild(term, [], currentMessage);
                        }
                    } finally {
                        if (remoteController === controller) remoteController = null;
                    }
                }, remoteDelay);
            };

            const open = () => {
                if (active && active !== instance) close(active);
                if (search) search.value = '';
                if (remote) {
                    cancelRemote();
                    currentRecords = [];
                    currentMessage = `Type at least ${remoteMin} characters to search.`;
                    rebuild('', [], currentMessage);
                } else rebuild();
                menu.hidden = false;
                wrapper.classList.add('is-open');
                trigger.setAttribute('aria-expanded', 'true');
                active = instance;
                position(instance);
                if (search) search.focus({ preventScroll: true });
                else (list.querySelector('[aria-selected="true"]') || list.querySelector('.np-as-option:not(:disabled)'))?.focus({ preventScroll: true });
            };

            const move = (event) => {
                const items = [...list.querySelectorAll('.np-as-option:not(:disabled)')];
                if (!items.length) return;
                const index = items.indexOf(document.activeElement);
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1
                    : event.key === 'ArrowDown' ? (index + 1) % items.length : (index < 0 ? items.length - 1 : (index - 1 + items.length) % items.length);
                items[next].focus({ preventScroll: true });
                items[next].scrollIntoView({ block: 'nearest' });
            };

            trigger.addEventListener('click', () => menu.hidden ? open() : close(instance));
            trigger.addEventListener('keydown', event => {
                if (menu.hidden && ['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
                    event.preventDefault();
                    open();
                }
            });
            menu.addEventListener('keydown', event => {
                if (event.key === 'Escape') { event.preventDefault(); close(instance, true); return; }
                if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                    event.preventDefault();
                    move(event);
                }
                if (event.key === 'Enter' && event.target === search) {
                    event.preventDefault();
                    const selector = remote && normalize(search.value).length >= remoteMin
                        ? '.np-as-option[data-remote-result]:not(:disabled)' : '.np-as-option:not(:disabled)';
                    list.querySelector(selector)?.click();
                }
            });
            if (remote && search) {
                search.maxLength = 100;
                search.addEventListener('input', event => { if (!event.isComposing) searchRemote(); });
                search.addEventListener('compositionend', searchRemote);
            } else search?.addEventListener('input', () => rebuild(search.value));
            select.addEventListener('change', sync);
            // Alpine x-model may change the selected value without firing change.
            // Sync the caption without triggering the application's filter callback.
            select.addEventListener('np-admin-select-sync', sync);
            select.addEventListener('invalid', (event) => {
                // A hidden required native select cannot display the browser's normal popup.
                // Keep constraint validation but direct the user to the accessible menu.
                event.preventDefault();
                open();
            });
            const form = select.form;
            const onReset = () => {
                if (remote) cancelRemote();
                window.setTimeout(sync, 0);
            };
            form?.addEventListener('reset', onReset);
            instance.dispose = () => {
                form?.removeEventListener('reset', onReset);
                cancelRemote();
                menu.remove();
            };
            if (remote) {
                instance.syncRemote = syncRemoteValue;
                syncRemoteValue();
            }
            sync();
        };

        document.querySelectorAll('[data-np-admin-select]').forEach(enhance);
        // Alpine x-for appends/removes invoice rows after startup. Observe only
        // remote wrappers and value state; existing static selector behavior is unchanged.
        const observer = new MutationObserver(records => {
            for (const record of records) {
                if (record.type === 'attributes') {
                    const target = record.target;
                    const wrapper = target.closest('[data-np-admin-select][data-np-select-remote-url]');
                    if (wrapper && target === wrapper.querySelector('select')) {
                        if (!instances.has(wrapper)) enhance(wrapper);
                        instances.get(wrapper)?.syncRemote?.();
                    }
                    continue;
                }
                for (const node of record.addedNodes) {
                    if (!(node instanceof Element)) continue;
                    if (node.matches('[data-np-admin-select][data-np-select-remote-url]')) enhance(node);
                    node.querySelectorAll('[data-np-admin-select][data-np-select-remote-url]').forEach(enhance);
                }
                for (const node of record.removedNodes) {
                    if (!(node instanceof Element)) continue;
                    const removed = [];
                    if (node.matches('[data-np-admin-select][data-np-select-remote-url]')) removed.push(node);
                    removed.push(...node.querySelectorAll('[data-np-admin-select][data-np-select-remote-url]'));
                    for (const wrapper of removed) {
                        const instance = instances.get(wrapper);
                        if (!instance || wrapper.isConnected) continue;
                        close(instance);
                        instance.dispose?.();
                        instances.delete(wrapper);
                    }
                }
            }
        });
        observer.observe(document.body, {subtree:true,childList:true,attributes:true,
            attributeFilter:['data-np-select-value','data-np-select-caption','disabled','required','aria-invalid','aria-describedby','aria-errormessage'] });


        document.addEventListener('pointerdown', event => {
            if (active && !active.wrapper.contains(event.target) && !active.menu.contains(event.target)) close(active);
        });
        document.addEventListener('focusin', event => {
            if (active && !active.wrapper.contains(event.target) && !active.menu.contains(event.target)) close(active);
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && active) { event.preventDefault(); close(active, true); }
        });
        window.addEventListener('resize', () => { if (active) position(active); }, { passive: true });
        window.addEventListener('scroll', (event) => {
            if (active && !active.menu.contains(event.target)) position(active);
        }, { passive: true, capture: true });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
    else initialize();
})();
