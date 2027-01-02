"""Verify the live partial-response path on a local fixture.
Requires 22 QA Browser Fixture Alpha and 3 QA Browser Fixture Beta products,
with corresponding product_type values QA Alpha and QA Beta.
Never point this script at a live store.
"""
import os
import re
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

base = os.environ.get('NEXTPLAY_QA_URL', 'http://127.0.0.1:18374').rstrip('/')
origin = urlsplit(base)
assert origin.hostname in ('127.0.0.1', 'localhost', '::1') and origin.scheme in ('http', 'https')
headers = '[data-catalog-state-target=summary]'
results = '[data-product-results]'
product_cards = results + ' [data-product-card]'
form = '[data-product-filter-form]'

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN', '/usr/bin/chromium'), args=['--no-sandbox', '--disable-dev-shm-usage'])
    context = browser.new_context(viewport={'width':1440, 'height':960})
    context.route('**/*', lambda r: r.continue_() if urlsplit(r.request.url).netloc == origin.netloc else r.abort())
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))

    def verify(summary, count):
        expect(page.locator(headers)).to_contain_text(summary)
        expect(page.locator(product_cards)).to_have_count(count)
        expect(page.locator(results)).not_to_have_attribute('aria-busy', 'true')

    def both_checked(value, expected=True):
        for input_ in page.locator(f'{form} input[name="product_types[]"][value="{value}"]').all():
            assert input_.is_checked() is expected

    response = page.goto(base + '/products?q=QA+Browser+Fixture', wait_until='load')
    assert response and response.ok, response
    page.wait_for_function("document.querySelector('[data-product-sort]').dataset.partialSortReady==='true'")
    verify('25 results', 20)
    token = page.evaluate("window.__catalogQaToken = 'same-document'")
    desktop = page.locator(form).first
    desktop.get_by_text('Product type', exact=True).click()
    checkbox = desktop.locator('input[name="product_types[]"][value="QA Alpha"]')
    checkbox.focus()
    checkbox.press('Space')
    verify('22 results', 20)
    expect(page.locator(headers)).to_contain_text('2 filters active')
    both_checked('QA Alpha')
    expect(page.locator('[data-catalog-state-target=mobile-count]')).to_contain_text('2')
    expect(page.locator('h2[data-catalog-state-target=heading]')).to_contain_text('Search: QA Browser Fixture')
    assert page.evaluate('window.__catalogQaToken') == token

    page.get_by_role('link', name='Go to page 2').click()
    verify('22 results', 2)
    both_checked('QA Alpha')
    assert 'page=2' in page.url
    assert page.evaluate('window.__catalogQaToken') == token
    page.go_back()
    verify('22 results', 20)
    both_checked('QA Alpha')
    page.go_forward()
    verify('22 results', 2)
    both_checked('QA Alpha')

    # Unchecking the selected filter refreshes the count and resets pagination.
    checkbox.uncheck()
    verify('25 results', 20)
    expect(page.locator(headers)).to_contain_text('1 filter active')
    both_checked('QA Alpha', False)
    assert 'page=2' not in page.url

    # Rapid typing followed by another filter must leave the newest applied state.
    search = desktop.locator('input[name=q]')
    search.fill('QA Browser Fixture absent')
    search.fill('QA Browser Fixture Beta')
    verify('3 results', 3)
    expect(page.locator(headers)).to_contain_text('1 filter active')
    expect(page.locator('[data-catalog-state-target=heading]')).to_contain_text('Search: QA Browser Fixture Beta')
    search.fill('QA Browser Fixture none')
    verify('0 results', 0)
    expect(page.locator(results)).to_contain_text('No products found')
    if os.environ.get('NEXTPLAY_QA_SCREEN_DIR'):
        page.screenshot(path=os.path.join(os.environ['NEXTPLAY_QA_SCREEN_DIR'], 'catalog-empty.png'))
    page.locator(results).get_by_role('link', name='Clear Filters').click()
    expect(page.locator(headers)).not_to_contain_text('filter active')
    expect(page.locator('[data-catalog-state-target=heading]')).to_contain_text('All Products')
    assert page.evaluate('window.__catalogQaToken') == token

    # Mobile drawer controls remain mounted and both copies stay synchronized.
    page.set_viewport_size({'width':390, 'height':844})
    page.goto(base + '/products?q=QA+Browser+Fixture', wait_until='load')
    page.wait_for_function("document.querySelector('[data-product-sort]').dataset.partialSortReady==='true'")
    verify('25 results', 20)
    page.locator('.np-filter-mobile-open').click()
    mobile = page.locator(form).last
    mobile.get_by_text('Product type', exact=True).click()
    mobile.locator('input[name="product_types[]"][value="QA Beta"]').check()
    verify('3 results', 3)
    both_checked('QA Beta')
    expect(page.locator('[data-catalog-state-target=mobile-count]')).to_contain_text('2')
    mobile.get_by_role('link', name='Reset').click()
    expect(page.locator('[data-catalog-state-target=heading]')).to_contain_text('All Products')
    expect(page.locator(headers)).not_to_contain_text('filter active')
    both_checked('QA Beta', False)
    assert not mobile.locator('[data-catalog-reset]').is_visible()
    page.get_by_role('button', name='Close filters').click()
    assert page.locator('.np-filter-mobile-open').evaluate('e=>document.activeElement===e')
    if os.environ.get('NEXTPLAY_QA_SCREEN_DIR'):
        page.screenshot(path=os.path.join(os.environ['NEXTPLAY_QA_SCREEN_DIR'], 'catalog-mobile-clear.png'))
    assert not errors, errors
    print('Catalogue browser: desktop keyboard, 25→22 pagination 20+2, back/forward, uncheck, rapid search, 3→0→clear, mobile drawer 25→3→clear and focus; no JavaScript errors.')
    browser.close()
