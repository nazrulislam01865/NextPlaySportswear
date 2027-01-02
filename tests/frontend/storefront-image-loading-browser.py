"""Local Chromium replay for pending/cached/error image states. No live site is used.
Run after npm run build with CHROMIUM_BIN set to a local Chromium executable.
"""
from pathlib import Path
import json, os
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
build = Path(os.environ.get('NPS_IMAGE_TEST_BUILD', str(root / 'public/build')))
manifest = json.loads((build / 'manifest.json').read_text())
css = '\n'.join((build / manifest[entry]['file']).read_text() for entry in
    ('resources/css/storefront.css','resources/css/homepage/studio.css'))
module = (root / 'resources/js/storefront-image-loaders.js').read_text()
store = (root / 'resources/js/storefront.js').read_text()
fallback = store[store.index('const setupGlobalImageFallbacks ='):store.index('window.showStorefrontToast =')]
svg = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="80"><rect width="160" height="80" fill="#24527a"/></svg>'
markup = """<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body class="storefront-clean-ui">
<div style="width:160px;height:80px;overflow:hidden" data-card-image-loader id="near"><img data-card-image width="160" height="80" src="/slow.svg" alt="Example"></div>
<div style="height:12000px"></div><div data-card-image-loader id="far" style="width:160px;height:80px;overflow:hidden"><img data-card-image width="160" height="80" loading="lazy" src="/far.svg" alt="Far"></div>
<article class="np-product-card--canonical"><div class="np-product-card-media" data-product-card-image-loader id="product" style="width:160px;height:80px"><span class="np-product-card-image-loader"></span><img class="np-product-card-image--primary" width="160" height="80" loading="lazy" src="/product.svg"></div></article></body>"""

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
    for width, reduced in [(1440, False),(390,True)]:
        page = browser.new_page(viewport={'width':width,'height':800}, reduced_motion='reduce' if reduced else 'no-preference')
        waiting,requests,errors={},{},[]
        page.on('pageerror',lambda error:errors.append(str(error)))
        def serve(route):
            path=route.request.url.partition('image-test.invalid')[2]
            requests[path]=requests.get(path,0)+1
            if path=='/': route.fulfill(content_type='text/html',body=markup)
            elif path in ['/slow.svg','/far.svg','/product.svg']: waiting[path]=route
            elif path in ['/missing.svg','/images/product-placeholder.svg']: route.fulfill(status=404,body='')
            elif path=='/ready.svg': route.fulfill(content_type='image/svg+xml',body=svg)
            else: route.abort()
        page.route('**/*',serve)
        page.goto('http://image-test.invalid/',wait_until='domcontentloaded')
        page.add_style_tag(content=css)
        page.add_script_tag(content=fallback+'\nsetupGlobalImageFallbacks();\n'+module.replace('export function','function')+'\nwindow.refreshImages=setupStorefrontImageLoaders;refreshImages();')
        near='#near'; far='#far'; product='#product'
        wait=lambda sel:page.wait_for_selector(sel,state='attached',timeout=5000)
        name=lambda sel:page.locator(sel).evaluate("e=>getComputedStyle(e,'::after').animationName")
        wait(near+'.is-loading')
        assert (name(near)=='none')==reduced,(width,name(near))
        assert name(far)=='none' and name(product+' .np-product-card-image-loader')=='none'
        assert '/far.svg' not in requests and '/product.svg' not in requests, requests
        before=page.locator(near).bounding_box()
        page.eval_on_selector(far,"e=>e.scrollIntoView({behavior:'instant',block:'center'})")
        wait(far+'.is-loading')
        assert name(near)=='none',name(near)
        assert '/far.svg' in waiting
        waiting.pop('/far.svg').fulfill(content_type='image/svg+xml',body=svg)
        wait(far+'.is-loaded')
        page.evaluate("window.scrollTo({top:0,behavior:'instant'})")
        wait(near+'.is-loading')
        waiting.pop('/slow.svg').fulfill(content_type='image/svg+xml',body=svg)
        wait(near+'.is-loaded')
        assert page.locator(near).bounding_box()==before
        # Inject an already completed image; the scoped scan must resolve it even if it missed load.
        page.evaluate("""async()=>{const img=new Image();img.src='/ready.svg';await img.decode();const frame=document.createElement('div');frame.id='cached';frame.dataset.cardImageLoader='';img.dataset.cardImage='';frame.append(img);document.body.prepend(frame);refreshImages(frame)}""")
        wait('#cached.is-loaded')
        page.evaluate("""()=>{const f=document.createElement('div'); f.id='bad';f.dataset.cardImageLoader='';f.innerHTML='<img data-card-image width="160" height="80" alt="Unavailable" src="/missing.svg">';document.body.prepend(f);refreshImages(f)}""")
        wait('#bad.is-loaded')
        page.wait_for_function("document.querySelector('#bad img').complete && document.querySelector('#bad img').getAttribute('src').endsWith('/product-placeholder.svg')")
        assert requests['/images/product-placeholder.svg']==1,requests
        assert name('#bad')=='none' and not errors,(name('#bad'),errors)
        for req in waiting.values():req.fulfill(content_type='image/svg+xml',body=svg)
        print(json.dumps({'width':width,'reducedMotion':reduced,'geometryStable':True,'offscreenAnimated':False,'farRequestedBeforeScroll':False,'failedFallbackRequests':requests['/images/product-placeholder.svg'],'errors':errors}))
        page.close()
    browser.close()
