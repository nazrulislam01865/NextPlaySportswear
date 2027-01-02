import './bootstrap';
import { createViewportAutoplay } from './homepage/viewport-autoplay.js';
import { setupStorefrontImageLoaders } from './storefront-image-loaders.js';
import './nav-header.js';
import './nav-desktop.js';
import './nav-mobile.js';
import { setupSmartStorefrontHeader } from './nav-sticky.js';
import { setupAnnouncementMarquee } from './nav-marquee.js';

import Alpine from 'alpinejs';
import { setupCustomerRegistration } from './customer-registration.js';
import { setupCustomerAuthInlineValidation } from './customer-auth-inline-validation.js';
import { setupResetPassword } from './customer-reset-password.js';
import { setupRegistrationWizard } from './registration-wizard.js';
import { setupUnifiedFormValidation } from './unified-form-validation.js';

window.Alpine = Alpine;

window.catalogFilterDrawer = () => ({
    filtersOpen: false,
    filterTrigger: null,

    init() {
        this.$watch('filtersOpen', (open) => {
            document.documentElement.classList.toggle('np-catalog-filters-open', open);
            if (open) {
                this.filterTrigger = document.activeElement;
                this.$nextTick(() => requestAnimationFrame(() => {
                    if (this.filtersOpen) this.$refs.filterClose?.focus({ preventScroll: true });
                }));
            } else {
                if (this.filterTrigger?.isConnected) this.filterTrigger.focus({ preventScroll: true });
                this.filterTrigger = null;
            }
        });
    },

    trapFilterFocus(event) {
        if (!this.filtersOpen) return;
        const controls = [...this.$refs.filterDrawer.querySelectorAll(
            'button, a[href], input, select, textarea, summary, [tabindex]',
        )].filter(el => !el.disabled && el.tabIndex >= 0 && el.getClientRects().length);
        const first = controls[0];
        const last = controls.at(-1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last?.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first?.focus();
        }
    },

    destroy() {
        document.documentElement.classList.remove('np-catalog-filters-open');
    },
});

const setupGlobalImageFallbacks = () => {
    const body = document.body;
    const fallbackUrl = body?.dataset.imagePlaceholderUrl || '/images/product-placeholder.svg';

    window.NextPlayImagePlaceholder = fallbackUrl;
    window.NextPlayProductActivityUrl = body?.dataset.productActivityUrl || '';

    window.nextPlayUseImagePlaceholder = (image, fallbackSrc = '') => {
        if (!image || String(image.tagName || '').toLowerCase() !== 'img') return;

        // Menu category media has its own genuine-category/icon fallback.
        // Do not substitute a generic product placeholder for a failed menu photo.
        if (image.hasAttribute('data-nph-category-photo')) return;

        // A removed, unreachable, or invalid merchant logo must resolve to the
        // storefront wordmark, never a product placeholder or its grey frame.
        const brandFallback = image.getAttribute('data-brand-fallback-src');
        if (brandFallback) {
            if (image.src !== brandFallback) image.src = brandFallback;
            return;
        }

        // An option without artwork is still a valid choice. Do not substitute a
        // generic product picture for a missing logo, fabric or colour sample.
        if (image.hasAttribute('data-option-preview-image')) {
            const frame = image.closest('[data-option-preview]');
            const swatch = frame?.querySelector('[data-option-swatch]');
            if (swatch) {
                swatch.hidden = false;
                image.remove();
            } else {
                frame?.remove();
            }
            return;
        }

        const fallback = fallbackSrc || image.getAttribute('data-fallback-src') || fallbackUrl;
        const current = image.currentSrc || image.getAttribute('src') || '';

        if (!fallback || current === fallback || current.endsWith('/images/product-placeholder.svg')) return;

        image.removeAttribute('srcset');
        // A responsive <picture> source otherwise overrides the fallback src.
        if (image.parentElement?.tagName === 'PICTURE') {
            image.parentElement.querySelectorAll('source[srcset]').forEach(source => source.removeAttribute('srcset'));
        }
        image.setAttribute('src', fallback);
        image.classList.add('np-image-placeholder-active');
    };

    if (document.documentElement.dataset.imageFallbackReady === '1') return;
    document.documentElement.dataset.imageFallbackReady = '1';

    document.addEventListener('error', (event) => {
        window.nextPlayUseImagePlaceholder?.(event.target);
    }, true);

    document.querySelectorAll('img[data-option-preview-image], img[data-brand-fallback-src]').forEach((image) => {
        if (image.complete && image.naturalWidth === 0) window.nextPlayUseImagePlaceholder(image);
    });

    document.querySelectorAll('img[src*="product-placeholder.svg"]').forEach((image) => {
        image.classList.add('np-image-placeholder-active');
    });
};

window.showStorefrontToast = (payload = {}) => {
    window.dispatchEvent(new CustomEvent('storefront-toast', {
        detail: payload,
    }));
};

window.storefrontToastCenter = (initialToast = null) => ({
    toasts: [],
    sequence: 0,
    timers: new Map(),

    init() {
        if (initialToast) {
            this.$nextTick(() => this.show(initialToast));
        }
    },

    normalize(payload = {}) {
        const isString = typeof payload === 'string';
        const type = ['success', 'info', 'warning', 'error'].includes(payload?.type)
            ? payload.type
            : 'success';

        return {
            key: String(payload?.key || ''),
            type,
            title: String(isString ? 'Notice' : (payload?.title || (type === 'success' ? 'Added' : 'Notice'))),
            message: String(isString ? payload : (payload?.message || 'Your change has been saved.')),
            duration: Math.max(1400, Math.min(10000, Number(payload?.duration || 3200))),
        };
    },

    show(payload = {}) {
        const toast = this.normalize(payload);
        const matching = toast.key
            ? this.toasts.find(item => item.key === toast.key)
            : null;

        if (matching) {
            this.dismiss(matching.id, false);
        }

        const id = ++this.sequence;
        this.toasts.push({ ...toast, id });

        while (this.toasts.length > 3) {
            this.dismiss(this.toasts[0].id, false);
        }

        const timer = window.setTimeout(() => this.dismiss(id), toast.duration);
        this.timers.set(id, timer);
    },

    dismiss(id, animate = true) {
        const timer = this.timers.get(id);
        if (timer) window.clearTimeout(timer);
        this.timers.delete(id);

        const remove = () => {
            this.toasts = this.toasts.filter(item => item.id !== id);
        };

        if (animate) {
            window.setTimeout(remove, 20);
        } else {
            remove();
        }
    },
});

const DEFAULT_GUEST_WISHLIST_STORAGE_KEY = 'nextplay:guest-wishlist:v1';

const readStoredWishlist = (storageKey = DEFAULT_GUEST_WISHLIST_STORAGE_KEY) => {
    try {
        const parsed = JSON.parse(window.localStorage.getItem(storageKey) || '{}');
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
    } catch (error) {
        return {};
    }
};

const writeStoredWishlist = (items, storageKey = DEFAULT_GUEST_WISHLIST_STORAGE_KEY) => {
    try {
        window.localStorage.setItem(storageKey, JSON.stringify(items));
        return true;
    } catch (error) {
        return false;
    }
};

const storedWishlistCount = (storageKey = DEFAULT_GUEST_WISHLIST_STORAGE_KEY) => Object.keys(readStoredWishlist(storageKey)).length;

const dispatchWishlistChanged = (detail = {}) => {
    window.dispatchEvent(new CustomEvent('nextplay:wishlist-changed', { detail }));
};

const createProductSocialActions = (socialConfig = {}) => ({
    socialConfig,
    wishlisted: Boolean(socialConfig.initial_wishlisted),
    productFavoritesCount: Math.max(0, Number(socialConfig.favorites_count || 0)),
    wishlistBusy: false,
    shareBusy: false,
    shareOpen: false,
    shareCopied: false,
    shareCopiedTimer: null,
    shareTrigger: null,
    shareScrollLocked: false,
    shareScrollValue: '',
    socialStatus: '',

    initProductSocial() {
        if (!this.socialConfig?.product_id && !this.socialConfig?.slug) return;

        if (!this.socialConfig.authenticated) {
            this.wishlisted = Boolean(this.readGuestWishlist()[this.socialProductKey()]);
        }
    },

    socialProductKey() {
        return String(this.socialConfig.product_id || this.socialConfig.slug || '');
    },

    guestWishlistStorageKey() {
        return String(this.socialConfig.guest_storage_key || DEFAULT_GUEST_WISHLIST_STORAGE_KEY);
    },

    readGuestWishlist() {
        return readStoredWishlist(this.guestWishlistStorageKey());
    },

    writeGuestWishlist(items) {
        return writeStoredWishlist(items, this.guestWishlistStorageKey());
    },

    wishlistLabel() {
        return this.wishlisted ? 'Remove from wishlist' : 'Add to wishlist';
    },

    wishlistMessage() {
        return this.wishlisted ? 'Added to your wishlist' : 'Removed from your wishlist';
    },

    announceSocial(message, type = 'success', title = 'Wishlist') {
        this.socialStatus = String(message || '');
        window.showStorefrontToast?.({
            type,
            title,
            message: this.socialStatus,
            key: `product-social:${this.socialProductKey()}:${title}`,
            duration: 3000,
        });
    },

    async toggleWishlist() {
        if (this.wishlistBusy || !this.socialProductKey()) return;

        const nextState = !this.wishlisted;
        this.wishlistBusy = true;

        try {
            if (this.socialConfig.authenticated) {
                const endpoint = String(this.socialConfig.wishlist_endpoint || '');
                if (!endpoint) throw new Error('Wishlist endpoint is unavailable.');

                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const response = await fetch(endpoint, {
                    method: 'PUT',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ wishlisted: nextState }),
                });

                if (!response.ok) {
                    if ([401, 403, 419].includes(response.status)) {
                        throw new Error('Please sign in again to update your wishlist.');
                    }

                    throw new Error('Your wishlist could not be updated. Please try again.');
                }

                const payload = await response.json();
                this.wishlisted = Boolean(payload.wishlisted);
                this.productFavoritesCount = Math.max(0, Number(payload.favorites_count ?? this.productFavoritesCount));
                dispatchWishlistChanged({
                    authenticated: true,
                    count: Math.max(0, Number(payload.wishlist_count || 0)),
                    productId: this.socialProductKey(),
                    wishlisted: this.wishlisted,
                });
                this.announceSocial(payload.message || this.wishlistMessage());
                return;
            }

            const items = this.readGuestWishlist();
            const key = this.socialProductKey();

            if (nextState) {
                items[key] = {
                    product_id: this.socialConfig.product_id || null,
                    slug: String(this.socialConfig.slug || ''),
                    title: String(this.socialConfig.title || ''),
                    summary: String(this.socialConfig.summary || ''),
                    url: String(this.socialConfig.url || window.location.href),
                    image: String(this.socialConfig.image || ''),
                    price: Number(this.socialConfig.price || 0),
                    currency: String(this.socialConfig.currency || 'USD'),
                    saved_at: new Date().toISOString(),
                };
            } else {
                delete items[key];
            }

            if (!this.writeGuestWishlist(items)) {
                throw new Error('Browser storage is unavailable. Sign in to save this product.');
            }

            this.wishlisted = nextState;
            dispatchWishlistChanged({
                authenticated: false,
                count: Object.keys(items).length,
                productId: key,
                wishlisted: this.wishlisted,
                storageKey: this.guestWishlistStorageKey(),
            });
            this.announceSocial(this.wishlistMessage());
        } catch (error) {
            this.announceSocial(
                error instanceof Error ? error.message : 'Your wishlist could not be updated.',
                'error',
                'Wishlist unavailable',
            );
        } finally {
            this.wishlistBusy = false;
        }
    },

    sharePayload() {
        const title = String(this.socialConfig.title || document.title || 'NextPlay Sportswear product');
        // Always copy a real URL for the current site, even with a different APP_URL
        // or a separately configured (possibly outdated) SEO canonical URL.
        let url = new URL(window.location.pathname, window.location.origin).href;
        try {
            const productUrl = new URL(String(this.socialConfig.url || window.location.pathname), window.location.origin);
            if (productUrl.origin === window.location.origin && /^https?:$/.test(productUrl.protocol)) {
                url = productUrl.href;
            }
        } catch (error) {
            // Retain the current product page if a stale URL was supplied.
        }

        return {
            title,
            text: `Check out ${title} from NextPlay Sportswear.`,
            url,
        };
    },

    shareMenuId() {
        return `product-share-menu-${this.socialProductKey().replace(/[^a-zA-Z0-9_-]/g, '-') || 'item'}`;
    },

    shareProduct() {
        // Show the social channels on every device. Native image/file sharing
        // can copy a file instead of the product URL, so it is never automatic.
        if (!this.shareBusy) this.shareOpen = !this.shareOpen;
    },

    closeShare() {
        this.shareOpen = false;
    },

    shareFocusable() {
        const dialog = document.getElementById(this.shareMenuId());
        if (!dialog) return [];
        return Array.from(dialog.querySelectorAll('button, [href], input, [tabindex]:not([tabindex="-1"])'))
            .filter((element) => !element.disabled && element.getClientRects().length > 0);
    },

    // Called after shareOpen changes: move focus in, lock scroll, and restore both on close.
    syncShareModal(open) {
        const body = document.body;
        if (open) {
            this.shareTrigger = document.activeElement;
            if (!this.shareScrollLocked) {
                this.shareScrollLocked = true;
                this.shareScrollValue = body.style.overflow;
                body.style.overflow = 'hidden';
            }
            const first = document.getElementById(`${this.shareMenuId()}-close`);
            first?.focus();
            return;
        }

        if (this.shareScrollLocked) {
            this.shareScrollLocked = false;
            body.style.overflow = this.shareScrollValue || '';
        }
        if (this.shareTrigger) {
            this.shareTrigger.focus?.();
            this.shareTrigger = null;
        }
    },

    trapShareFocus(event) {
        const items = this.shareFocusable();
        if (!items.length) return;
        const first = items[0];
        const last = items[items.length - 1];
        const active = document.activeElement;
        if (event.shiftKey && (active === first || !items.includes(active))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (active === last || !items.includes(active))) {
            event.preventDefault();
            first.focus();
        }
    },

    nativeShareAvailable() {
        return typeof navigator.share === 'function';
    },

    async shareWithDevice() {
        if (this.shareBusy || !this.nativeShareAvailable()) return;

        this.shareBusy = true;
        try {
            // Link only: keep Copy in the operating system's share sheet a URL.
            await navigator.share(this.sharePayload());
            this.shareOpen = false;
        } catch (error) {
            if (error?.name !== 'AbortError') {
                this.announceSocial('Unable to share from this device. Try one of the options below or copy the link.', 'error', 'Share unavailable');
            }
        } finally {
            this.shareBusy = false;
        }
    },

    async copyProductLink() {
        const url = this.sharePayload().url;

        try {
            if (navigator.clipboard?.writeText && window.isSecureContext) {
                await navigator.clipboard.writeText(url);
            } else {
                const input = document.createElement('textarea');
                input.value = url;
                input.setAttribute('readonly', '');
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();
                const copied = document.execCommand('copy');
                input.remove();
                if (!copied) throw new Error('Copy failed');
            }

            // Keep the modal open and confirm inside the Copy tile for a moment.
            this.shareCopied = true;
            clearTimeout(this.shareCopiedTimer);
            this.shareCopiedTimer = setTimeout(() => { this.shareCopied = false; }, 2000);
            this.announceSocial('Product link copied', 'success', 'Share');
        } catch (error) {
            this.announceSocial('The product link could not be copied.', 'error', 'Share unavailable');
        }
    },

    shareThrough(channel) {
        const payload = this.sharePayload();
        const encodedUrl = encodeURIComponent(payload.url);
        const encodedTitle = encodeURIComponent(payload.title);
        const encodedText = encodeURIComponent(`${payload.text} ${payload.url}`);
        let destination = '';

        if (channel === 'whatsapp') {
            destination = `https://wa.me/?text=${encodedText}`;
        } else if (channel === 'facebook') {
            destination = `https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}`;
        } else if (channel === 'linkedin') {
            destination = `https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}`;
        } else if (channel === 'telegram') {
            destination = `https://t.me/share/url?url=${encodedUrl}&text=${encodeURIComponent(payload.text)}`;
        } else if (channel === 'x') {
            destination = `https://twitter.com/intent/tweet?text=${encodeURIComponent(payload.text)}&url=${encodedUrl}`;
        } else if (channel === 'email') {
            window.location.href = `mailto:?subject=${encodedTitle}&body=${encodedText}`;
            this.shareOpen = false;
            return;
        }

        if (destination) {
            const popup = window.open(destination, '_blank', 'noopener,noreferrer,width=760,height=680');
            if (popup) popup.opener = null;
        }

        this.shareOpen = false;
    },
});


const normalizeProductPreviewUrl = (url) => {
    const value = String(url || '').trim();
    if (!value) return '';

    try {
        const parsed = new URL(value, window.location.href);
        const current = new URL(window.location.href);
        const normalizeHost = host => host.toLowerCase().replace(/^www\./, '');

        if (
            parsed.protocol === current.protocol
            && normalizeHost(parsed.hostname) === normalizeHost(current.hostname)
        ) {
            return `${current.origin}${parsed.pathname}${parsed.search}${parsed.hash}`;
        }

        return parsed.href;
    } catch (error) {
        return value;
    }
};

window.productImageViewer = () => ({
    imageOpen: false,
    image: null,
    previewSrc: '',
    previewLoading: false,
    previewFailed: false,
    previewToken: 0,
    returnFocus: null,

    resetPreviewFrame() {
        const frame = this.$refs?.previewFrame;
        const image = this.$refs?.previewImage;
        if (frame) {
            frame.style.removeProperty('width');
            frame.style.removeProperty('height');
        }
        if (image) {
            image.style.removeProperty('width');
            image.style.removeProperty('height');
        }
    },

    syncPreviewFrame() {
        if (!this.imageOpen) return;

        const frame = this.$refs?.previewFrame;
        const image = this.$refs?.previewImage;
        if (!frame || !image || image.offsetParent === null) return;

        requestAnimationFrame(() => {
            if (!this.imageOpen || !this.$refs?.previewFrame || !this.$refs?.previewImage) return;

            const previewImage = this.$refs.previewImage;
            const naturalWidth = Number(previewImage.naturalWidth || 0);
            const naturalHeight = Number(previewImage.naturalHeight || 0);
            if (!naturalWidth || !naturalHeight) return;

            const viewportWidth = Math.max(
                1,
                Math.floor(window.visualViewport?.width || document.documentElement.clientWidth || window.innerWidth || 1),
            );
            const viewportHeight = Math.max(
                1,
                Math.floor(window.visualViewport?.height || document.documentElement.clientHeight || window.innerHeight || 1),
            );
            const maximumWidth = Math.min(viewportWidth, 1100);
            const scale = Math.min(1, maximumWidth / naturalWidth, viewportHeight / naturalHeight);
            const width = Math.max(1, Math.floor(naturalWidth * scale));
            const height = Math.max(1, Math.floor(naturalHeight * scale));

            // Give both the image and its containing frame the same exact box.
            // This keeps the close control attached to the visible image corner.
            previewImage.style.width = `${width}px`;
            previewImage.style.height = `${height}px`;
            this.$refs.previewFrame.style.width = `${width}px`;
            this.$refs.previewFrame.style.height = `${height}px`;
        });
    },

    open(image = null) {
        if (!image?.url) return;

        this.previewToken += 1;
        if (!this.imageOpen) this.returnFocus = document.activeElement;
        this.image = image;
        this.previewSrc = normalizeProductPreviewUrl(image.url) || String(image.url);
        this.previewFailed = false;
        this.previewLoading = true;
        this.imageOpen = true;
        this.resetPreviewFrame();
        document.documentElement.classList.add('np-product-preview-open');
        this.$nextTick(() => {
            if (this.imageOpen) this.$refs.previewClose?.focus({ preventScroll: true });
        });
    },

    close() {
        if (!this.imageOpen) return;
        this.previewToken += 1;
        this.imageOpen = false;
        this.previewLoading = false;
        this.resetPreviewFrame();
        document.documentElement.classList.remove('np-product-preview-open');
        if (this.returnFocus?.isConnected) this.returnFocus.focus({ preventScroll: true });
        this.returnFocus = null;
    },
});

window.productImageViewerV2 = window.productImageViewer;

const productRosterSettings = (config = {}) => config.roster || config.jersey_roster || {};

