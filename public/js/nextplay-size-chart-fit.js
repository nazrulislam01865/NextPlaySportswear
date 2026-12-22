/* Keep the first column next to each group of measurements. Source charts are
 * retained intact, including links and multi-row / merged headers. */
(() => {
    'use strict';

    const expandGroup = (rows) => {
        const grid = rows.map(() => []);
        rows.forEach((row, rowIndex) => {
            let col = 0;
            for (const cell of row.cells) {
                while (grid[rowIndex][col]) col++;
                const lastRow = Math.min(rows.length, rowIndex + (cell.rowSpan || rows.length));
                for (let r = rowIndex; r < lastRow; r++)
                    for (let c = col; c < col + cell.colSpan; c++) grid[r][c] = cell;
                col += cell.colSpan;
            }
        });
        return grid;
    };

    function observe(source) {
        const groups = Array.from(source.children)
            .filter(el => ['THEAD', 'TBODY', 'TFOOT'].includes(el.tagName))
            .map(el => ({ tag: el.localName, rows: expandGroup(Array.from(el.rows)) }));
        const columns = groups.reduce((max, group) => group.rows.reduce((n, row) => Math.max(n, row.length), max), 0);
        if (columns < 3) return;
        const container = source.closest('.np-size-chart-source');
        let previous = -1;
        let replacement;
        const fit = () => {
            const width = container.clientWidth;
            if (!width) return; // inactive audience tab or unopened dialog
            const fits = Math.max(2, Math.floor((width - 112) / 80) + 1);
            if (previous === fits) return;
            previous = fits;
            replacement?.remove();
            source.hidden = columns > fits;
            if (!source.hidden) return;
            replacement = document.createElement('div');
            replacement.className = 'np-chart-bands';
            const total = Math.ceil((columns - 1) / (fits - 1));
            for (let from = 1, part = 1; from < columns; from += fits - 1, part++) {
                const indices = [0, ...Array.from({ length: Math.min(fits - 1, columns - from) }, (_, i) => i + from)];
                const band = document.createElement('table');
                band.className = 'np-chart-band';
                const caption = band.createCaption();
                caption.textContent = (source.caption?.textContent?.trim() || 'Size chart') + ' · ' + part + ' of ' + total;
                groups.forEach(group => {
                    const section = document.createElement(group.tag);
                    group.rows.forEach(row => {
                        const tr = section.insertRow();
                        for (let i = 0; i < indices.length; i++) {
                            const cell = row[indices[i]];
                            const out = document.createElement(cell?.localName || 'td');
                            if (cell) Array.from(cell.childNodes).forEach(node => out.append(node.cloneNode(true)));
                            if (cell?.scope) out.scope = cell.scope;
                            let span = 1;
                            while (cell && i + 1 < indices.length && row[indices[i + 1]] === cell) { span++; i++; }
                            if (span > 1) out.colSpan = span;
                            tr.append(out);
                        }
                    });
                    band.append(section);
                });
                replacement.append(band);
            }
            replacement.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'));
            source.after(replacement);
        };
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(fit);
            observer.observe(container);
        } else {
            window.addEventListener('resize', fit);
            new MutationObserver(fit).observe(container.closest('[data-size-chart-fit]').parentElement,
                { attributes: true, childList: false, subtree: true, attributeFilter: ['style', 'class'] });
        }
        fit();
    }

    document.querySelectorAll('[data-size-chart-fit] .np-size-chart-source table')
        .forEach(table => { if (!table.parentElement.closest('table')) observe(table); });
})();
