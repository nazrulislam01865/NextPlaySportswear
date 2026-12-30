// Hydrate only the selected homepage gallery. Laravel supplies the canonical
// cards and their prices for the current market; no hidden feeds or polling.
const INITIAL_PAGE_SIZE = 8;
const PAGE_SIZE = 16;
const PREFETCH_MAX_AGE = 30_000;

export default function initMerch() {
    const root = document.querySelector('[data-home-gear]');
    if (!root || root.dataset.enhanced || !window.fetch || !window.AbortController) return;

    const tabs = [...root.querySelectorAll('[data-gear-tab]')];
    const tabList = root.querySelector('[data-gear-tabs]');
    const panel = root.querySelector('[data-gear-panel]');
    const grid = root.querySelector('[data-gear-grid]');
    const more = root.querySelector('[data-gear-more]');
    const moreRow = root.querySelector('[data-gear-more-row]');
    const empty = root.querySelector('[data-gear-empty]');
    const status = root.querySelector('[data-gear-status]');
    const endpoint = new URL(root.dataset.gearEndpoint, location.href);
    const byKey = (key) => tabs.find((tab) => tab.dataset.gearTab === key);
    if (!tabs.length || !tabList || !panel || !grid || !more || !moreRow || !empty || !status ||
        !byKey(root.dataset.active) || endpoint.origin !== location.origin) return;
    root.dataset.enhanced = 'true';

    let active = root.dataset.active;
    let page = Number(root.dataset.page) || 1;
    let pending = null;
    let ahead = null;
    let cancelIdle = null;
    let attempted = false;
    let suspended = false;

    const updateTabs = () => {
        tabs.forEach((tab) => {
            const selected = tab.dataset.gearTab === active;
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', String(selected));
            tab.setAttribute('aria-controls', panel.id);
            tab.tabIndex = selected ? 0 : -1;
            if (selected) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        });
        panel.setAttribute('aria-labelledby', byKey(active).id);
    };
    tabList.setAttribute('role', 'tablist');
    panel.setAttribute('role', 'tabpanel');
    updateTabs();

    const makeHref = (key, targetPage = 1) => {
        const url = new URL(root.dataset.gearHome, location.href);
        url.searchParams.set('gear', key);
        if (targetPage > 1) url.searchParams.set('gear_page', String(targetPage));
        else url.searchParams.delete('gear_page');
        url.hash = 'products';
        return url;
    };

    const nextPage = () => {
        const next = Number(more.dataset.page);
        return !moreRow.hidden && next === page + 1 ? next : null;
    };

    // One request entry owns the controller and raw response text. Even a
    // completed prefetch must not create DOM nodes (or request product images).
    const fetchBatch = (key, targetPage) => {
        const abort = new AbortController();
        const entry = { abort, key, page: targetPage, started: Date.now(), promise: null };
        const url = new URL(endpoint);
        url.searchParams.set('gear', key);
        url.searchParams.set('gear_page', String(targetPage));
        entry.promise = fetch(url, {
            credentials: 'same-origin', mode: 'same-origin', redirect: 'error', cache: 'no-store', signal: abort.signal,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(async (response) => {
            if (!response.ok) throw new Error('Collection unavailable');
            const result = await response.json();
            if (abort.signal.aborted || result.active !== key || result.page !== targetPage ||
                (result.nextPage !== null && result.nextPage !== targetPage + 1) || typeof result.html !== 'string') {
                throw new Error('Invalid batch');
            }
            return result;
        }).catch(() => null);
        return entry;
    };

    function stopIdle() {
        cancelIdle?.();
        cancelIdle = null;
    }

    function discardAhead() {
        stopIdle();
        ahead?.abort.abort();
        ahead = null;
    }

    const mayPrefetch = () => {
        const connection = navigator.connection;
        return document.readyState === 'complete' && !document.hidden && !suspended && !pending && !attempted && !ahead &&
            !connection?.saveData && !['slow-2g', '2g'].includes(connection?.effectiveType) && nextPage() !== null;
    };

    function scheduleAhead() {
        if (cancelIdle || !mayPrefetch()) return;
        const key = active;
        const targetPage = nextPage();
        const run = () => {
            cancelIdle = null;
            if (!mayPrefetch() || active !== key || nextPage() !== targetPage) return;
            attempted = true; // One background attempt per displayed batch, never automatic retry.
            const entry = fetchBatch(key, targetPage);
            ahead = entry;
            void entry.promise.then((result) => {
                if (!result && ahead === entry) ahead = null;
            });
        };
        if (typeof window.requestIdleCallback === 'function' && typeof window.cancelIdleCallback === 'function') {
            const id = window.requestIdleCallback(run, { timeout: 2000 });
            cancelIdle = () => window.cancelIdleCallback(id);
        } else {
            const id = window.setTimeout(run, 250);
            cancelIdle = () => window.clearTimeout(id);
        }
    }

    function setBusy(busy) {
        if (busy) {
            panel.setAttribute('aria-busy', 'true');
            more.setAttribute('aria-disabled', 'true');
            status.removeAttribute('data-failed');
            status.textContent = 'Loading products…';
        } else {
            panel.removeAttribute('aria-busy');
            more.removeAttribute('aria-disabled');
        }
    }

    function cancelPending() {
        if (!pending) return;
        const operation = pending;
        pending = null;
        operation.request.abort.abort();
        setBusy(false);
        status.textContent = '';
    }

    function readCards(result, append) {
        if (!result) throw new Error('Collection unavailable');
        const template = document.createElement('template');
        template.innerHTML = result.html.trim();
        const cards = [...template.content.children];
        if (cards.length > (result.page === 1 ? INITIAL_PAGE_SIZE : PAGE_SIZE) || cards.some((card) =>
            !card.matches('[data-product-card][data-product-id]') || !card.dataset.productId)) {
            throw new Error('Invalid cards');
        }
        const seen = new Set(append ? Array.from(grid.children, (card) => card.dataset.productId) : []);
        return cards.filter((card) => {
            if (seen.has(card.dataset.productId)) return false;
            seen.add(card.dataset.productId);
            return true;
        });
    }

    async function load(key, targetPage, mode, options = {}) {
        if (!byKey(key) || !Number.isInteger(targetPage) || targetPage < 1 || suspended ||
            (mode === 'append' && (key !== active || targetPage !== nextPage()))) return;
        if (pending?.key === key && pending.page === targetPage && pending.mode === mode) return;
        cancelPending();
        stopIdle();

        // A click either consumes the already prefetched response, joins the
        // in-flight request, or fetches that exact page now. No parallel duplicate.
        const reuse = mode === 'append' && ahead?.key === key && ahead.page === targetPage &&
            Date.now() - ahead.started <= PREFETCH_MAX_AGE;
        let request;
        if (reuse) {
            request = ahead;
            ahead = null;
        } else {
            discardAhead();
            request = fetchBatch(key, targetPage);
        }
        attempted = true;
        const operation = { key, page: targetPage, mode, request, prefetched: Boolean(reuse) };
        pending = operation;
        setBusy(true);
        let committed = false;
        try {
            let result = await request.promise;
            if (pending !== operation || request.abort.signal.aborted) return;
            let fresh;
            try {
                fresh = readCards(result, mode === 'append');
            } catch (error) {
                // An expired/failed/malformed background response never costs
                // the shopper a click: try once as a real user-requested load.
                if (!reuse) throw error;
                request = fetchBatch(key, targetPage);
                operation.request = request;
                operation.prefetched = false;
                result = await request.promise;
                if (pending !== operation || request.abort.signal.aborted) return;
                fresh = readCards(result, mode === 'append');
            }
            if (pending !== operation || request.abort.signal.aborted) return;
            const focusedMore = more === document.activeElement;
            if (mode === 'append') grid.append(...fresh);
            else grid.replaceChildren(...fresh);
            active = key;
            page = targetPage;
            root.dataset.active = key;
            root.dataset.page = String(page);
            updateTabs();
            empty.hidden = grid.childElementCount !== 0;

            moreRow.hidden = result.nextPage === null;
            more.dataset.page = moreRow.hidden ? '' : String(result.nextPage);
            if (!moreRow.hidden) more.href = String(makeHref(key, result.nextPage));
            status.textContent = mode === 'append' && fresh.length === 0 && !moreRow.hidden
                ? 'No new products in this batch. Select Show more products to continue.'
                : grid.childElementCount + (grid.childElementCount === 1 ? ' product shown.' : ' products shown.');
            if (options.history !== false && location.href !== String(makeHref(key, page))) {
                history.pushState(null, '', makeHref(key, page));
            }
            if (mode === 'append' && focusedMore) {
                if (fresh.length) fresh[0].querySelector('a,button')?.focus({ preventScroll: true });
                else if (moreRow.hidden) byKey(active).focus({ preventScroll: true });
            }
            document.dispatchEvent(new CustomEvent('nextplay:homepage-cards-rendered', { detail: { grid } }));
            committed = true;
        } catch (error) {
            if (pending === operation && !request.abort.signal.aborted) {
                status.dataset.failed = 'true';
                status.textContent = 'Products could not be loaded. Select the collection or Show more products to try again.';
            }
        } finally {
            if (pending === operation) {
                pending = null;
                setBusy(false);
                if (committed) {
                    attempted = false;
                    scheduleAhead();
                }
            }
        }
    }

    root.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const tab = event.target.closest('[data-gear-tab]');
        if (tab) {
            event.preventDefault();
            if (tab.dataset.gearTab === active && !pending && page === 1 && !status.hasAttribute('data-failed')) return;
            void load(tab.dataset.gearTab, 1, 'tab');
        } else if (event.target.closest('[data-gear-more]') === more && !moreRow.hidden) {
            event.preventDefault();
            if (!more.hasAttribute('aria-disabled')) void load(active, nextPage(), 'append');
        }
    });
    root.addEventListener('keydown', (event) => {
        const i = tabs.indexOf(event.target);
        if (i < 0) return;
        const index = { ArrowLeft: (i + tabs.length - 1) % tabs.length, ArrowRight: (i + 1) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key];
        if (index !== undefined) {
            event.preventDefault();
            // Moving keyboard focus alone never requests another collection.
            tabs.forEach((tab, position) => { tab.tabIndex = position === index ? 0 : -1; });
            tabs[index].focus();
        } else if (event.key === ' ') {
            event.preventDefault();
            event.target.click();
        }
    });

    const checkLegacyHash = () => {
        const key = { '#latest-products': 'latest', '#best-selling-products': 'best-selling', '#showcase': active }[location.hash];
        if (!byKey(key)) return false;
        root.scrollIntoView();
        if (active !== key) void load(key, 1, 'restore', { history: false });
        return true;
    };
    window.addEventListener('hashchange', checkLegacyHash);
    window.addEventListener('popstate', () => {
        cancelPending();
        discardAhead();
        if (checkLegacyHash()) return;
        const query = new URL(location.href).searchParams;
        const key = query.get('gear') || tabs[0].dataset.gearTab;
        const number = Number(query.get('gear_page') || 1);
        if (key === active && number === page) return;
        if (byKey(key) && Number.isInteger(number) && number > 0) {
            // Explicit history navigation restores only its addressed batch,
            // as the direct server URL does; no cumulative background reload.
            void load(key, number, 'restore', { history: false });
        } else location.reload();
    });

    // Catalog invalidation can make a cached price/page stale. Discard it;
    // no automatic refresh or new request is initiated by these events.
    const invalidate = () => {
        attempted = true;
        discardAhead();
        if (pending?.prefetched) {
            cancelPending();
            status.dataset.failed = 'true';
            status.textContent = 'Products have changed. Select Show more products to try again.';
        }
    };
    window.addEventListener('storage', (e) => {
        if (e.key === 'nextplay:catalog-updated-at') invalidate();
    });
    if ('BroadcastChannel' in window) {
        const channel = new BroadcastChannel('nextplay:storefront-updates');
        channel.addEventListener('message', (e) => {
            if (e.data?.type === 'catalog-updated') invalidate();
        });
    }
    navigator.connection?.addEventListener?.('change', () => {
        if (navigator.connection.saveData || ['slow-2g', '2g'].includes(navigator.connection.effectiveType)) discardAhead();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) discardAhead();
        else scheduleAhead();
    });
    window.addEventListener('pagehide', () => {
        suspended = true;
        discardAhead();
        cancelPending();
    });
    window.addEventListener('pageshow', () => {
        suspended = false;
        scheduleAhead();
    });
    window.addEventListener('load', scheduleAhead, { once: true });
    checkLegacyHash();
    scheduleAhead();
}
