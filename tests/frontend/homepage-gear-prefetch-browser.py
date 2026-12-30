"""Isolated browser checks for one-ahead homepage merchandising.
All requests are fulfilled locally with synthetic canonical-card-shaped records.
Run: CHROMIUM_BIN=/path/to/chromium python tests/frontend/homepage-gear-prefetch-browser.py
"""
import json
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import Error, sync_playwright

ROOT = Path(__file__).resolve().parents[2]
SOURCE = (ROOT / 'resources/js/homepage/merch.js').read_text()
BASE = 'http://homepage-gear.test'
TABS = ('featured', 'latest', 'best-selling')
OFFSETS = {'featured': 0, 'latest': 1000, 'best-selling': 2000}


def cards(key, number, count=None, start=None):
    if count is None:
        count = 8 if number == 1 else 16
    start = OFFSETS[key] + (1 if number == 1 else 9 + (number-2)*16) if start is None else start
    return ''.join(
        f'<article data-product-card data-product-id="{n}"><a href="/product/{n}">Product {n}</a>'
        f'<img src="/image/{n}" width="1" height="1" alt=""></article>'
        for n in range(start, start+count)
    )


def document(key='featured', number=1):
    tabs = ''.join(f'<a id="tab-{tab}" data-gear-tab="{tab}" href="/?gear={tab}#products">{tab}</a>' for tab in TABS)
    return f'''<!doctype html><section id="products" data-home-gear data-gear-home="/" data-gear-endpoint="/gear"
            data-active="{key}" data-page="{number}">
        <nav data-gear-tabs>{tabs}</nav><div data-gear-panel id="panel">
        <div data-gear-grid>{cards(key, number)}</div>
        <p data-gear-empty hidden>No products</p><p data-gear-more-row>
        <a data-gear-more data-page="{number+1}" href="/?gear={key}&amp;gear_page={number+1}#products">Show more</a></p>
        </div><div data-gear-status role="status"></div></section>
        <script type="module">import init from '/merch.js'; init();</script>'''


