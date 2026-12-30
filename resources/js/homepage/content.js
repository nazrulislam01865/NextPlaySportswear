/** Progressive enhancement only: without JS the production Laravel form submits normally. */
export default function initContent(root = document) {
    const form = root.querySelector('.nps-home-studio [data-home-newsletter]');
    if (!form || form.dataset.newsletterReady === 'true') return;
    const email = form.elements.namedItem('email');
    const submit = form.querySelector('button[type="submit"]');
    const status = form.querySelector('[role="status"]');
    const error = form.querySelector('[role="alert"]');
    if (!email || !submit || !status || !error) return;

    form.dataset.newsletterReady = 'true';
    const idleLabel = submit.textContent;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        status.textContent = '';
        error.textContent = '';
        email.setAttribute('aria-invalid', 'false');
        const body = new FormData(form);
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        submit.textContent = 'Subscribing…';
        try {
            const response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin', body,
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            const payload = await response.json().catch(() => null);
            if (response.ok && payload?.ok === true && typeof payload.message === 'string') {
                status.textContent = payload.message;
                email.value = '';
            } else if (response.status === 422) {
                const emailError = payload?.errors?.email?.[0];
                error.textContent = emailError || payload?.errors?.company?.[0] || 'Please check the email address and try again.';
                if (emailError) {
                    email.setAttribute('aria-invalid', 'true');
                    email.focus();
                }
            } else if (response.status === 419) {
                error.textContent = 'Your session expired. Refresh this page and try again.';
            } else if (response.status === 429) {
                error.textContent = 'Too many requests. Please wait a moment before trying again.';
            } else {
                error.textContent = 'Your subscription could not be confirmed. Please try again.';
            }
        } catch {
            error.textContent = 'Network error. Please check your connection and try again.';
        } finally {
            submit.disabled = false;
            submit.textContent = idleLabel;
            form.removeAttribute('aria-busy');
        }
    });
}
