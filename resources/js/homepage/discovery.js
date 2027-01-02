/** Enhance the real catalogue anchors; a blocked script, modified click or old
 * browser navigates to the same catalogue page without a JavaScript dependency. */
import { setupStorefrontImageLoaders } from '../storefront-image-loaders.js';

function previewMedia(img, className) {
    const media = document.createElement('span');
    media.className = className;
    media.setAttribute('data-card-image-loader', '');
    img.setAttribute('data-card-image', '');
    media.append(img);
    return media;
}

export default function initDiscovery(root = document) {
    root.querySelectorAll('.nps-home-studio [data-discovery-section]').forEach((section) => {
        const dialog = section.querySelector('[data-discovery-dialog]');
        if (!dialog || typeof dialog.showModal !== 'function' || dialog.dataset.bound) return;
        const body = dialog.querySelector('[data-discovery-dialog-body]');
        const title = dialog.querySelector('[data-discovery-dialog-title]');
        if (!body || !title) return;
        dialog.dataset.bound = '1';
        let opener;
        let active;
        const products = new WeakMap();
        const templates = new Map(Array.from(section.querySelectorAll('template[id]'), t => [t.id, t]));
        const cancel = () => { active?.abort(); active = null; };
        const catalogueURL = (input) => {
            if (typeof input !== 'string' || !input.trim()) return null;
            try {
                const url = new URL(input, location.href);
                return url.origin === location.origin && /^https?:$/.test(url.protocol) ? url.href : null;
            } catch { return null; }
        };
        const mediaURL = (input) => {
            if (typeof input !== 'string' || !input.trim()) return null;
            try {
                const url = new URL(input, location.href);
                return /^https?:$/.test(url.protocol) ? url.href : null;
            } catch { return null; }
        };
        const renderRow = (item, sportCategory = false) => {
            if (!item || typeof item.title !== 'string') return null;
            const href = catalogueURL(item.url);
            if (!href) return null;
            const link = document.createElement('a');
            link.className = 'np-discovery__row';
            link.href = href;
            const image = mediaURL(item.image);
            if (image) {
                const img = document.createElement('img');
                img.src = image; img.alt = ''; img.width = 70; img.height = 70;
                img.loading = 'lazy'; img.decoding = 'async'; link.append(previewMedia(img, 'np-discovery__row-media'));
            }
            const name = document.createElement('span');
            name.textContent = item.title;
            if (sportCategory && item.product_count != null && Number.isSafeInteger(Number(item.product_count)) && Number(item.product_count) >= 0) {
                const amount = Number(item.product_count);
                const count = document.createElement('small');
                count.textContent = `${amount.toLocaleString('en-US')} ${amount === 1 ? 'product' : 'products'}`;
                name.append(count);
            } else if (!sportCategory && typeof item.price_label === 'string' && item.price_label.trim()) {
                const price = document.createElement('small');
                price.textContent = item.price_label; name.append(price);
            }
            link.append(name);
            if (!sportCategory) {
                link.dataset.discoveryProduct = '';
                link.setAttribute('aria-haspopup', 'dialog');
                products.set(link,item);
            }
            return link;
        };
        const loadPreview = async (endpoint, holder, sportCategory = false) => {
            const url = catalogueURL(endpoint);
            if (!url) return;
            const request = new AbortController();
            active = request;
            const status = document.createElement('p');
            status.className = 'np-discovery__status';
            status.setAttribute('role', 'status');
            status.textContent = sportCategory ? 'Loading collections…' : 'Loading products…';
            // A sport's own catalogue link stays immediately available until its
            // real child collections arrive, including on empty/error responses.
            const fullSportLink = sportCategory ? holder.querySelector('.np-discovery__row') : null;
            if (sportCategory) holder.prepend(status);
            else holder.replaceChildren(status);
            try {
                const response = await fetch(url, {
                    method:'GET', credentials:'same-origin', mode:'same-origin', redirect:'error',
                    headers:{ Accept:'application/json', 'X-Requested-With':'XMLHttpRequest' },
                    signal:request.signal,
                });
                if (!response.ok) throw new Error('Preview unavailable');
                const payload = await response.json();
                if (!Array.isArray(payload.items)) throw new Error('Invalid preview');
                if (active !== request || !dialog.open) return;
                const items = sportCategory ? payload.items : payload.items.slice(0,12);
                const rows = items.map(item => renderRow(item, sportCategory)).filter(Boolean);
                if (rows.length) {
                    holder.replaceChildren(...rows, ...(fullSportLink ? [fullSportLink] : []));
                    setupStorefrontImageLoaders(holder);
                }
                else if (sportCategory) status.remove();
                else status.textContent = 'There are no products to preview in this collection.';
            } catch (error) {
                if (active !== request || !dialog.open || error.name === 'AbortError') return;
                status.textContent = 'The preview couldn’t load. You can still browse the full collection.';
            } finally {
                if (active === request) active = null;
            }
        };
        const element = (tag, value, className) => {
            const node = document.createElement(tag);
            if (value != null) node.textContent = value;
            if (className) node.className = className;
            return node;
        };
        const showProduct = (item) => {
            const url = catalogueURL(item.url);
            if (!url) return;
            const layout = element('div', null, 'np-discovery__product');
            const image = mediaURL(item.image);
            if (image) {
                const img = element('img');
                img.src = image; img.width = 400; img.height = 400; img.alt = item.title; img.decoding = 'async';
                layout.append(previewMedia(img, 'np-discovery__product-media'));
            }
            const details = element('div', null, 'np-discovery__details');
            const heading = element('h3',item.title);
            details.append(heading);
            if (item.sku) details.append(element('p',item.sku));
            if (item.description) details.append(element('p',item.description));
            if (item.price_label) details.append(element('strong',item.price_label));
            else details.append(element('p','Price unavailable for the selected market.'));
            const open = element('a','Customize product','np-discovery__browse');
            open.href = url; details.append(open);
            const wishlist = catalogueURL(item.wishlist_url);
            if (wishlist && Number.isInteger(Number(item.id)) && Number(item.id)>0 && item.currency &&
                item.unit_price != null && Number.isFinite(Number(item.unit_price))) {
                const save = element('button',null,'np-discovery__save');
                save.type = 'button';
                Object.assign(save.dataset, {
                    productFavorite:String(item.id), wishlistEndpoint:wishlist, wishlistProductTitle:item.title,
                    wishlistProductSlug:item.slug || '', wishlistProductSummary:item.description || '',
                    wishlistProductImage:image || '', wishlistProductUrl:url, wishlistProductPrice:String(item.unit_price),
                    wishlistProductCurrency:item.currency,
                });
                save.setAttribute('aria-pressed','false');
                save.append(element('span','Save to wishlist','np-discovery__save-add'),element('span','Remove from wishlist','np-discovery__save-remove'));
                details.append(save);
            }
            layout.append(details); body.replaceChildren(layout); title.textContent='Product details';
            setupStorefrontImageLoaders(layout);
            dialog.scrollTop = 0;
            dialog.querySelector('[data-discovery-close]')?.focus({preventScroll:true});
            if (details.querySelector('[data-product-favorite]')) {
                document.dispatchEvent(new CustomEvent('nextplay:homepage-cards-rendered',{detail:{grid:layout}}));
            }
        };
        // Templates don't request their images until the shopper opens a preview.
        for (const trigger of section.querySelectorAll('[data-discovery-target]')) {
            if (templates.has(trigger.dataset.discoveryTarget)) trigger.setAttribute('aria-haspopup','dialog');
        }
        section.addEventListener('click', (event) => {
            const productLink = event.target instanceof Element && event.target.closest('[data-discovery-product]');
            if (productLink && dialog.open && products.has(productLink) && !event.defaultPrevented && event.button === 0 &&
                !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
                event.preventDefault(); showProduct(products.get(productLink)); return;
            }
            const trigger = event.target instanceof Element && event.target.closest('[data-discovery-target]');
            if (!trigger || !section.contains(trigger) || event.defaultPrevented || event.button !== 0 ||
                event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const template = templates.get(trigger.dataset.discoveryTarget);
            if (!template) return;
            event.preventDefault();
            cancel();
            opener = trigger;
            title.textContent = trigger.dataset.discoveryTitle;
            body.replaceChildren(template.content.cloneNode(true));
            if (!dialog.open) dialog.showModal();
            setupStorefrontImageLoaders(body);
            dialog.scrollTop = 0;
            const sportHolder = body.querySelector('[data-discovery-sports]');
            const holder = sportHolder || body.querySelector('[data-discovery-products]');
            if (trigger.dataset.discoveryPreview && holder) loadPreview(trigger.dataset.discoveryPreview, holder, Boolean(sportHolder));
        });
        dialog.querySelector('[data-discovery-close]')?.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target !== dialog) return;
            const r = dialog.getBoundingClientRect();
            if (event.clientX < r.left || event.clientX > r.right ||
                event.clientY < r.top || event.clientY > r.bottom) dialog.close();
        });
        dialog.addEventListener('close', () => {
            cancel();
            body.replaceChildren();
            setupStorefrontImageLoaders(body);
            if (opener?.isConnected) opener.focus({preventScroll:true});
        });
    });
}