window.productBuilder = (config = {}) => ({
    ...createProductSocialActions(config.social || {}),
    config,
    initialized: false,
    galleryIndex: 0,
    galleryImageState: {},
    gallerySelectionToken: 0,
    selections: {},
    multiSelections: {},
    inputs: {},
    quantities: {},
    orderQuantity: 0,
    activeSizeGroup: config.size_groups?.[0]?.id || null,
    artworkFiles: [],
    artworkSequence: 0,
    artworkMode: 'upload',
    artworkHelpNotes: '',
    artworkHelpColor: null,
    artworkHelpStyle: null,
    referenceFileLimit() {
        // Production art has its own per-product cap; do not use it for design-help images.
        return Math.max(1, Number(config.artwork_reference_file_limit || 15));
    },
    selectedArtworkColor() {
        return (config.artwork_preferences?.pantone || []).find(item => String(item.id) === String(this.artworkHelpColor)) || null;
    },
    selectedArtworkStyle() {
        return (config.artwork_preferences?.style || []).find(item => String(item.id) === String(this.artworkHelpStyle)) || null;
    },
    shippingMethod: config.shipping_methods?.find(method => method.default)?.id || config.shipping_methods?.[0]?.id || null,
    rosterEnabled: Boolean(productRosterSettings(config).enabled && !productRosterSettings(config).optional),
    rosterRows: [],
    rosterSameForAll: false,
    rosterSharedValues: {},
    rosterSectionShared: {},
    personalizationPreviews: {},
    sampleRequested: false,
    sizeChartOpen: false,
    activeChartGroup: null,
    configurationJson: '{}',

    init() {
        // Alpine automatically calls init() and this component is also used by
        // older cached templates that may still contain x-init="init()".
        // Guard against a second initialization resetting restored cart values.
        if (this.initialized) return;
        this.initialized = true;
        this.initProductSocial();
        this.rosterSharedValues = this.blankRosterValues();

        (config.option_groups || []).forEach(group => {
            const mode = group.display_mode || 'customer';
            const values = group.values || [];

            if (group.type === 'checkbox') {
                this.multiSelections[group.id] = mode === 'fixed'
                    ? values.filter(value => value.default).map(value => value.id)
                    : [];
                return;
            }

            if (['image', 'swatch', 'buttons', 'select'].includes(group.type)) {
                const fixed = values.find(value => value.id === group.fixed_value_code);
                const defaultValue = fixed || values.find(value => value.default) || values[0];
                this.selections[group.id] = defaultValue?.id || '';
                return;
            }

            this.inputs[group.id] = mode === 'fixed' ? String(group.fixed_text_value || '') : '';
        });

        (config.size_groups || []).forEach(group => {
            (group.sizes || []).forEach(size => {
                this.quantities[`${group.id}:${size.code}`] = 0;
            });
        });

        // A fresh visit has no order yet. Only real saved cart edits restore quantities.
        this.restoreInitialState(config.initial_state || {});
    },

    restoreInitialState(initial = {}) {
        const hasInitialState = initial && typeof initial === 'object' && Object.keys(initial).length > 0;

        if (hasInitialState) {
            (config.option_groups || []).forEach(group => {
                const values = group.values || [];
                const allowedIds = values.map(value => String(value.id));

                if (group.type === 'checkbox' && (group.display_mode || 'customer') === 'customer') {
                    this.multiSelections[group.id] = Array.from(new Set((initial.multi_selections?.[group.id] || [])
                        .map(id => String(id))
                        .filter(id => allowedIds.includes(id))))
                        .slice(0, Math.max(1, Number(group.maximum_selections || allowedIds.length || 1)));
                    return;
                }

                if (['image', 'swatch', 'buttons', 'select'].includes(group.type) && (group.display_mode || 'customer') === 'customer') {
                    const selected = String(initial.selections?.[group.id] || '');
                    if (allowedIds.includes(selected)) this.selections[group.id] = selected;
                    return;
                }

                if (!['image', 'swatch', 'buttons', 'select', 'checkbox', 'file'].includes(group.type)
                    && (group.display_mode || 'customer') === 'customer'
                    && initial.inputs?.[group.id] !== undefined) {
                    this.inputs[group.id] = String(initial.inputs[group.id] ?? '');
                }
            });

            if ((config.size_groups || []).length) {
                Object.entries(initial.quantities || {}).forEach(([key, value]) => {
                    if (Object.prototype.hasOwnProperty.call(this.quantities, key)) {
                        this.quantities[key] = Math.max(0, Math.trunc(Number(value) || 0));
                    }
                });
            } else {
                // Preserve saved quantities. A changed MOQ must not raise an old order silently.
                this.orderQuantity = Math.max(0, Number(initial.order_quantity || 0));
            }

            const requestedShipping = String(initial.shipping_method || '');
            if ((config.shipping_methods || []).some(method => String(method.id) === requestedShipping)) {
                this.shippingMethod = requestedShipping;
            }

            this.rosterEnabled = Boolean(initial.roster_enabled);
            this.rosterSameForAll = Boolean(initial.roster_same_for_all);
            this.rosterSharedValues = {
                ...this.blankRosterValues(),
                ...(initial.roster?.[0]?.values || {}),
            };
            this.rosterSectionShared = { ...(initial.roster_section_same_for_all || {}) };
            this.sampleRequested = Boolean(config.sample?.available && initial.sample_requested);
            this.rosterRows = Array.isArray(initial.roster)
                ? initial.roster.map(row => ({
                    ...row,
                    values: { ...this.blankRosterValues(), ...(row?.values || {}) },
                }))
                : [];
            const help = initial.artwork_help || {};
            this.artworkMode = help.mode === 'help' ? 'help' : 'upload';
            this.artworkHelpNotes = String(help.notes || '');
            this.artworkHelpColor = help.pantone?.id ?? null;
            this.artworkHelpStyle = help.style?.id ?? null;
            this.artworkFiles = Array.isArray(initial.artwork_files)
                ? initial.artwork_files
                    .filter(file => file && file.path)
                    .map(file => ({
                        key: String(file.key || `existing:${++this.artworkSequence}`),
                        path: String(file.path),
                        name: String(file.name || 'Artwork file'),
                        size: Math.max(0, Number(file.size || 0)),
                        sizeLabel: String(file.sizeLabel || this.formatFileSize(file.size)),
                        existing: true,
                        purpose: file.purpose === 'reference' ? 'reference' : 'artwork',
                        gallery_design_id: file.gallery_design_id || null,
                        rawFile: null,
                        extension: String(file.extension || this.fileExtension(file.name)),
                        previewable: Boolean(file.previewable ?? this.isArtworkImage(file.name)),
                        url: String(file.url || ''),
                        previewUrl: null,
                    }))
                : [];
        }

        this.syncRosterRows();
        this.sync();
    },

    money(value) {
        if (config.currency_symbol) return config.currency_symbol + new Intl.NumberFormat('en-US', {
            minimumFractionDigits: 2, maximumFractionDigits: 2,
        }).format(Number(value || 0));
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: config.currency || 'GBP',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(Number(value || 0));
    },

    markGalleryImageReady(index, event) {
        this.galleryImageState[index] = 'ready';
        event?.currentTarget?.closest('.np-product-gallery-slide')?.classList.add('is-loaded');
    },

    markGalleryImageError(index) {
        this.galleryImageState[index] = 'error';
    },

    selectGalleryImage(index) {
        const gallery = Array.isArray(config.gallery) ? config.gallery : [];
        const nextIndex = Number(index);

        if (!Number.isInteger(nextIndex) || nextIndex < 0 || nextIndex >= gallery.length || nextIndex === this.galleryIndex) {
            return;
        }

        const token = ++this.gallerySelectionToken;
        const target = gallery[nextIndex];
        const activate = () => {
            if (token !== this.gallerySelectionToken) return;
            this.galleryIndex = nextIndex;
        };

        if (this.galleryImageState[nextIndex] === 'ready' || !target?.url) {
            requestAnimationFrame(activate);
            return;
        }

        const preloader = new Image();
        preloader.decoding = 'async';
        preloader.onload = () => {
            this.galleryImageState[nextIndex] = 'ready';
            requestAnimationFrame(activate);
        };
        preloader.onerror = () => {
            this.galleryImageState[nextIndex] = 'error';
            requestAnimationFrame(activate);
        };
        preloader.src = target.url;
    },

    currentImage() {
        return config.gallery?.[this.galleryIndex] || config.gallery?.[0] || { url: '', alt: config.title || '' };
    },

    optionValue(group, id) {
        return (group.values || []).find(value => String(value.id) === String(id));
    },

    notifyCustomization(title, message, key, type = 'success') {
        window.showStorefrontToast?.({
            type,
            title,
            message,
            key,
            duration: 3000,
        });
    },

    choose(group, id) {
        if ((group.display_mode || 'customer') !== 'customer') return;

        const previous = this.selections[group.id];
        this.selections[group.id] = id;
        this.sync();

        if (id && previous !== id) {
            const value = this.optionValue(group, id);
            this.notifyCustomization(
                'Added',
                `${group.label}: ${value?.label || id} has been added to your product.`,
                `option:${group.id}`,
            );
        }
    },

    chooseSelect(group, id) {
        if ((group.display_mode || 'customer') !== 'customer') return;

        this.selections[group.id] = id;
        this.sync();

        if (id) {
            const value = this.optionValue(group, id);
            this.notifyCustomization(
                'Added',
                `${group.label}: ${value?.label || id} has been added to your product.`,
                `option:${group.id}`,
            );
        }
    },

    toggle(group, id) {
        if ((group.display_mode || 'customer') !== 'customer') return;
        const values = [...(this.multiSelections[group.id] || [])];
        const index = values.indexOf(id);
        const maximum = Math.max(1, Number(group.maximum_selections || (group.values || []).length || 1));
        const value = this.optionValue(group, id);

        if (index >= 0) {
            values.splice(index, 1);
            this.notifyCustomization(
                'Removed',
                `${group.label}: ${value?.label || id} has been removed from your product.`,
                `option:${group.id}:${id}`,
                'info',
            );
        } else if (values.length < maximum) {
            values.push(id);
            this.notifyCustomization(
                'Added',
                `${group.label}: ${value?.label || id} has been added to your product.`,
                `option:${group.id}:${id}`,
            );
        } else {
            this.notifyCustomization(
                'Selection limit',
                `You can select up to ${maximum} option${maximum === 1 ? '' : 's'} for ${group.label}.`,
                `option-limit:${group.id}`,
                'warning',
            );
        }

        this.multiSelections[group.id] = values;
        this.sync();
    },

    minimumQuantity() {
        return Math.max(1, Number(config.minimum_quantity) || 1);
    },

    maximumQuantity() {
        return Math.max(0, Number(config.maximum_quantity ?? 999));
    },

    quantityValue(key) {
        return Number((key === null ? this.orderQuantity : this.quantities[key]) || 0);
    },

    commitQuantity(key, amount) {
        // Native spinners emit change after input; avoid repeating all totals
        // and roster work when the final change is already committed.
        if (Number(amount) === this.quantityValue(key)) return this.quantityValue(key);
        if (key === null) this.setOrderQuantity(amount);
        else if (Object.hasOwn(this.quantities, key)) this.changeQuantity(key, amount);
        return this.quantityValue(key);
    },

    rememberQuantityPointer(event) {
        const field = event.currentTarget;
        const rect = field.getBoundingClientRect();
        field.dataset.quantityBeforeInput = field.value;
        // The native spin area is not exposed as a DOM node. Record pointer
        // presses at its end so engines emitting InputEvent can also step.
        const nearEnd = event.clientX >= rect.right - 24 || event.clientX <= rect.left + 24 && getComputedStyle(field).direction === 'rtl';
        field.dataset.quantitySpinPointer = event.button === 0 && nearEnd ? '1' : '';
    },

    nativeQuantityInput(key, event) {
        const field = event.currentTarget;
        const before = Number(field.dataset.quantityBeforeInput ?? this.quantityValue(key));
        const entered = Number(field.value);
        delete field.dataset.quantityBeforeInput;
        // Browsers emit a plain input Event for native spinner steps; typing
        // and paste usually carry inputType. Preserve unfinished manual edits.
        // A pointer in the native spin area also covers InputEvent-based engines.
        if (event.inputType && !(field.dataset.quantitySpinPointer === '1'
            && ['insertText', 'insertReplacementText'].includes(event.inputType)
            && Math.abs(entered - before) === 1)) return;
        if (!Number.isFinite(before) || !Number.isFinite(entered) || entered === before) return;
        this.stepQuantity(key, entered > before ? 1 : -1, before);
        field.value = this.quantityValue(key);
    },

    stepQuantity(key, direction, fieldValue = this.quantityValue(key)) {
        if ((direction !== 1 && direction !== -1)
            || (key !== null && !Object.hasOwn(this.quantities, key))) return;
        const minimum = this.minimumQuantity();
        const maximum = this.maximumQuantity();
        if (maximum < minimum) return;
        const saved = this.quantityValue(key);
        const current = Math.max(0, Math.min(maximum, Math.trunc(Number(fieldValue) || 0)));
        const otherSizes = Math.max(0, this.totalQuantity() - saved);
        // MOQ belongs to the whole product: start the first size at MOQ, but
        // leave the other sizes free to take single pieces in a mixed order.
        const first = current === 0 && otherSizes === 0;
        const last = current === minimum && otherSizes === 0;
        const next = direction > 0
            ? (first ? minimum : Math.min(current + 1, Math.max(current, maximum - otherSizes)))
            : (last ? 0 : Math.max(0, current - 1));
        if (next !== saved) this.commitQuantity(key, next);
    },

    changeQuantity(key, amount) {
        const maximum = this.maximumQuantity();
        const previous = Number(this.quantities[key] || 0);
        const next = Math.max(0, Math.min(maximum, Math.trunc(Number(amount) || 0)));
        this.quantities[key] = next;
        this.syncRosterRows();
        this.sync();

        if (next !== previous) {
            const meta = this.sizeMeta(key);
            const sizeLabel = meta?.sizeLabel || key;
            const groupLabel = meta?.groupLabel ? `${meta.groupLabel} ` : '';

            if (next > 0) {
                this.notifyCustomization(
                    'Added',
                    `${groupLabel}${sizeLabel} quantity has been set to ${next}.`,
                    `quantity:${key}`,
                );
            } else {
                this.notifyCustomization(
                    'Removed',
                    `${groupLabel}${sizeLabel} has been removed from your product.`,
                    `quantity:${key}`,
                    'info',
                );
            }
        }
    },

    setOrderQuantity(amount) {
        const maximum = this.maximumQuantity();
        const previous = Number(this.orderQuantity || 0);
        const entered = Math.trunc(Number(amount) || 0);
        const next = maximum < this.minimumQuantity() || entered <= 0 ? 0
            : Math.max(this.minimumQuantity(), Math.min(maximum, entered));
        this.orderQuantity = next;
        this.syncRosterRows();
        this.sync();

        if (next !== previous) {
            this.notifyCustomization(
                'Updated',
                `Order quantity has been set to ${next}.`,
                'order-quantity',
                'info',
            );
        }
    },

    totalQuantity() {
        if (!(config.size_groups || []).length) {
            return Math.max(0, Number(this.orderQuantity || 0));
        }

        return Object.values(this.quantities).reduce((sum, value) => sum + Number(value || 0), 0);
    },

    effectiveProductionQuantity() {
        return Math.max(this.totalQuantity(), Number(config.minimum_quantity || 1));
    },

    productionOptionsForQuantity(quantity = this.effectiveProductionQuantity()) {
        return (config.production_speeds || []).filter(speed => {
            const minimum = Number(speed.minimum_quantity || 1);
            const maximum = speed.maximum_quantity === null || speed.maximum_quantity === '' || speed.maximum_quantity === undefined
                ? null
                : Number(speed.maximum_quantity);
            return quantity >= minimum && (maximum === null || quantity <= maximum);
        });
    },

    currentProductionOptions() {
        return this.productionOptionsForQuantity();
    },

    // Production is chosen by the backend's quantity-matched rule order.
    // Show the same first matching rule for timing and pricing estimates.
    currentProductionSpeed() {
        return this.productionOptionsForQuantity()[0] || null;
    },

    productionTimeLabel(option) {
        const customTime = String(option?.production_time || '').trim();
        const minimum = Math.max(0, Number(option?.minimum_days || 0));
        const maximum = Math.max(minimum, Number(option?.maximum_days ?? minimum));
        if (customTime && minimum === 0 && maximum === 0) return customTime;
        if (minimum === 0 && maximum === 0) return 'To be confirmed';
        return minimum === maximum
            ? `${minimum} ${minimum === 1 ? 'working day' : 'working days'}`
            : `${minimum}-${maximum} working days`;
    },

    dayRangeLabel(minimum = 0, maximum = 0, unit = 'days') {
        const min = Math.max(0, Number(minimum || 0));
        const max = Math.max(min, Number(maximum ?? min));
        if (min === 0 && max === 0) return 'To be confirmed';
        const suffix = unit ? ` ${unit}` : '';
        return min === max ? `${min}${suffix}` : `${min}–${max}${suffix}`;
    },

    productionDaysOnlyLabel(option = null) {
        const selected = option || this.currentProductionSpeed();
        const customTime = String(selected?.production_time || '').trim();
        const minimum = Math.max(0, Number(selected?.minimum_days || 0));
        const maximum = Math.max(minimum, Number(selected?.maximum_days ?? minimum));
        if (customTime && minimum === 0 && maximum === 0) return customTime;
        return this.dayRangeLabel(minimum, maximum, 'working days');
    },

    shippingDaysOnlyLabel(method = null) {
        const selected = method || (config.shipping_methods || []).find(item => item.id === this.shippingMethod);
        return this.dayRangeLabel(selected?.minimum_days, selected?.maximum_days, 'working days');
    },

    totalDeliveryDaysLabel(method = null) {
        const speed = this.currentProductionSpeed();
        const shipping = method || (config.shipping_methods || []).find(item => item.id === this.shippingMethod);
        const productionMin = Math.max(0, Number(speed?.minimum_days || 0));
        const productionMax = Math.max(productionMin, Number(speed?.maximum_days ?? productionMin));
        const shippingMin = Math.max(0, Number(shipping?.minimum_days || 0));
        const shippingMax = Math.max(shippingMin, Number(shipping?.maximum_days ?? shippingMin));

        if ((productionMin + productionMax + shippingMin + shippingMax) === 0) {
            return 'To be confirmed';
        }

        return this.dayRangeLabel(productionMin + shippingMin, productionMax + shippingMax, 'days');
    },

    hasFabricPriceTableData(table) {
        return Boolean(table && (
            (Array.isArray(table.rows) && table.rows.length)
            || (Array.isArray(table.price_tiers) && table.price_tiers.length)
        ));
    },

    normalizeFabricPriceIdentity(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/^master:/, '')
            .replace(/^code:/, '')
            .replace(/\b(\d+(?:\.\d+)?)\s*g(?:sm)?\b/g, '$1gsm')
            .replace(/\b(\d+(?:\.\d+)?)\s*(?:grams?|grammes?)\s*(?:per\s*(?:square\s*)?(?:meter|metre|m2))?\b/g, '$1gsm')
            .replace(/^fabric\s+option(?:\s+\d+)?\s*:\s*/, '')
            .replace(/\s*\(\s*fabric\s+code\s*:[^)]+\)\s*/g, '')
            .replace(/\b100\s*%\s*polyester\b/g, ' ')
            .replace(/\b(?:fabric|material|price|pricing|table|code)\b/g, ' ')
            .replace(/[^a-z0-9]+/g, '');
    },

    isFabricPriceHeader(header) {
        const text = String(header || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
        return /^(?:(?:fabric|material)(?: (?:name|type|code|label|option|selection|description))?|fabric material|material fabric|(?:price|pricing) table(?: (?:name|label))?)$/.test(text);
    },

    fabricPriceCellMatchesValue(cell, value) {
        const cellIdentity = this.normalizeFabricPriceIdentity(cell);
        if (!cellIdentity || !/[a-z]/.test(cellIdentity)) return false;

        const identities = [value?.id, value?.code, value?.label]
            .map(candidate => this.normalizeFabricPriceIdentity(candidate))
            .filter(candidate => candidate.length >= 2);

        return identities.includes(cellIdentity);
    },

    derivedFabricPriceTableFromDefault(value) {
        const source = config.price_table || {};
        const headers = Array.isArray(source.headers) ? source.headers.slice() : [];
        const rows = Array.isArray(source.rows) ? source.rows.filter(Array.isArray) : [];
        if (!value || headers.length < 2 || !rows.length) return null;

        let fabricColumn = -1;
        let bestMatches = 0;
        // Only a declared fabric/material column can split a legacy table.
        // Never infer a fabric from numeric prices, duties or quantity cells.
        headers.forEach((header, columnIndex) => {
            if (!this.isFabricPriceHeader(header)) return;
            const matches = rows.reduce((count, row) => count + (this.fabricPriceCellMatchesValue(row?.[columnIndex], value) ? 1 : 0), 0);
            if (matches > bestMatches) {
                bestMatches = matches;
                fabricColumn = columnIndex;
            }
        });

        if (fabricColumn < 0 || bestMatches <= 0) return null;

        const filteredRows = rows.filter(row => this.fabricPriceCellMatchesValue(row?.[fabricColumn], value));
        if (!filteredRows.length) return null;

        const quantityColumn = headers.findIndex(header => /\b(qty|quantity)\b/.test(this.normalizePriceText(header)));
        let productPriceColumn = headers.findIndex((header, index) => {
            if (index === fabricColumn) return false;
            const text = this.normalizePriceText(header);
            return !this.isShippingPriceHeader(header) && (
                /\b(product|unit|item) price\b/.test(text)
                || /\bprice (product|unit|item)\b/.test(text)
                || text === 'unit price'
            );
        });

        if (productPriceColumn < 0) {
            const highlighted = Number(source.highlight_column);
            if (Number.isInteger(highlighted) && highlighted >= 0 && highlighted < headers.length && highlighted !== fabricColumn) {
                productPriceColumn = highlighted;
            }
        }

        const outputHeaders = headers.filter((_, index) => index !== fabricColumn);
        const outputRows = filteredRows.map(row => row.filter((_, index) => index !== fabricColumn));
        const outputPriceColumn = productPriceColumn < 0
            ? -1
            : productPriceColumn - (productPriceColumn > fabricColumn ? 1 : 0);
        const outputQuantityColumn = quantityColumn < 0
            ? 0
            : quantityColumn - (quantityColumn > fabricColumn ? 1 : 0);

        const priceTiers = outputPriceColumn < 0 ? [] : outputRows.map((row) => {
            const label = String(row?.[outputQuantityColumn] ?? '').trim();
            const range = this.parseQuantityRangeFromLabel(label);
            const unit = this.parseDisplayMoney(row?.[outputPriceColumn]);
            if (!Number.isFinite(range.min) || !Number.isFinite(unit)) return null;
            return {
                label,
                min: range.min,
                max: range.max,
                unit,
                compare_at: null,
                savings_label: null,
            };
        }).filter(Boolean);

        const identity = this.normalizeFabricPriceIdentity(value.id || value.code || value.label) || 'selected';

        if (!priceTiers.length) return null;

        return {
            key: `derived:${identity}`,
            fabric_code: value.id || value.code || null,
            label: value.label || value.id || 'Selected fabric',
            headers: outputHeaders,
            rows: outputRows,
            highlight_column: outputPriceColumn >= 0 ? outputPriceColumn : Number(source.highlight_column || 1),
            note: source.note || null,
            price_tiers: priceTiers,
            derived_from_default: true,
        };
    },

    fabricPriceTableForValue(value) {
        if (!value) return null;
        if (this.hasFabricPriceTableData(value.fabric_price_table)) return value.fabric_price_table;

        const identities = [value.id, value.code, value.label]
            .map(candidate => this.normalizeFabricPriceIdentity(candidate))
            .filter(Boolean);

        if (!identities.length) return null;

        const configuredTable = (config.fabric_price_tables || []).find((table) => {
            if (!this.hasFabricPriceTableData(table)) return false;
            const tableIdentities = [table.key, table.fabric_code, table.label]
                .map(candidate => this.normalizeFabricPriceIdentity(candidate))
                .filter(Boolean);
            return tableIdentities.some(candidate => identities.includes(candidate));
        });

        return configuredTable || this.derivedFabricPriceTableFromDefault(value);
    },

    selectedFabricPriceValue() {
        for (const group of (config.option_groups || [])) {
            if ((group.display_mode || 'customer') === 'hidden') continue;

            if (['image', 'swatch', 'buttons', 'select'].includes(group.type)) {
                const value = this.optionValue(group, this.selections[group.id]);
                const table = this.fabricPriceTableForValue(value);
                if (table) return { ...value, fabric_price_table: table };
            }

            if (group.type === 'checkbox') {
                for (const id of (this.multiSelections[group.id] || [])) {
                    const value = this.optionValue(group, id);
                    const table = this.fabricPriceTableForValue(value);
                    if (table) return { ...value, fabric_price_table: table };
                }
            }
        }

        return null;
    },

    selectedFabricPriceTable() {
        return this.selectedFabricPriceValue()?.fabric_price_table || null;
    },

    activePriceTable() {
        const fabricTable = this.selectedFabricPriceTable();
        if (fabricTable) {
            return {
                ...fabricTable,
                note: fabricTable.note || config.price_table?.note || '',
            };
        }
        return {
            ...(config.price_table || {}),
            price_tiers: config.price_table?.price_tiers || config.price_tiers || [],
        };
    },

    activePriceTiers() {
        return this.activePriceTable()?.price_tiers || config.price_tiers || [];
    },

    normalizePriceText(value) {
        return String(value || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    },

    parseDisplayMoney(value) {
        const text = String(value ?? '').trim();
        if (!text) return null;
        if (/^(free|included)$/i.test(text)) return 0;
        const match = text.match(/-?\d[\d,]*(?:\.\d+)?/);
        return match ? Number(match[0].replace(/,/g, '')) : null;
    },

    parseQuantityRangeFromLabel(value) {
        let text = String(value ?? '')
            .replace(/[\u2013\u2014\u2212]/g, '-')
            .replace(/,/g, '')
            .replace(/\b(pcs?|pieces?|units?|qty|quantity|pairs?|sets?|items?|products?|garments?|shirts?|jerseys?|kits?)\b\.?/gi, '')
            .replace(/\s+/g, ' ')
            .trim()
            .replace(/^[\s:~-]+|[\s:~-]+$/g, '');

        if (!text) return { min: null, max: null };

        let match = text.match(/^(\d+)\s*(?:-|to)\s*(\d+)$/i);
        if (match) return { min: Number(match[1]), max: Number(match[2]) };

        match = text.match(/^(?:more\s+than|greater\s+than|over|above|>)\s*(\d+)$/i);
        if (match) return { min: Number(match[1]) + 1, max: null };

        match = text.match(/^(?:up\s*to|upto|max(?:imum)?|<=|=<|≤)\s*(\d+)$/i);
        if (match) return { min: 1, max: Number(match[1]) };

        match = text.match(/^(?:at\s+least|min(?:imum)?|>=|=>|≥)?\s*(\d+)\s*(?:\+|plus|and\s+(?:above|up)|or\s+more|or\s+above)?$/i);
        if (match) return { min: Number(match[1]), max: null };

        return { min: null, max: null };
    },

    priceTableRanges(table = this.activePriceTable()) {
        const rows = (table?.rows || []).filter(Array.isArray);
        const tiers = table?.price_tiers || [];
        const ranges = rows.map((row, index) => {
            const tier = tiers[index] || {};
            let min = tier.min ?? tier.minimum_quantity ?? null;
            let max = tier.max ?? tier.maximum_quantity ?? null;

            min = min === '' || min === null || min === undefined ? null : Number(min);
            max = max === '' || max === null || max === undefined ? null : Number(max);

            if (!Number.isFinite(min) || min < 1) {
                const parsed = this.parseQuantityRangeFromLabel(row?.[0]);
                min = parsed.min;
                max = parsed.max;
            }

            return { min, max };
        });

        ranges.forEach((range, index) => {
            if (!Number.isFinite(range.min)) return;
            const next = ranges.slice(index + 1).find(item => Number.isFinite(item.min) && item.min > range.min);
            if (next && (!Number.isFinite(range.max) || range.max <= range.min)) range.max = next.min - 1;
            if (!next && Number.isFinite(range.max) && range.max <= range.min) range.max = null;
        });

        return ranges;
    },

    priceTableRowIndexForQuantity(table = this.activePriceTable(), quantity = this.effectiveProductionQuantity()) {
        const ranges = this.priceTableRanges(table);
        const qty = Math.max(1, Number(quantity || 1));
        let fallback = -1;

        for (let index = 0; index < ranges.length; index += 1) {
            const range = ranges[index];
            if (!Number.isFinite(range.min)) continue;
            if (qty >= range.min && (!Number.isFinite(range.max) || qty <= range.max)) return index;
            if (qty >= range.min) fallback = index;
        }

        return fallback >= 0 ? fallback : (ranges.length ? 0 : -1);
    },

    shippingMethodCategory(method) {
        const text = this.normalizePriceText(`${method?.label || ''} ${method?.id || ''}`);
        if (/\b(remote|rural|outlying)\b/.test(text)) return 'remote';
        // Rush/event-review methods must not borrow urgent/express pricing unless
        // the price table has a dedicated Rush column. They should show Contact us.
        if (/\b(urgent|express|expedited|emergency|priority|fast|rapid)\b/.test(text)) return 'urgent';
        if (/\b(standard|normal|regular|economy|basic|default)\b/.test(text)) return 'standard';
        return null;
    },

    shippingHeaderMatchesCategory(header, category) {
        if (category === 'remote') return /\b(remote|rural|outlying)\b/.test(header);
        if (category === 'urgent') return /\b(urgent|express|expedited|emergency|priority|fast|rapid)\b/.test(header);
        if (category === 'standard') return /\b(standard|normal|regular|economy|basic|default)\b/.test(header);
        return false;
    },

    isShippingPriceHeader(header) {
        const text = this.normalizePriceText(header);
        if (!text) return false;
        if (/\b(total est|total cost|cost per|cost piece|price per|product price)\b/.test(text)) return false;
        return /\b(shipping|shipment|delivery|freight|surcharge)\b/.test(text);
    },

    shippingColumnIndex(method, table = this.activePriceTable()) {
        const headers = table?.headers || [];
        const category = this.shippingMethodCategory(method);
        const methodWords = this.normalizePriceText(`${method?.label || ''} ${method?.id || ''}`)
            .split(' ')
            .filter(word => word.length >= 3 && !['shipping', 'shipment', 'delivery', 'freight', 'surcharge', 'method', 'service', 'option', 'est', 'estimated', 'and', 'the'].includes(word));
        const columns = headers
            .map((header, index) => ({ index, header: this.normalizePriceText(header) }))
            .filter(item => item.index > 0 && this.isShippingPriceHeader(item.header));

        for (const column of columns) {
            const headerCategory = this.shippingMethodCategory({label: column.header});
            if (category && headerCategory && category !== headerCategory) continue;
            const matchedWords = methodWords.filter(word => (` ${column.header} `).includes(` ${word} `));
            if (matchedWords.length && (matchedWords.length === methodWords.length || column.header.includes(' shipping') || column.header.includes(' shipment') || column.header.includes(' delivery'))) {
                return column.index;
            }
        }

        if (category) {
            const categorized = columns.find(column => this.shippingHeaderMatchesCategory(column.header, category));
            if (categorized) return categorized.index;

            if (category === 'standard') {
                const generic = columns.filter(column => !this.shippingHeaderMatchesCategory(column.header, 'urgent') && !this.shippingHeaderMatchesCategory(column.header, 'remote'));
                if (generic.length === 1) return generic[0].index;
            }
        }

        if (columns.length === 1 && category === 'standard') {
            const only = columns[0];
            if (!this.shippingHeaderMatchesCategory(only.header, 'urgent') && !this.shippingHeaderMatchesCategory(only.header, 'remote')) {
                return only.index;
            }
        }
        return null;
    },

    shippingUsesPriceTable(method) {
        return method?.price_source === 'price_table'
            || method?.charge_type === 'price_table'
            || method?.requires_price_table === true;
    },

    shippingTableRate(method) {
        if (!method) return null;

        const quantity = this.totalQuantity();
        if (quantity <= 0) return null;

        const table = this.activePriceTable();
        const column = this.shippingColumnIndex(method, table);
        const rowIndex = this.priceTableRowIndexForQuantity(table, quantity);
        const row = rowIndex >= 0 ? (table?.rows || [])[rowIndex] : null;
        if (column === null || !row) return null;
        const rate = this.parseDisplayMoney(row[column]);
        // Match the server's cent-rounded selected shipping table rate before
        // applying the quantity. Preserve known zero, not an absent quote.
        return rate === null || !Number.isFinite(rate) ? null : Math.max(0, Number(rate.toLocaleString('en-US', {
            useGrouping: false, minimumFractionDigits: 2, maximumFractionDigits: 2,
        })));
    },

    shippingPricing(method = (config.shipping_methods || []).find(item => String(item.id) === String(this.shippingMethod))) {
        const empty = {basePerUnit: 0, fixed: 0, extraPerUnit: 0, known: false, unitBased: false};
        if (!method || this.totalQuantity() <= 0 || (this.reviewProductRateAvailable && !this.reviewProductRateAvailable())) return empty;
        const nonnegative = value => Math.max(0, Number(value) || 0);
        const tableRate = this.shippingTableRate(method);
        const known = !method.is_quote_based;
        if (tableRate !== null) {
            // The selected tier's shipping cell is a rate for each piece.
            // Keep explicit per-piece shipping extras separate in the review.
            return {basePerUnit: tableRate, fixed: 0,
                extraPerUnit: nonnegative(method.extra_charge_per_piece ?? method.price_delta ?? 0), known, unitBased: true};
        }
        if (this.shippingUsesPriceTable(method)) return empty;
        if (method.charge_type === 'master_method') {
            const base = nonnegative(method.base_price ?? method.price_delta ?? 0);
            const perItem = nonnegative(method.per_item_price);
            return {basePerUnit: perItem, fixed: Math.max(0, base - perItem), extraPerUnit: 0, known, unitBased: perItem > 0};
        }
        const amount = nonnegative(method.price_delta);
        if (method.charge_type === 'fixed_order') return {...empty, fixed: amount, known};
        return {...empty, basePerUnit: method.charge_type === 'included' ? 0 : amount, known, unitBased: method.charge_type !== 'included'};
    },

    tierPrice() {
        const quantity = Math.max(this.totalQuantity(), Number(config.minimum_quantity || 1));
        const table = this.activePriceTable();
        const rowIndex = this.priceTableRowIndexForQuantity(table, quantity);
        const tier = rowIndex >= 0 ? (this.activePriceTiers()[rowIndex] || null) : null;

        if (tier && tier.unit !== null && tier.unit !== undefined && tier.unit !== '') {
            return Number(tier.unit || 0);
        }

        const fallbackTier = (config.price_tiers || []).find(item => quantity >= Number(item.min)
            && (item.max === null || item.max === '' || quantity <= Number(item.max)));
        return Number(fallbackTier?.unit ?? config.base_price ?? 0);
    },

    applyPricedValue(breakdown, value) {
        if (!value) return;
        const amount = Number(value.price_delta || 0);
        const chargeType = value.charge_type || 'per_unit';

        if (chargeType === 'fixed_order') breakdown.fixed += amount;
        else if (chargeType !== 'included') breakdown.perUnit += amount;
    },

    // The optional observer exposes the exact adjustments that this calculator applies.
    // It never changes a charge, and the cart still validates/reprices the submission.
    priceAdjustments(onProductCharge = null) {
        const breakdown = { perUnit: 0, fixed: 0, sizeTotal: 0, shippingPerUnit: 0, shippingFixed: 0 };

        const observe = typeof onProductCharge === 'function';
        const pieces = observe ? this.totalQuantity() : 0;
        const applySelected = (group, value) => {
            const unitBefore = breakdown.perUnit;
            const fixedBefore = breakdown.fixed;
            this.applyPricedValue(breakdown, value);
            if (!observe || !value || pieces <= 0) return;
            const fixed = value.charge_type === 'fixed_order';
            const count = fixed ? 1 : pieces;
            const rate = fixed ? breakdown.fixed - fixedBefore : breakdown.perUnit - unitBefore;
            if (!Number.isFinite(rate) || !rate) return;
            onProductCharge({
                key: JSON.stringify(['option', group.id, value.id]),
                label: [group.label || group.id, value.label || value.id].filter(Boolean).join(' – '),
                amount: rate * count, quantity: count, unitAmount: rate, fixed,
            });
        };

        (config.option_groups || []).forEach(group => {
            if ((group.display_mode || 'customer') === 'hidden') return;

            if (group.type === 'checkbox') {
                (this.multiSelections[group.id] || []).forEach(id => applySelected(group, this.optionValue(group, id)));
            } else if (['image', 'swatch', 'buttons', 'select'].includes(group.type)) {
                applySelected(group, this.optionValue(group, this.selections[group.id]));
            }
        });

        if (this.sampleRequested && config.sample?.available) {
            const sampleCharge = Math.max(0, Number(config.sample?.charge || 0));
            breakdown.fixed += sampleCharge;
            if (observe && pieces > 0 && sampleCharge > 0) onProductCharge({
                key: JSON.stringify(['sample']), label: 'Sample request', amount: sampleCharge,
                quantity: 1, unitAmount: sampleCharge, fixed: true,
            });
        }

        const speed = this.currentProductionSpeed();
        breakdown.perUnit += Number(speed?.price_delta || 0);

        const shipping = this.shippingPricing();
        const shippingPerUnit = shipping.basePerUnit + shipping.extraPerUnit;
        breakdown.fixed += shipping.fixed;
        breakdown.shippingFixed += shipping.fixed;
        breakdown.perUnit += shippingPerUnit;
        breakdown.shippingPerUnit += shippingPerUnit;

        (config.size_groups || []).forEach(group => {
            (group.sizes || []).forEach(size => {
                const quantity = Math.max(0, Number(this.quantities[`${group.id}:${size.code}`] || 0));
                const rate = Math.max(0, Number(size.price_delta || 0));
                breakdown.sizeTotal += quantity * rate;
                if (observe && quantity > 0 && rate > 0) onProductCharge({
                    key: JSON.stringify(['size', group.id, size.code]),
                    label: [group.label || 'Size', size.label || size.code].filter(Boolean).join(' – '),
                    amount: quantity * rate, quantity, unitAmount: rate, fixed: false,
                });
            });
        });

        return breakdown;
    },

    reviewProductChargeLines() {
        const lines = [];
        this.priceAdjustments(line => lines.push(line));
        return lines;
    },

    optionSurcharge() {
        const quantity = this.totalQuantity();
        const breakdown = this.priceAdjustments();
        return breakdown.perUnit + (quantity > 0 ? (breakdown.fixed + breakdown.sizeTotal) / quantity : 0);
    },

    fixedOrderSurcharge() {
        return this.priceAdjustments().fixed;
    },

    unitPrice() {
        return Math.max(0, this.tierPrice() + this.optionSurcharge());
    },

    sizeUnitPrice() {
        return this.unitPrice();
    },

    totalPrice() {
        const quantity = this.totalQuantity();
        if (quantity <= 0) return 0;
        const breakdown = this.priceAdjustments();
        return Math.max(0, (this.tierPrice() + breakdown.perUnit) * quantity + breakdown.fixed + breakdown.sizeTotal);
    },

    sizeSummary() {
        if (!(config.size_groups || []).length) {
            const quantity = this.totalQuantity();
            return quantity > 0 ? `Quantity: ${quantity}` : '';
        }

        const parts = [];
        (config.size_groups || []).forEach(group => {
            const sizes = (group.sizes || []).map(size => {
                const quantity = Number(this.quantities[`${group.id}:${size.code}`] || 0);
                if (quantity <= 0) return null;
                const extra = Math.max(0, Number(size.price_delta || 0));
                return `${size.label} × ${quantity}${extra > 0 ? ` (+${this.money(extra)} / piece)` : ''}`;
            }).filter(Boolean);
            if (sizes.length) parts.push(`${group.label}: ${sizes.join(', ')}`);
        });
        return parts.join('; ');
    },

    sampleCharge() {
        return config.sample?.available ? Math.max(0, Number(config.sample?.charge || 0)) : 0;
    },

    sampleChargeLabel() {
        const amount = this.sampleCharge();
        return amount > 0 ? `+${this.money(amount)} / order` : 'Included';
    },

    sampleSummary() {
        return this.sampleRequested ? `Requested · ${this.sampleChargeLabel()}` : 'Not requested';
    },

    toggleSample(requested) {
        const next = Boolean(config.sample?.available && requested);
        if (next === this.sampleRequested) return;
        this.sampleRequested = next;
        this.sync();
        this.notifyCustomization(
            next ? 'Added' : 'Removed',
            next ? `Sample request added (${this.sampleChargeLabel()}).` : 'Sample request removed.',
            'sample-request',
            next ? 'success' : 'info',
        );
    },

    selectionSummary() {
        const parts = [];
        (config.option_groups || []).forEach(group => {
            if ((group.display_mode || 'customer') === 'hidden' || group.show_in_summary === false) return;

            if (group.type === 'checkbox') {
                const labels = (this.multiSelections[group.id] || [])
                    .map(id => this.optionValue(group, id)?.label)
                    .filter(Boolean);
                if (labels.length) parts.push(`${group.label}: ${labels.join(', ')}`);
            } else if (['image', 'swatch', 'buttons', 'select'].includes(group.type)) {
                const label = this.optionValue(group, this.selections[group.id])?.label;
                if (label) parts.push(`${group.label}: ${label}`);
            } else if (this.inputs[group.id]) {
                parts.push(`${group.label}: ${this.inputs[group.id]}`);
            }
        });
        if (this.sampleRequested) parts.push('Sample: Requested');
        return parts.join('; ');
    },

    formatFileSize(size) {
        const bytes = Math.max(0, Number(size || 0));
        return bytes >= 1024 * 1024
            ? `${(bytes / (1024 * 1024)).toFixed(2)} MB`
            : `${Math.max(1, Math.round(bytes / 1024))} KB`;
    },

    fileExtension(name) {
        const parts = String(name || '').toLowerCase().split('.');
        return parts.length > 1 ? parts.pop() : '';
    },

    isArtworkImage(name) {
        return ['png', 'jpg', 'jpeg', 'webp', 'svg'].includes(this.fileExtension(name));
    },

    artworkExtension(file) {
        return String(file?.extension || this.fileExtension(file?.name) || 'FILE').toUpperCase();
    },

    artworkFileUrl(file) {
        return String(file?.previewUrl || file?.url || '');
    },

    artworkCanPreview(file) {
        return Boolean((file?.previewable || this.isArtworkImage(file?.name)) && this.artworkFileUrl(file));
    },

    artworkCanOpen(file) {
        const extension = String(file?.extension || this.fileExtension(file?.name));
        return Boolean(this.artworkFileUrl(file) && extension !== 'svg');
    },

    artworkLabel() {
        if (this.artworkMode === 'help') return 'Design assistance requested';
        if (!config.artwork_upload?.enabled) return 'Not requested';
        const count = this.artworkFiles.filter(file => file.purpose !== 'reference').length;
        if (!count) return config.artwork_upload?.required ? 'Artwork required' : 'No artwork selected';
        return `${count} artwork file${count === 1 ? '' : 's'} selected`;
    },

    retainedArtworkJson() {
        return JSON.stringify(this.artworkFiles
            .filter(file => file.existing && file.path)
            .map(file => file.path));
    },

    dropArtworkFiles(event, purpose = 'artwork') {
        const input = purpose === 'reference' ? this.$refs.referenceInput : this.$refs.artworkInput;
        if (!input || typeof DataTransfer === 'undefined') return;
        const transfer = new DataTransfer();
        Array.from(event.dataTransfer?.files || []).forEach(file => transfer.items.add(file));
        if (!transfer.files.length) return;
        input.files = transfer.files;
        this.handleArtworkFiles({ target: input }, purpose);
    },

    handleArtworkFiles(event, purpose = 'artwork') {
        const files = Array.from(event.target.files || []);
        const reference = purpose === 'reference';
        const current = [...this.artworkFiles];
        const maximumFiles = Math.max(1, Math.min(12, Number(config.artwork_upload?.max_files || 5)));
        const maximumBytes = (reference ? 10 : Math.max(1, Math.min(25, Number(config.artwork_upload?.max_file_size_mb || 15)))) * 1024 * 1024;
        const allowed = reference ? ['png', 'jpg', 'jpeg', 'webp'] :
            (config.artwork_upload?.accepted_types || ['pdf', 'svg', 'png', 'jpg', 'jpeg', 'webp'])
                .map(type => String(type).toLowerCase().replace(/^\./, ''));
        const invalid = files.find(file => !allowed.includes(this.fileExtension(file.name)) || file.size > maximumBytes);
        const totalLimit = reference && this.artworkMode === 'help' ? this.referenceFileLimit() : Number(config.artwork_file_limit || 12);
        if (current.length + files.length > totalLimit ||
            (!reference && current.filter(file => file.purpose !== 'reference').length + files.length > maximumFiles) || invalid) {
            if (typeof DataTransfer !== 'undefined') {
                const transfer = new DataTransfer();
                current.filter(file => !file.existing && file.purpose === purpose && file.rawFile).forEach(file => {
                    transfer.items.add(window.Alpine?.raw ? window.Alpine.raw(file.rawFile) : file.rawFile);
                });
                event.target.files = transfer.files;
            } else {
                event.target.value = '';
                this.artworkFiles = current.filter(file => file.existing || file.purpose !== purpose);
            }
            window.alert(reference ? `Choose up to ${this.referenceFileLimit()} PNG, JPEG or WebP reference files, each no larger than 10 MB (${totalLimit} files total).` :
                `Choose no more than ${maximumFiles} approved artwork files, each no larger than ${config.artwork_upload?.max_file_size_mb || 15} MB (12 files total).`);
            return;
        }
        const selectedFiles = files.map(file => ({
            key: `new:${++this.artworkSequence}:${file.name}:${file.size}:${file.lastModified}`,
            path: null,
            name: String(file.name || '').slice(0, 255),
            size: Number(file.size || 0),
            sizeLabel: this.formatFileSize(file.size),
            existing: false,
            purpose,
            rawFile: file,
            extension: this.fileExtension(file.name),
            previewable: this.isArtworkImage(file.name),
            url: null,
            previewUrl: typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function' ? URL.createObjectURL(file) : null,
        }));
        if (typeof DataTransfer !== 'undefined') {
            const transfer = new DataTransfer();
            current.filter(file => !file.existing && file.purpose === purpose && file.rawFile).forEach(file => {
                transfer.items.add(window.Alpine?.raw ? window.Alpine.raw(file.rawFile) : file.rawFile);
            });
            files.forEach(file => transfer.items.add(file));
            event.target.files = transfer.files;
            this.artworkFiles = [...current, ...selectedFiles];
        } else {
            // Without a transferable FileList the browser can submit only its latest selection.
            this.artworkFiles = [...current.filter(file => file.existing || file.purpose !== purpose), ...selectedFiles];
        }
        this.sync();
        if (selectedFiles.length) this.notifyCustomization('Added', `${selectedFiles.length} ${reference ? 'reference image' : 'artwork file'}(s) selected.`, 'artwork-files');
    },

    removeArtworkFile(index) {
        const target = this.artworkFiles[index];
        if (!target) return;
        this.artworkFiles.splice(index, 1);
        if (target.previewUrl && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
            URL.revokeObjectURL(target.previewUrl);
        }
        if (!target.existing) {
            const input = target.purpose === 'reference' ? this.$refs.referenceInput : this.$refs.artworkInput;
            if (input && typeof DataTransfer !== 'undefined') {
                const transfer = new DataTransfer();
                this.artworkFiles.filter(file => !file.existing && file.purpose === target.purpose && file.rawFile).forEach(file => {
                    transfer.items.add(window.Alpine?.raw ? window.Alpine.raw(file.rawFile) : file.rawFile);
                });
                input.files = transfer.files;
            } else if (input) {
                input.value = '';
                this.artworkFiles = this.artworkFiles.filter(file => file.existing || file.purpose !== target.purpose);
            }
        }
        this.sync();
        this.notifyCustomization('Removed', `${target.name || 'Artwork file'} removed.`, `artwork-remove:${target.key || index}`, 'info');
    },

    productionRangeLabel() {
        const speed = this.currentProductionSpeed();
        if (!speed) return '';
        const minimum = Number(speed.minimum_quantity || 1);
        const maximum = speed.maximum_quantity === null || speed.maximum_quantity === '' || speed.maximum_quantity === undefined
            ? null
            : Number(speed.maximum_quantity);
        return maximum ? `${minimum}–${maximum} pieces` : `${minimum}+ pieces`;
    },

    shippingLabel() {
        return (config.shipping_methods || []).find(item => item.id === this.shippingMethod)?.label || 'Standard shipping';
    },

    chooseShippingMethod(id) {
        const method = (config.shipping_methods || []).find(item => item.id === id);
        if (!method) return;

        const previous = this.shippingMethod;
        this.shippingMethod = id;
        this.sync();

        if (previous !== id) {
            this.notifyCustomization(
                'Added',
                `Shipping method: ${method.label} has been added to your product.`,
                'shipping-method',
            );
        }
    },

    commitInput(group, value) {
        const normalized = String(value ?? '').trim();
        this.inputs[group.id] = value;
        this.sync();

        if (normalized !== '') {
            this.notifyCustomization(
                'Added',
                `${group.label} has been added to your product.`,
                `input:${group.id}`,
            );
        }
    },

    personalizationPreview(rowIndex, key) {
        const reference = `${rowIndex}:${key}`;
        if (!this.rosterRows?.[rowIndex]?.values?.[key]) return '';
        if (Object.prototype.hasOwnProperty.call(this.personalizationPreviews, reference)) {
            return this.personalizationPreviews[reference] || '';
        }
        return (config.personalization_existing_files || []).find(file => file.row === rowIndex && file.key === key)?.url || '';
    },

    setPersonalizationUpload(rowIndex, field, event) {
        const file = event.target.files?.[0];
        const row = this.rosterRows?.[rowIndex];
        if (!row || !field?.key || !file) return;
        const image = field.type === 'image';
        const limit = (image ? 5 : 10) * 1024 * 1024;
        const allowed = image
            ? ['image/png', 'image/jpeg', 'image/webp']
            : ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain', 'text/csv', 'application/csv', 'image/png', 'image/jpeg', 'image/webp'];
        if (!allowed.includes(file.type) || file.size > limit) {
            event.target.value = '';
            window.alert(image ? 'Use a PNG, JPG or WebP image up to 5 MB.' : 'Use a PDF, DOC, DOCX, TXT, CSV or image file up to 10 MB.');
            return;
        }
        const reference = `${rowIndex}:${field.key}`;
        if (this.personalizationPreviews[reference]?.startsWith('blob:')) {
            URL.revokeObjectURL(this.personalizationPreviews[reference]);
        }
        this.personalizationPreviews[reference] = image ? URL.createObjectURL(file) : null;
        row.values[field.key] = file.name;
        this.sync();
    },

    clearPersonalizationUpload(rowIndex, field, event) {
        const row = this.rosterRows?.[rowIndex];
        if (!row) return;
        const reference = `${rowIndex}:${field.key}`;
        if (this.personalizationPreviews[reference]?.startsWith('blob:')) {
            URL.revokeObjectURL(this.personalizationPreviews[reference]);
        }
        delete this.personalizationPreviews[reference];
        row.values[field.key] = '';
        const input = event.currentTarget.closest('td')?.querySelector('input[type=file]');
        if (input) input.value = '';
        this.sync();
    },

    commitRosterField(rowIndex, field, value) {
        const normalized = String(value ?? '').trim();
        this.sync();

        if (normalized !== '') {
            this.notifyCustomization(
                'Added',
                `${field.label} has been added for item ${Number(rowIndex) + 1}.`,
                `roster:${rowIndex}:${field.key}`,
            );
        }
    },

    deliveryLabel() {
        const labels = [];
        if (this.currentProductionSpeed()) labels.push(`Production ${this.productionDaysOnlyLabel()}`);
        if ((config.shipping_methods || []).length) labels.push(this.shippingLabel());
        return labels.join(' · ') || 'Standard delivery';
    },

    chargeLabel(value) {
        const amount = Number(value?.price_delta || 0);
        if (!amount || value?.charge_type === 'included') return 'Included';
        return `${amount > 0 ? '+' : '−'}${this.money(Math.abs(amount))}${value?.charge_type === 'fixed_order' ? ' / order' : ' / piece'}`;
    },

    shippingChargeLabel(method) {
        if (this.shippingUsesPriceTable(method) && this.totalQuantity() <= 0) {
            return 'Select quantity first';
        }

        const tableRate = this.shippingTableRate(method);
        if (tableRate !== null) {
            const extraCharge = Math.max(0, Number(method?.extra_charge_per_piece ?? method?.price_delta ?? 0));
            if (!tableRate && !extraCharge) return 'Included';
            const parts = [];
            if (tableRate) parts.push(`${this.money(tableRate)} / piece`);
            if (extraCharge) parts.push(`${this.money(extraCharge)} / piece extra`);
            return `+${parts.join(' + ')}`;
        }

        if (this.shippingUsesPriceTable(method)) {
            return 'Contact us for price';
        }

        if (method?.charge_type === 'master_method') {
            const base = Number(method?.base_price || method?.price_delta || 0);
            const perItem = Number(method?.per_item_price || 0);
            if (!base && !perItem) return 'Included';
            const parts = [];
            if (base) parts.push(`${this.money(base)} base`);
            if (perItem) parts.push(`${this.money(perItem)} / extra`);
            return `+${parts.join(' + ')}`;
        }
        const amount = Number(method?.price_delta || 0);
        if (!amount || method?.charge_type === 'included') return 'Included';
        const application = method?.charge_application || '';
        const suffix = application === 'per_product'
            ? ' / product'
            : (application === 'per_item' ? ' / item' : (method?.charge_type === 'fixed_order' ? ' / order' : ' / piece'));
        return `${amount > 0 ? '+' : '−'}${this.money(Math.abs(amount))}${suffix}`;
    },

    sizeMeta(key) {
        for (const group of (config.size_groups || [])) {
            const size = (group.sizes || []).find(item => `${group.id}:${item.code}` === key);
            if (size) return { key, groupId: group.id, groupLabel: group.label, sizeCode: size.code, sizeLabel: size.label };
        }
        return null;
    },

    blankRosterValues() {
        return Object.fromEntries((productRosterSettings(config).fields || [])
            .filter(field => field.enabled !== false)
            .map(field => [field.key, '']));
    },

    syncRosterRows() {
        const rosterSettings = productRosterSettings(config);
        if (!rosterSettings.enabled) {
            this.rosterEnabled = false;
            this.rosterRows = [];
            return;
        }

        if (rosterSettings.enabled && this.totalQuantity() > 0) this.rosterEnabled = true;
        if (!rosterSettings.optional) this.rosterEnabled = true;
        if (!this.rosterEnabled) {
            this.rosterRows = [];
            return;
        }

        const sizeGroups = config.size_groups || [];
        if (!sizeGroups.length) {
            const count = Math.max(0, Math.min(250, Number(this.orderQuantity || 0)));
            const existingRows = this.rosterRows || [];
            this.rosterRows = Array.from({ length: count }, (_, index) => {
                const old = existingRows[index];
                return {
                    size_key: 'item',
                    size_group: '',
                    size_group_label: '',
                    size_code: '',
                    size_label: '',
                    values: old?.values ? { ...this.blankRosterValues(), ...old.values } : this.blankRosterValues(),
                };
            });
            if (this.rosterSameForAll) this.applyRosterSharedValues();
            this.applyRosterSectionSharedValues();
            return;
        }

        const existingBySize = new Map();
        (this.rosterRows || []).forEach(row => {
            if (!existingBySize.has(row.size_key)) existingBySize.set(row.size_key, []);
            existingBySize.get(row.size_key).push(row);
        });

        const rows = [];
        sizeGroups.forEach(group => (group.sizes || []).forEach(size => {
            const key = `${group.id}:${size.code}`;
            const count = Math.max(0, Number(this.quantities[key] || 0));
            const reusable = existingBySize.get(key) || [];
            for (let index = 0; index < count; index += 1) {
                const old = reusable[index];
                rows.push({
                    size_key: key,
                    size_group: group.id,
                    size_group_label: group.label,
                    size_code: size.code,
                    size_label: size.label,
                    values: old?.values ? { ...this.blankRosterValues(), ...old.values } : this.blankRosterValues(),
                });
            }
        }));
        this.rosterRows = rows;
        if (this.rosterSameForAll) this.applyRosterSharedValues();
        this.applyRosterSectionSharedValues();
    },

    applyRosterSectionSharedValues() {
        const firstValues = this.rosterRows?.[0]?.values || {};
        (productRosterSettings(config).sections || []).forEach(section => {
            if (!this.rosterSectionShared[String(section.id)]) return;
            (this.rosterRows || []).forEach(row => {
                (section.fields || []).filter(field => !['image','file'].includes(field.type)).forEach(field => { row.values[field.key] = firstValues[field.key] || ''; });
            });
        });
    },

    setRosterSectionShared(id, enabled) {
        this.rosterSectionShared[String(id)] = Boolean(enabled);
        if (enabled) this.applyRosterSectionSharedValues();
        this.sync();
    },

    updateRosterSectionSharedField(id, field, value) {
        if (!field?.key || !this.rosterSectionShared[String(id)]) return;
        (this.rosterRows || []).forEach(row => { row.values[field.key] = value; });
        this.sync();
    },

    applyRosterSharedValues() {
        const fileKeys = new Set((productRosterSettings(config).fields || []).filter(field => ['image', 'file'].includes(field.type)).map(field => field.key));
        const shared = Object.fromEntries(Object.entries(this.rosterSharedValues || {}).filter(([key]) => !fileKeys.has(key)));
        (this.rosterRows || []).forEach(row => {
            row.values = { ...this.blankRosterValues(), ...(row.values || {}), ...shared };
        });
    },

    setRosterSameForAll(enabled) {
        this.rosterSameForAll = Boolean(enabled);
        if (this.rosterSameForAll) {
            const firstValues = this.rosterRows?.[0]?.values || {};
            this.rosterSharedValues = { ...this.blankRosterValues(), ...firstValues };
            this.applyRosterSharedValues();
        }
        this.sync();
    },

    updateRosterSharedField(field, value) {
        if (!field?.key) return;
        this.rosterSharedValues[field.key] = value;
        (this.rosterRows || []).forEach(row => {
            if (!row.values) row.values = this.blankRosterValues();
            row.values[field.key] = value;
        });
        this.sync();
    },

    toggleRoster(enabled) {
        this.rosterEnabled = Boolean(enabled);
        this.syncRosterRows();
        this.sync();

        this.notifyCustomization(
            this.rosterEnabled ? 'Added' : 'Removed',
            this.rosterEnabled
                ? 'Individual roster details have been added to your product.'
                : 'Individual roster details have been removed from your product.',
            'product-roster',
            this.rosterEnabled ? 'success' : 'info',
        );
    },

    rosterSummary() {
        if (!this.rosterEnabled) return 'Not requested';
        return `${this.rosterRows.length} personalized item${this.rosterRows.length === 1 ? '' : 's'}`;
    },

    openSizeChart(groupId) {
        this.activeChartGroup = groupId;
        this.sizeChartOpen = true;
        document.documentElement.classList.add('overflow-hidden');
    },

    closeSizeChart() {
        this.sizeChartOpen = false;
        document.documentElement.classList.remove('overflow-hidden');
    },

    chartGroup() {
        return (config.size_groups || []).find(group => group.id === this.activeChartGroup) || null;
    },

    sync() {
        this.configurationJson = JSON.stringify({
            selections: this.selections,
            multi_selections: this.multiSelections,
            inputs: this.inputs,
            quantities: this.quantities,
            artwork_files: this.artworkFiles.map(file => ({ name: file.name, size: file.size, purpose: file.purpose || 'artwork' })),
            artwork_mode: this.artworkMode,
            artwork_help_notes: this.artworkMode === 'help' ? this.artworkHelpNotes : '',
            artwork_help_color_id: this.artworkMode === 'help' ? this.artworkHelpColor : null,
            artwork_help_style_id: this.artworkMode === 'help' ? this.artworkHelpStyle : null,
            shipping_method: this.shippingMethod,
            roster_enabled: this.rosterEnabled,
            roster: this.rosterRows,
            roster_same_for_all: this.rosterSameForAll,
            roster_section_same_for_all: this.rosterSectionShared,
            sample_requested: this.sampleRequested,
        });
    },

    validationIssue() {
        const minimum = this.minimumQuantity();
        const maximum = this.maximumQuantity();
        const total = this.totalQuantity();
        if (maximum < minimum) {
            return {message: 'Not enough stock for the minimum order.', targetId: 'size-quantity'};
        }

        if (total < minimum) {
            return {
                title: 'Minimum order quantity',
                message: `Minimum order quantity is ${minimum} piece${minimum === 1 ? '' : 's'}. Please select at least ${minimum} before adding to cart.`,
                targetId: 'size-quantity',
            };
        }

        if (total > maximum) {
            return {
                message: `The maximum quantity for this product is ${maximum}.`,
                targetId: 'size-quantity',
            };
        }

        for (const group of (config.is_customizable ? (config.option_groups || []) : [])) {
            if ((group.display_mode || 'customer') !== 'customer' || !group.required) continue;

            if (group.type === 'checkbox' && (this.multiSelections[group.id] || []).length < Math.max(1, Number(group.minimum_selections || 1))) {
                return { message: `Please select ${group.label}.`, targetId: 'configure-product' };
            }
            if (['image', 'swatch', 'buttons', 'select'].includes(group.type) && !this.selections[group.id]) {
                return { message: `Please select ${group.label}.`, targetId: 'configure-product' };
            }
            if (group.type === 'file' && !(this.artworkMode === 'existing' && this.chosenDesign) && !this.artworkFiles.some(file => file.purpose !== 'reference')) {
                return { message: `Please upload ${group.label}.`, targetId: 'artwork-upload' };
            }
            if (!['image', 'swatch', 'buttons', 'select', 'checkbox', 'file'].includes(group.type)
                && !String(this.inputs[group.id] ?? '').trim()) {
                return { message: `Please complete ${group.label}.`, targetId: 'configure-product' };
            }
        }

        if (this.artworkMode === 'help' && this.artworkFiles.length > this.referenceFileLimit()) {
            return { message: `Choose no more than ${this.referenceFileLimit()} files in total when requesting design help.`, targetId: 'artwork-upload' };
        }
        if (this.artworkMode === 'help' && !this.artworkHelpNotes.trim()) {
            return { message: 'Please describe your artwork design ideas.', targetId: 'artwork-upload' };
        }
        if (this.artworkMode !== 'help' && this.artworkFiles.some(file => file.purpose === 'reference')) {
            return { message: 'Reference images are only available when requesting design help.', targetId: 'artwork-upload' };
        }
        if (config.artwork_upload?.enabled) {
            const maximumFiles = Math.max(1, Math.min(12, Number(config.artwork_upload?.max_files || 5)));
            if (config.artwork_upload?.required && this.artworkMode !== 'help' && !(this.artworkMode === 'existing' && this.chosenDesign) && !this.artworkFiles.some(file => file.purpose !== 'reference')) {
                return { message: 'Please upload the required custom artwork.', targetId: 'artwork-upload' };
            }
            if (this.artworkFiles.filter(file => file.purpose !== 'reference' && !(this.artworkMode === 'existing' && this.chosenDesign && file.gallery_design_id)).length + (this.artworkMode === 'existing' && this.chosenDesign ? 1 : 0) > maximumFiles) {
                return { message: `You can upload a maximum of ${maximumFiles} artwork files.`, targetId: 'artwork-upload' };
            }
        }

        // Match the server-side quantity-based production rule requirement.
        if (config.production_methods_enabled && !this.currentProductionOptions().length) {
            return { message: 'No production rule is configured for the selected quantity. Please contact us or choose another quantity.', targetId: 'production-shipping' };
        }

        if ((config.shipping_methods || []).length && !this.shippingMethod) {
            return { message: 'Please choose a shipping method.', targetId: 'production-shipping' };
        }

        if (this.rosterEnabled) {
            if (this.totalQuantity() > 250) {
                return { message: 'Per-item details are limited to 250 pieces per configured cart line.', targetId: 'product-roster' };
            }

            const requiredFields = (productRosterSettings(config).fields || []).filter(field => field.enabled !== false && field.required);
            for (let rowIndex = 0; rowIndex < this.rosterRows.length; rowIndex += 1) {
                for (const field of requiredFields) {
                    if (!String(this.rosterRows[rowIndex]?.values?.[field.key] || '').trim()) {
                        return {
                            message: `Complete ${field.label} for item ${rowIndex + 1}.`,
                            targetId: 'product-roster',
                        };
                    }
                }
            }
        }

        return null;
    },

    canAddToCart() {
        return this.validationIssue() === null;
    },

    validate() {
        const issue = this.validationIssue();
        if (issue) {
            const defaultTargetSteps = {
                'configure-product': 1,
                'size-quantity': 2,
                'product-roster': 3,
                'artwork-upload': 4,
                'production-shipping': 5,
            };
            const configuredTargetStep = config.customizer_steps?.[issue.targetId];
            const targetStep = Number(configuredTargetStep || defaultTargetSteps[issue.targetId] || 0) || null;
            if (targetStep && typeof this.openCustomizerStep === 'function') {
                this.openCustomizerStep(targetStep);
            } else if (issue.targetId) {
                const target = document.getElementById(issue.targetId)
                    || (issue.targetId === 'size-quantity' ? document.getElementById('product-quantity') : null);
                target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            const missingCustomization = ['configure-product', 'product-roster', 'artwork-upload'].includes(issue.targetId);
            const title = missingCustomization ? 'Customization missing' : (issue.title || 'Complete your order');
            const message = missingCustomization
                ? `You have missed a required customization. ${issue.message} Please complete it first.`
                : issue.message;
            if (typeof window.showStorefrontToast === 'function') {
                window.showStorefrontToast({
                    type: 'warning', title, message,
                    key: `validation:${issue.targetId || 'product'}`,
                    duration: 6000,
                });
            } else {
                window.alert(message);
            }
            return false;
        }

        this.sync();
        return true;
    },

});



const setupHeroCarousels = () => {
    document.querySelectorAll('[data-hero-carousel]').forEach((carousel) => {
        if (carousel.dataset.initialized === 'true') return;
        carousel.dataset.initialized = 'true';

        const slides = Array.from(carousel.querySelectorAll('[data-hero-slide]'));
        const dots = Array.from(carousel.querySelectorAll('[data-hero-dot]'));
        const prev = carousel.querySelector('[data-hero-prev]');
        const next = carousel.querySelector('[data-hero-next]');
        const status = carousel.querySelector('[data-hero-status]');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let current = Math.max(0, slides.findIndex((slide) => slide.classList.contains('is-active')));
        let timer = null;
        let pointerStartX = 0;
        let pointerStartY = 0;
        let pointerActive = false;

        if (slides.length === 0) return;
        if (current < 0) current = 0;

        const setStatus = () => {
            if (status) status.textContent = `Showing slide ${current + 1} of ${slides.length}`;
        };

        const showSlide = (index, shouldFocus = false) => {
            const total = slides.length;
            current = (index + total) % total;
            const nextPreview = (current + 1) % total;

            slides.forEach((slide, slideIndex) => {
                const isActive = slideIndex === current;
                const isPreview = total > 1 && slideIndex === nextPreview;

                slide.classList.toggle('is-active', isActive);
                slide.classList.toggle('is-next-preview', isPreview && !isActive);
                slide.setAttribute('aria-hidden', isActive ? 'false' : 'true');
            });

            dots.forEach((dot, dotIndex) => {
                const isActive = dotIndex === current;
                dot.classList.toggle('is-active', isActive);
                dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });

            setStatus();

            if (shouldFocus) carousel.focus({ preventScroll: true });
        };

        const stop = () => {
            if (timer) window.clearInterval(timer);
            timer = null;
        };

        const start = () => {
            stop();
            if (slides.length > 1 && !reducedMotion.matches) {
                timer = window.setInterval(() => showSlide(current + 1), 6500);
            }
        };

        next?.addEventListener('click', () => {
            showSlide(current + 1, true);
            start();
        });

        prev?.addEventListener('click', () => {
            showSlide(current - 1, true);
            start();
        });

        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                showSlide(index, true);
                start();
            });
        });

        carousel.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight') {
                event.preventDefault();
                showSlide(current + 1, true);
                start();
            }

            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                showSlide(current - 1, true);
                start();
            }
        });

        carousel.addEventListener('pointerdown', (event) => {
            pointerActive = true;
            pointerStartX = event.clientX;
            pointerStartY = event.clientY;
            stop();
        }, { passive: true });

        carousel.addEventListener('pointerup', (event) => {
            if (!pointerActive) return;
            pointerActive = false;

            const diffX = event.clientX - pointerStartX;
            const diffY = event.clientY - pointerStartY;

            if (Math.abs(diffX) > 45 && Math.abs(diffX) > Math.abs(diffY)) {
                showSlide(diffX < 0 ? current + 1 : current - 1, true);
            }

            start();
        }, { passive: true });

        carousel.addEventListener('pointercancel', () => {
            pointerActive = false;
            start();
        }, { passive: true });

        carousel.addEventListener('mouseenter', stop, { passive: true });
        carousel.addEventListener('mouseleave', start, { passive: true });
        carousel.addEventListener('focusin', stop);
        carousel.addEventListener('focusout', start);
        reducedMotion.addEventListener?.('change', start);

        showSlide(current);
        start();
    });
};

