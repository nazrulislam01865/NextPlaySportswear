import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const project = new URL('../../', import.meta.url);
const source = fs.readFileSync(new URL('resources/js/storefront.js', project), 'utf8');
const start = source.indexOf('const createProductSocialActions =');
const end = source.indexOf('\n\nconst normalizeProductPreviewUrl', start);
assert.ok(start >= 0 && end > start, 'share actions should be extractable');

let clipboardText = '';
const shared = [];
const opened = [];
const location = {
    origin: 'http://127.0.0.1:8000',
    pathname: '/product/current-basketball-jersey',
    href: 'http://127.0.0.1:8000/product/current-basketball-jersey?cart_item=5',
};
const sandbox = {
    window: {
        location,
        isSecureContext: true,
        open(url) { opened.push(url); return { opener: null }; },
        showStorefrontToast() {},
    },
    navigator: {
        clipboard: { async writeText(text) { clipboardText = text; } },
        async share(payload) { shared.push(payload); },
    },
    document: { title: 'Product page' },
    URL,
    setTimeout,
    clearTimeout,
};
const script = `${source.slice(start, end)}\ncreateProductSocialActions({ product_id: 2, slug: 'current-basketball-jersey', title: 'Custom Basketball Jersey', url: '/product/current-basketball-jersey', authenticated: false });`;
const actions = vm.runInNewContext(script, sandbox);

assert.equal(actions.shareOpen, false);
actions.shareProduct();
assert.equal(actions.shareOpen, true, 'button reveals the site menu');
assert.equal(shared.length, 0, 'button does not launch native share automatically');
assert.equal(actions.sharePayload().url, 'http://127.0.0.1:8000/product/current-basketball-jersey');
await actions.copyProductLink();
assert.equal(clipboardText, 'http://127.0.0.1:8000/product/current-basketball-jersey');
assert.equal(actions.shareOpen, true, 'modal stays open after copying');
assert.equal(actions.shareCopied, true, 'copy tile shows success feedback');
actions.shareCopied = false;
for (const [channel, domain] of [['whatsapp', 'wa.me'], ['facebook', 'www.facebook.com'], ['x', 'twitter.com'], ['linkedin', 'www.linkedin.com'], ['telegram', 't.me']]) {
    actions.shareOpen = true;
    actions.shareThrough(channel);
    const url = new URL(opened.at(-1));
    assert.equal(url.hostname, domain, `${channel} should open the correct destination`);
    assert.ok(opened.at(-1).includes(encodeURIComponent(clipboardText)), `${channel} should contain the encoded public product URL`);
    assert.equal(actions.shareOpen, false, `${channel} closes the modal`);
}
assert.equal(opened.at(-1).startsWith('https://t.me/share/url?url=http%3A%2F%2F127.0.0.1%3A8000%2Fproduct%2F'), true);
assert.ok(opened.some((url) => url.startsWith('https://www.linkedin.com/sharing/share-offsite/?url=http%3A%2F%2F127.0.0.1%3A8000')));
actions.shareOpen = true;
actions.closeShare();
assert.equal(actions.shareOpen, false);
await actions.shareWithDevice();
assert.equal(shared.length, 1, 'native option available on explicit click');
assert.equal(shared[0].url, clipboardText);
assert.equal(Object.hasOwn(shared[0], 'files'), false, 'native sharing must not copy an image file');

actions.socialConfig.url = 'https://old-example.invalid/404-product';
assert.equal(actions.sharePayload().url, 'http://127.0.0.1:8000/product/current-basketball-jersey', 'off-site stale canonical must not be shared');
// Email opens a mailto: link containing the encoded public product URL and closes the modal.
actions.shareOpen = true;
actions.shareThrough('email');
assert.ok(location.href.startsWith('mailto:?subject='), 'email uses mailto');
assert.ok(location.href.includes(encodeURIComponent(clipboardText)), 'email body carries the encoded public product URL');
assert.equal(actions.shareOpen, false, 'email closes the modal');

// Native share fallback: without navigator.share the "More sharing options" tile stays hidden and shareWithDevice is a no-op.
const nativeAvailable = actions.nativeShareAvailable();
assert.equal(nativeAvailable, true);
delete sandbox.navigator.share;
assert.equal(actions.nativeShareAvailable(), false, 'native tile is hidden when navigator.share is unsupported');
const sharedBefore = shared.length;
await actions.shareWithDevice();
assert.equal(shared.length, sharedBefore, 'no native share call without support');
assert.deepEqual(Object.keys(shared[0]).sort(), ['text', 'title', 'url'], 'native payload carries only title, text and the URL (no files)');
console.log('Product sharing browser interaction tests passed.');
