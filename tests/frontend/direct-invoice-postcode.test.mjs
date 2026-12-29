import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const source=readFileSync(new URL('../../public/js/admin-direct-invoices.js',import.meta.url),'utf8');
const fixture=()=>{
    let id=0; const timers=new Map(), requests=[];
    const window={location:{href:'https://example.test/admin/direct-invoices/create',origin:'https://example.test'}};
    vm.runInNewContext(source,{window,Intl,URL,AbortController,
        setTimeout(fn,ms){assert.equal(ms,350);timers.set(++id,fn);return id},
        clearTimeout(key){timers.delete(key)},
        fetch(url,opts){return new Promise(resolve=>requests.push({url,opts,resolve}))}
    });
    const e=window.directInvoiceEditor({country:'GB',remote_fee:'8.50'},{selectedCountry:{id:'GB',label:'United Kingdom'},remoteAreaStatusUrl:'/admin/direct-invoices/remote-area-status',csrfToken:'test-token'});
    e.init();
    return {e,timers,requests,fire(){const latest=[...timers.values()].pop();timers.clear();return latest?.()},response(req,remote){requests[req].resolve({ok:true,json:async()=>({remote})});}};
};
test('postcode lookup waits for meaningful input and debounces, carries CSRF, preserves manual fee',async()=>{
    const f=fixture(),{e,requests,timers}=f;
    assert.equal(e.remoteAreaStatus,'idle');assert.equal(timers.size,0);
    e.postalCode='AB';e.queueRemoteAreaCheck();assert.equal(timers.size,0);
    e.postalCode='---';e.queueRemoteAreaCheck();assert.equal(timers.size,0);
    e.postalCode='AB3';e.queueRemoteAreaCheck();e.postalCode='AB37 1AA';e.queueRemoteAreaCheck();
    assert.equal(timers.size,1);assert.equal(requests.length,0);
    const promise=f.fire();assert.equal(requests.length,1);
    const body=JSON.parse(requests[0].opts.body);assert.equal(body.postal_code,'AB37 1AA');assert.equal(body.country,'GB');
    assert.equal(requests[0].opts.headers['X-CSRF-TOKEN'],'test-token');
    f.response(0,true);await promise;assert.equal(e.remoteAreaStatus,'remote');assert.equal(e.remoteFee,'8.50');
    e.postalCode='';e.queueRemoteAreaCheck();assert.equal(e.remoteAreaStatus,'idle');assert.equal(timers.size,0);
});
test('stale matches never replace latest country, postcode, customer or failure state',async()=>{
    const f=fixture(),{e,requests,timers}=f;
    e.postalCode='AB37 1AA';e.queueRemoteAreaCheck();const old=f.fire();
    e.chooseCountry({id:'US',label:'United States'}); e.postalCode='10001';e.queueRemoteAreaCheck();const newer=f.fire();
    assert.equal(requests[0].opts.signal.aborted,true);
    f.response(1,false);await newer;assert.equal(e.remoteAreaStatus,'standard');
    f.response(0,true);await old;assert.equal(e.remoteAreaStatus,'standard');
    e.chooseCustomer({id:2,name:'Customer',country:'GB',country_label:'United Kingdom',postal_code:'AB37 1AA',city:'Aberlour',state:'Scotland',billing_address:'Wrong 99999'});
    const third=f.fire();assert.equal(JSON.parse(requests[2].opts.body).postal_code,'AB37 1AA');
    requests[2].resolve({ok:false});await third;assert.equal(e.remoteAreaStatus,'error');
    e.queueRemoteAreaCheck(true);const retry=f.fire();f.response(3,true);await retry;assert.equal(e.remoteAreaStatus,'remote');
    e.chooseCountry({value:''});assert.equal(e.remoteAreaStatus,'idle');assert.equal(timers.size,0);
    assert.equal(e.postalCode,'AB37 1AA');
    e.destroy();
});