const setupHeroCardCarousels = () => {
    document.querySelectorAll('[data-hero-card-carousel]').forEach((carousel) => {
        if (carousel.dataset.cardInitialized === 'true') return;

        const track = carousel.querySelector('[data-hero-card-track]');
        const realSlides = track ? Array.from(track.querySelectorAll('[data-hero-card-slide]')) : [];
        const dots = Array.from(carousel.querySelectorAll('[data-hero-card-dot]'));
        const prev = carousel.querySelector('[data-hero-card-prev]');
        const next = carousel.querySelector('[data-hero-card-next]');
        const status = carousel.querySelector('[data-hero-card-status]');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const total = realSlides.length;

        if (!track || total === 0) return;

        carousel.dataset.cardInitialized = 'true';
        carousel.classList.toggle('has-wraparound', total > 1);

        // Hero images are few and above the fold. Preload them so the wrap-around
        // clone is never shown before its image has finished loading.
        realSlides.forEach((slide) => {
            const image = slide.querySelector('img');
            if (image) image.loading = 'eager';
        });

        if (total > 1) {
            const firstClone = realSlides[0].cloneNode(true);
            const lastClone = realSlides[total - 1].cloneNode(true);
            // The active first-slide clone still needs a following card to fill
            // the right-side preview area while the last-to-first animation is
            // running. Without this extra clone, the viewport background is
            // exposed as a pale/white strip until the track jumps back.
            const firstPreviewClone = (realSlides[1] || realSlides[0]).cloneNode(true);

            firstClone.dataset.heroClone = 'first';
            lastClone.dataset.heroClone = 'last';
            firstPreviewClone.dataset.heroClone = 'first-preview';

            [firstClone, lastClone, firstPreviewClone].forEach((clone) => {
                clone.setAttribute('aria-hidden', 'true');
                clone.removeAttribute('data-hero-card-slide');
                clone.querySelectorAll('img').forEach((image) => {
                    image.loading = 'eager';
                    image.fetchPriority = 'high';
                });
            });

            track.prepend(lastClone);
            track.append(firstClone, firstPreviewClone);
        }

        const trackSlides = () => Array.from(track.querySelectorAll('.hero-carousel__slide'));
        let current = Math.max(0, realSlides.findIndex((slide) => slide.classList.contains('is-active')));
        let position = total > 1 ? current + 1 : current;
        let transitionTimer = null;
        let isAnimating = false;
        let pointerStartX = 0;
        let pointerStartY = 0;
        let pointerActive = false;
        let resizeFrame = null;

        if (current < 0) current = 0;

        const gap = () => {
            const styles = window.getComputedStyle(track);
            return parseFloat(styles.columnGap || styles.gap || '0') || 0;
        };

        const step = () => {
            const first = trackSlides()[0];
            return first ? first.getBoundingClientRect().width + gap() : 0;
        };

        const setStatus = () => {
            if (status) status.textContent = `Showing slide ${current + 1} of ${total}`;
        };

        const updateDots = () => {
            dots.forEach((dot, dotIndex) => {
                const isActive = dotIndex === current;
                dot.classList.toggle('is-active', isActive);
                dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
        };

        const updateClasses = () => {
            const slides = trackSlides();
            const nextPosition = total > 1 ? position + 1 : position;

            slides.forEach((slide, slideIndex) => {
                const isActive = slideIndex === position;
                const isPreview = total > 1 && slideIndex === nextPosition;
                const isClone = Boolean(slide.dataset.heroClone);

                slide.classList.toggle('is-active', isActive);
                slide.classList.toggle('is-next-preview', isPreview && !isActive);
                slide.setAttribute('aria-hidden', isActive && !isClone ? 'false' : 'true');
            });

            updateDots();
            setStatus();
        };

        const moveTrack = (animate = true) => {
            if (animate) track.classList.remove('is-jump-disabled');
            else track.classList.add('is-jump-disabled');

            const slides = trackSlides();
            const targetSlide = slides[position];
            const targetOffset = targetSlide ? targetSlide.offsetLeft : position * step();

            track.style.transform = `translate3d(${-targetOffset}px, 0, 0)`;

            if (!animate) {
                window.requestAnimationFrame(() => {
                    track.classList.remove('is-jump-disabled');
                });
            }
        };

        const finishTransition = () => {
            if (transitionTimer) window.clearTimeout(transitionTimer);
            transitionTimer = null;

            if (total > 1 && position === 0) {
                position = total;
                current = total - 1;
                updateClasses();
                moveTrack(false);
            } else if (total > 1 && position === total + 1) {
                position = 1;
                current = 0;
                updateClasses();
                moveTrack(false);
            }

            isAnimating = false;
        };

        const scheduleTransitionFallback = () => {
            if (transitionTimer) window.clearTimeout(transitionTimer);
            // transitionend can be skipped by browsers when a tab loses focus or
            // when users click quickly. This fallback always normalizes the clone.
            transitionTimer = window.setTimeout(finishTransition, 900);
        };

        const goTo = (targetIndex, animate = true) => {
            if (transitionTimer) window.clearTimeout(transitionTimer);
            transitionTimer = null;

            current = (targetIndex + total) % total;
            position = total > 1 ? current + 1 : current;
            isAnimating = animate;
            updateClasses();
            moveTrack(animate);

            if (animate) scheduleTransitionFallback();
            else isAnimating = false;
        };

        const move = (direction) => {
            if (total <= 1 || isAnimating) return;

            isAnimating = true;
            current = (current + direction + total) % total;
            position += direction;
            updateClasses();
            moveTrack(true);
            scheduleTransitionFallback();
        };

        const { start, stop } = createViewportAutoplay(
            carousel, total, reducedMotion, () => move(1), 6200, () => pointerActive,
        );

        track.addEventListener('transitionend', (event) => {
            if (event.target !== track || event.propertyName !== 'transform') return;
            finishTransition();
        });

        next?.addEventListener('click', () => {
            move(1);
            start();
        });

        prev?.addEventListener('click', () => {
            move(-1);
            start();
        });

        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                goTo(index, true);
                start();
            });
        });

        carousel.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight') {
                event.preventDefault();
                move(1);
                start();
            }

            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                move(-1);
                start();
            }
        });

        carousel.addEventListener('pointerdown', (event) => {
            pointerActive = true;
            pointerStartX = event.clientX;
            pointerStartY = event.clientY;
            stop();
        }, { passive: true });

        carousel.addEventListener('pointerup', (event) => {
            if (!pointerActive) return;
            pointerActive = false;

            const diffX = event.clientX - pointerStartX;
            const diffY = event.clientY - pointerStartY;

            if (Math.abs(diffX) > 45 && Math.abs(diffX) > Math.abs(diffY)) {
                move(diffX < 0 ? 1 : -1);
            }

            start();
        }, { passive: true });

        carousel.addEventListener('pointercancel', () => {
            pointerActive = false;
            start();
        }, { passive: true });

        carousel.addEventListener('mouseenter', stop, { passive: true });
        carousel.addEventListener('mouseleave', start, { passive: true });
        carousel.addEventListener('focusin', stop);
        carousel.addEventListener('focusout', () => queueMicrotask(start));

        window.addEventListener('resize', () => {
            if (resizeFrame) window.cancelAnimationFrame(resizeFrame);
            resizeFrame = window.requestAnimationFrame(() => moveTrack(false));
        }, { passive: true });

        goTo(current, false);
        start();
    });
};

