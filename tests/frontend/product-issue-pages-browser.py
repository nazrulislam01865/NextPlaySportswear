"""Render the actual cart summary; browser-check sale/coupon state and shipping artwork.
Size-chart browser QA is covered by size-chart-single-table-browser.py.
Requires PHP project dependencies, Playwright and Chromium.
Use NP_STOREFRONT_CSS=/absolute/path/to/built.css to check the shipped CSS."""
import base64, io, json, os, pathlib, subprocess
from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright
root = pathlib.Path(__file__).resolve().parents[2]
css = pathlib.Path(os.environ.get('NP_STOREFRONT_CSS', str(root/'resources/css/storefront.css'))).read_text()
render = r'''
require 'vendor/autoload.php'; $app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cart=['product_count'=>1, 'merchandise_before_offers'=>13.71, 'merchandise_total'=>12.33,'total_discount'=>1.38,'discount'=>0,'product_shipping_total'=>35.56,
'estimated_subtotal'=>47.89, 'coupon_code'=>null,'is_preview'=>false,'is_empty'=>false,'checkout_ready'=>true];
echo view('components.storefront.cart.summary-card',['cart'=>$cart])->render();
'''
env={**os.environ,'APP_ENV':'testing','APP_KEY':'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=','DB_CONNECTION':'sqlite','DB_DATABASE':':memory:','SESSION_DRIVER':'array','CACHE_STORE':'array'}
cart=subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',render],cwd=root,env=env,text=True)
im=Image.new('RGB',(32,32),'white'); ImageDraw.Draw(im).rectangle((12,12,19,19),fill=(30,60,110))
b=io.BytesIO(); im.save(b,format='PNG'); icon=base64.b64encode(b.getvalue()).decode()
content=f"""<body class="storefront-clean-ui"><div class="np-product-detail-prototype">
<button class="np-proto-choice-card is-selected" style="background:rgb(255,226,196) !important;width:295px"><span class="np-proto-choice-radio"></span><span class="np-proto-choice-copy">Expedited</span><span class="np-proto-choice-media"><img alt="Test shipping artwork" src="data:image/png;base64,{icon}" style="width:32px;height:32px;min-width:32px;min-height:32px;"></span></button></div>{cart}</body>"""
with sync_playwright() as pw:
 browser=pw.chromium.launch(headless=True,executable_path=os.getenv('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
 page=browser.new_page(viewport={'width':390,'height':844})
 page.route('http://np.test/',lambda r:r.fulfill(status=200,content_type='text/html',body='<style>'+css+'</style>'+content))
 page.goto('http://np.test/')
 indicator=page.locator('.np-proto-choice-media img'); indicator.scroll_into_view_if_needed()
 box=indicator.bounding_box()
 assert indicator.evaluate('n=>n.complete && n.naturalWidth>0')
 assert page.evaluate('(b)=>document.elementFromPoint(b.x+b.width/2,b.y+b.height/2)?.tagName',box)=='IMG', (box,page.evaluate('(b)=>document.elementFromPoint(b.x+b.width/2,b.y+b.height/2)?.outerHTML.slice(0,170)',box))
 # Compare the same painted pixel with the artwork visible vs hidden so responsive
 # selected-card themes and built-in shadow/gradient treatments are respected.
 def pixel():
    return Image.open(io.BytesIO(page.screenshot())).convert('RGB').getpixel((round(box['x']+box['width']/2),round(box['y']+box['height']/2)))
 def edge():
    return Image.open(io.BytesIO(page.screenshot())).convert('RGB').getpixel((round(box['x']+box['width']/4),round(box['y']+box['height']/4)))
 visible,paper=pixel(),edge()
 indicator.evaluate("n=>n.style.visibility='hidden'")
 assert paper==edge() and paper!=(255,255,255),(paper,edge())
 assert visible!=pixel(),(visible,pixel())
 assert page.locator('[data-coupon-input]').is_visible() and not page.locator('[data-coupon-pill]').is_visible()
 row=page.locator('[data-cart-discount-row]')
 assert row.is_visible() and '$1.38' in row.inner_text()
 for discount,total in [(0,1.38),(0,0),(2,3.38)]:
    data={'total_discount':total,'discount':discount,'coupon_code':('TEAM' if discount else None),'product_count':1,'checkout_ready':True}
    page.route('**/cart/coupon',lambda r:r.fulfill(json={'success':True,'cart':data,'message':'Test response'}))
    form=page.locator('form[data-coupon-form]')
    form.evaluate("n=>n.action='http://np.test/cart/coupon'")
    page.locator('[data-coupon-input]').fill('TEST')
    with page.expect_response('http://np.test/cart/coupon'):
        page.locator('[data-coupon-apply-button]').click()
    page.wait_for_function('document.querySelector("[data-coupon-apply-button]").disabled === false')
    assert row.is_visible()==(total>0)
    if total: assert ('$%.2f'%total) in row.inner_text()
    page.unroute('**/cart/coupon')
 browser.close()
print('PASS: artwork pixel compositing; visible coupon entry; product-only, zero and combined discount refresh.')
