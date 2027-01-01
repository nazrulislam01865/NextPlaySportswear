"""Check the real /categories and homepage render, using a loopback QA catalogue.
Set NEXTPLAY_QA_URL to your isolated local store with a featured team gear category
and at least one selected sport. Read-only; never submits a form or visits production.
"""
import hashlib
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

base = os.getenv("NEXTPLAY_QA_URL", "http://127.0.0.1:8000").rstrip("/")
origin = urlsplit(base)
if origin.scheme not in ("http", "https") or origin.hostname not in ("localhost", "127.0.0.1", "::1") or origin.username or origin.password:
    raise SystemExit("Only use a loopback QA store.")
root = Path(__file__).resolve().parents[2]
build = root / "public/build"
manifest = json.loads((build / "manifest.json").read_text())
widths = [320, 390, 640, 700, 701, 768, 1023, 1024, 1440, 1920, 2560]

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv("CHROMIUM_BIN", "/usr/bin/chromium"), args=["--no-sandbox"])
    context = browser.new_context()
    context.route("**/*", lambda req: req.continue_() if urlsplit(req.request.url).netloc == origin.netloc else req.abort())
    home, cats = context.new_page(), context.new_page()
    for page, route, entries in [(home, "/", ("resources/css/storefront.css","resources/css/homepage/studio.css")),
                                 (cats, "/categories"+os.getenv("NEXTPLAY_QA_CATEGORY_QUERY",""), ("resources/css/storefront.css",))]:
        response = page.goto(base + route, wait_until="load", timeout=45000)
        assert response and response.ok, (route, response.status if response else None)
        for entry in entries:
            path = manifest[entry]["file"]
            asset = page.locator(f'link[rel="stylesheet"][href*="/build/{path}"]').first.get_attribute("href")
            served = page.request.get(asset)
            assert served.ok and hashlib.sha256(served.body()).digest() == hashlib.sha256((build/path).read_bytes()).digest(), entry
    gear = home.locator(".hm-kit-card").first
    sport = cats.locator("#sports .explorer-sport-card").first
    gear.wait_for(); sport.wait_for()
    selected = cats.locator("#sports .explorer-sport-card").count()
    for w in widths:
        for page in (home, cats):
            page.set_viewport_size({"width":w,"height":1000})
            page.evaluate("new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))")
        reference = gear.bounding_box()
        card = sport.bounding_box()
        photo = sport.locator(".explorer-sport-media").bounding_box()
        image = sport.locator("img").bounding_box()
        assert all((reference,card,photo,image))
        assert abs(card["width"]-reference["width"]) < 1, (w,card,reference)
        # The category card intentionally retains its thin border on either side.
        assert abs(photo["width"]-reference["width"]) <= 2.1, (w,photo,reference)
        assert abs(photo["width"]-photo["height"]) < 1, (w,photo)
        assert abs(image["width"]-photo["width"]) < 1 and abs(image["height"]-photo["height"]) < 1
        assert sport.locator("img").evaluate("e=>getComputedStyle(e).objectFit") == "cover"
        assert cats.locator("#sports").evaluate("e=>e.scrollWidth<=e.clientWidth+1")
        for box in cats.locator("#sports .explorer-sport-card").evaluate_all("els=>els.map(e=>({w:e.offsetWidth,r:e.getBoundingClientRect().right}))"):
            assert abs(box['w']-reference['width']) <= 1 and box['r'] <= w+1
        print(f"{w}px viewport: gear {reference['width']:.2f}, sports {card['width']:.2f}, media {photo['width']:.2f} × {photo['height']:.2f}; {selected} card(s).")
        if os.getenv("NEXTPLAY_QA_SCREEN_DIR") and w in (390,1440):
            cats.locator("#sports").scroll_into_view_if_needed()
            cats.screenshot(path=str(Path(os.environ["NEXTPLAY_QA_SCREEN_DIR"])/f"category-sports-{selected}-{w}.png"))
    browser.close()
