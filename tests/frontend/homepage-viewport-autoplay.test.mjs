import test from 'node:test';
import assert from 'node:assert/strict';
import { createViewportAutoplay } from '../../resources/js/homepage/viewport-autoplay.js';

function fixture(t, { slides = 3, observable = true } = {}) {
    let observer, interacted = false, hovering = false, sequence = 0, moves = 0;
    const doc = new EventTarget(), motion = new EventTarget(), timers = new Map();
    doc.hidden = false; motion.matches = false;
    const surface = { matches: () => hovering };
    t.mock.method(globalThis, 'setInterval', (fn, delay) => {
        assert.equal(delay, 6200); const id = ++sequence; timers.set(id, fn); return id;
    });
    t.mock.method(globalThis, 'clearInterval', id => timers.delete(id));
    const original = new Map();
    for (const [key, value] of Object.entries({ window:globalThis, document:doc, IntersectionObserver: observable
        ? class { constructor(cb) { observer = cb; } observe(target) { assert.equal(target, surface); } } : undefined })) {
        original.set(key,Object.getOwnPropertyDescriptor(globalThis,key));
        Object.defineProperty(globalThis,key,{configurable:true,writable:true,value});
    }
    t.after(()=>{for (const [key, descriptor] of original) {if(descriptor) Object.defineProperty(globalThis,key,descriptor);else delete globalThis[key];}});
    const {start,stop}=createViewportAutoplay(surface,slides,motion,()=>++moves,6200,()=>interacted);
    return {start,stop,timers,doc,motion,get moves(){return moves},tick(){for(const cb of timers.values())cb();},
        view(on){observer?.([{isIntersecting:on}]);},batch(...states){observer?.(states.map(isIntersecting=>({isIntersecting})));},pointer(on){interacted=on},hover(on){hovering=on}};
}

test('offscreen homepage carousels do not tick, resume with a full interval, never catch up', t => {
    const f=fixture(t); f.start(); assert.equal(f.timers.size,0); f.view(true); f.tick(); assert.equal(f.moves,1);
    f.view(false); f.tick(); f.tick(); assert.equal(f.moves,1); assert.equal(f.timers.size,0);
    f.view(true); f.start(); f.start(); assert.equal(f.timers.size,1); assert.equal(f.moves,1); f.tick(); assert.equal(f.moves,2);
});
test('hover/focus, touch, hidden tabs and reduced motion prevent a visibility event restarting autoplay', t=>{
    const f=fixture(t);f.view(true);f.doc.hidden=true;f.doc.dispatchEvent(new Event('visibilitychange'));assert.equal(f.timers.size,0);
    f.hover(true);f.doc.hidden=false;f.doc.dispatchEvent(new Event('visibilitychange'));assert.equal(f.timers.size,0);
    f.hover(false);f.pointer(true);f.start();assert.equal(f.timers.size,0);f.pointer(false);f.start();assert.equal(f.timers.size,1);
    f.motion.matches=true;f.motion.dispatchEvent(new Event('change'));assert.equal(f.timers.size,0);
    f.motion.matches=false;f.motion.dispatchEvent(new Event('change'));assert.equal(f.timers.size,1);f.stop();assert.equal(f.timers.size,0);
});
test('without IntersectionObserver the original visible-timing fallback still works',t=>{
    const f=fixture(t,{observable:false});f.start();f.tick();assert.equal(f.moves,1);f.doc.hidden=true;f.doc.dispatchEvent(new Event('visibilitychange'));assert.equal(f.timers.size,0);
});
test('one slide never schedules or advances',t=>{
    const f=fixture(t,{slides:1});f.start();f.view(true);f.tick();assert.equal(f.moves,0);assert.equal(f.timers.size,0);
});

test('batched intersection changes use the final visible state', t => {
    const f=fixture(t); f.batch(false,true); assert.equal(f.timers.size,1);
    f.batch(true,false); assert.equal(f.timers.size,0);
});
