const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('public/js/nextplay-design-gallery.js','utf8');
const context={window:{},URL,AbortController,FormData,location:{origin:'https://example.test'},console};
vm.runInNewContext(source,context);
const file=n=>new File(['test'],n,{type:'image/png'});
const make=()=>context.window.npDesignLibrary({gallery:false,manage:true,index:'/designs',upload:'/upload',groups:'/groups',assignments:{images:[],groups:[]}});
(async()=>{
    const lib=make();let sent=[],next=0,reloads=0,groups=0;
    lib.request=async(url,method,body)=>{if(url==='/groups'){groups++;assert.equal(body.name,'Team group');assert.equal(body.published,true);assert.ok(!('slug' in body));return {data:{id:42,name:body.name}};}if(method==='PATCH'){assert.equal(body.published,true);return {data:{id:42,published:true}};}sent.push({published:body.get('design_published'),group:body.get('design_group_id'),count:body.getAll('files[]').length,title:body.get('metadata[0][title]'),alt:body.get('metadata[0][alt_text]'),tags:body.get('metadata[0][tags]')});return {data:body.getAll('files[]').map(()=>({id:++next}))};};
    lib.load=async()=>{reloads++;};
    lib.addFiles(Array.from({length:9},(_,i)=>file(`${i}.png`)));
    assert.equal(sent.length,0);assert.equal(lib.queue.length,9);assert.equal(lib.uploadMode,'individual');
    lib.queue[0].title='Blue jersey';lib.queue[0].altText='Blue team jersey';lib.queue[0].tags='Jersey, Team';
    await lib.submitQueue();assert.deepEqual(sent.map(x=>x.count),[4,4,1]);assert.ok(sent.every(x=>x.group===null&&x.published==='1'));assert.equal(sent[0].title,'Blue jersey');assert.equal(sent[0].alt,'Blue team jersey');assert.equal(sent[0].tags,'Jersey, Team');assert.equal(reloads,1);assert.equal(lib.uploadDone,9);assert.equal(lib.queue.length,0);assert.equal(lib.assignments.images.length,9);assert.equal(groups,0);
    lib.addFiles([file('group1.png'),file('group2.png')]);lib.uploadMode='group';await lib.submitQueue();assert.match(lib.uploadError,/group name/);assert.equal(groups,0);
    lib.uploadGroup.name='Team group';await lib.submitQueue();assert.equal(groups,1);assert.equal(sent.at(-1).group,'42');assert.deepEqual(Array.from(lib.assignments.groups),[42]);assert.equal(lib.assignments.images.length,9);assert.equal(lib.tab,'mixed');
    // Group selection is not leaked by the old detail selection or a cancelled file dialog.
    lib.detailType='groups';lib.detail={id:42,name:'Team group'};lib.$refs={designFiles:{click(){}}};lib.openUpload(42);lib.browse();lib.handleFiles({target:{files:[file('new.png')],value:'x'}});assert.equal(lib.uploadTarget,null);lib.clearQueue();
    lib.openUpload(42);lib.handleFiles({target:{files:[file('added.png')],value:'x'}});assert.equal(lib.uploadTarget,42);await lib.submitQueue();assert.equal(sent.at(-1).group,'42');
    // Failed requests retain only unsaved files and the group ID for retry.
    lib.addFiles(Array.from({length:6},(_,i)=>file(`retry${i}.png`)));lib.uploadMode='group';lib.uploadGroup.name='Team group';let attempts=0;
    const oldRequest=lib.request;lib.request=async(url,method,body)=>{if(url==='/upload'&&++attempts===2)throw Error('network error');return oldRequest(url,method,body);};
    await lib.submitQueue();assert.equal(lib.queue.length,2);assert.equal(lib.uploadDone,4);assert.match(lib.uploadError,/4 of 6 images saved/);assert.equal(lib.uploadTarget,42);assert.equal(lib.busy,false);assert.equal(groups,2);
    lib.request=oldRequest;await lib.submitQueue();assert.equal(groups,2);assert.equal(lib.queue.length,0);assert.equal(lib.uploadDone,6);
    lib.addFiles([new File(['x'],'x.svg',{type:'image/svg+xml'})]);assert.match(lib.uploadError,/JPG, PNG or WebP/);assert.equal(lib.queue.length,0);
    lib.addFiles([file('one.png')]);lib.uploadMode='group';await lib.submitQueue();assert.match(lib.uploadError,/at least two/);lib.clearQueue();
    const template=fs.readFileSync('resources/views/components/admin/existing-designs.blade.php','utf8');const css=fs.readFileSync('public/css/nextplay-design-gallery.css','utf8');
    assert.match(template,/np-design-file-input[^>]+hidden/);assert.match(template,/x-admin\.media-upload\.dropzone/);assert.match(template,/x-admin\.filter-search/);assert.match(template,/queue.length>1&&!uploadTarget/);assert.match(css,/\.np-design-library \.np-design-layout\{grid-template-columns:minmax\(0,1fr\)/);assert.match(template,/openUpload\(detail.id\)/);
    // All tag fields use the same product-editor component. Slugs are never sent by the client.
    assert.equal((template.match(/x-admin\.tags-field/g)||[]).length,3);
    assert.doesNotMatch(template,/draft\.slug|SEO slug/);
    const product=fs.readFileSync('resources/views/admin/products/_form.blade.php','utf8');
    assert.match(product,/x-admin\.tags-field name="tags_text"/);
    const tags=fs.readFileSync('resources/views/components/admin/tags-field.blade.php','utf8');
    assert.match(tags,/np-tags-textarea/);assert.match(tags,/Separate multiple tags with commas/);
    assert.equal((template.match(/x-admin\.design-group-cover/g)||[]).length,2);
    const editing=make();editing.config.gallery=true;editing.load=async()=>{};editing.groupPager.rows=[{id:1,name:'A'}];editing.select({id:1,name:'Old group',slug:'old-group',published:false},'groups');editing.draft.name='New group';
    editing.request=async(url,method,payload)=>{assert.equal(method,'PATCH');assert.equal(payload.name,'New group');assert.ok(!('slug' in payload));return {data:{id:1,name:payload.name,slug:'old-group',published:false}};};
    await editing.save();assert.equal(editing.error,'');
    console.log('Upload queue: metadata, individual/group toggle, explicit group target, four-file batches, partial retry, assignment deduplication, shared dropzone and search passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
