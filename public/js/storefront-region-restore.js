/*
 * Keeps the Product Details selections across a shopping-region (currency) switch.
 * The switch is a normal POST + reload, so the shopper's state is parked in
 * IndexedDB (which can hold File objects) and applied once on the reloaded page.
 */
(function (window) {
    'use strict';

    const DB = 'np-region-restore';
    const STORE = 'state';
    const MAX_AGE = 2 * 60 * 1000;
    const EXTRA_KEYS = ['rosterSharedValues', 'personalizationManual', 'artworkMode', 'artworkHelpNotes',
        'artworkHelpColor', 'artworkHelpStyle', 'sharedArtworkValues', 'chosenDesign', 'activeSizeGroup',
        'galleryIndex', 'openCustomizerSteps', 'activeCustomizerStep', 'maxCustomizerStep', 'completedCustomizerStep'];
    const KEYS = ['multiSelections', 'selections', 'inputs', 'quantities', 'orderQuantity', 'shippingMethod',
        'rosterEnabled', 'rosterRows', 'rosterSameForAll', 'rosterSectionShared', 'sampleRequested', ...EXTRA_KEYS];

    // Alpine state is a Proxy, which IndexedDB cannot clone.
    const plain = (value) => value === undefined ? undefined : JSON.parse(JSON.stringify(value));

    const snapshot = (component, form) => {
        const state = {};
        KEYS.forEach((key) => { if (component[key] !== undefined) state[key] = plain(component[key]); });
        const files = Array.from(form?.querySelectorAll('input[type="file"]') || [])
            .filter((input) => input.name && input.files && input.files.length)
            .map((input) => ({ name: input.name, files: Array.from(input.files) }));

        return { state, files };
    };

    // Saved values are replayed through the builder's own restore rules, so a
    // choice that does not exist in the new region is dropped rather than forced.
    const applyState = (component, state) => {
        component.restoreInitialState({
            selections: state.selections,
            multi_selections: state.multiSelections,
            inputs: state.inputs,
            quantities: state.quantities,
            order_quantity: state.orderQuantity,
            shipping_method: state.shippingMethod,
            roster_enabled: state.rosterEnabled,
            roster: state.rosterRows,
            roster_same_for_all: state.rosterSameForAll,
            roster_section_same_for_all: state.rosterSectionShared,
            sample_requested: state.sampleRequested,
        });
        EXTRA_KEYS.forEach((key) => { if (state[key] !== undefined) component[key] = state[key]; });
        component.syncRosterRows();
        component.sync();
    };

    // Re-selecting through the input's own change event rebuilds previews and validation.
    const applyFiles = (form, saved) => {
        if (typeof window.DataTransfer === 'undefined') return;
        const inputs = Array.from(form.querySelectorAll('input[type="file"]'));
        saved.forEach((entry) => {
            const input = inputs.find((candidate) => candidate.name === entry.name && !candidate.disabled);
            if (!input) return;
            const transfer = new window.DataTransfer();
            entry.files.forEach((file) => transfer.items.add(file));
            input.files = transfer.files;
            input.dispatchEvent(new window.Event('change', { bubbles: true }));
        });
    };

    const run = (mode, action) => new Promise((resolve, reject) => {
        const open = window.indexedDB.open(DB, 1);
        open.onupgradeneeded = () => open.result.createObjectStore(STORE);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
            const transaction = open.result.transaction(STORE, mode);
            const request = action(transaction.objectStore(STORE));
            transaction.oncomplete = () => { open.result.close(); resolve(request?.result); };
            transaction.onerror = transaction.onabort = () => { open.result.close(); reject(transaction.error); };
        };
    });

    const attach = (component, slug) => {
        const form = () => window.document.getElementById('np-product-config-form');

        window.document.addEventListener('submit', (event) => {
            const region = event.target;
            if (!region.matches?.('form[data-region-form]') || region.dataset.regionSaved) return;
            event.preventDefault();
            const submitter = event.submitter;
            // The switch itself must still happen when saving is not possible.
            const resume = () => {
                region.dataset.regionSaved = '1';
                region.requestSubmit(submitter);
                delete region.dataset.regionSaved;
            };
            try {
                const saved = { ...snapshot(component, form()), slug, at: Date.now() };
                run('readwrite', (store) => store.put(saved, 'pending')).then(resume, resume);
            } catch (error) {
                resume();
            }
        });

        run('readwrite', (store) => {
            const request = store.get('pending');
            request.onsuccess = () => { if (request.result) store.delete('pending'); };

            return request;
        }).then((saved) => {
            if (!saved || saved.slug !== slug || Date.now() - saved.at > MAX_AGE) return;
            applyState(component, saved.state);
            // Personalisation inputs are rendered from the restored rows.
            component.$nextTick(() => window.requestAnimationFrame(() => {
                const target = form();
                if (target) applyFiles(target, saved.files);
            }));
        }).catch(() => {});
    };

    window.npRegionRestore = { attach, snapshot, applyState, applyFiles };
})(window);