const setupHomepageSliders = () => {
    document.querySelectorAll('[data-storefront-slider]').forEach((slider) => {
        if (slider.dataset.initialized === 'true') return;
        slider.dataset.initialized = 'true';

        const slides = Array.from(slider.querySelectorAll('.promo-slide'));
        const dots = Array.from(slider.querySelectorAll('.promo-dot'));
        const prev = slider.querySelector('.promo-prev');
        const next = slider.querySelector('.promo-next');
        let current = Math.max(0, slides.findIndex((slide) => slide.classList.contains('active')));
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

        if (slides.length === 0) return;
        if (current < 0) current = 0;

        const showSlide = (index) => {
            current = (index + slides.length) % slides.length;
            slides.forEach((slide, slideIndex) => {
                slide.classList.toggle('active', slideIndex === current);
                slide.setAttribute('aria-hidden', slideIndex === current ? 'false' : 'true');
            });
            dots.forEach((dot, dotIndex) => {
                dot.classList.toggle('active', dotIndex === current);
                dot.setAttribute('aria-current', dotIndex === current ? 'true' : 'false');
            });
        };

        const { start, stop } = createViewportAutoplay(
            slider, slides.length, reducedMotion, () => showSlide(current + 1), 6000,
        );

        next?.addEventListener('click', () => {
            showSlide(current + 1);
            start();
        });

        prev?.addEventListener('click', () => {
            showSlide(current - 1);
            start();
        });

        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                showSlide(index);
                start();
            });
        });

        slider.addEventListener('mouseenter', stop, { passive: true });
        slider.addEventListener('mouseleave', start, { passive: true });
        slider.addEventListener('focusin', stop);
        slider.addEventListener('focusout', () => queueMicrotask(start));

        showSlide(current);
        start();
    });
};


