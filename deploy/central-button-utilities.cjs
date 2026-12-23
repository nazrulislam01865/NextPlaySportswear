/** Keep Tailwind spacing utilities reusable for layout AND for controls.
 * For the same class on a native button/recognized button-link, retain every
 * responsive/state variant and original cascade position, but read the shared
 * button unit. :where() adds zero specificity. An ordinary div never matches.
 */
const selectorParser = require('postcss-selector-parser');
const controls = ":where(button, input[type='button'], input[type='submit'], input[type='reset'], [role='button'], a.btn, a[class*='-button'], a[class*='__button'], a[class*='-btn'], a[class*='-cta'], a[class*='__cta'], a.inline-flex[class*='rounded'][class*='bg-'])";
function scaled(value, property) {
    const m = /^(\d*\.?\d+)(rem|px)$/.exec(value.trim());
    if (!m || +m[1] === 0) return value;
    const px = Number(m[1]) * (m[2] === 'rem' ? 16 : 1);
    const roles = property.endsWith('height') ? {32:'height-xs',36:'height-compact',40:'height-sm',44:'height',48:'height-lg',54:'height-xl'}
        : /padding-(left|right|inline)/.test(property) ? {14:'padding-x-sm',18:'padding-x',20:'padding-x-lg',24:'padding-x-xl'}
        : /padding-(top|bottom|block)/.test(property) ? {6:'padding-y-sm',8:'padding-y',12:'padding-y-lg'} : {};
    return roles[px] ? 'var(--np-button-'+roles[px]+')' : px===16 ? 'var(--np-button-unit)' : 'calc(var(--np-button-unit) * '+ +(px/16).toFixed(7) +')';
}
module.exports = () => ({ postcssPlugin:'nextplay-central-button-utilities',
    OnceExit(root) {
        root.walkRules(rule => {
            // Select generated geometry utilities only. Do not change component
            // selectors, percentages (w-full), automatic height, or viewport bounds.
            if (!rule.raws.tailwind || !rule.selector || !/\\?:?(?:[phw]|min-h|max-h|gap|size)[xytbrlseh-]*-/.test(rule.selector)) return;
            const decls=[];
            rule.walkDecls(d=>{
                if (!/^(?:(?:min-|max-)?(?:width|height)|(?:row-|column-)?gap|padding(?:-[a-z]+)?)$/.test(d.prop)) return;
                const v=scaled(d.value,d.prop); if(v!==d.value)decls.push(d.clone({value:v}))
            });
            if (!decls.length) return;
            const out=selectorParser(sel=>sel.each(s=>{
                // Avoid selectors targeting descendants such as space-x/divide-y.
                if(!s.nodes.some(n=>n.type==='class'))return;
                const predicate=selectorParser().astSync(controls).first.first;
                const pseudoElement=s.nodes.find(n=>n.type==='pseudo'&&n.value.startsWith('::'));
                if(pseudoElement)s.insertBefore(pseudoElement,predicate);else s.append(predicate)
            })).processSync(rule.selector);
            const extra=rule.clone({selector:out,nodes:[]});delete extra.raws.tailwind;extra.append(decls);rule.after(extra);
        });
    } });
module.exports.postcss=true;
