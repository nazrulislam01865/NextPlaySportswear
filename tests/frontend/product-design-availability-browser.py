"""Browser check of real isolated PDPs with and without an assigned, published design.
Supply NEXTPLAY_QA_URL (loopback), NEXTPLAY_QA_DESIGN_PRODUCT and NEXTPLAY_QA_EMPTY_PRODUCT.
Fixture's valid design is named Uploaded design. Never visits real store or submits order.
"""
import os, json
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright

base=os.getenv("NEXTPLAY_QA_URL", "http://127.0.0.1:8000").rstrip("/")
origin=urlsplit(base)
assert origin.hostname in ("localhost","127.0.0.1","::1") and origin.scheme in ("http","https")
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.getenv("CHROMIUM_BIN","/usr/bin/chromium"),args=["--no-sandbox"])
    for w in (390,1440):
        ctx=browser.new_context(viewport={"width":w,"height":1000})
        ctx.route("**/*",lambda route:route.continue_() if urlsplit(route.request.url).netloc==origin.netloc else route.abort())
        for full in (True,False):
            page=ctx.new_page()
            slug=os.getenv("NEXTPLAY_QA_DESIGN_PRODUCT","qa-full") if full else os.getenv("NEXTPLAY_QA_EMPTY_PRODUCT","qa-empty")
            r=page.goto(base+"/product/"+slug,wait_until="load",timeout=45000)
            assert r and r.ok
            root=page.locator("#artwork-upload")
            root.scroll_into_view_if_needed()
            tabs=root.locator(".np-proto-artwork-tabs button")
            assert tabs.count()==(3 if full else 2),[slug,tabs.count()]
            active=root.locator(".np-proto-artwork-tabs .is-active")
            expected="Use Our Design" if full else "Upload Your Design"
            assert expected in active.inner_text(),[slug,active.inner_text()]
            assert "Upload Your Design" in tabs.all_inner_texts()[1 if full else 0]
            assert "Get Design Help" in tabs.all_inner_texts()[2 if full else 1]
            if full:
                select=root.get_by_role("button",name="Select Uploaded design")
                select.wait_for(timeout=15000)
                select.click()
                assert root.get_by_role("button",name="Deselect Uploaded design").is_visible()
                val=json.loads(page.locator("input[name=configuration_json]").input_value())
                assert val["artwork_mode"]=="existing" and val["existing_design_id"]
                page.wait_for_function("() => {const img=document.querySelector(' .np-design-store-preview img');return img && img.complete && img.naturalWidth>0}", timeout=20000)
            else:
                assert root.locator(".np-proto-design-grid").count()==0
                assert not root.get_by_text("No available designs found.").count()
                assert json.loads(page.locator("input[name=configuration_json]").input_value())["artwork_mode"]=="upload"
            assert root.locator(".np-proto-artwork-tabs").evaluate("e=>e.scrollWidth<=e.clientWidth+1")
            shot=os.getenv("NEXTPLAY_QA_SCREEN_DIR")
            if shot: page.screenshot(path=str(Path(shot)/f"design-{slug}-{w}.png"))
            tabs.last.click()
            assert "Get Design Help" in active.inner_text()
            tabs.nth(1 if full else 0).click()
            assert "Upload Your Design" in active.inner_text()
            print(f"{slug} {w}px: {tabs.count()} tabs, correct default, visible states and real selection payload")
            page.close()
        ctx.close()
    browser.close()
