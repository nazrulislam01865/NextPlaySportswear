import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = relative => fs.readFileSync(new URL('../../'+relative, import.meta.url), 'utf8');
const base = read('resources/js/storefront.js');
const view = read('resources/views/components/storefront/product/builder.blade.php');
const code = view.match(/<script>\s*(window\.productBuilderFabricPricing\s*=[\s\S]*?)<\/script>/)[1];
const start = base.indexOf('const productRosterSettings =');
const end = base.indexOf('\n});', base.indexOf('window.productBuilder =', start))+4;

function make(extra={}, browser={}) {
  const alerts=[];
  const ctx=vm.createContext({ window:{alert:v=>alerts.push(v)}, URL:{}, createProductSocialActions:()=>({}), ...browser });
  vm.runInContext(base.slice(start,end)+'\n'+code,ctx);
  const b=ctx.window.productBuilderFabricPricing({base_price:11,option_groups:[],size_groups:[],shipping_methods:[],production_speeds:[],...extra});
  b.notifyPriceTableChange=()=>{}; b.notifyCustomization=()=>{}; b.orderQuantity=2;
  return {b, alerts};
}

test('existing-design availability and selection use product settings; other two modes stay available',()=>{
  const {b:off}=make({existing_design_enabled:false});
  assert.equal(off.artworkMode,'upload'); off.setArtworkMode('existing'); assert.equal(off.artworkMode,'upload');
  off.setArtworkMode('help'); assert.equal(off.artworkMode,'help');
  off.setArtworkMode('upload'); assert.equal(off.artworkMode,'upload');
  const {b}=make({existing_design_enabled:true});
  assert.equal(b.artworkMode,'existing'); assert.equal(b.validationIssue().targetId,'artwork-upload');
  b.chosenDesign={id:765,name:'Club green'}; b.sync();
  assert.equal(JSON.parse(b.configurationJson).existing_design_id,765); assert.equal(b.artworkLabel(),'Club green');
  const before=b.estimatedOrderTotal(); b.setArtworkMode('help');
  assert.equal(JSON.parse(b.configurationJson).existing_design_id,undefined);
  assert.equal(b.estimatedOrderTotal(),before);
});

test('stale region restore cannot select an unavailable gallery or change a private saved artwork copy',()=>{
  const {b}=make({existing_design_enabled:false,existing_design_url:null});
  b.artworkMode='existing'; b.chosenDesign={id:123,name:'Unavailable'}; b.sync();
  assert.equal(b.artworkMode,'upload');
  assert.equal(JSON.parse(b.configurationJson).existing_design_id,undefined);
  const {b:saved}=make({existing_design_enabled:true,existing_design_url:null});
  saved.artworkMode='existing'; saved.artworkFiles=[{existing:true,gallery_design_id:22,purpose:'artwork',path:'private/saved.webp'}];
  saved.chosenDesign={id:123,name:'Unavailable'}; saved.sync();
  assert.equal(saved.artworkFiles.length,1); assert.equal(saved.artworkMode,'existing');
  assert.equal(JSON.parse(saved.configurationJson).existing_design_id,undefined);
  saved.chooseExistingDesign({id:456,name:'Forged'});
  assert.equal(saved.chosenDesign,null); assert.equal(saved.artworkFiles.length,1);
});

test('merchant-defined shared field label, requirement and value are retained for Upload and not required in Help',()=>{
  const {b}=make({existing_design_enabled:false,artwork_template:{id:9, fields:[{key:'team_note',label:'Club print instructions',type:'text',max_length:40,required:true}]}});
  assert.match(b.sharedArtworkIssue().message,/Club print instructions/);
  b.sharedArtworkValues.team_note='Use gold on the cuff'; b.sync();
  assert.equal(b.sharedArtworkIssue(),null);
  assert.equal(JSON.parse(b.configurationJson).shared_artwork_values.team_note,'Use gold on the cuff');
  b.setArtworkMode('help'); assert.equal(b.sharedArtworkIssue(),null);
  assert.equal(JSON.parse(b.configurationJson).shared_artwork_values,undefined);
  assert.equal(b.validationIssue().targetId,'artwork-upload');
  b.artworkHelpNotes='Use navy with gold cuffs.'; b.sync();
  assert.equal(JSON.parse(b.configurationJson).artwork_help_notes,'Use navy with gold cuffs.');
  b.setArtworkMode('upload'); const upload=JSON.parse(b.configurationJson);
  assert.equal(upload.artwork_help_notes,''); assert.equal(upload.shared_artwork_values.team_note,'Use gold on the cuff');
});

