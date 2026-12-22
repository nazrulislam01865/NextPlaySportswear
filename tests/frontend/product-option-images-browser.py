"""Exercise the actual Blade groups and production storefront JS/CSS in offline Chromium.
From the project root: npm run build; python tests/frontend/product-option-images-browser.py.
Requires PHP/vendor, Python Playwright, Chromium (override CHROMIUM_BIN if needed).
No app database, service or real media is used."""
import json
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
env = {**os.environ, 'APP_ENV': 'testing', 'APP_KEY': 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
       'DB_CONNECTION': 'sqlite', 'DB_DATABASE': ':memory:', 'SESSION_DRIVER': 'array', 'CACHE_STORE': 'array'}
php = r"""
require 'vendor/autoload.php'; $app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$group=['id'=>'logo','label'=>'Logo','type'=>'image','required'=>false, 'description'=>'', 'values'=>[
    ['id'=>'none','label'=>'Flat embroidery logo'],
    ['id'=>'generic','label'=>'Woven label','image'=>'/images/product-placeholder.svg'],
    ['id'=>'actual','label'=>'Embroidered logo','images'=>[['url'=>'/art.svg']]],
    ['id'=>'broken','label'=>'Woven patch','image'=>'/unavailable.png'],
    ['id'=>'swatch','label'=>'Colour fallback','image'=>'/unavailable.png','color'=>'#006640'],
]];
echo view('components.storefront.product.option-group',['group'=>$group])->render();
$group['type']='swatch';$group['label']='Trim';$group['id']='trim';
echo view('components.storefront.product.option-group',['group'=>$group])->render();
echo view('components.storefront.catalog.shared-filter-sections',['options'=>['customization'=>[['value'=>'customizable','label'=>'Customizable','count'=>5]], 'materials'=>[['value'=>'cotton','label'=>'Cotton','count'=>5]]]])->render();
"""
body = subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', php], cwd=root, env=env, text=True)
manifest = json.loads((root/'public/build/manifest.json').read_text())
js = manifest['resources/js/storefront.js']['file']
css = manifest['resources/css/storefront.css']['file']
assets = {record['file'] for record in manifest.values()}
html = f"""<link rel="stylesheet" href="/{css}"><body class="storefront-clean-ui">
<main class="np-product-detail-prototype" x-data="{{ selections:{{}}, choose(g,v){{this.selections[g.id]=v}}, chargeLabel(){{return 'Included'}} }}">
{body}</main><script type="module" src="/{js}"></script></body>"""
svg = '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><circle cx="20" cy="20" r="14" fill="blue"/></svg>'

def serve(r):
    url = r.request.url
    if not url.startswith('http://qa.test/'):
        return r.abort()
    path = url[len('http://qa.test/'):]
    if not path:
        return r.fulfill(body=html, content_type='text/html')
    if path in assets:
        return r.fulfill(body=(root/'public/build'/path).read_bytes(),
                         content_type='text/css' if path.endswith('.css') else 'text/javascript')
    if path == 'art.svg':
        return r.fulfill(body=svg, content_type='image/svg+xml')
    return r.fulfill(body='Not found',status=404)

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv('CHROMIUM_BIN','/usr/bin/chromium'), args=['--no-sandbox'])
    for width in (1440, 390):
        page = browser.new_page(viewport={'width':width,'height':900})
        page.route('**/*', serve)
        page.goto('http://qa.test/',wait_until='load')
        for group_name in ('Logo','Trim'):
            group=page.get_by_role('radiogroup',name=group_name)
            option=lambda name: group.get_by_role('radio',name=name)
            for label in ('Flat embroidery logo','Woven label','Woven patch'):
                choice=option(label); choice.scroll_into_view_if_needed()
                choice.locator('[data-option-preview]').wait_for(state='detached')
                assert choice.locator('img').count()==0
                assert choice.evaluate("n=>getComputedStyle(n).gridTemplateColumns.split(' ').length===1"),(width,label)
                choice.click()
                assert choice.get_attribute('aria-checked') == 'true', (width,label)
                assert 'Included' in choice.inner_text()
            good=option('Embroidered logo').locator('img')
            good.scroll_into_view_if_needed()
            assert good.evaluate('n=>n.complete && n.naturalWidth===40')
            swatch=option('Colour fallback').locator('[data-option-swatch]')
            swatch.wait_for(state='visible')
            assert swatch.evaluate("n=>getComputedStyle(n).backgroundColor==='rgb(0, 102, 64)'")
        assert page.locator('input[name="customization[]"]').count()==0
        assert page.get_by_text('Fabric / material',exact=True).count()==1
        print(f'PASS {width}px: no grey frames, real artwork/swatches retained, unavailable image collapses, choices selectable, no Customization filter.')
        page.close()
    browser.close()
