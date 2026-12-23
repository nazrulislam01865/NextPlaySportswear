import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

const css = (name) => readFile(new URL('../../resources/css/' + name + '.css', import.meta.url), 'utf8');

test('redesigned storefront navigation owns geometry, not a second type scale', async () => {
  for (const name of ['nav-desktop', 'nav-mobile', 'nav-topbar', 'nav-header']) {
    const source = (await css(name)).replace(/\/\*[\s\S]*?\*\//g, '');
    for (const [, property, value] of source.matchAll(/\b(font(?:-family|-size|-weight)?)\s*:\s*([^;{}]+)/g)) {
      const v = value.trim();
      assert.ok(v === 'inherit' || v.includes('var(--'), name + ': ' + property + ': ' + value);
      if (property === 'font') {
        assert.ok(!/^\d/.test(v) && !/\s[\d.]+(?:px|rem|em)\//.test(v), name + ': ' + v);
      }
    }
  }
});

test('joined header search and mobile drawer consume shared control geometry', async () => {
  const header = await css('nav-header');
  assert.match(header, /--np-head-search-height:\s*calc\(var\(--np-button-unit\)/);
  assert.match(header, /\.np-head-empty \.btn\s*\{[^}]*min-height:\s*var\(--np-button-height-compact\)/);
  const drawer = await css('nav-mobile');
  assert.match(drawer, /\.nph-drawer__row\s*\{[^}]*min-height:\s*var\(--np-button-height\)/);
  assert.match(drawer, /\.nph-drawer__close\s*\{[^}]*min-height:\s*var\(--np-button-height-compact\)/);
});