test('help accepts supported reference images; production upload follows the product-specific allowlist instead',()=>{
  function file(name,size=345) {return {name,size,lastModified:14};}
  function select(b, xs, purpose) {b.handleArtworkFiles({target:{files:xs}},purpose);}
  const {b,alerts}=make({existing_design_enabled:false,artwork_upload:{enabled:true,required:true,accepted_types:['pdf'],max_files:2,max_file_size_mb:1}});
  select(b,[file('kit.png')],'artwork'); assert.equal(b.artworkFiles.length,0); assert.equal(alerts.length,1);
  select(b,[file('kit.pdf')],'artwork'); assert.equal(b.artworkFiles[0].purpose,'artwork'); assert.equal(b.validationIssue(),null);
  const {b:h,alerts:problems}=make({existing_design_enabled:false}); h.setArtworkMode('help'); h.artworkHelpNotes='Navy';
  select(h,[file('example.pdf')],'reference'); assert.equal(h.artworkFiles.length,0); assert.equal(problems.length,1);
  select(h,[file('oversized.png',10*1024*1024+1)],'reference'); assert.equal(h.artworkFiles.length,0);
  select(h,[file('club.jpg')],'reference'); assert.equal(h.artworkFiles[0].purpose,'reference');
  assert.equal(h.validationIssue(),null);
});


test('help file batches admit fifteen references, reject sixteen without loss and let a customer remove and replace one',()=>{
  class Transfer {
    constructor(){ this.files=[]; this.items={add:file=>this.files.push(file)}; }
  }
  const {b,alerts}=make({existing_design_enabled:false, artwork_reference_file_limit:15, artwork_upload:{enabled:true,max_files:2}},{DataTransfer:Transfer});
  b.setArtworkMode('help'); b.artworkHelpNotes='Use these club references'; b.sync();
  const input={files:[]}; b.$refs={referenceInput:input};
  const file=n=>({name:'club-'+n+'.png',size:384,lastModified:n});
  const add=xs=>{ input.files=xs; b.handleArtworkFiles({target:input},'reference'); };
  const names=()=>JSON.parse(b.configurationJson).artwork_files.map(f=>f.name);
  const batch=Array.from({length:15},(_,i)=>file(i+1));
  add(batch.slice(0,8)); add(batch.slice(8)); assert.equal(alerts.length,0);
  assert.deepEqual(input.files.map(f=>f.name),batch.map(f=>f.name)); assert.deepEqual(names(),batch.map(f=>f.name));
  assert.equal(b.validationIssue(),null);
  add([file(16)]); assert.equal(alerts.length,1); assert.match(alerts[0],/15/);
  assert.equal(b.artworkFiles.length,15); assert.deepEqual(input.files.map(f=>f.name),names());
  b.removeArtworkFile(4); assert.equal(input.files.length,14); add([file(16)]);
  assert.equal(b.artworkFiles.length,15); assert.deepEqual(input.files.map(f=>f.name),names());
  assert(!names().includes('club-5.png')); assert(names().includes('club-16.png'));
  assert(JSON.parse(b.configurationJson).artwork_files.every(f=>f.purpose==='reference'));
  assert.equal(b.validationIssue(),null);
  b.artworkFiles.push({name:'overspill.png',purpose:'reference'}); assert.match(b.validationIssue().message,/15/);
});

test('increasing the reference cap does not raise a product uploader limit or its global twelve-file ceiling',()=>{
  const tryBatch=(configured,files)=>{
    const {b,alerts}=make({existing_design_enabled:false,artwork_reference_file_limit:15,artwork_upload:{enabled:true,max_files:configured,accepted_types:['png'],max_file_size_mb:1}});
    const input={files:Array.from({length:files},(_,i)=>({name:i+'.png',size:288,lastModified:i}))};
    b.handleArtworkFiles({target:input},'artwork'); return [b.artworkFiles.length,alerts.length];
  };
  assert.deepEqual(tryBatch(12,12),[12,0]); assert.deepEqual(tryBatch(12,13),[0,1]);
  assert.deepEqual(tryBatch(40,13),[0,1]); assert.deepEqual(tryBatch(2,3),[0,1]);
});
