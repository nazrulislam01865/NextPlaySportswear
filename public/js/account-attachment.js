/* The product detail dropzone provides the visuals. For account forms the
   selected File remains on its real multipart input until the user submits. */
(() => {
    document.querySelectorAll('[data-acct-attachment]').forEach(w => {
        const input = w.querySelector('input[type=file]'), drop = w.querySelector('[data-acct-drop]');
        const choice = w.querySelector('[data-acct-file-choice]'), name = w.querySelector('[data-acct-file-name]');
        const clear = w.querySelector('[data-acct-file-clear]'), error = w.querySelector('[role=alert]');
        function update(message = '') {
            const file = input.files?.[0];
            if (!message && file) {
                if (!/\.(pdf|jpe?g|png)$/i.test(file.name)) message = 'Choose a PDF, JPG or PNG file.';
                else if (file.size > 10 * 1024 * 1024) message = 'The file must not exceed 10 MB.';
            }
            input.setCustomValidity(message);
            input.setAttribute('aria-invalid', String(!!message));
            error.textContent = message; error.hidden = !message;
            choice.hidden = !(file || message);
            name.textContent = file ? file.name : '';
        }
        input.addEventListener('change', () => update());
        clear.addEventListener('click', () => { input.value = ''; update(); input.focus(); });
        drop.addEventListener('dragover', event => { event.preventDefault(); drop.classList.add('is-dragging'); });
        drop.addEventListener('dragleave', event => { if (!drop.contains(event.relatedTarget)) drop.classList.remove('is-dragging'); });
        drop.addEventListener('drop', event => {
            event.preventDefault(); drop.classList.remove('is-dragging');
            const files = event.dataTransfer?.files;
            if (!files?.length) return;
            if (files.length !== 1) { update('Choose one file at a time.'); return; }
            try { input.files = files; input.dispatchEvent(new Event('change', {bubbles:true})); }
            catch (_) { update('Use “click to browse” to choose your file.'); }
        });
        input.form?.addEventListener('reset', () => queueMicrotask(() => update()));
    });
})();
