// Announcement marquee: keeps the two-group loop seamless and sets its duration
// from the admin-configured speed (pixels per second). CSS owns the animation,
// hover/focus pausing and the reduced-motion fallback.
export function setupAnnouncementMarquee() {
    const marquee = document.querySelector('[data-np-marquee]');
    if (!marquee || marquee.dataset.npMarqueeBound) return;
    marquee.dataset.npMarqueeBound = '1';

    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
    const groups = marquee.querySelectorAll('.np-nav-utility__marquee-group');
    const speed = Math.max(1, Number(marquee.dataset.npMarqueeSpeed) || 45);

    const layout = () => {
        if (reduce.matches) return;
        const first = groups[0];
        const item = first?.querySelector('.np-nav-utility__marquee-item');
        if (!item) return;
        // Every group must be at least as wide as the viewport window, or the loop shows a gap.
        const itemWidth = item.getBoundingClientRect().width;
        if (itemWidth < 1) return;
        const copies = Math.max(1, Math.ceil(marquee.clientWidth / itemWidth));
        groups.forEach(group => {
            const items = group.querySelectorAll('.np-nav-utility__marquee-item');
            for (let i = items.length; i < copies; i++) group.appendChild(item.cloneNode(true));
            for (let i = items.length; i > copies; i--) items[i - 1].remove();
        });
        marquee.style.setProperty('--np-marquee-duration', (first.getBoundingClientRect().width / speed).toFixed(2) + 's');
    };

    layout();
    if ('ResizeObserver' in window) new ResizeObserver(layout).observe(marquee);
    else addEventListener('resize', layout, { passive: true });
    reduce.addEventListener?.('change', layout);
}
