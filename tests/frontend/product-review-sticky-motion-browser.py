"""Read-only motion replay on an isolated, configurable product detail page.
NEXTPLAY_QA_PRODUCT_URL must point to a loopback fixture. Never submits a cart.
"""
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

url = os.environ["NEXTPLAY_QA_PRODUCT_URL"]
origin = urlsplit(url)
if origin.hostname not in ("localhost", "127.0.0.1", "::1") or origin.scheme not in ("http", "https") or origin.username or origin.password:
    raise SystemExit("Use an isolated loopback product page.")

def capture(page, name):
    if directory := os.getenv("NEXTPLAY_QA_EVIDENCE_DIR"):
        output = Path(directory)
        output.mkdir(parents=True, exist_ok=True)
        page.screenshot(path=str(output / (name + ".png")))


measure = """() => {
    const h = document.querySelector('[data-np-header-chrome]');
    const s = document.querySelector('.np-review-price');
    return {
        only: h.classList.contains('is-nav-only'), header: h.getBoundingClientRect().bottom,
        summary: s.getBoundingClientRect().top, scroll: scrollY,
        position: getComputedStyle(s).position
    };
}"""


def read_page(page):
    response = page.goto(url, wait_until="load")
    assert response and response.ok, "Product page did not load"
    page.wait_for_selector("[data-np-header-chrome][data-np-sticky-bound]")
    step = page.locator("#review-add-to-cart .np-proto-step-toggle")
    step.wait_for(state="attached")
    if step.get_attribute("aria-expanded") == "false":
        step.click()
        page.wait_for_timeout(750)


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.getenv("CHROMIUM_BIN", "/usr/bin/chromium"))
    for motion in ("no-preference", "reduce"):
        context = browser.new_context(viewport={"width": 1440, "height": 900}, reduced_motion=motion)
        context.route("**/*", lambda r: r.continue_() if urlsplit(r.request.url).netloc == origin.netloc else r.abort())
        page = context.new_page()
        read_page(page)
        y = page.evaluate("""() => {
            const g = document.querySelector('.np-product-customizer-grid').getBoundingClientRect();
            const s = document.querySelector('.np-review-price').getBoundingClientRect();
            const h = document.querySelector('[data-np-header-chrome]').getBoundingClientRect().height;
            const review = document.querySelector('#review-add-to-cart').getBoundingClientRect().top;
            return Math.round(scrollY + Math.min(g.bottom-s.height-h-120, Math.max(g.top+300, review-h)));
        }""")
        page.evaluate("scrollTo(0, 0)")
        page.wait_for_timeout(350)
        page.evaluate("(y) => scrollTo(0, y)", y)
        page.wait_for_timeout(450)
        initial = page.evaluate(measure)
        assert initial["only"] and initial["position"] == "sticky", initial
        assert abs(initial["summary"]-initial["header"]-12) <= 2, initial
        # Regular direction jitter from the recording must not toggle chrome.
        for offset in (-8, -39, -4, -47, -2, -32, 0):
            page.evaluate("(y) => scrollTo(0, y)", y+offset)
            page.wait_for_timeout(60)
            point = page.evaluate(measure)
            assert point["only"] and abs(initial["summary"]-point["summary"]) <= 1, point

        # A deliberate reversal should reveal the full header. Capture all
        # intermediate frames; the panel must not jump ahead of the header.
        samples = page.evaluate("""async y => {
            const read = """ + measure + """;
            const out = []; scrollTo(0, y-96);
            const until = performance.now()+450;
            do {
                await new Promise(requestAnimationFrame);
                out.push(read());
            } while (performance.now() < until);
            return out;
        }""", y)
        assert not samples[-1]["only"] and samples[-1]["header"] > initial["header"]+10
        gap_error = max(abs(v["summary"]-v["header"]-12) for v in samples)
        assert gap_error <= 3, (motion, gap_error, samples)
        if motion == "no-preference":
            assert any(initial["summary"]+1 < v["summary"] < samples[-1]["summary"]-1 for v in samples), samples
        else:
            assert not any(initial["summary"]+1 < v["summary"] < samples[-1]["summary"]-1 for v in samples), samples
        # After motion ends the browser must not keep scrolling on its own.
        page.wait_for_timeout(450)
        assert page.evaluate(measure) == samples[-1]
        if motion == "no-preference":
            capture(page, "product-price-summary-desktop")
        print(f"PASS desktop {motion}: no repeated jumps; header/card gap error {gap_error:.2f}px")
        page.set_viewport_size({"width":390,"height":844})
        page.wait_for_timeout(200)
        assert page.evaluate(measure)["position"] == "static"
        dock = page.locator(".np-review-price__submit-wrap")
        assert dock.evaluate("e => getComputedStyle(e).position") == "fixed"
        assert abs(dock.bounding_box()["y"] + dock.bounding_box()["height"] - 844) <= 2
        if motion == "no-preference":
            capture(page, "product-price-summary-mobile")
        print("PASS mobile: original in-flow summary and bottom action dock.")
        context.close()
    browser.close()
