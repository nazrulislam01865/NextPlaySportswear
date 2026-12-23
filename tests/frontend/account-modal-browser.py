"""Isolated physical keyboard and viewport tests with the real Blade dialog.
Requires Composer dependencies, php >= 8.3, Python Playwright and Chromium.
Run after npm run build: CHROMIUM_BIN=/path/to/chromium python tests/frontend/account-modal-browser.py
"""
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
base = 'http://account-modal.test'
php = r"""
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo Illuminate\Support\Facades\Blade::render(stream_get_contents(STDIN), ['initial'=>(bool) (int) $argv[1]]);
"""
template = '''<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/app.css"><script defer src="/js/bulk-quote-selects.js"></script></head>
<body class="acct-area"><main data-account-controls><label>Outside select<select name="outside"><option>One</option><option>Two</option></select></label><a id="start" href="/account?form=open" data-acct-modal-open="test-modal">Add Address</a>
<x-storefront.account.modal id="test-modal" title="Add Address" :open="$initial" close-url="/account">
<form method="post" action="/account"><div class="acct-modal-body"><div class="acct-modal-fields">
<div class="acct-modal-field"><label for="market">Market</label><select name="market" id="market"><option>UK</option><option>US</option></select></div>
@foreach(range(1,18) as $n)<div class="acct-modal-field"><label for="f-{{ $n }}">Field {{ $n }}</label><input id="f-{{ $n }}" required @if($initial && $n === 1) aria-invalid="true" @endif></div>@endforeach
</div></div><div class="acct-modal-foot"><button type="button" data-acct-modal-close>Cancel</button><button type="submit">Submit</button></div>
</form></x-storefront.account.modal><a href="#other">Other</a></main></body></html>'''
build = root / 'public/build'
manifest = json.loads((build / 'manifest.json').read_text())
css = (build / manifest['resources/css/storefront.css']['file']).read_text()
assert '.acct-modal-fields' in css, 'Rebuild the storefront assets including account-prototype-modal.css first'
js = (root / 'public/js/nextplay-account-modal.js').read_text()
env = {**os.environ, 'APP_ENV':'testing', 'APP_URL':base, 'APP_KEY':'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
       'DB_CONNECTION':'sqlite','DB_DATABASE':':memory:','DB_URL':'','DATABASE_URL':'','CACHE_STORE':'array',
       'SESSION_DRIVER':'array','MAIL_MAILER':'array','QUEUE_CONNECTION':'sync'}
docs = [subprocess.run(['php','-r',php,str(i)], input=template, capture_output=True, text=True, env=env, cwd=root, check=True).stdout for i in (0,1)]
def serve(route):
    url = urlsplit(route.request.url)
    if url.hostname != 'account-modal.test': return route.abort()
    if url.path in ['/account','/']: return route.fulfill(body=docs[bool(url.query)],content_type='text/html')
    if url.path == '/app.css': return route.fulfill(body=css,content_type='text/css')
    if url.path == '/js/nextplay-account-modal.js': return route.fulfill(body=js,content_type='text/javascript')
    if url.path == '/js/bulk-quote-selects.js': return route.fulfill(body=(root/'public/js/bulk-quote-selects.js').read_text(),content_type='text/javascript')
    route.fulfill(status=404)

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN', '/usr/bin/chromium'), args=['--no-sandbox'])
    for width, height in ((1440,900),(390,740),(320,568)):
        page = browser.new_page(viewport={'width':width,'height':height})
        page.route('**/*',serve)
        page.goto(base+'/account')
        dialog = page.get_by_role('dialog',name='Add Address')
        trigger = page.get_by_role('link',name='Add Address',exact=True)
        close = page.get_by_role('link',name='Close Add Address')
        submit = page.get_by_role('button',name='Submit')
        trigger.click()
        assert dialog.is_visible() and close.evaluate('e=>e===document.activeElement')
        assert dialog.evaluate("e=>e.matches(':modal')") and not page.url.endswith('form=open')
        page.keyboard.press('Shift+Tab')
        assert submit.evaluate('e=>e===document.activeElement')
        page.keyboard.press('Tab')
        assert close.evaluate('e=>e===document.activeElement')
        market = dialog.get_by_label('Market', exact=True)
        assert market.is_visible() and not market.get_attribute('aria-hidden')
        assert dialog.locator('.bulk-quote-select-ui').count()==0
        assert page.locator('select[name=outside]').get_attribute('aria-hidden')=='true'
        market.focus(); market.press('End')
        assert market.input_value()=='US'
        geo=dialog.evaluate("""d=>({right:d.getBoundingClientRect().right,header:d.querySelector('.acct-modal-head').getBoundingClientRect().top,
            footer:d.querySelector('.acct-modal-foot').getBoundingClientRect().bottom,
            columns:getComputedStyle(d.querySelector('.acct-modal-fields')).gridTemplateColumns.split(' ').length,
            overflow:document.documentElement.scrollWidth>innerWidth})""")
        assert not geo['overflow'] and geo['right']<=width and geo['header']>=0 and geo['footer']<=height
        assert geo['columns']==(2 if width>544 else 1)
        dialog.locator('#f-18').focus()
        assert dialog.locator('#f-18').evaluate("""e=>{const r=e.getBoundingClientRect();return r.top>=e.closest('dialog').querySelector('.acct-modal-head').getBoundingClientRect().bottom-1 && r.bottom<=e.closest('dialog').querySelector('.acct-modal-foot').getBoundingClientRect().top+1}""")
        page.keyboard.press('Escape')
        assert not dialog.is_visible() and trigger.evaluate('e=>e===document.activeElement')
        trigger.click(); page.mouse.click(2,2)
        assert not dialog.is_visible()
        trigger.click(); dialog.get_by_role('button',name='Cancel').click(); assert not dialog.is_visible()
        page.goto(base+'/account?form=open')
        assert dialog.is_visible() and dialog.locator('#f-1').evaluate('e=>e===document.activeElement')
        close.click()
        page.wait_for_url(base+'/account'); assert not dialog.is_visible()
        page.close()
        print(f'PASS: {width}px – dialog, keyboard loop, scroll, all dismissal methods, error reopening and clean URL')
    browser.close()