const setupHomepageFaqs = () => {
    document.querySelectorAll('[data-home-faq]').forEach((faq) => {
        if (faq.dataset.initialized === 'true') return;
        faq.dataset.initialized = 'true';

        faq.querySelectorAll('.faq-q').forEach((button) => {
            button.addEventListener('click', () => {
                const item = button.closest('.faq-item');
                if (!item) return;

                const wasOpen = item.classList.contains('open');
                faq.querySelectorAll('.faq-item').forEach((other) => {
                    other.classList.remove('open');
                    other.querySelector('.faq-q')?.setAttribute('aria-expanded', 'false');
                });

                if (!wasOpen) {
                    item.classList.add('open');
                    button.setAttribute('aria-expanded', 'true');
                }
            });

            button.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    const item = button.closest('.faq-item');
                    item?.classList.remove('open');
                    button.setAttribute('aria-expanded', 'false');
                    button.focus({ preventScroll: true });
                }
            });
        });
    });
};


const escapeHtml = (value = '') => String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

const setupStorefrontSearchSuggestions = () => {
    document.querySelectorAll('[data-storefront-search-suggest]').forEach((wrapper) => {
        if (wrapper.dataset.suggestionsReady === 'true') return;
        wrapper.dataset.suggestionsReady = 'true';

        const input = wrapper.querySelector('input[type="search"][name="q"]');
        const panel = wrapper.querySelector('[data-storefront-search-suggestions]');
        const endpoint = wrapper.dataset.suggestUrl;

        if (!input || !panel || !endpoint) return;

        let debounceTimer = null;
        let abortController = null;
        let activeIndex = -1;
        let suggestions = [];

        const close = () => {
            window.clearTimeout(debounceTimer);
            abortController?.abort();
            panel.classList.add('hidden');
            panel.innerHTML = '';
            activeIndex = -1;
            suggestions = [];
            input.setAttribute('aria-expanded', 'false');
        };

        const setActive = (index) => {
            activeIndex = index;
            panel.querySelectorAll('[data-suggestion-index]').forEach((item) => {
                const isActive = Number(item.dataset.suggestionIndex) === activeIndex;
                item.classList.toggle('bg-slate-50', isActive);
                item.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
        };

        const render = (items, query) => {
            suggestions = Array.isArray(items) ? items : [];
            activeIndex = -1;

            if (!query.trim()) {
                close();
                return;
            }

            if (suggestions.length === 0) {
                panel.innerHTML = '<div class="px-4 py-3 text-sm font-bold text-slate-500">No matching products found.</div>';
                panel.classList.remove('hidden');
                input.setAttribute('aria-expanded', 'true');
                return;
            }

            panel.innerHTML = suggestions.map((item, index) => `
                <a
                    href="${escapeHtml(item.url || '#')}"
                    class="flex items-center gap-3 border-b border-slate-100 px-4 py-3 text-left transition last:border-b-0 hover:bg-slate-50"
                    data-suggestion-index="${index}"
                    role="option"
                    aria-selected="false"
                >
                    <img src="${escapeHtml(item.image || '')}" alt="" class="h-12 w-12 shrink-0 rounded-xl border border-slate-200 object-cover" loading="lazy">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-black text-brand-ink">${escapeHtml(item.title || 'Untitled product')}</span>
                        <span class="mt-0.5 block truncate text-xs font-bold text-slate-500">${escapeHtml([item.sku, item.category].filter(Boolean).join(' · '))}</span>
                    </span>
                    ${item.price ? `<span class="hidden shrink-0 text-xs font-black text-brand-red sm:inline">${escapeHtml(item.price)}</span>` : ''}
                </a>
            `).join('');

            panel.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
        };

        const fetchSuggestions = () => {
            const query = input.value.trim();

            if (query === '') {
                close();
                return;
            }

            window.clearTimeout(debounceTimer);
            abortController?.abort();
            debounceTimer = window.setTimeout(async () => {
                const request = new AbortController();
                abortController = request;

                try {
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('q', query);

                    const response = await fetch(url.toString(), {
                        headers: { 'Accept': 'application/json' },
                        signal: request.signal,
                    });

                    if (!response.ok) throw new Error('Suggestion request failed');

                    const payload = await response.json();
                    if (!request.signal.aborted && input.value.trim() === query) render(payload.data || [], query);
                } catch (error) {
                    if (request.signal.aborted || error.name === 'AbortError') return;
                    panel.innerHTML = '<div class="px-4 py-3 text-sm font-bold text-red-600">Suggestions could not load.</div>';
                    panel.classList.remove('hidden');
                    input.setAttribute('aria-expanded', 'true');
                }
            }, 220);
        };

        input.setAttribute('autocomplete', 'off');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');

        input.addEventListener('input', fetchSuggestions);
        input.addEventListener('focus', () => {
            if (input.value.trim() === '') close();
        });
        input.addEventListener('keydown', (event) => {
            if (panel.classList.contains('hidden') || suggestions.length === 0) {
                if (event.key === 'Escape') close();
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActive(activeIndex < suggestions.length - 1 ? activeIndex + 1 : 0);
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActive(activeIndex > 0 ? activeIndex - 1 : suggestions.length - 1);
            }

            if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                const selected = suggestions[activeIndex];
                if (selected?.url) window.location.assign(selected.url);
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                close();
            }
        });

        panel.addEventListener('pointerdown', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            event.preventDefault();
            window.location.assign(link.href);
        });

        if (wrapper.closest('[data-header-main-row]')) {
            document.addEventListener('focusin', (event) => {
                if (!wrapper.contains(event.target)) close();
            });
            document.addEventListener('np:header-surface', (event) => {
                if (event.detail?.surface !== 'header-search') close();
            });
        }
        document.addEventListener('pointerdown', (event) => {
            if (!wrapper.contains(event.target)) close();
        }, { passive: true });
    });
};

