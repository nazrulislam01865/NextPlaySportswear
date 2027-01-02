"""Isolated DOM/async replay using the real storefront wishlist and header controllers.
No live site, storage, payment, or customer data is used.
Requires Python Playwright and CHROMIUM_EXECUTABLE (optional).
"""
import os
from pathlib import Path
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
storefront = (root / 'resources/js/storefront.js').read_text()
storage = storefront[storefront.index("const DEFAULT_GUEST_WISHLIST_STORAGE_KEY"):storefront.index("const createProductSocialActions")]
logic = storefront[storefront.index("const setupGlobalWishlistHeader"):storefront.index("const setupWishlistPage")]
header = (root / 'resources/js/nav-header.js').read_text()
html = """
<meta charset="UTF-8"><meta name="csrf-token" content="synthetic">
<div data-header-main-row>
<div class="storefront-wishlist-hover">
<a href="/wishlist" aria-controls="nav-wishlist-popover" aria-expanded="false"
 data-header-action="wishlist" data-wishlist-header-link data-wishlist-authenticated="AUTH"
 data-wishlist-storage-key="synthetic:GBP" data-wishlist-currency="GBP" data-wishlist-symbol="£"
 data-wishlist-guest-products="/wishlist/guest-products" data-wishlist-preview-endpoint="/wishlist/preview">Wishlist</a>
<div data-wishlist-preview id="nav-wishlist-popover" hidden>
<div data-wishlist-preview-count></div>
<div data-wishlist-preview-list><div data-wishlist-preview-items></div></div>
<div data-wishlist-preview-empty></div><div data-wishlist-preview-remaining></div>
<template data-wishlist-preview-item-template><a href="#">
<img data-wishlist-preview-image><span data-wishlist-preview-title></span>
<span data-wishlist-preview-price></span><del data-wishlist-preview-original-price></del></a>
</template>
</div></div></div>
"""
fake_requests = """
window.requests = [];
window.fetch = (url, opts) => new Promise(resolve => requests.push({
    url, opts, resolve: payload => resolve({ok:true,json:async()=>payload}),
}));
window.save = (ids) => {
    localStorage.setItem('synthetic:GBP',JSON.stringify(Object.fromEntries(ids.map(
        id=>[id,{product_id:id,title:'Saved '+id,price:999,currency:'USD',saved_at:'2027-01-01'}]
    ))));
    window.dispatchEvent(new CustomEvent('nextplay:wishlist-changed',{detail:{count:ids.length}}));
};
window.item = (id, price, availability = true, currency='GBP') =>
    ({id,title:'Saved '+id,price,price_available:availability,currency,original_price:null,url:'/p'});
"""
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.getenv('CHROMIUM_EXECUTABLE') or None,
        args=['--no-sandbox','--disable-dev-shm-usage'])
    page = browser.new_page(viewport={'width': 1440,'height':900})
    errors = []
    page.on('pageerror',lambda err: errors.append(str(err)))
    for auth in ['0','1']:
        page.route('**/*', lambda route: route.fulfill(status=200, content_type='text/html', body=html.replace('AUTH', auth)))
        page.goto('http://127.0.0.1:46871/')
        page.evaluate(fake_requests)
        page.evaluate("localStorage.clear(); save([1])")
        page.evaluate(storage + '\n' + logic + '\n' + header + '\nsetupGlobalWishlistHeader()')
        button = page.locator('[data-wishlist-header-link]')
        price = page.locator('[data-wishlist-preview-items] [data-wishlist-preview-price]')
        assert page.evaluate("requests.length") == 0
        button.hover()
        page.wait_for_function("requests.length===1")  # prefetch while still hidden
        assert page.locator("[data-wishlist-preview]").evaluate("p=>p.hidden")
        button.click()
        page.wait_for_function('requests.length===1')
        if auth == '0':
            assert price.inner_text() == 'Checking price…'
            page.evaluate("requests[0].resolve({currency:'GBP',products:{1:item(1,11.10)}})")
            page.wait_for_function("document.querySelector('[data-wishlist-preview-items] [data-wishlist-preview-price]').textContent==='£11.10'")
            button.click(); button.click()
            assert price.inner_text() == '£11.10'
            assert page.evaluate('requests.length') == 1
            # An event during a fetch must discard late pricing for old ids and replay.
            page.evaluate('save([2])')
            page.wait_for_function('requests.length===2')
            page.evaluate('save([3]); requests[1].resolve({currency:"GBP",products:{2:item(2,12.00)}})')
            page.wait_for_function('requests.length===3')
            page.evaluate('requests[2].resolve({currency:"GBP",products:{3:item(3,0,true)}})')
            page.wait_for_function("document.querySelector('[data-wishlist-preview-items] [data-wishlist-preview-price]').textContent==='£0.00'")
            page.evaluate('save([4]);')
            page.wait_for_function('requests.length===4')
            page.evaluate('requests[3].resolve({currency:"USD",products:{4:item(4,222,true,"USD")}})')
            page.wait_for_function("document.querySelector('[data-wishlist-preview-items] [data-wishlist-preview-price]').textContent==='Price unavailable'")
        else:
            # The old response arrives after the customer removed their last item.
            page.evaluate('window.dispatchEvent(new CustomEvent("nextplay:wishlist-changed",{detail:{count:0}})); requests[0].resolve({currency:"GBP",items:[item(1,11.10)],total_items:1})')
            page.wait_for_function('requests.length===2')
            assert price.count() == 0
            page.evaluate('requests[1].resolve({currency:"GBP",items:[],total_items:0})')
            page.wait_for_function("document.querySelector('[data-wishlist-preview-count]').textContent==='0 items'")
        page.unroute('**/*')
    assert not errors, errors
    print('PASS: isolated Chromium guest/open/reopen, late lookup, explicit zero, currency rejection, authenticated race')
    browser.close()
