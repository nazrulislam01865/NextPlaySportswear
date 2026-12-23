/* Inventory of independent UI text sizes. Run from project root:
   node deploy/audit-web-typography.cjs --all --check
   Excludes generated files, embedded email/export content, and the unrouted
   bundled Laravel starter example. Not a substitute for computed/browser QA. */
const fs=require('fs'),path=require('path'),postcss=require('postcss'),vp=require('postcss-value-parser')
const root=path.resolve(__dirname,'..');process.chdir(root);
const flags=new Set(process.argv.slice(2)), all=flags.has('--all'),write=flags.has('--write'), check=flags.has('--check');
const roles={10:'np-type-micro',11:'np-type-fine',12:'nps-eyebrow',13:'nps-caption',14:'nps-small',15:'nps-menu',16:'nps-body',18:'nps-lead',20:'nps-h4',22:'np-type-subtitle',24:'nps-h3',28:'np-type-feature',30:'np-customer-ui-title-mobile-size',32:'nps-h2',40:'nps-h1',48:'np-title-1-size'};
const dim=/^([\d.]+)(px|rem|vw|vmin|vmax)$/;
function map(n,u,selector){let a=+n;if(!a)return '0';if(/v/.test(u))return 'calc('+n+u+' * var(--np-type-scale))';let px=u==='rem'?a*16:a,r=roles[px];return r?'var(--'+r+')':'calc(var(--np-type-unit) * '+Number((px/16).toFixed(7))+')'}
function dimension(v,s){let ast=vp(v);function recur(nodes){for(const n of nodes){if(n.type==='function'){if(!['var','url'].includes(n.value) && !(n.value==='calc' && vp.stringify(n).includes('var(--np-type-scale)')))recur(n.nodes);continue}if(n.type==='word'){let m=n.value.match(dim);if(m)n.value=map(m[1],m[2],s)}}}recur(ast.nodes);return ast.toString()}
const publicStyle=/(?:^|[/_-])(?:content|guide|pagination|privacy|shipping-delivery|size-guide|catalog|payment-page)(?:[/-]|$)/;
const otherSelector=/(?:np[-_](?:proto|pdp|pd-|account|orders|rewards|customer-login|customer-register|gq-|product-detail|design-help|artwork|cart|checkout|quote|rq-|contact|referral|header|nav-|topbar)|acct-|pdp-|checkout|bulk-quote|quote-builder|np-header|nav-|topbar|mobile-menu)/i;
function scope(file,sel){if(all)return true;if(file.includes('/admin/'))return false;if (/resources\/css\/storefront\.css$/.test(file))return !otherSelector.test(sel);if(file.includes('resources/css/storefront-typography.css'))return !otherSelector.test(sel);
if(file.includes('/errors/'))return true;return publicStyle.test(file)||/\/(?:home|category|sport|sale-banner|buyer-path|footer|payment-mark|system-card|product-card|faq-list|testimonials|newsletter|search)(?:[-/.]|$)/.test(file)}
// Only an actual button or button-like action on the LAST selector compound.
// Never apply control scale to surrounding panels, section geometry or inputs.
function buttonSel(sel){
 if(!sel || /::(?:before|after)/.test(sel))return false;
 const clean=sel.replace(/:(?:not|where|is|has)\((?:[^()]|\([^()]*\))*\)/g,'');
 return clean.split(',').every(q=>{let end=q.trim().split(/\s+|[>+~]/).pop()||'';
 if (/^\.(?:np-testimonials-arrow|np-category-tab|np-filter-mobile-open|faq-q)(?:$|[:.])/.test(end))return true;
 return /(?:^button(?:$|[.#:\[])|^input\[type=.?(?:button|submit|reset)|[._-](?:btn(?:[-_][\w-]+)?|button(?:[-_][\w-]+)?|cta(?:--[\w-]+)?|action|trigger|toggle|dismiss|close)(?:$|[.:\[]))/.test(end)
 && !/(?:wrap|group|row|label|container|wrapper|actions|buttons|menu|panel|icon-svg)(?:$|[:.]|__)/.test(end)
 })}
function controlMap(n,u,axis){
 const v=+n,px=u==='rem'?v*16:v;if(!v)return '0';
 let role=(axis==='h'?{32:'height-xs',36:'height-compact',40:'height-sm',44:'height',48:'height-lg',54:'height-xl'}:axis==='x'?{14:'padding-x-sm',18:'padding-x',20:'padding-x-lg',24:'padding-x-xl'}:axis==='y'?{6:'padding-y-sm',8:'padding-y',12:'padding-y-lg'}:axis==='gap'?{8:'gap'}:{})[px];
 return role?'var(--np-button-'+role+')':px===16?'var(--np-button-unit)':'calc(var(--np-button-unit) * '+Number((px/16).toFixed(7))+')';
}
function controlVal(prop,v){
 if(!/^(?:(?:min-|max-)?(?:height|width)|padding(?:-block|-inline|-top|-bottom|-left|-right)?|gap|row-gap|column-gap)$/.test(prop))return v;
 const ast=vp(v),parts=ast.nodes.filter(x=>x.type==='word'||x.type==='function');
 let index=0;
 for(const n of ast.nodes){if(n.type!=='word'&&n.type!=='function')continue;
 let axis=prop.includes('height')?'h':prop.includes('gap')?'gap':/padding-(?:inline|left|right)/.test(prop)?'x':/padding-(?:block|top|bottom)/.test(prop)?'y':prop==='padding'&&parts.length>1?(index%2?'x':'y'):'';
 const m=n.type==='word'&&n.value.match(/^([.\d]+)(px|rem)$/);
 if(m)n.value=controlMap(m[1],m[2],axis);index++}
 return ast.toString()
}
function leading(value){
 const m=value.match(/^([.\d]+)(px|rem)$/);if(!m || +m[1]===0)return value;
 const factor=+m[1]/(m[2]==='px'?16:1);return factor===1?'var(--np-type-unit)':'calc(var(--np-type-unit) * '+Number(factor.toFixed(7))+')';
}
function convert(prop,val,sel){if(prop==='line-height')return leading(val);if(buttonSel(sel) && /^(?:min-|max-|padding|height|width|gap|(?:row|column)-gap)/.test(prop))return controlVal(prop,val);if(prop==='font-size')return dimension(val,sel);
if(prop==='font-family' && !/(?:var\(|inherit|initial|unset|monospace|symbol|icon|awesome|material|emoji)/i.test(val) && /(Expose|Segoe UI|Roboto|Arial|system-ui|Helvetica|sans-serif)/i.test(val))return 'var(--np-font-ui)';
if(prop==='font'){
 let ast=vp(val),beforeSlash=true,sizeDone=false,lhDone=false;
 for(const n of ast.nodes){
  if(n.type==='div'&&n.value==='/'){beforeSlash=false;continue}
  if(n.type==='space')continue;
  if(!beforeSlash){if(!lhDone && n.type==='word')n.value=leading(n.value);lhDone=true;continue}
  if(sizeDone)continue;
  if(n.type==='function'&&['clamp','min','max','calc'].includes(n.value)){n.type='word';n.value=dimension(vp.stringify(n),sel);delete n.nodes;sizeDone=true;continue}
  if(n.type==='word'){let m=n.value.match(dim);if(m){n.value=map(m[1],m[2],sel);sizeDone=true}}
 }
 return ast.toString()}
if(prop.startsWith('--') && /(?:font-size|text-size|title-size|heading-size|description-size|label-size|caption-size|help-size|body-size|eyebrow-size|menu-size|button-size|copy-size)$/.test(prop) && !val.includes('var(--'+prop+')')){let out=dimension(val,sel);return out.includes('var('+prop+')')?val:out}return val}
function walk(p){return fs.readdirSync(p,{withFileTypes:true}).flatMap(k=>k.isDirectory()&&!k.isSymbolicLink()?walk(path.join(p,k.name)):[path.join(p,k.name)])}
let files=['resources/css','public/css','public/assets','resources/views','resources/js','public/js'].flatMap(walk).filter(f=>/\.css$|\.blade\.php$|\.js$/.test(f) && !/(resources\/css\/storefront-theme\.css|public\/css\/storefront-typography\.css|public\/css\/nextplay-content-design-system\.css|nextplay-typography-review-asif\.css|\/emails\/|\/welcome\.blade\.php|node_modules|\.min\.js$|\/vendor\/|\.before-|\.backup)/.test(f));
let total=0,fail=[],counts={};const stats={};
for(const f of files){if(flags.has('--skip-product-assets') && f.startsWith('public/assets/'))continue;let s=fs.readFileSync(f,'utf8'),k=0;
function change(v,out){if(v!==out)k++;return out}
function css(input){let tree;try{tree=postcss.parse(input)}catch(e){if(/font(?:-size|-family)?\s*:/.test(input))fail.push(f+': '+e.reason);return input}
tree.walkDecls(d=>{let sel=d.parent.selector||'';if(!scope(f,sel)||d.parent.type==='atrule'&&d.parent.name==='font-face')return;d.value=change(d.value,convert(d.prop,d.value,sel))});return tree.toString()}
let out=s;
if(f.endsWith('.css'))out=css(s);
else if(f.endsWith('.blade.php')){if(!scope(f,''))continue;
out=out.replace(/(<style\b[^>]*>)([\s\S]*?)(<\/style>)/gi,(_,a,b,c)=>a+css(b)+c);
out=out.replace(/(\bstyle\s*=\s*["'])([^"'<>]*)(["'])/g,(_,a,b,c)=>a+b.replace(/(^|;)\s*(font-size|font-family)\s*:\s*([^;{}]+)/gi,(t,lead,p,v)=>t.replace(v,change(v,convert(p,v,''))))+c)}
// Tailwind utility transformation is intentionally limited to explicit lengths,
// never colors, arbitrary values for non-font properties, or responsive classes.
// Generate explicit type hints so Tailwind v3 never mistakes variables for colors.
if(!f.endsWith('.css') && scope(f,'')){out=out.replace(/(?<![\w-])text-\[([.\d]+)(px|rem)\]/g,(m,n,u)=>change(m,'text-[length:'+map(n,u,'').replace(/ /g,'')+']'))}
if(out!==s){total+=k;counts[f]=k;if(write)fs.writeFileSync(f,out)}
}console.log(JSON.stringify({declarations:total,files:Object.keys(counts).length,counts,parseWarnings:fail},null,2));if(check&&(total||fail.length))process.exitCode=1;