let productCatalogRequestController = null;
let productCatalogRequestUrl = '';
let productCatalogPriceDebounce = null;
let productCatalogSearchDebounce = null;

const setupProductCatalogPartialUpdates = () => {
    const sortSelect = document.querySelector('[data-product-sort]');
    const results = document.querySelector('[data-product-results]');
    const filterForms = Array.from(document.querySelectorAll('[data-product-filter-form]'));

    if (!sortSelect || !results || sortSelect.dataset.partialSortReady === 'true') return;
    sortSelect.dataset.partialSortReady = 'true';
    const defaultSort = sortSelect.dataset.defaultSort || 'featured';

    const syncCatalogSortInputs = (sort = sortSelect.value || defaultSort) => {
        filterForms.forEach((form) => {
            const sortInput = form.querySelector('input[name="sort"]');
            if (sortInput) sortInput.value = sort;
        });
    };

    // Use the server's normalized filters, not URLSearchParams.getAll():
    // pagination and copied links may encode array indexes as categories[0].
    const syncCatalogFilterForms = (filters, hasQuery, restoreHistory = false) => {
        filterForms.forEach((form) => {
            Array.from(form.elements).forEach((field) => {
                if (!(field instanceof HTMLInputElement) || !field.name) return;
                if (field.type === 'submit' || field.type === 'button') return;

                const parts = field.name.match(/[^\[\]]+/g) || [];
                const value = parts.reduce((current, part) =>
                    current && Object.hasOwn(current, part) ? current[part] : undefined, filters);

                if (field.type === 'checkbox' || field.type === 'radio') {
                    const selectedValues = Array.isArray(value) ? value : (value == null ? [] : [value]);
                    field.checked = selectedValues.map(String).includes(field.value);
                    if (restoreHistory && field.checked) {
                        const section = field.closest('details');
                        if (section) section.open = true;
                    }
                    return;
                }

                if (['q', 'tag', 'sort', 'min_price', 'max_price'].includes(field.name)) {
                    field.value = String(value ?? '');
                }
            });

            form.querySelectorAll('[data-catalog-reset]').forEach(link => {
                link.hidden = !hasQuery;
            });
            form.querySelectorAll('[data-catalog-rating-clear]').forEach(label => {
                label.hidden = filters.min_rating == null;
            });
        });
    };

    const catalogRoot = results.closest('.np-products-catalog-container') || document;
    let activeFilters = JSON.parse(catalogRoot.dataset.catalogFilters || '{}');
    let activeHasQuery = catalogRoot.dataset.catalogHasQuery === '1';
    let pendingFilterForm = null;
    const cancelScheduledFilters = () => {
        if (productCatalogPriceDebounce !== null) window.clearTimeout(productCatalogPriceDebounce);
        if (productCatalogSearchDebounce !== null) window.clearTimeout(productCatalogSearchDebounce);
        productCatalogPriceDebounce = null;
        productCatalogSearchDebounce = null;
        pendingFilterForm = null;
    };

    const buildFilterUrl = (form) => {
        const url = new URL(form.action || window.location.href, window.location.origin);
        url.search = '';

        const formData = new FormData(form);
        formData.forEach((rawValue, key) => {
            const value = String(rawValue ?? '').trim();
            if (key === 'page' || value === '') return;
            url.searchParams.append(key, value);
        });

        url.searchParams.set('sort', sortSelect.value || defaultSort);
        url.searchParams.delete('page');

        return url;
    };

    const updateResults = async (targetUrl, { pushState = true } = {}) => {
        const url = new URL(targetUrl, window.location.origin);
        const requestUrl = url.toString();

        if (productCatalogRequestController && !productCatalogRequestController.signal.aborted
            && productCatalogRequestUrl === requestUrl) return;

        productCatalogRequestController?.abort();
        productCatalogRequestController = new AbortController();
        productCatalogRequestUrl = requestUrl;
        const requestController = productCatalogRequestController;

        results.setAttribute('aria-busy', 'true');
        results.classList.add('is-updating');

        try {
            const response = await fetch(requestUrl, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: requestController.signal,
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Storefront-Partial': 'product-results',
                },
            });

            if (!response.ok) {
                throw new Error('Products could not be updated. Please try again.');
            }

            const html = await response.text();
            if (requestController.signal.aborted) return;

            // Parse and verify the entire response before replacing any visible state.
            const fragment = document.createElement('template');
            fragment.innerHTML = html;
            const state = fragment.content.querySelector('template[data-product-catalog-state]');
            if (!state) throw new Error('Products could not be updated. Please try again.');
            const nextFilters = JSON.parse(state.dataset.filters);
            const nextHasQuery = state.dataset.hasQuery === '1';
            const stateParts = new Map(Array.from(state.content.querySelectorAll('[data-catalog-state-part]'),
                part => [part.dataset.catalogStatePart, part.innerHTML]));
            const targets = Array.from(catalogRoot.querySelectorAll('[data-catalog-state-target]'));
            if (targets.some(target => !stateParts.has(target.dataset.catalogStateTarget))) {
                throw new Error('Products could not be updated. Please try again.');
            }

            const focusedBeforeUpdate = document.activeElement;
            const focusNeedsRestoring = focusedBeforeUpdate?.closest('[data-product-results], [data-catalog-state-target]');
            results.innerHTML = html;
            results.querySelector('template[data-product-catalog-state]')?.remove();
            targets.forEach(target => {
                target.innerHTML = stateParts.get(target.dataset.catalogStateTarget);
            });
            if (pushState && requestUrl !== window.location.href) history.pushState({}, '', requestUrl);

            activeFilters = nextFilters;
            activeHasQuery = nextHasQuery;
            const activeSort = activeFilters.sort || defaultSort;
            if (sortSelect.value !== activeSort) sortSelect.value = activeSort;
            syncCatalogSortInputs(activeSort);
            syncCatalogFilterForms(activeFilters, activeHasQuery, !pushState);
            if (focusedBeforeUpdate?.matches('[data-catalog-reset]') && focusedBeforeUpdate.hidden) {
                focusedBeforeUpdate.closest('form')?.querySelector('[data-product-filter-clear]:not([data-catalog-reset])')?.focus({ preventScroll: true });
            } else if (focusNeedsRestoring && !focusedBeforeUpdate.isConnected) {
                const activePage = results.querySelector('[aria-current="page"]');
                // Keep keyboard navigation in the catalogue after removed links/pagination.
                (activePage?.matches('a,button') ? activePage : sortSelect).focus({ preventScroll: true });
            }

            setupStorefrontImageLoaders(results);
            setupProductCardWishlists();
            setupProductCardActivity();
        } catch (error) {
            if (error?.name === 'AbortError' || requestController.signal.aborted) return;
            if (!pushState) {
                // Browser history already changed: let the normal full page response
                // establish a matching URL and catalogue instead of leaving stale content.
                window.location.assign(requestUrl);
                return;
            }
            sortSelect.value = activeFilters.sort || defaultSort;
            syncCatalogSortInputs();
            syncCatalogFilterForms(activeFilters, activeHasQuery);
            window.showStorefrontToast?.({
                type: 'error',
                title: 'Products not updated',
                message: error instanceof Error ? error.message : 'Products could not be updated. Please try again.',
                key: 'product-catalog-partial-update-error',
                duration: 4200,
            });
        } finally {
            if (productCatalogRequestController === requestController) {
                productCatalogRequestController = null;
                productCatalogRequestUrl = '';
                results.removeAttribute('aria-busy');
                results.classList.remove('is-updating');
            }
        }
    };

    const applyFilterForm = (form) => {
        const url = buildFilterUrl(form);
        if (url.toString() === window.location.href && !productCatalogRequestController) return;
        updateResults(url.toString());
    };

    const schedulePriceFilter = (form) => {
        cancelScheduledFilters();
        pendingFilterForm = form;
        productCatalogRequestController?.abort();
        productCatalogPriceDebounce = window.setTimeout(() => {
            productCatalogPriceDebounce = null;
            pendingFilterForm = null;
            applyFilterForm(form);
        }, 450);
    };

    const scheduleProductSearch = (form) => {
        cancelScheduledFilters();
        pendingFilterForm = form;
        productCatalogSearchDebounce = window.setTimeout(() => {
            productCatalogSearchDebounce = null;
            pendingFilterForm = null;
            applyFilterForm(form);
        }, 400);
    };

    filterForms.forEach((form) => {
        if (form.dataset.autoFilterReady === 'true') return;
        form.dataset.autoFilterReady = 'true';

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            cancelScheduledFilters();
            applyFilterForm(form);
        });

        form.addEventListener('change', (event) => {
            const field = event.target;
            if (!(field instanceof HTMLInputElement) || !field.name) return;

            cancelScheduledFilters();

            applyFilterForm(form);
        });

        form.querySelectorAll('input[name="min_price"], input[name="max_price"]').forEach((input) => {
            input.addEventListener('input', () => schedulePriceFilter(form));
            input.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                cancelScheduledFilters();
                applyFilterForm(form);
            });
        });

        form.querySelectorAll('[data-product-filter-search]').forEach((input) => {
            input.addEventListener('input', () => {
                productCatalogRequestController?.abort();
                scheduleProductSearch(form);
            });
            input.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                cancelScheduledFilters();
                applyFilterForm(form);
            });
        });
    });

    sortSelect.addEventListener('change', () => {
        syncCatalogSortInputs(sortSelect.value);
        const url = pendingFilterForm
            ? buildFilterUrl(pendingFilterForm)
            : new URL(productCatalogRequestUrl || window.location.href);
        cancelScheduledFilters();
        url.searchParams.set('sort', sortSelect.value);
        url.searchParams.delete('page');
        updateResults(url.toString());
    });

    catalogRoot.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || (!link.matches('[data-product-filter-clear]')
            && !link.closest('[data-product-results] [aria-label="Pagination Navigation"]'))) return;

        // Retain normal browser semantics for modified clicks and links in new tabs.
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey || (link.target && link.target !== '_self')) return;
        const url = new URL(link.href, window.location.origin);
        if (url.origin !== window.location.origin) return;

        event.preventDefault();
        cancelScheduledFilters();
        updateResults(url.toString());
    });

    window.addEventListener('popstate', () => {
        cancelScheduledFilters();
        updateResults(window.location.href, { pushState: false });
    });

    syncCatalogSortInputs();
};

const updateProductCardWishlistButton = (button, wishlisted, busy = false) => {
    const title = String(button.dataset.wishlistProductTitle || 'this product');
    const active = Boolean(wishlisted);

    button.dataset.wishlisted = active ? '1' : '0';
    button.classList.toggle('is-active', active);
    button.classList.toggle('is-busy', Boolean(busy));
    button.disabled = Boolean(busy);
    button.setAttribute('aria-busy', busy ? 'true' : 'false');
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
    button.setAttribute('aria-label', active
        ? `Remove ${title} from wishlist`
        : `Add ${title} to wishlist`);
    button.setAttribute('title', active ? 'Remove from wishlist' : 'Add to wishlist');
};

const productCardWishlistPayload = (button) => ({
    product_id: Number(button.dataset.productFavorite || 0) || null,
    slug: String(button.dataset.wishlistProductSlug || ''),
    title: String(button.dataset.wishlistProductTitle || ''),
    summary: String(button.dataset.wishlistProductSummary || ''),
    url: String(button.dataset.wishlistProductUrl || window.location.href),
    image: String(button.dataset.wishlistProductImage || ''),
    price: Number(button.dataset.wishlistProductPrice || 0),
    currency: String(button.dataset.wishlistProductCurrency || 'USD'),
    saved_at: new Date().toISOString(),
});

const setupProductCardWishlists = () => {
    const buttons = Array.from(document.querySelectorAll('[data-product-favorite]'))
        .filter((button) => Number(button.dataset.productFavorite || 0) > 0);

    if (buttons.length === 0) return;

    const headerSource = document.querySelector('[data-wishlist-header-link]');
    const authenticated = headerSource?.dataset.wishlistAuthenticated === '1';
    const storageKey = headerSource?.dataset.wishlistStorageKey || DEFAULT_GUEST_WISHLIST_STORAGE_KEY;
    const statusEndpoint = String(headerSource?.dataset.wishlistStatusEndpoint || '');

    buttons.forEach((button) => {
        const productId = String(button.dataset.productFavorite || '');
        const storedItems = authenticated ? {} : readStoredWishlist(storageKey);
        const initialState = authenticated
            ? button.dataset.wishlisted === '1'
            : Boolean(storedItems[productId]);

        updateProductCardWishlistButton(
            button,
            initialState,
            authenticated && button.dataset.wishlistStatusLoaded !== '1',
        );

        if (button.dataset.productWishlistReady === 'true') return;
        button.dataset.productWishlistReady = 'true';

        button.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();

            if (button.disabled || button.dataset.wishlistBusy === '1') return;

            const currentState = button.dataset.wishlisted === '1';
            const nextState = !currentState;
            button.dataset.wishlistBusy = '1';
            updateProductCardWishlistButton(button, currentState, true);

            try {
                if (authenticated) {
                    const endpoint = String(button.dataset.wishlistEndpoint || '');
                    if (!endpoint) throw new Error('Wishlist endpoint is unavailable.');

                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const response = await fetch(endpoint, {
                        method: 'PUT',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ wishlisted: nextState }),
                    });

                    if (!response.ok) {
                        if ([401, 403, 419].includes(response.status)) {
                            throw new Error('Please sign in again to update your wishlist.');
                        }

                        throw new Error('Your wishlist could not be updated. Please try again.');
                    }

                    const payload = await response.json();
                    const finalState = Boolean(payload.wishlisted);
                    updateProductCardWishlistButton(button, finalState, false);
                    dispatchWishlistChanged({
                        authenticated: true,
                        count: Math.max(0, Number(payload.wishlist_count || 0)),
                        productId,
                        wishlisted: finalState,
                    });
                    window.showStorefrontToast?.({
                        type: 'success',
                        title: 'Wishlist',
                        message: payload.message || (finalState
                            ? 'Added to your wishlist'
                            : 'Removed from your wishlist'),
                        key: `product-card-wishlist:${productId}`,
                        duration: 3000,
                    });
                    return;
                }

                const items = readStoredWishlist(storageKey);

                if (nextState) {
                    items[productId] = productCardWishlistPayload(button);
                } else {
                    delete items[productId];
                }

                if (!writeStoredWishlist(items, storageKey)) {
                    throw new Error('Browser storage is unavailable. Sign in to save this product.');
                }

                updateProductCardWishlistButton(button, nextState, false);
                dispatchWishlistChanged({
                    authenticated: false,
                    count: Object.keys(items).length,
                    productId,
                    wishlisted: nextState,
                    storageKey,
                });
                window.showStorefrontToast?.({
                    type: 'success',
                    title: 'Wishlist',
                    message: nextState
                        ? 'Added to your wishlist'
                        : 'Removed from your wishlist',
                    key: `product-card-wishlist:${productId}`,
                    duration: 3000,
                });
            } catch (error) {
                updateProductCardWishlistButton(button, currentState, false);
                window.showStorefrontToast?.({
                    type: 'error',
                    title: 'Wishlist unavailable',
                    message: error instanceof Error
                        ? error.message
                        : 'Your wishlist could not be updated.',
                    key: `product-card-wishlist-error:${productId}`,
                    duration: 4200,
                });
            } finally {
                button.dataset.wishlistBusy = '0';
                button.disabled = false;
                button.classList.remove('is-busy');
                button.setAttribute('aria-busy', 'false');
            }
        });
    });

    if (document.documentElement.dataset.productCardWishlistSyncReady !== 'true') {
        document.documentElement.dataset.productCardWishlistSyncReady = 'true';

        window.addEventListener('nextplay:wishlist-changed', (event) => {
            const productId = String(event.detail?.productId || '');
            if (!productId) return;

            document.querySelectorAll('[data-product-favorite]').forEach((button) => {
                if (String(button.dataset.productFavorite || '') !== productId) return;
                updateProductCardWishlistButton(button, Boolean(event.detail?.wishlisted), false);
            });
        });

        window.addEventListener('storage', (event) => {
            if (authenticated || event.key !== storageKey) return;

            const items = readStoredWishlist(storageKey);
            document.querySelectorAll('[data-product-favorite]').forEach((button) => {
                const productId = String(button.dataset.productFavorite || '');
                updateProductCardWishlistButton(button, Boolean(items[productId]), false);
            });
        });
    }

    if (!authenticated || !statusEndpoint) return;

    const pendingButtons = buttons.filter((button) => button.dataset.wishlistStatusLoaded !== '1');
    const productIds = Array.from(new Set(
        pendingButtons
            .map((button) => Number(button.dataset.productFavorite || 0))
            .filter((id) => Number.isInteger(id) && id > 0),
    )).slice(0, 100);

    if (productIds.length === 0) return;

    const statusUrl = new URL(statusEndpoint, window.location.origin);
    productIds.forEach((productId) => statusUrl.searchParams.append('product_ids[]', String(productId)));

    fetch(statusUrl.toString(), {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    })
        .then((response) => {
            if (!response.ok) throw new Error('Wishlist status could not be loaded.');
            return response.json();
        })
        .then((payload) => {
            const wishlistedIds = new Set(
                Array.isArray(payload.product_ids)
                    ? payload.product_ids.map((id) => String(id))
                    : [],
            );

            pendingButtons.forEach((button) => {
                const productId = String(button.dataset.productFavorite || '');
                button.dataset.wishlistStatusLoaded = '1';
                updateProductCardWishlistButton(button, wishlistedIds.has(productId), false);
            });

            if (Number.isFinite(Number(payload.wishlist_count))) {
                dispatchWishlistChanged({
                    authenticated: true,
                    count: Math.max(0, Number(payload.wishlist_count || 0)),
                });
            }
        })
        .catch(() => {
            pendingButtons.forEach((button) => {
                button.dataset.wishlistStatusLoaded = '1';
                updateProductCardWishlistButton(
                    button,
                    button.dataset.wishlisted === '1',
                    false,
                );
            });
        });
};

let productActivityTimer = null;
let productActivityPing = null;
let productActivityVisibilityReady = false;