class Scenario:
    def __init__(self, browser, save_data=False, hidden=False, direct_page=1):
        self.page = browser.new_page(viewport={'width': 390, 'height': 844})
        self.page.set_default_timeout(5000)
        self.requests, self.images, self.held, self.errors = [], [], [], []
        self.page.on('pageerror', lambda e: self.errors.append(str(e)))
        # Deterministic idle scheduling; exercise the actual requestIdleCallback path.
        self.page.add_init_script(f'''
            window.__callbacks = new Map(); window.__idleId = 0;
            window.requestIdleCallback = callback => {{ const id=++window.__idleId; __callbacks.set(id,callback); return id; }};
            window.cancelIdleCallback = id => __callbacks.delete(id);
            window.__runIdle = () => {{const queued=[...__callbacks.values()]; __callbacks.clear(); queued.forEach(f=>f({{didTimeout:false,timeRemaining:()=>50}}));}};
            window.__hide = {json.dumps(hidden)};
            Object.defineProperty(document,'hidden',{{get:()=>window.__hide}});
            const connection = new EventTarget(); connection.saveData={json.dumps(save_data)}; connection.effectiveType='4g';
            Object.defineProperty(navigator, 'connection', {{get:()=>connection}});
        ''')
        def route_handler(route):
            url = urlsplit(route.request.url)
            args = parse_qs(url.query)
            if url.path == '/':
                route.fulfill(body=document(args.get('gear', ['featured'])[0], int(args.get('gear_page', [1])[0])), content_type='text/html')
            elif url.path == '/merch.js':
                route.fulfill(body=SOURCE, content_type='text/javascript')
            elif url.path == '/gear':
                key, number = args['gear'][0], int(args['gear_page'][0])
                assert set(args) == {'gear', 'gear_page'}, args
                self.requests.append((key, number))
                self.held.append((key, number, route))
            elif url.path.startswith('/image/'):
                self.images.append(int(url.path.split('/')[-1]))
                route.fulfill(body='<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>',content_type='image/svg+xml')
            else:
                route.fulfill(status=404)
        self.page.route('**/*', route_handler)
        self.page.goto(BASE + f'/?gear_page={direct_page}', wait_until='load')
        self.page.wait_for_function("document.querySelector('[data-home-gear]').dataset.enhanced==='true'")

    def idle(self):
        self.page.evaluate('window.__runIdle()')
        self.page.wait_for_timeout(40)

    def await_requests(self, n):
        for _ in range(100):
            if len(self.requests) >= n: return
            self.page.wait_for_timeout(20)
        raise AssertionError(self.requests)

    def respond(self, index=-1, count=None, last=False, status=200, html=None):
        key, number, route = self.held[index]
        if status != 200:
            route.fulfill(status=status, json={'error':'temporary'})
        else:
            route.fulfill(json={'active':key, 'page':number,'nextPage':None if last else number+1,
                                'html':cards(key, number, count) if html is None else html})
        self.page.wait_for_timeout(55)

    @property
    def ids(self):
        return [int(n) for n in self.page.locator('[data-gear-grid] > [data-product-card]').evaluate_all('els=>els.map(e=>e.dataset.productId)')]

    def more(self):
        # JS click is intentional to also exercise repeated clicks while the request is busy.
        self.page.locator('[data-gear-more]').evaluate('e=>e.click()')

    def done(self, number):
        self.page.wait_for_function("n=>document.querySelector('[data-home-gear]').dataset.page===String(n) && !document.querySelector('[data-gear-panel]').hasAttribute('aria-busy')", arg=number)

    def error(self):
        self.page.locator('[data-gear-status][data-failed]').wait_for()
        assert not self.page.locator('[data-gear-more]').get_attribute('aria-disabled')

    def close(self):
        assert self.errors == [], self.errors
        self.page.close()


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium'), args=['--no-sandbox'])
    # One idle batch, one request even if clicked repeatedly, cached third page.
    s=Scenario(browser); assert s.ids == list(range(1,9)); assert s.requests==[]
    s.page.evaluate("window.originalFirst=document.querySelector('[data-product-card]')")
    s.idle();s.await_requests(1);assert s.requests == [('featured',2)]
    assert s.ids==list(range(1,9)) and max(s.images)<=8
    s.more();s.more();assert len(s.requests)==1
    s.respond();s.done(2);assert s.ids==list(range(1,25))
    assert s.page.evaluate("originalFirst===document.querySelector('[data-product-card]')")
    s.idle();s.await_requests(2);s.respond(count=7,last=True)
    assert s.ids==list(range(1,25)) and max(s.images)<=24
    s.more();s.done(3);assert s.ids==list(range(1,32)) and len(s.requests)==2
    assert s.page.locator('[data-gear-more-row]').get_attribute('hidden') is not None
    s.idle();assert len(s.requests)==2;s.close()
    print('PASS sequential8/16/7, only one lookahead, in-flight join, no unseen images and no end fetch')

    # Network error keeps page and allows one manual retry. Background error is silent.
    s=Scenario(browser);s.idle();s.await_requests(1);s.respond(status=503)
    assert not s.page.locator('[data-gear-status]').get_attribute('data-failed')
    s.more();s.await_requests(2);s.respond(status=503);s.error();assert len(s.ids)==8
    s.idle();assert len(s.requests)==2
    s.more();s.await_requests(3);s.respond();s.done(2);assert len(s.ids)==24;s.close()
    print('PASS failed prefetch, explicit network failure, same-page retry without losing cards')

    # Changing tabs while an idle request is in flight invalidates old responses.
    s=Scenario(browser);s.idle();s.await_requests(1)
    s.page.locator('[data-gear-tab="latest"]').click();s.await_requests(2)
    assert s.requests[-1]==('latest',1);s.respond(index=1);s.done(1)
    try:s.respond(index=0)
    except Error:pass   # Chromium may terminate the aborted network request.
    assert s.ids==list(range(1001,1009));s.idle();s.await_requests(3);s.respond(index=2)
    assert s.requests[-1]==('latest',2)
    s.page.evaluate("window.dispatchEvent(new StorageEvent('storage',{key:'nextplay:catalog-updated-at'}))")
    s.idle();assert len(s.requests)==3
    s.more();s.await_requests(4);assert s.requests[-1]==('latest',2)
    s.respond(index=3);s.done(2);assert s.ids==list(range(1001,1025));s.close()
    print('PASS stale-tab abortion, catalog invalidation discards cached price results without auto-refetch')

    # Data-saving, hidden tab, and malformed/duplicate batch protections.
    for mode in ('save-data','hidden'):
        s=Scenario(browser,save_data=mode=='save-data',hidden=mode=='hidden');s.idle();assert not s.requests
        s.more();s.await_requests(1);s.respond(html=cards('featured',2,16,start=5));s.done(2)
        assert s.ids==list(range(1,21))
        s.idle();assert len(s.requests)==1
        s.more();s.await_requests(2);s.respond(html=cards('featured',3,17));s.error()
        assert s.ids==list(range(1,21))
        s.more();s.await_requests(3);s.respond(count=3,last=True);s.done(3)
        assert s.ids[-3:]==[25,26,27];s.close()
    print('PASS no hidden/Save-Data prefetch, duplicate suppression and oversized-response retry')

    # A direct subsequent URL renders only its addressed batch.
    s=Scenario(browser,direct_page=3);assert s.ids==list(range(25,41))
    s.idle();s.await_requests(1);assert s.requests==[('featured',4)];s.respond(count=2,last=True)
    s.more();s.done(4);assert s.ids==list(range(25,43));s.close()
    print('PASS direct URL starts one batch rather than loading cumulative history')

    # A long-open page must use freshly requested data, rather than reuse old
    # prefetched prices. A late response following history navigation is ignored.
    s=Scenario(browser);s.idle();s.await_requests(1);s.respond()
    s.page.evaluate("const realNow=Date.now; Date.now=()=>realNow()+31_000")
    s.more();s.await_requests(2);assert s.requests[-1]==('featured',2)
    s.respond(index=1);s.done(2);assert len(s.ids)==24
    s.idle();s.await_requests(3);s.more()
    s.page.evaluate("history.back()")
    s.await_requests(4);assert s.requests[-1]==('featured',1)
    s.respond(index=3);s.done(1)
    try:s.respond(index=2)
    except Error:pass
    assert s.ids==list(range(1,9)) and s.page.locator('[data-gear-more]').get_attribute('data-page')=='2'
    s.close()
    print('PASS stale prefetch TTL and Back during pending append restore the addressed batch only')
    browser.close()
