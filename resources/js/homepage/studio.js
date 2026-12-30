import initDiscovery from './discovery.js';
import initMerch from './merch.js';
import initContent from './content.js';

function initHomepage() {
    const home = document.querySelector('.nps-home-studio');
    if (!home || home.dataset.studioReady) return;
    home.dataset.studioReady = '1';
    initDiscovery(home);
    initMerch(home);
    initContent(home);
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initHomepage, { once: true });
} else {
    initHomepage();
}