const setupProductCardActivity = () => {
    const activityUrl = window.NextPlayProductActivityUrl || '';
    if (!activityUrl) return;

    const hasActivityTargets = document.querySelector(
        '[data-product-card][data-product-id], [data-product-view-track][data-product-id], [data-product-detail-activity][data-product-id]'
    );
    if (!hasActivityTargets) return;

    if (productActivityTimer !== null) {
        productActivityPing?.();
        return;
    }

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let running = false;

    const ping = async () => {
        if (running || document.visibilityState === 'hidden') return;

        const cards = Array.from(document.querySelectorAll('[data-product-card][data-product-id]'));
        const trackers = Array.from(document.querySelectorAll('[data-product-view-track][data-product-id]'));
        const detailRows = Array.from(document.querySelectorAll('[data-product-detail-activity][data-product-id]'));
        const ids = Array.from(new Set([...cards, ...trackers, ...detailRows]
            .map((element) => Number(element.dataset.productId || 0))
            .filter((id) => Number.isInteger(id) && id > 0)))
            .slice(0, 40);
        const viewedProductId = Number(trackers[0]?.dataset.productId || 0);

        if (ids.length === 0) return;

        cards.forEach((card) => {
            const row = card.querySelector('[data-product-card-activity]');
            const label = row?.querySelector('[data-product-card-activity-label]');
            if (row && label && label.textContent.trim() !== '') {
                row.dataset.persistedActivity = 'true';
            }
        });

        detailRows.forEach((row) => {
            const label = row.querySelector('[data-product-detail-activity-label]');
            if (label && label.textContent.trim() !== '') {
                row.dataset.persistedActivity = 'true';
            }
        });

        running = true;

        try {
            const response = await fetch(activityUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    product_ids: ids,
                    viewed_product_id: Number.isInteger(viewedProductId) && viewedProductId > 0
                        ? viewedProductId
                        : null,
                }),
            });

            if (!response.ok) return;

            const payload = await response.json();
            const activities = payload.activities || {};

            cards.forEach((card) => {
                const id = String(Number(card.dataset.productId || 0));
                const row = card.querySelector('[data-product-card-activity]');
                const label = row?.querySelector('[data-product-card-activity-label]');
                const activity = activities[id];

                if (!row || !label) return;

                if (activity?.label) {
                    label.textContent = activity.label;
                    row.hidden = false;
                    row.classList.add('has-activity');
                    row.classList.remove('is-live');
                } else if (!row.dataset.persistedActivity) {
                    label.textContent = '';
                    row.hidden = true;
                    row.classList.remove('has-activity');
                    row.classList.remove('is-live');
                }
            });

            detailRows.forEach((row) => {
                const id = String(Number(row.dataset.productId || 0));
                const label = row.querySelector('[data-product-detail-activity-label]');
                const activity = activities[id];

                if (!label) return;

                if (activity?.label) {
                    label.textContent = activity.label;
                    row.hidden = false;
                    row.classList.add('has-activity');
                    row.classList.remove('is-live');
                } else if (!row.dataset.persistedActivity) {
                    label.textContent = '';
                    row.hidden = true;
                    row.classList.remove('has-activity');
                    row.classList.remove('is-live');
                }
            });
        } catch (error) {
            // Visitor activity is optional and must never interrupt storefront browsing.
        } finally {
            running = false;
        }
    };

    productActivityPing = ping;
    ping();
    productActivityTimer = window.setInterval(ping, 60000);

    if (!productActivityVisibilityReady) {
        productActivityVisibilityReady = true;
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') productActivityPing?.();
        });
    }
};

const setupGlobalWishlistHeader = () => {
    const badges = Array.from(document.querySelectorAll('[data-wishlist-count]'));
    const links = Array.from(document.querySelectorAll('[data-wishlist-header-link]'));
    const preview = document.querySelector('[data-wishlist-preview]');
    if (badges.length === 0 && links.length === 0 && !preview) return;

    const source = links[0];
    const authenticated = source?.dataset.wishlistAuthenticated === '1';
    const storageKey = source?.dataset.wishlistStorageKey || DEFAULT_GUEST_WISHLIST_STORAGE_KEY;
    const previewEndpoint = String(source?.dataset.wishlistPreviewEndpoint || '');
    const pageCurrency = String(source?.dataset.wishlistCurrency || 'USD');
    const guestEndpoint = String(source?.dataset.wishlistGuestProducts || '');
    const initialCount = Math.max(0, Number(source?.dataset.wishlistInitialCount || 0));
    const previewCount = preview?.querySelector('[data-wishlist-preview-count]');
    const previewList = preview?.querySelector('[data-wishlist-preview-list]');
    const previewEmpty = preview?.querySelector('[data-wishlist-preview-empty]');
    const previewItems = preview?.querySelector('[data-wishlist-preview-items]');
    const previewRemaining = preview?.querySelector('[data-wishlist-preview-remaining]');
    const previewTemplate = preview?.querySelector('template[data-wishlist-preview-item-template]');
    const previewWrapper = preview?.closest('.storefront-wishlist-hover');
    const previewRequested = () => preview && (!preview.hidden || previewWrapper?.matches(':hover, :focus-within'));
    let previewLoading = false;
    let lastPreviewRefresh = 0;
    let authenticatedPreviewRevision = 0;
    let resolvedGuestSnapshot = '';
    let resolvedGuestProducts = {};

    const money = (value, currency = 'USD') => {
        const selector = document.querySelector('[data-wishlist-currency]');
        if (selector?.dataset.wishlistCurrency === currency && selector.dataset.wishlistSymbol) {
            return selector.dataset.wishlistSymbol + Number(value || 0).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
        }
        try {
            return new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: String(currency || 'USD'),
            }).format(Number(value || 0));
        } catch (error) {
            return `$${Number(value || 0).toFixed(2)}`;
        }
    };

    const renderCount = (count) => {
        const safeCount = Math.max(0, Number(count || 0));
        badges.forEach((badge) => {
            badge.textContent = safeCount > 99 ? '99+' : String(safeCount);
            badge.setAttribute('aria-label', `${safeCount} wishlist item${safeCount === 1 ? '' : 's'}`);
        });
        links.forEach((link) => {
            link.setAttribute('aria-label', `${link.dataset.wishlistActionLabel || 'Wishlist'}, ${safeCount} item${safeCount === 1 ? '' : 's'}`);
        });
        if (previewCount) {
            previewCount.textContent = `${safeCount} item${safeCount === 1 ? '' : 's'}`;
        }
    };

    const renderPreview = (items, totalItems = null) => {
        if (!preview || !previewItems || !previewTemplate?.content?.firstElementChild) return;

        const normalizedItems = Array.isArray(items)
            ? items.filter((item) => item && typeof item === 'object').slice(0, 4)
            : [];
        const safeTotal = Math.max(
            normalizedItems.length,
            Number.isFinite(Number(totalItems)) ? Number(totalItems) : normalizedItems.length,
        );

        previewItems.replaceChildren();

        normalizedItems.forEach((item) => {
            const row = previewTemplate.content.firstElementChild.cloneNode(true);
            const title = String(item.title || 'Saved product');
            const url = String(item.url || '/wishlist');
            const image = String(item.image || window.NextPlayImagePlaceholder || '/images/product-placeholder.svg');
            const imageNode = row.querySelector('[data-wishlist-preview-image]');
            const titleNode = row.querySelector('[data-wishlist-preview-title]');
            const priceNode = row.querySelector('[data-wishlist-preview-price]');

            row.href = url;
            if (imageNode) {
                imageNode.src = image;
                imageNode.alt = String(item.alt || title);
            }
            if (titleNode) titleNode.textContent = title;
            if (priceNode) priceNode.textContent = item.price_pending ? 'Checking price…' : (item.price_available === true ? money(item.price, item.currency) : 'Price unavailable');
            const originalNode = row.querySelector('[data-wishlist-preview-original-price]');
            const originalPrice = Number(item.original_price || 0);
            const currentPrice = Number(item.price || 0);
            if (originalNode) {
                const discounted = item.price_available === true && originalPrice > currentPrice;
                originalNode.classList.toggle('hidden', !discounted);
                originalNode.textContent = discounted ? money(originalPrice, item.currency) : '';
            }

            previewItems.appendChild(row);
        });

        const hasItems = normalizedItems.length > 0;
        previewList?.classList.toggle('hidden', !hasItems);
        previewEmpty?.classList.toggle('hidden', hasItems);

        const remaining = Math.max(0, safeTotal - normalizedItems.length);
        if (previewRemaining) {
            previewRemaining.classList.toggle('hidden', remaining === 0);
            previewRemaining.textContent = `+ ${remaining} more wishlist item${remaining === 1 ? '' : 's'}`;
        }

        renderCount(safeTotal);
    };

    const guestPreviewItems = () => Object.values(readStoredWishlist(storageKey))
        .filter((item) => item && typeof item === 'object')
        .sort((a, b) => String(b.saved_at || '').localeCompare(String(a.saved_at || '')));

    const guestSnapshot = (items) => JSON.stringify(items.map((item) => [item.product_id, item.saved_at]));
    const guestPricesFresh = (items) => resolvedGuestSnapshot === guestSnapshot(items) && Date.now() - lastPreviewRefresh < 15000;

    const renderGuestPreview = (pending = false) => {
        const items = guestPreviewItems();
        const fresh = guestPricesFresh(items);
        // Browser storage is a reference list, never a source of price amounts.
        renderPreview(items.slice(0, 4).map((item) => {
            const resolved = fresh ? resolvedGuestProducts[String(item.product_id)] : null;
            return resolved || { ...item, price: null, price_available: false, original_price: null, price_pending: pending };
        }), items.length);
    };

    const refreshGuestPreview = async () => {
        if (!preview || authenticated || !guestEndpoint || previewLoading) return;
        const saved = guestPreviewItems();
        if (guestPricesFresh(saved)) { renderGuestPreview(); return; }
        const snapshot = guestSnapshot(saved);
        const ids = saved.slice(0, 4).map((item) => Number(item.product_id)).filter((id) => Number.isInteger(id) && id > 0);
        if (!ids.length) { renderGuestPreview(); return; }
        previewLoading = true;
        renderGuestPreview(true);
        try {
            const response = await fetch(guestEndpoint, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify({ product_ids: [...new Set(ids)] }),
            });
            if (!response.ok) return;
            const payload = await response.json();
            if (payload.currency !== pageCurrency || snapshot !== guestSnapshot(guestPreviewItems())) return;
            resolvedGuestProducts = Object.fromEntries(Object.entries(payload.products || {}).filter(([, item]) => item?.currency === pageCurrency));
            resolvedGuestSnapshot = snapshot;
            lastPreviewRefresh = Date.now();
        } catch {
            // Failed or mismatched lookups never display browser-stored pricing.
        } finally {
            previewLoading = false;
            if (snapshot !== guestSnapshot(guestPreviewItems()) && previewRequested()) {
                refreshGuestPreview();
            } else {
                renderGuestPreview();
            }
        }
    };

    const refreshAuthenticatedPreview = async (force = false) => {
        if (!authenticated || !previewEndpoint || previewLoading) return;
        if (!force && Date.now() - lastPreviewRefresh < 15000) return;

        const revision = authenticatedPreviewRevision;
        previewLoading = true;
        try {
            const response = await fetch(previewEndpoint, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) return;
            const payload = await response.json();
            if (payload.currency !== pageCurrency || revision !== authenticatedPreviewRevision) return;
            renderPreview(payload.items || [], payload.total_items || 0);
            lastPreviewRefresh = Date.now();
        } catch (error) {
            // The server-rendered preview remains available if refresh fails.
        } finally {
            previewLoading = false;
            if (revision !== authenticatedPreviewRevision) refreshAuthenticatedPreview(true);
        }
    };

    renderCount(authenticated ? initialCount : storedWishlistCount(storageKey));
    if (!authenticated) renderGuestPreview();

    window.addEventListener('nextplay:wishlist-changed', (event) => {
        const count = Number(event.detail?.count);
        if (Number.isFinite(count)) renderCount(count);

        if (authenticated) {
            authenticatedPreviewRevision++;
            lastPreviewRefresh = 0;
            refreshAuthenticatedPreview(true);
        } else {
            renderGuestPreview();
            if (previewRequested()) refreshGuestPreview();
        }
    });

    window.addEventListener('storage', (event) => {
        if (!authenticated && event.key === storageKey) {
            renderGuestPreview();
            if (previewRequested()) refreshGuestPreview();
        }
    });

    if (preview) {
        // Watch the actual panel-open transition rather than an incidental hover.
        // It works for both click/keyboard and any future header interaction.
        const onOpen = () => {
            if (!preview.hidden) (authenticated ? refreshAuthenticatedPreview : refreshGuestPreview)();
        };
        new MutationObserver(onOpen).observe(preview, { attributeFilter: ['hidden'] });
        onOpen();
        // Existing hover/focus affordances prefetch cheaply without opening
        // the panel or trusting device-stored prices. Opening during the same
        // request simply shares that request.
        const prefetch = authenticated ? refreshAuthenticatedPreview : refreshGuestPreview;
        previewWrapper?.addEventListener('pointerenter', () => prefetch(), { passive: true });
        previewWrapper?.addEventListener('focusin', () => prefetch());
    }
};

const setupWishlistPage = () => {
    const page = document.querySelector('[data-wishlist-page]');
    if (!page || page.dataset.wishlistReady === 'true') return;
    page.dataset.wishlistReady = 'true';

    const authenticated = page.dataset.authenticated === '1';
    const storageKey = page.dataset.storageKey || DEFAULT_GUEST_WISHLIST_STORAGE_KEY;
    const endpoint = page.dataset.productsEndpoint || '';
    const itemsContainer = page.querySelector('[data-wishlist-items]');
    const emptyState = page.querySelector('[data-wishlist-empty]');
    const loadingState = page.querySelector('[data-wishlist-loading]');
    const continueLink = page.querySelector('[data-wishlist-continue]');
    const countNode = page.querySelector('[data-wishlist-page-count]');
    const countLabel = page.querySelector('[data-wishlist-page-count-label]');
    const sortSelect = page.querySelector('[data-wishlist-sort]');
    const template = page.querySelector('template[data-wishlist-guest-template]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const allowedSorts = new Set(['recent', 'oldest', 'price_asc', 'price_desc', 'name_asc']);
    let guestResolvedItems = [];

    const normalizedSort = (value) => allowedSorts.has(String(value || '')) ? String(value) : 'recent';

    const renderCount = (count) => {
        const safeCount = Math.max(0, Number(count || 0));
        if (countNode) countNode.textContent = String(safeCount);
        if (countLabel) countLabel.textContent = safeCount === 1 ? 'item' : 'items';
        emptyState?.classList.toggle('hidden', safeCount > 0);
        continueLink?.classList.toggle('hidden', safeCount === 0);
        dispatchWishlistChanged({ authenticated, count: safeCount, storageKey });
    };

    const money = (value, currency = 'USD') => {
        const selector = document.querySelector('[data-wishlist-currency]');
        if (selector?.dataset.wishlistCurrency === currency && selector.dataset.wishlistSymbol) {
            return selector.dataset.wishlistSymbol + Number(value || 0).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
        }
        try {
            return new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: String(currency || 'USD'),
            }).format(Number(value || 0));
        } catch (error) {
            return `$${Number(value || 0).toFixed(2)}`;
        }
    };

    const showToast = (message, type = 'success') => {
        window.showStorefrontToast?.({
            type,
            title: type === 'success' ? 'Wishlist' : 'Wishlist unavailable',
            message,
            key: 'wishlist-page-action',
        });
    };

    const sortGuestItems = (items, sort) => {
        const selectedSort = normalizedSort(sort);
        const copy = [...items];

        return copy.sort((left, right) => {
            const leftSavedAt = String(left?.saved_at || '');
            const rightSavedAt = String(right?.saved_at || '');

            if (selectedSort === 'name_asc') {
                const byName = String(left?.title || '').localeCompare(String(right?.title || ''), undefined, {
                    sensitivity: 'base',
                });
                return byName || rightSavedAt.localeCompare(leftSavedAt);
            }

            if (selectedSort === 'price_asc' || selectedSort === 'price_desc') {
                const leftPrice = Number(left?.price || 0);
                const rightPrice = Number(right?.price || 0);
                const leftAvailable = left?.price_available === true
                    || (left?.price_available == null && Number.isFinite(leftPrice) && leftPrice > 0);
                const rightAvailable = right?.price_available === true
                    || (right?.price_available == null && Number.isFinite(rightPrice) && rightPrice > 0);

                if (leftAvailable !== rightAvailable) return leftAvailable ? -1 : 1;

                if (leftAvailable && rightAvailable && leftPrice !== rightPrice) {
                    return selectedSort === 'price_desc'
                        ? rightPrice - leftPrice
                        : leftPrice - rightPrice;
                }

                return rightSavedAt.localeCompare(leftSavedAt);
            }

            return selectedSort === 'oldest'
                ? leftSavedAt.localeCompare(rightSavedAt)
                : rightSavedAt.localeCompare(leftSavedAt);
        });
    };

    const syncGuestSortUrl = (sort) => {
        const selectedSort = normalizedSort(sort);
        const url = new URL(window.location.href);

        if (selectedSort === 'recent') {
            url.searchParams.delete('sort');
        } else {
            url.searchParams.set('sort', selectedSort);
        }

        window.history.replaceState(window.history.state, '', url.toString());
        page.dataset.sort = selectedSort;
    };

    const bindAuthenticatedRemove = (button) => {
        if (!button || button.dataset.wishlistRemoveReady === 'true') return;
        button.dataset.wishlistRemoveReady = 'true';

        button.addEventListener('click', async () => {
            const item = button.closest('[data-wishlist-item]');
            const endpointUrl = button.dataset.endpoint || '';
            if (!item || !endpointUrl || button.disabled) return;

            button.disabled = true;
            try {
                const response = await fetch(endpointUrl, {
                    method: 'PUT',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ wishlisted: false }),
                });

                if (!response.ok) throw new Error('This product could not be removed.');
                const payload = await response.json();
                item.remove();

                const responseCount = Number(payload.wishlist_count);
                const fallbackCount = itemsContainer?.querySelectorAll('[data-wishlist-item]').length || 0;
                renderCount(Number.isFinite(responseCount) ? responseCount : fallbackCount);
                showToast(payload.message || 'Removed from your wishlist');
            } catch (error) {
                showToast(error instanceof Error ? error.message : 'This product could not be removed.', 'error');
            } finally {
                button.disabled = false;
            }
        });
    };

    if (sortSelect) {
        sortSelect.value = normalizedSort(page.dataset.sort || sortSelect.value);
        sortSelect.addEventListener('change', () => {
            const selectedSort = normalizedSort(sortSelect.value);

            if (authenticated) {
                const url = new URL(window.location.href);
                if (selectedSort === 'recent') {
                    url.searchParams.delete('sort');
                } else {
                    url.searchParams.set('sort', selectedSort);
                }
                window.location.assign(url.toString());
                return;
            }

            syncGuestSortUrl(selectedSort);
            renderGuestCards();
        });
    }

    if (authenticated) {
        page.querySelectorAll('[data-wishlist-remove]').forEach(bindAuthenticatedRemove);
        loadingState?.classList.add('hidden');
        renderCount(itemsContainer?.querySelectorAll('[data-wishlist-item]').length || 0);
        return;
    }

    const populateGuestCard = (card, item) => {
        const key = String(item?.key || item?.product_id || '');
        const url = String(item?.url || '#');
        const title = String(item?.title || 'Saved product');
        const image = String(item?.image || window.NextPlayImagePlaceholder || '');
        const category = String(item?.category || '').trim();
        const price = Number(item?.price || 0);
        const hasPrice = item?.price_available === true
            || (item?.price_available == null && Number.isFinite(price) && price > 0);

        card.dataset.productKey = key;
        card.dataset.wishlistSavedAt = String(item?.saved_at || '');
        card.dataset.wishlistSortPrice = Number.isFinite(price) ? String(price) : '0';
        card.dataset.wishlistSortTitle = title;

        card.querySelectorAll('[data-wishlist-product-link], [data-wishlist-product-title], [data-wishlist-view-product]').forEach((link) => {
            link.href = url;
        });

        const productLink = card.querySelector('[data-wishlist-product-link]');
        if (productLink) productLink.setAttribute('aria-label', `View ${title}`);

        const imageNode = card.querySelector('[data-wishlist-product-image]');
        if (imageNode) {
            imageNode.src = image;
            imageNode.alt = String(item?.alt || title);
        }

        const titleNode = card.querySelector('[data-wishlist-product-title]');
        if (titleNode) titleNode.textContent = title;

        const categoryNode = card.querySelector('[data-wishlist-product-category]');
        if (categoryNode) {
            categoryNode.textContent = category || 'Product';
            categoryNode.classList.toggle('invisible', category === '');
        }

        const knownPrice = card.querySelector('[data-wishlist-price-known]');
        const unknownPrice = card.querySelector('[data-wishlist-price-unknown]');
        const priceNode = card.querySelector('[data-wishlist-product-price]');

        knownPrice?.classList.toggle('hidden', !hasPrice);
        unknownPrice?.classList.toggle('hidden', hasPrice);
        if (priceNode) priceNode.textContent = hasPrice ? money(price, item?.currency) : '';
        const originalPrice = Number(item?.original_price || 0);
        const originalNode = card.querySelector('[data-wishlist-original-price]');
        if (originalNode) {
            const discounted = originalPrice > price;
            originalNode.classList.toggle('hidden', !discounted);
            originalNode.textContent = discounted ? money(originalPrice, item?.currency) : '';
        }

        const removeButton = card.querySelector('[data-wishlist-remove]');
        if (removeButton) {
            removeButton.dataset.productKey = key;
            removeButton.setAttribute('aria-label', `Remove ${title} from wishlist`);
            removeButton.addEventListener('click', () => {
                const storedItems = readStoredWishlist(storageKey);
                delete storedItems[key];

                if (!writeStoredWishlist(storedItems, storageKey)) {
                    showToast('Browser storage is unavailable.', 'error');
                    return;
                }

                guestResolvedItems = guestResolvedItems.filter((saved) => String(saved?.key || '') !== key);
                card.remove();
                renderCount(Object.keys(storedItems).length);
                showToast('Removed from your wishlist');
            });
        }
    };

    function renderGuestCards() {
        if (!itemsContainer) return;

        itemsContainer.replaceChildren();
        const selectedSort = normalizedSort(sortSelect?.value || page.dataset.sort || 'recent');

        sortGuestItems(guestResolvedItems, selectedSort).forEach((item) => {
            if (!template?.content?.firstElementChild) return;
            const card = template.content.firstElementChild.cloneNode(true);
            populateGuestCard(card, item);
            itemsContainer.appendChild(card);
        });
    }

    const renderGuestItems = async () => {
        loadingState?.classList.remove('hidden');
        const storedItems = readStoredWishlist(storageKey);
        const entries = Object.entries(storedItems);
        let resolvedProducts = {};

        const productIds = entries
            .map(([, item]) => Number(item?.product_id || 0))
            .filter((id) => Number.isInteger(id) && id > 0);

        if (endpoint && productIds.length > 0) {
            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ product_ids: [...new Set(productIds)] }),
                });

                if (response.ok) {
                    const payload = await response.json();
                    const pageCurrency = document.querySelector('[data-wishlist-currency]')?.dataset.wishlistCurrency || 'USD';
                    resolvedProducts = payload.currency === pageCurrency ? (payload.products || {}) : {};
                }
            } catch (error) {
                resolvedProducts = {};
            }
        }

        guestResolvedItems = entries.map(([key, stored]) => {
            const resolved = resolvedProducts[String(stored?.product_id || '')] || {};
            const resolvedHasAvailability = Object.prototype.hasOwnProperty.call(resolved, 'price_available');

            return {
                key,
                ...stored,
                price: null, original_price: null,
                ...resolved,
                saved_at: stored?.saved_at || resolved?.saved_at || '',
                price_available: resolvedHasAvailability
                    ? Boolean(resolved.price_available)
                    : false,
            };
        });

        renderGuestCards();
        loadingState?.classList.add('hidden');
        renderCount(entries.length);
    };

    renderGuestItems();
    window.addEventListener('storage', (event) => {
        if (event.key === storageKey) renderGuestItems();
    });
};

