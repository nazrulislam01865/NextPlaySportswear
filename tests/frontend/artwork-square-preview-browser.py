"""Verify the actual built storefront thumbnail CSS preserves full artwork."""
from pathlib import Path
import os, json, base64, io
from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright

root=Path(__file__).resolve().parents[2]
manifest=json.loads((root/'public/build/manifest.json').read_text())
css=(root/'public/build'/manifest['resources/css/storefront.css']['file']).read_text()
def file_image(w,h):
    im=Image.new('RGB',(w,h),'white')
    d=ImageDraw.Draw(im)
    d.rectangle((0,0,w-1,h-1),outline='#ff0000',width=max(3,min(w,h)//10))
    stream=io.BytesIO(); im.save(stream,format='PNG')
    return 'data:image/png;base64,'+base64.b64encode(stream.getvalue()).decode()
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium'),args=['--no-sandbox'])
    for viewport in (390,1440):
        page=browser.new_page(viewport={'width':viewport,'height':800},device_scale_factor=1)
        for w,h in [(240,60),(60,240),(120,120)]:
            page.set_content(f'<style>{css}</style><body class="storefront-clean-ui"><div class="np-product-detail-prototype"><div class="np-proto-uploaded-files"><div class="np-proto-file-row"><span class="np-proto-file-thumb"><img src="{file_image(w,h)}" alt="Synthetic artwork"></span><strong>sample.png</strong><small>2 KB</small><span>Uploaded</span></div></div></div></body>')
            thumb=page.locator('.np-proto-file-thumb')
            thumb.locator('img').evaluate('img=>img.decode()')
            result=thumb.evaluate("""t=>{const i=t.querySelector('img'),a=t.getBoundingClientRect(),b=i.getBoundingClientRect();return {w:a.width,h:a.height,iw:b.width,ih:b.height,inside:b.left>=a.left-.5&&b.top>=a.top-.5&&b.right<=a.right+.5&&b.bottom<=a.bottom+.5,fit:getComputedStyle(i).objectFit}}""")
            assert abs(result['w']-result['h'])<=.5, result
            assert result['inside'] and result['fit']=='contain',result
            # Red perimeter stays visible at both long-axis ends: actual painted
            # pixels catch a clipping bug even when the CSS value says contain.
            shot=Image.open(io.BytesIO(thumb.screenshot())).convert('RGB')
            red=lambda px:px[0]>200 and px[1]<70 and px[2]<70
            ww,hh=shot.size
            if w>=h:
                assert any(red(shot.getpixel((x,hh//2))) for x in range(4)) and any(red(shot.getpixel((ww-1-x,hh//2))) for x in range(4)), (w,h,result)
            if h>=w:
                assert any(red(shot.getpixel((ww//2,y))) for y in range(4)) and any(red(shot.getpixel((ww//2,hh-1-y))) for y in range(4)), (w,h,result)
        page.close()
    browser.close()
print('PASS: square landscape, portrait, square thumbnails at 390/1440, intact image borders.')
