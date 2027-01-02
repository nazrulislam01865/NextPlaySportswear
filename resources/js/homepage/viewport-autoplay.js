// Native scrolling stays untouched. Inactive banner tracks do no recurring work;
// on return, start a normal interval rather than replaying missed advances.
export function createViewportAutoplay(element, slideCount, reducedMotion, advance, delay, interacting = () => false) {
    if (slideCount < 2) return { start() {}, stop() {} };
    const observable = typeof IntersectionObserver !== 'undefined';
    let visible = !observable;
    let timer = null;
    const stop = () => {
        if (timer !== null) window.clearInterval(timer);
        timer = null;
    };
    const start = () => {
        stop();
        if (visible && !document.hidden && !reducedMotion.matches
            && !interacting() && !element.matches(':hover, :focus-within')) {
            timer = window.setInterval(advance, delay);
        }
    };
    if (observable) {
        new IntersectionObserver(entries => {
            const entry = entries[entries.length - 1];
            if (!entry || visible === entry.isIntersecting) return;
            visible = entry.isIntersecting;
            start();
        }).observe(element);
    }
    document.addEventListener('visibilitychange', start);
    reducedMotion.addEventListener?.('change', start);
    return { start, stop };
}