const setupProductDetailActions = () => {};

const trackHeaderInteraction = (eventName, payload = {}) => {
    const name = eventName || 'header_navigation_click';
    const data = {
        location: 'header',
        ...payload,
    };

    try {
        if (Array.isArray(window.dataLayer)) {
            window.dataLayer.push({ event: name, ...data });
        }
    } catch (error) {
        // Analytics must never block navigation.
    }

    try {
        if (typeof window.gtag === 'function') {
            window.gtag('event', name, data);
        }
    } catch (error) {
        // Analytics must never block navigation.
    }

    window.dispatchEvent(new CustomEvent('nextplay:header-analytics', {
        detail: { event: name, ...data },
    }));
};

const setupSingleSubmitForms = () => {
    document.querySelectorAll('form[data-single-submit]').forEach((form) => {
        if (form.dataset.singleSubmitReady === 'true') return;
        form.dataset.singleSubmitReady = 'true';

        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }

            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');

            window.requestAnimationFrame(() => {
                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
                    button.disabled = true;
                    button.setAttribute('aria-disabled', 'true');

                    if (button instanceof HTMLButtonElement) {
                        button.dataset.originalText = button.textContent || '';
                        button.textContent = button.dataset.submittingLabel || 'Please wait…';
                    }
                });
            });
        });
    });
};

const setupHeaderAnalytics = () => {
    document.querySelectorAll('[data-header-analytics]').forEach((element) => {
        if (element.dataset.headerAnalyticsReady === 'true') return;
        element.dataset.headerAnalyticsReady = 'true';

        const eventName = element.dataset.headerAnalytics || 'header_navigation_click';
        const label = element.dataset.headerAnalyticsLabel || element.textContent?.trim() || '';

        if (element.matches('form')) {
            element.addEventListener('submit', () => {
                const input = element.querySelector('input[name="q"]');
                trackHeaderInteraction(eventName, {
                    label,
                    search_term: input?.value?.trim() || '',
                });
            });
            return;
        }

        element.addEventListener('click', () => {
            trackHeaderInteraction(eventName, {
                label,
                href: element.getAttribute('href') || '',
                text: element.textContent?.trim()?.replace(/\s+/g, ' ') || label,
            });
        });
    });
};

const setupProductCollectionSliders = () => {
    document.querySelectorAll('[data-product-slider]').forEach((slider) => {
        if (slider.dataset.productSliderReady === 'true') return;

        const track = slider.querySelector('[data-product-slider-track]');
        const previousButton = slider.querySelector('[data-product-slider-prev]');
        const nextButton = slider.querySelector('[data-product-slider-next]');

        if (!track || !previousButton || !nextButton) return;

        const items = Array.from(track.querySelectorAll('.home-product-slider-item'));
        if (items.length === 0) return;

        slider.dataset.productSliderReady = 'true';

        const tolerance = 3;

        const cardStep = () => {
            const firstItem = items[0];
            if (!firstItem) return Math.max(240, track.clientWidth * .85);

            const styles = window.getComputedStyle(track);
            const gap = Number.parseFloat(styles.columnGap || styles.gap || '0') || 0;

            return firstItem.getBoundingClientRect().width + gap;
        };

        const updateControls = () => {
            const hasOverflow = track.scrollWidth > track.clientWidth + tolerance;

            previousButton.hidden = !hasOverflow;
            nextButton.hidden = !hasOverflow;

            if (!hasOverflow) {
                previousButton.disabled = true;
                nextButton.disabled = true;
                return;
            }

            const maximumScroll = Math.max(0, track.scrollWidth - track.clientWidth);
            previousButton.disabled = track.scrollLeft <= tolerance;
            nextButton.disabled = track.scrollLeft >= maximumScroll - tolerance;
        };

        const scrollByCard = (direction) => {
            track.scrollBy({
                left: cardStep() * direction,
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            });
        };

        previousButton.addEventListener('click', () => scrollByCard(-1));
        nextButton.addEventListener('click', () => scrollByCard(1));

        track.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                scrollByCard(-1);
            }

            if (event.key === 'ArrowRight') {
                event.preventDefault();
                scrollByCard(1);
            }
        });

        let updateFrame = null;
        track.addEventListener('scroll', () => {
            if (updateFrame) window.cancelAnimationFrame(updateFrame);
            updateFrame = window.requestAnimationFrame(updateControls);
        }, { passive: true });

        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(updateControls);
            observer.observe(track);
            items.forEach(item => observer.observe(item));
        } else {
            window.addEventListener('resize', updateControls, { passive: true });
        }

        updateControls();
        window.requestAnimationFrame(updateControls);
    });
};


let liveProductSectionsRefreshing = false;
let liveProductSectionsTimer = null;
let liveProductSectionsChannel = null;

const refreshLiveProductSection = async (section) => {
    const endpoint = section.dataset.liveProductRefreshUrl || '';
    if (!endpoint) return;

    const url = new URL(endpoint, window.location.origin);
    const signature = section.dataset.liveProductSignature || '';

    if (signature) url.searchParams.set('signature', signature);
    url.searchParams.set('_', String(Date.now()));

    const response = await fetch(url.toString(), {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) return;

    const payload = await response.json();
    if (!payload?.changed || !payload?.html) {
        if (payload?.signature) section.dataset.liveProductSignature = payload.signature;
        return;
    }

    const template = document.createElement('template');
    template.innerHTML = String(payload.html).trim();
    const replacement = template.content.firstElementChild;

    if (!replacement?.matches('[data-live-product-section]')) return;

    section.replaceWith(replacement);
    setupProductCollectionSliders();
    setupStorefrontImageLoaders(replacement);
    setupProductCardWishlists();

    window.dispatchEvent(new CustomEvent('nextplay:latest-products-updated', {
        detail: {
            signature: payload.signature || '',
            checkedAt: payload.checked_at || '',
        },
    }));
};

const refreshLiveProductSections = async () => {
    if (liveProductSectionsRefreshing || document.visibilityState === 'hidden') return;

    const sections = Array.from(document.querySelectorAll('[data-live-product-section]'));
    if (sections.length === 0) return;

    liveProductSectionsRefreshing = true;

    try {
        await Promise.all(sections.map(async (section) => {
            try {
                await refreshLiveProductSection(section);
            } catch (error) {
                // Live homepage updates are an enhancement and must never block browsing.
            }
        }));
    } finally {
        liveProductSectionsRefreshing = false;
    }
};

const setupLiveProductSections = () => {
    const sections = Array.from(document.querySelectorAll('[data-live-product-section]'));
    if (sections.length === 0 || liveProductSectionsTimer !== null) return;

    const refreshInterval = Math.max(3000, Math.min(...sections.map((section) => {
        const value = Number(section.dataset.liveProductRefreshMs || 5000);
        return Number.isFinite(value) ? value : 5000;
    })));

    liveProductSectionsTimer = window.setInterval(refreshLiveProductSections, refreshInterval);

    window.addEventListener('focus', refreshLiveProductSections, { passive: true });
    window.addEventListener('pageshow', refreshLiveProductSections, { passive: true });
    window.addEventListener('storage', (event) => {
        if (event.key === 'nextplay:catalog-updated-at') refreshLiveProductSections();
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refreshLiveProductSections();
    });

    if ('BroadcastChannel' in window) {
        liveProductSectionsChannel = new BroadcastChannel('nextplay:storefront-updates');
        liveProductSectionsChannel.addEventListener('message', (event) => {
            if (event.data?.type === 'catalog-updated') refreshLiveProductSections();
        });
    }
};

// The catalog filter is a floating desktop rail, not a nested scroll pane.
// Product-grid scrolling must never move the filter's starting options out
// of view. Only scrolling *over the filter itself* pans an unusually long
// filter, using the PAGE scrollbar and never a second scrollbar.
const setupCatalogStickyFilterRails = () => {
    const rails = [...document.querySelectorAll('.np-product-layout.has-filters > .np-filter-shell--clean')];
    if (!rails.length) return;

    const desktop = window.matchMedia('(min-width: 1024px)');
    const margin = 16;
    const states = rails.map((rail) => ({
        rail,
        grid: rail.parentElement,
        minimum: 0,
        maximum: 0,
        offset: null,
        touchY: null,
    }));
    let frame = 0;

    const clamp = (number, low, high) => Math.max(low, Math.min(high, number));
    const headerBottom = () => {
        const header = document.querySelector('.storefront-site-header');
        // Prefer the published visible height: the header may be mid-transition
        // or translated so that only its navigation row is on screen.
        const published = Number.parseFloat(document.documentElement?.style.getPropertyValue('--np-header-offset'));
        const bottom = Number.isFinite(published) ? published
            : (header ? Math.max(0, header.getBoundingClientRect().bottom) : 0);
        return Math.min(window.innerHeight - 48, Math.max(margin, bottom + margin));
    };
    const setOffset = (state, offset, headerMotion = false) => {
        const next = clamp(offset, state.minimum, state.maximum);
        if (state.offset === next) return;
        state.rail.classList.toggle('np-filter-rail--following-header', headerMotion);
        state.offset = next;
        state.rail.style.setProperty('--np-catalog-filter-sticky-top', `${next}px`);
    };

    const measure = () => {
        frame = 0;
        const top = headerBottom();
        const bottom = window.innerHeight - margin;
        states.forEach((state) => {
            const { rail, grid } = state;
            if (!rail.isConnected) return;
            if (!desktop.matches) {
                rail.style.removeProperty('--np-catalog-filter-sticky-top');
                rail.classList.remove('np-filter-rail--long', 'np-filter-rail--compact', 'np-filter-rail--following-header');
                grid?.style.removeProperty('min-height');
                state.offset = null;
                return;
            }
            const height = rail.getBoundingClientRect().height;
            state.maximum = top;
            state.minimum = Math.min(top, bottom - height);
            rail.classList.toggle('np-filter-rail--long', state.minimum < top);
            rail.classList.toggle('np-filter-rail--compact', state.minimum === top);
            setOffset(state, state.offset === null || state.followHeader ? top : state.offset, state.followHeader);
            state.followHeader = false;

            // A short result list must still have enough page length to
            // expose every expanded filter option without an inner scrollbar.
            if (grid) {
                const results = [...grid.children].find((child) => child !== rail);
                const resultHeight = results?.getBoundingClientRect().height ?? 0;
                const required = height + (state.minimum < top ? bottom - top : 0);
                if (resultHeight + 1 < required && state.minimum < top) {
                    grid.style.minHeight = `${Math.ceil(required)}px`;
                } else {
                    grid.style.removeProperty('min-height');
                }
            }
        });
    };
    const scheduleMeasure = () => {
        if (frame) return;
        frame = window.requestAnimationFrame(measure);
    };
    const pan = (state, delta) => {
        if (!desktop.matches || state.offset === null || state.minimum >= state.maximum) return;
        // Wait for the rail to enter its sticky region, rather than shifting
        // it upwards while the page has not reached the listing yet.
        if (delta > 0 && state.rail.getBoundingClientRect().top > state.maximum + 2) return;
        setOffset(state, state.offset - delta);
    };
    const reset = () => {
        if (!desktop.matches) return;
        states.forEach((state) => {
            if (state.offset !== null) setOffset(state, state.maximum);
        });
    };

    states.forEach((state) => {
        const { rail } = state;
        rail.addEventListener('wheel', (event) => {
            if (event.ctrlKey) return; // trackpad pinch-to-zoom
            const multiplier = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? window.innerHeight : 1;
            pan(state, event.deltaY * multiplier);
            // Do not cancel the event: only the document/page scrolls.
        }, { passive: true });
        rail.addEventListener('touchstart', (event) => {
            state.touchY = event.touches[0]?.clientY ?? null;
        }, { passive: true });
        rail.addEventListener('touchmove', (event) => {
            const y = event.touches[0]?.clientY;
            if (state.touchY === null || y === undefined) return;
            pan(state, state.touchY - y);
            state.touchY = y;
        }, { passive: true });
        rail.addEventListener('touchend', () => { state.touchY = null; }, { passive: true });
        rail.addEventListener('keydown', (event) => {
            if (['PageDown', 'PageUp', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
                const amount = event.key.startsWith('Page') ? window.innerHeight * 0.75 : 50;
                pan(state, amount * (event.key.endsWith('Down') ? 1 : -1));
            }
        });
        rail.addEventListener('focusin', (event) => {
            if (!desktop.matches) return;
            window.requestAnimationFrame(() => {
                if (!rail.contains(event.target)) return;
                const rect = event.target.getBoundingClientRect();
                const top = state.maximum + margin;
                const bottom = window.innerHeight - margin;
                if (rect.bottom > bottom) pan(state, rect.bottom - bottom);
                else if (rect.top < top) pan(state, rect.top - top);
            });
        });
        rail.addEventListener('toggle', scheduleMeasure, true);
        // Expanding/collapsing a group does not change its scroll position.
        // In particular, never rebase the sticky top on window.scrollY.
    });

    // A product-list wheel should keep the filter's *first* options visible;
    // only deliberate interaction within the filter can reveal its lower
    // options. This also avoids hiding category rows during page browsing.
    window.addEventListener('wheel', (event) => {
        if (!states.some((state) => state.rail.contains(event.target))) reset();
    }, { capture: true, passive: true });
    window.addEventListener('keydown', (event) => {
        if (!states.some((state) => state.rail.contains(event.target))) reset();
    }, { capture: true });
    window.addEventListener('resize', scheduleMeasure, { passive: true });
    window.addEventListener('pageshow', scheduleMeasure, { passive: true });
    // A rail resting at the top follows the header; a panned one keeps its place.
    window.addEventListener('np:header-offset', () => {
        states.forEach((state) => { state.followHeader = state.offset === state.maximum; });
        measure();
    });
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(scheduleMeasure);
        states.forEach(({ rail }) => observer.observe(rail));
    }
    measure();
};

const bootStorefront = () => {
    setupGlobalImageFallbacks();
    setupSmartStorefrontHeader();
    setupAnnouncementMarquee();
    setupHeroCarousels();
    setupHeroCardCarousels();
    setupHomepageSliders();
    setupProductCollectionSliders();
    setupLiveProductSections();
    setupHomepageFaqs();
    setupStorefrontSearchSuggestions();
    setupProductCatalogPartialUpdates();
    setupCatalogStickyFilterRails();
    setupHeaderAnalytics();
    setupCustomerRegistration();
    setupCustomerAuthInlineValidation();
    setupResetPassword();
    setupRegistrationWizard();
    setupUnifiedFormValidation();
    setupSingleSubmitForms();
    setupGlobalWishlistHeader();
    setupWishlistPage();
    setupStorefrontImageLoaders();
    setupProductCardWishlists();
    setupProductCardActivity();
    setupProductDetailActions();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootStorefront, { once: true });
} else {
    bootStorefront();
}

async function writeStorefrontClipboard(value) {
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(value);
                return true;
            } catch { /* Try the traditional browser fallback. */ }
        }

        const priorFocus = document.activeElement;
        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        textarea.style.top = '0';
        textarea.style.pointerEvents = 'none';
        document.body.appendChild(textarea);
        textarea.select();

        let copied = false;
        try {
            copied = document.execCommand('copy');
        } finally {
            textarea.remove();
            priorFocus?.focus({preventScroll:true});
        }

        if (!copied) throw new Error('Clipboard access is unavailable.');
        return true;
    }

document.addEventListener('click', async (event) => {
    const button = event.target instanceof Element ? event.target.closest('button[data-copy-order-number]') : null;
    if (!button || button.disabled) return;
    const status = button.parentElement?.querySelector('[data-copy-order-status]');
    // Same feedback as the product page SKU copy: the icon turns into a tick.
    const showCopied = (copied) => {
        button.toggleAttribute('data-copied', copied);
        button.title = copied ? 'Order number copied' : 'Copy order number';
        button.setAttribute('aria-label', button.title);
        if (status) status.textContent = copied ? 'Order number copied to clipboard.' : '';
    };
    window.clearTimeout(Number(button.dataset.copyTimer));
    showCopied(false);
    try {
        await writeStorefrontClipboard(button.dataset.copyOrderNumber);
        showCopied(true);
        button.dataset.copyTimer = window.setTimeout(() => showCopied(false), 1600);
    } catch {
        window.showStorefrontToast?.({type: 'error', title: 'Could not copy order number', message: 'Please select and copy the order number manually.', key: 'order-number-copied'});
    }
});

window.referralShareActions = (config = {}) => ({
    busy: false,
    copied: false,

    normalizedPayload() {
        return {
            title: String(config.title || 'NEXTPLAY Refer a Friend'),
            text: String(config.text || 'Use my NEXTPLAY referral link.'),
            url: String(config.url || window.location.href),
        };
    },

    announce(message, type = 'success', title = 'Refer a Friend') {
        window.showStorefrontToast?.({
            type,
            title,
            message,
            key: 'account-referral-share',
            duration: 3000,
        });
    },

    async writeClipboard(value) {
        return writeStorefrontClipboard(value);
    },

    async copyLink() {
        if (this.busy) return;
        this.busy = true;

        try {
            await this.writeClipboard(this.normalizedPayload().url);
            this.copied = true;
            this.announce('Referral link copied to your clipboard.');
            window.setTimeout(() => { this.copied = false; }, 2200);
        } catch (error) {
            this.announce('The link could not be copied. Select the link and copy it manually.', 'error', 'Copy unavailable');
        } finally {
            this.busy = false;
        }
    },

    async shareLink() {
        if (this.busy) return;
        this.busy = true;
        const payload = this.normalizedPayload();

        try {
            if (typeof navigator.share === 'function') {
                await navigator.share(payload);
                return;
            }

            await this.writeClipboard(payload.url);
            this.copied = true;
            this.announce('Sharing is not available in this browser, so the referral link was copied instead.', 'info');
            window.setTimeout(() => { this.copied = false; }, 2200);
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') return;
            this.announce('The referral link could not be shared. Please try copying it instead.', 'error', 'Share unavailable');
        } finally {
            this.busy = false;
        }
    },
});

Alpine.start();

// Copy the guest's secure quotation URL only on explicit user interaction.
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-quote-copy-link]');
    if (!button) return;
    const field = document.getElementById('np-quote-link');
    if (!field?.value) return;
    try {
        if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
        await navigator.clipboard.writeText(field.value);
        button.textContent = 'Copied';
    } catch {
        field.focus();
        field.select();
        button.textContent = 'Select & Copy';
    }
});


// Reuse the existing, idempotent card setup once a homepage tab appends SSR cards.
document.addEventListener('nextplay:homepage-cards-rendered', (event) => {
    setupStorefrontImageLoaders(event.detail?.grid || document);
    setupProductCardWishlists();
});
