// One lifecycle for cards, banners, and dialog previews. Native <img> still
// owns network priority, lazy loading and responsive source selection.
const imageSelector = '[data-product-card-image-loader] .np-product-card-image--primary, [data-card-image-loader] > img[data-card-image], [data-feature-image-loader] img[data-feature-image]';
const frameFor = image => image.closest('[data-product-card-image-loader], [data-card-image-loader], [data-feature-image-loader]');
const pending = new Set();
let observer;
let listening = false;

function forget(image) {
    pending.delete(image);
    observer?.unobserve(image);
}

function finish(image) {
    forget(image);
    const frame = frameFor(image);
    frame?.classList.remove('is-loading');
    frame?.classList.add('is-loaded');
}

function waitFor(image) {
    const frame = frameFor(image);
    if (!frame) return;
    frame.classList.remove('is-loaded');
    if (!observer) {
        frame.classList.add('is-loading');
    } else if (!pending.has(image)) {
        pending.add(image);
        observer.observe(image);
    }
}

function check(image) {
    if (!image.complete) return waitFor(image);
    if (!image.naturalWidth && !image.hasAttribute('data-nph-category-photo') &&
        !image.classList.contains('np-image-placeholder-active') && !image.dataset.cardImageFallbackTried) {
        // A fast cached error can precede the global capture listener.
        const previous = image.getAttribute('src');
        window.nextPlayUseImagePlaceholder?.(image);
        if (previous !== image.getAttribute('src')) {
            image.dataset.cardImageFallbackTried = '1';
            return waitFor(image);
        }
    }
    // A terminal error exposes the existing fallback/alt, never a stuck loader.
    finish(image);
}

export function setupStorefrontImageLoaders(root = document) {
    if (!listening) {
        listening = true;
        document.documentElement.dataset.categoryCardImageLoaderReady = 'true';
        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver(entries => {
                for (const {target, isIntersecting} of entries) {
                    if (!target.isConnected) { forget(target); continue; }
                    if (pending.has(target)) frameFor(target)?.classList.toggle('is-loading', isIntersecting);
                }
            });
        }
        document.addEventListener('load', event => {
            const image = event.target;
            if (image instanceof HTMLImageElement && image.matches(imageSelector)) finish(image);
        }, true);
        document.addEventListener('error', event => {
            const image = event.target;
            if (!(image instanceof HTMLImageElement) || !image.matches(imageSelector)) return;
            // The existing storefront fallback listener runs first. Leave its
            // single replacement request in charge, including responsive images.
            if (!image.complete && image.classList.contains('np-image-placeholder-active')) waitFor(image);
            else finish(image);
        }, true);
        window.addEventListener('pageshow', () => setupStorefrontImageLoaders(), {passive:true});
    }
    // Release offscreen images discarded by pagination or by closing a dialog.
    for (const image of pending) if (!image.isConnected) forget(image);
    root.querySelectorAll(imageSelector).forEach(check);
}
