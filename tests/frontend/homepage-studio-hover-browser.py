"""Browser regression for stationary homepage accent CTAs and media-only hover.
Run after npm run build with CHROMIUM_BIN pointing to Chromium.
This isolated page exercises the production CSS, not a live store/account.
"""
import json
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
build = root / 'public/build'
manifest = json.loads((build / 'manifest.json').read_text())
css = '\n'.join(
    (build / manifest[entry]['file']).read_text()
    for entry in ('resources/css/storefront.css',)
)
css += '\n' + (root / 'public/css/storefront-typography.css').read_text()
css += '\n' + (build / manifest['resources/css/homepage/studio.css']['file']).read_text()
page_html = '''<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">
<body class="storefront-clean-ui"><main class="home-page"><div class="nps-home-studio">
<section id="campaign" class="hm-wrap hm-space site-container"><div class="hm-season"><img class="hm-campaign-photo" alt="" src="data:image/svg+xml,%3Csvg%20xmlns%3D%27http://www.w3.org/2000/svg%27%20width%3D%271%27%20height%3D%271%27/%3E">
<div class="hm-season-copy"><h2>A new season.</h2><a href="#kit" class="nps-type-btn nps-type-btn--accent np-home-action hm-control hm-season-cta">Explore Collection</a></div></div></section>
<section id="bulk" class="site-container nph-content"><div class="nph-team-copy"><a href="#kit" class="nps-type-btn nps-type-btn--accent np-home-action nph-content-button nph-content-button--accent">Request a Bulk Quote</a></div></section>
<section id="kit" class="hm-wrap hm-space"><div class="hm-kit-grid"><a class="hm-kit-card" href="#bulk"><span class="hm-kit-media"><img width="480" height="400" alt="" src="data:image/svg+xml,%3Csvg%20xmlns%3D%27http://www.w3.org/2000/svg%27%20width%3D%271%27%20height%3D%271%27/%3E"></span><h3>Bags</h3></a></div></section>
<section id="newsletter" class="site-container nph-content nph-news"><form class="nps-form"><div class="nph-subscribe"><input type="email" required><button class="nps-type-btn nps-type-btn--accent np-home-action nph-content-button nph-content-button--accent">Subscribe</button></div></form></section>
<button id="accent-reference" type="button" class="nps-type-btn nps-type-btn--accent">Request a quote</button></div></main></body>'''
selectors=('.hm-season-cta','#bulk .nph-content-button','#newsletter button')
sample="""el=>{const style=getComputedStyle(el);const box=el.getBoundingClientRect();const canvas=document.createElement('canvas');canvas.width=canvas.height=1;const ctx=canvas.getContext('2d');const rgb=c=>{ctx.clearRect(0,0,1,1);ctx.fillStyle=c;ctx.fillRect(0,0,1,1);return Array.from(ctx.getImageData(0,0,1,1).data).slice(0,3)};return {bg:rgb(style.backgroundColor),fg:rgb(style.color),gradient:style.backgroundImage,transform:style.transform,delay:style.transitionDuration,hover:el.matches(':hover'),box:[box.x,box.y,box.width,box.height]}}"""
frames="""(el)=>new Promise(resolve=>{const start=performance.now(),rows=[];const sample="""+sample+""";const record=now=>{rows.push(sample(el));if(now-start<450)requestAnimationFrame(record);else resolve(rows)};requestAnimationFrame(record)})"""
def luma(rgb):
    v=[c/255 for c in rgb]
    return sum((x/12.92 if x<=.04045 else ((x+.055)/1.055)**2.4)*k for x,k in zip(v,[.2126,.7152,.0722]))
def ratio(bg,fg):
    low,high=sorted([luma(bg),luma(fg)])
    return (high+.05)/(low+.05)
def ordered(rows):
    values=[luma(r['bg']) for r in rows]
    return all(a<=b+.000001 for a,b in zip(values,values[1:])) or all(a+.000001>=b for a,b in zip(values,values[1:]))
def load(browser, mobile=False, reduced=False):
    page=browser.new_page(viewport={'width':390 if mobile else 1440,'height':850},is_mobile=mobile,has_touch=mobile,reduced_motion='reduce' if reduced else 'no-preference')
    page.set_content(page_html.replace('<body class=', '<style>'+css+'</style><body class=', 1))
    page.evaluate("document.documentElement.style.scrollBehavior='auto'")
    return page

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
    page=load(browser)
    reference=page.locator('#accent-reference')
    reference_rest=reference.evaluate(sample)
    reference.hover();reference_hover=reference.evaluate(sample)
    for selector in selectors:
        el=page.locator(selector)
        page.mouse.move(3,20);el.evaluate("e=>e.scrollIntoView({block:'center',behavior:'instant'})")
        page.wait_for_timeout(200);rest=el.evaluate(sample)
        assert (rest['bg'],rest['fg'])==(reference_rest['bg'],reference_rest['fg']), (selector,rest,reference_rest)
        x,y,w,h=rest['box']
        for offset in (.4,h-.45):
            page.mouse.move(x+w/2,y+offset);inside=el.evaluate(frames);page.mouse.move(3,20);outside=el.evaluate(frames)
            assert all(r['hover'] and r['transform']=='none' and r['gradient']=='none' and r['box']==rest['box'] and r['fg']==rest['fg'] for r in inside),selector
            assert (inside[-1]['bg'],inside[-1]['fg'])==(reference_hover['bg'],reference_hover['fg']), (selector,inside[-1],reference_hover)
            assert ordered(inside) and ordered(outside),selector
            assert inside[-1]['bg']!=rest['bg'] and outside[-1]['bg']==rest['bg'],selector
            assert all(ratio(r['bg'],r['fg'])>=4.5 for r in [rest,*inside,*outside]),selector
    for card,media in (('.hm-season','.hm-campaign-photo'),('.hm-kit-card','.hm-kit-media img')):
        el=page.locator(card);photo=el.locator(media)
        el.hover(position={'x':10,'y':10});page.wait_for_timeout(450)
        assert photo.evaluate("e=>getComputedStyle(e).transform")=='matrix(1.025, 0, 0, 1.025, 0, 0)'
        page.mouse.move(3,20);page.wait_for_timeout(450)
        assert photo.evaluate("e=>getComputedStyle(e).transform")=='none'
    page.close()
    for mobile,reduced in ((True,False),(False,True)):
        page=load(browser,mobile=mobile,reduced=reduced)
        for selector in selectors:
            el=page.locator(selector);el.hover();page.wait_for_timeout(250)
            result=el.evaluate(sample)
            assert result['transform']=='none'
            if reduced:assert all(float(d.strip().removesuffix('s'))<=.001 for d in result['delay'].split(','))
            if mobile:
                reference=page.locator('#accent-reference')
                reference.hover()
                assert result['bg']==reference.evaluate(sample)['bg']
        if reduced:
            page.locator('.hm-kit-card').hover()
            assert page.locator('.hm-kit-media img').evaluate("e=>getComputedStyle(e).transform")=='none'
        page.close()
    browser.close()
print('PASS: three stationary CTA transitions and contrast, shared kit/campaign image hover, reduced motion and touch.')
