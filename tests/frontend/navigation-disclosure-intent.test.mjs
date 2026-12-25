import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const script = fs.readFileSync(new URL('../../resources/js/nav-desktop.js',import.meta.url),'utf8').replace('export function','function');
const element = (props = {}) => {
    const listeners = new Map();
    return {addEventListener: (type, listener) => listeners.set(type,[...(listeners.get(type) || []),listener]),
        dispatchEvent(e) {for (const listener of listeners.get(e.type) || []) listener(e);},
        contains(node){return node === this;}, ...props};
};
function fixture() {
    let time = 0, serial = 0;
    const timers = new Map();
    const doc=element({readyState:'complete'}),desktop=element({matches:true});
    const nav=element({dataset:{},style:{setProperty(){}},closest:()=>null,getBoundingClientRect:()=>({bottom:120})});
    const menus=['Sport','Team'].map(()=>{
        const panel=element({querySelector:()=>null}),summary=element({setAttribute(){}});
        return element({open:false,summary,panel,querySelector:s=>s==='summary'?summary:panel});
    });
    doc.querySelectorAll=()=>[nav]; nav.querySelectorAll=s=>s==='[data-nph-menu]'?menus:[];
    vm.runInNewContext(script,{
        document:doc,window:element({matchMedia:()=>desktop}),
        setTimeout(fn,delay){const id=++serial;timers.set(id,{fn,at:time+delay});return id;},
        clearTimeout(id){timers.delete(id);},
        CustomEvent:class{constructor(type,opts){this.type=type;this.detail=opts.detail;}},
    });
    const tick=ms=>{const end=time+ms;for(;;){const next=[...timers].filter(([,x])=>x.at<=end).sort((a,b)=>a[1].at-b[1].at)[0];if(!next)break;time=next[1].at;timers.delete(next[0]);next[1].fn();}time=end;};
    return {menus,doc,desktop,tick};
}
const enter=menu=>menu.dispatchEvent({type:'pointerenter',pointerType:'mouse'});
const click=(menu,detail)=>menu.summary.dispatchEvent({type:'click',detail,preventDefault(){}});
test('click confirms a mouse preview; a subsequent click toggles it closed',()=>{
    const {menus:[a],tick}=fixture();enter(a);tick(351);assert.equal(a.open,true);
    click(a,1);assert.equal(a.open,true);click(a,1);assert.equal(a.open,false);
});
test('keyboard activation toggles normally, including when the item is hover-open',()=>{
    const {menus:[a],tick}=fixture();enter(a);tick(351);click(a,0);assert.equal(a.open,false);
    click(a,0);assert.equal(a.open,true);
});
test('moving outside during a pending switch neither flashes the next menu nor strands the first',()=>{
    const {menus:[a,b],doc,tick}=fixture();enter(a);tick(351);enter(b);tick(55);
    doc.dispatchEvent({type:'pointerover',pointerType:'mouse',target:element()});
    tick(331);assert.equal(a.open,false);assert.equal(b.open,false);
});
test('re-entering the panel cancels the close deadline and pending sibling switch',()=>{
    const {menus:[a,b],doc,tick}=fixture();enter(a);tick(351);enter(b);tick(55);
    doc.dispatchEvent({type:'pointerover',pointerType:'mouse',target:element()});
    tick(80);a.panel.dispatchEvent({type:'pointerenter'});tick(500);
    assert.equal(a.open,true);assert.equal(b.open,false);
});
test('competing surfaces and a mobile breakpoint cancel pending hover',()=>{
    const {menus:[a],doc,desktop,tick}=fixture();enter(a);tick(110);
    doc.dispatchEvent({type:'np:header-surface',detail:{surface:'actions'}});tick(400);assert.equal(a.open,false);
    enter(a);desktop.matches=false;desktop.dispatchEvent({type:'change'});tick(400);assert.equal(a.open,false);
});
