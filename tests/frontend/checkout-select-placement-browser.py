"""Offline Chromium integration of the shipped checkout dropdown with real layout.
Run from project root: python tests/frontend/checkout-select-placement-browser.py
"""
import os
from pathlib import Path
from shutil import which
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
css = (ROOT / "public/css/nextplay-checkout-patches.css").read_text()
js = (ROOT / "public/js/nextplay-checkout-dropdown.js").read_text()
options = "".join(f"<option value='c{i}'{' selected' if i == 24 else ''}>Country {i}</option>" for i in range(30))
html = f"""<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">
<style>*{{box-sizing:border-box}} body{{margin:0;height:1800px;--nps-font:sans-serif}}
form{{position:absolute;top:60px;left:25px;width:220px}} {css}</style>
<body class="storefront-clean-ui"><main class="np-checkout--prototype"><form>
<label for="country">Country</label><select id="country" name="country" data-nps-dropdown="country">{options}</select>
</form></main><script>{js}</script></body>"""

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get("CHROMIUM_BIN") or which("chromium") or None, headless=True)
    for width, height in [(390, 844), (768, 640), (1440, 900)]:
        page = browser.new_page(viewport={"width": width, "height": height})
        errors = []
        page.on("pageerror", lambda exc: errors.append(str(exc)))
        page.set_content(html)
        trigger = page.get_by_role("button", name="Select option")
        menu = page.get_by_role("listbox")
        trigger.click()
        anchor = trigger.bounding_box()
        box = menu.bounding_box()
        assert box["y"] >= anchor["y"] + anchor["height"], "at top should open down"
        page.keyboard.press("Escape")
        page.evaluate("(h) => document.querySelector('form').style.top=(h-110)+'px'", height)
        scroll = page.evaluate("window.scrollY")
        trigger.click()
        anchor = trigger.bounding_box()
        box = menu.bounding_box()
        assert box["y"] >= 8 and box["y"] + box["height"] <= anchor["y"], "at bottom should open up"
        assert page.evaluate("window.scrollY") == scroll, "opening must not scroll the page"
        if (out := os.environ.get("CHECKOUT_QA_CAPTURE_DIR")):
            page.screenshot(path=str(Path(out)/f"15-dropdown-up-{width}.png"))
        trigger.press("ArrowDown")
        page.keyboard.press("End")
        page.keyboard.press("Enter")
        assert not menu.is_visible()
        assert page.evaluate("new FormData(document.querySelector('form')).get('country')") == "c29"
        assert trigger.evaluate("(b) => document.activeElement === b")
        trigger.click()
        page.evaluate("window.scrollBy(0,500)")
        page.wait_for_function("!document.querySelector('.np-select-shell').classList.contains('opens-up')")
        page.keyboard.press("Escape")
        assert not menu.is_visible() and not errors, errors
        page.close()
        print(f"PASS checkout dropdown {width}x{height}: down/up, viewport bounds, scroll, keyboard, submitted value")
    browser.close()
