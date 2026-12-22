"""Check stock size-chart modal styles in Chromium without a live catalog or PHP.
Run after npm run build; NP_STOREFRONT_CSS can point to another built stylesheet.
"""
import json
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
build = root / 'public/build'
manifest = json.loads((build / 'manifest.json').read_text())
css = Path(os.environ.get('NP_STOREFRONT_CSS', str(build / manifest['resources/css/storefront.css']['file']))).read_text()
builder = (root / 'resources/views/components/storefront/product/builder.blade.php').read_text()
assert 'nextplay-size-chart-fit.js' not in builder
assert builder.count('role="region" aria-label="{{ $group[\'label\'] }} size measurements" tabindex="0"') == 2

def grid(sizes, rich):
    group = f'<tr><th rowspan="2">Measurement</th><th colspan="{len(sizes)}">Sizes</th></tr>' if rich else ''
    cells = ''.join(f'<th>{size}</th>' for size in sizes)
    heads = f'{group}<tr>{"" if rich else "<th>Measurement</th>"}{cells}</tr>'
    rows = ''.join(
        f'<tr><td>{label}</td>' + ''.join(f'<td>{10 + i}.{r}</td>' for i, _ in enumerate(sizes)) + '</tr>'
        for r, label in enumerate(('Chest flat', 'Front rise (including waist)', 'Hem'))
    )
    return f'<table><thead>{heads}</thead><tbody>{rows}</tbody></table>'

def html(sizes, rich):
    classes = 'product-rich-content ' if rich else ''
    return f'''<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <style>{css}</style><body class="storefront-clean-ui">
    <div class="np-size-chart-modal" role="dialog" aria-modal="true" aria-label="Product size chart">
      <div class="np-size-chart-dialog"><div class="np-size-chart-dialog__head"><h3>Jersey &amp; Shorts Size Chart</h3><button aria-label="Close size chart">×</button></div>
        <div class="np-size-chart-dialog__body"><div class="{classes}np-size-chart-source" role="region" aria-label="Size measurements" tabindex="0">{grid(sizes, rich)}</div></div>
      </div>
    </div></body>'''

sizes = ('18–24M', '2T', '3T', '4T', '5T', '6XS', '5XS', 'YS', 'YM', 'YL', 'YXL',
         'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL')
cases = 0
with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN', '/usr/bin/chromium'), args=['--no-sandbox'])
    for width in (320, 390, 768, 1440):
        for rich in (False, True):
            for columns, expected in [(('S', 'M', 'L'), False),
                                       (sizes, True if width < 768 else False if width == 1440 else None),
                                       (tuple(f'Size {i} tall' for i in range(28)), True)]:
                page = browser.new_page(viewport={'width': width, 'height': 850})
                page.set_content(html(columns, rich))
                region = page.get_by_role('region', name='Size measurements')
                assert region.get_by_role('table').count() == 1
                assert page.locator('.np-chart-band').count() == 0
                assert region.get_by_role('row').last.get_by_role('cell').count() == len(columns) + 1
                assert region.get_by_role('columnheader', name=columns[-1], exact=True).count() == 1
                if rich:
                    assert region.locator('[rowspan="2"]').count() == 1
                    assert region.locator(f'[colspan="{len(columns)}"]').count() == 1
                overflow = region.evaluate('n => n.scrollWidth > n.clientWidth + 1')
                if expected is not None:
                    assert overflow == expected, (width, rich, len(columns), overflow)
                assert page.evaluate('document.documentElement.scrollWidth === innerWidth')
                if overflow:
                    region.focus()
                    page.keyboard.press('ArrowRight')
                    page.wait_for_function('document.activeElement.scrollLeft > 0')
                    region.evaluate('n => n.scrollLeft = n.scrollWidth')
                    assert region.locator('tbody tr:last-child td:last-child').evaluate('''n =>
                        n.getBoundingClientRect().right <= n.closest('.np-size-chart-source').getBoundingClientRect().right + 1
                    ''')
                page.close()
                cases += 1
    browser.close()
print(f'PASS: {cases} single-table browser cases, including compact fit and keyboard scrolling.')
