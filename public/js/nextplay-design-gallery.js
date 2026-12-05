/* Shared paged design results and image loading states. */
window.npDesignPager = function (url) {
    return {
        url, rows: [], next: null, loading: false, error: '', controller: null, revision: 0,
        async load(params = {}, append = false) {
            if (append && (this.loading || !this.next)) return;
            const page = append ? this.next : 1;
            this.controller?.abort();
            const controller = new AbortController(); this.controller = controller;
            const revision = ++this.revision;
            this.loading = true; this.error = '';
            if (!append) { this.rows = []; this.next = null; }
            try {
                const target = new URL(this.url, location.origin);
                Object.entries({...params, page}).forEach(([key, val]) => {
                    if (Array.isArray(val)) val.forEach(v => target.searchParams.append(key+'[]', v));
                    else if (val !== '' && val !== null && val !== undefined) target.searchParams.set(key, val);
                });
                const res = await fetch(target, {headers:{Accept:'application/json'},signal:controller.signal});
                if (!res.ok) throw Error('Unable to load designs. Please try again.');
                const result = await res.json(); if (revision !== this.revision) return;
                this.rows = append ? [...this.rows,...result.data.filter(item => !this.rows.some(old => old.id === item.id && old.kind === item.kind))] : result.data;
                this.next = result.next_page;
            } catch (e) { if (e.name !== 'AbortError' && revision === this.revision) this.error = e.message; }
            finally { if (revision === this.revision) this.loading = false; }
        },
        destroy() { this.controller?.abort(); }
    };
};
window.npDesignLibrary = function(config) {
    const clean = item => ({name:'',description:'',alt_text:'',caption:'',tags:'',group_id:null,published:false,...item});
    return {
        config, tab:'mixed', assignedOnly:false, assignedSnapshot:null, query:'', picker:false, galleryError:'', listMode:false, started:false, menuKey:null, pager:window.npDesignPager(config.index), groupPager:window.npDesignPager(config.index),
        assignments:{images:(config.assignments?.images || []).map(Number),groups:(config.assignments?.groups || []).map(Number)},
        assignmentImageGroups:{...(config.assignmentImageGroups||{})}, galleryErrorTimer:null,
        detail:null, draft:clean({}), detailType:'images', original:null, busy:false, message:'', error:'', groupQuery:'', groupName:'', groupFilter:null, groupFilterName:'', uploadTarget:null, pendingUploadTarget:null, pendingUploadName:'', uploading:false, uploadDone:0, uploadTotal:0, uploadMessage:'', uploadError:'', queue:[], queueId:0, uploadMode:'individual', uploadGroup:{name:'',description:'',tags:''}, uploadGroupName:'', uploadAssign:!config.gallery, dragging:false, dragDepth:0,
        init() { this.normalizeAssignments(); const el=this.$el; this.productForm=el.closest('form');this.guardSubmit=event=>{if(this.queue.length||this.busy){event.preventDefault();event.stopImmediatePropagation();if(this.queue.length){this.uploadError='Upload or clear the selected design images before saving the product.';this.$refs.queuePanel?.scrollIntoView({block:'start',behavior:'auto'});}else{this.galleryError='Finish the current gallery operation before saving the product.';}}};this.productForm?.addEventListener('submit',this.guardSubmit,true); if (!('IntersectionObserver' in window)) { this.start(); return; } this.observer=new IntersectionObserver(entries=>{if(entries.some(e=>e.isIntersecting)){this.start();this.observer.disconnect();}},{rootMargin:'200px'}); this.observer.observe(el); },
        destroy(){this.clearGalleryError();this.productForm?.removeEventListener('submit',this.guardSubmit,true);this.observer?.disconnect();this.pager.destroy();this.groupPager.destroy();this.queue.forEach(f=>URL.revokeObjectURL(f.previewUrl));},
        start(){if(this.started)return;this.started=true;this.load();},
        kind(item){return item.kind || (Array.isArray(item.covers)?'groups':'images');},
        key(item){return `${this.kind(item)}-${item.id}`;},
        params(){return this.groupFilter?{type:'mixed',group:this.groupFilter,q:this.query}:{type:'mixed',q:this.query,...(this.assignedOnly?{assigned:1,image_ids:this.assignedSnapshot?.images||this.assignments.images,group_ids:this.assignedSnapshot?.groups||this.assignments.groups}:{})};},
        async load(append=false){this.menuKey=null;if(!append&&this.assignedOnly)this.assignedSnapshot={images:[...this.assignments.images],groups:[...this.assignments.groups]};if(!append&&this.$refs?.galleryScroll)this.$refs.galleryScroll.scrollTop=0;if(this.assignedOnly&&!this.groupFilter&&!this.assignments.images.length&&!this.assignments.groups.length){this.pager.destroy();this.pager.revision++;this.pager.rows=[];this.pager.next=null;this.pager.loading=false;this.pager.error='';return;}await this.pager.load(this.params(),append);this.pager.rows.forEach(item=>{if(this.kind(item)==='images'&&this.assigned(item))this.assignmentImageGroups[item.id]=item.group_id??null;});this.normalizeAssignments();},
        switchTab(tab,assignedOnly=false){if(this.busy)return;this.clearGalleryError();this.tab='mixed';this.assignedOnly=assignedOnly;this.groupFilter=null;this.groupFilterName='';this.closeDetails();this.load();},
        showAssigned(){if(!this.config.gallery)this.switchTab('mixed',true);},
        togglePicker(){this.switchTab('mixed',false);},
        assigned(item,type=this.kind(item)){return this.assignments[type].includes(Number(item.id));},
        coveredByGroup(item){return this.kind(item)==='images' && this.assignments.groups.includes(Number(item.group_id ?? this.assignmentImageGroups[item.id] ?? 0));},
        normalizeAssignments(){
            this.assignments.images=this.assignments.images.filter(id=>!this.assignments.groups.includes(Number(this.assignmentImageGroups[id]||0)));
            if(this.assignedOnly&&!this.groupFilter)this.pager.rows=this.pager.rows.filter(row=>this.assigned(row));
        },
        clearGalleryError(){if(this.galleryErrorTimer!==null){clearTimeout(this.galleryErrorTimer);this.galleryErrorTimer=null;}this.galleryError='';},
        temporaryGalleryWarning(message){this.clearGalleryError();this.galleryError=message;this.galleryErrorTimer=setTimeout(()=>{this.galleryError='';this.galleryErrorTimer=null;},4000);},
        canAssign(item){return !this.coveredByGroup(item) && (this.assigned(item)|| (item.assignable!==false && (item.published || this.config.manage)));},
        async changeAssignment(item,input,type=this.kind(item)){const on=input.checked;try{await this.assign(item,on,type);}finally{input.checked=this.assigned(item,type);}},
        async assign(item,on,type=this.kind(item)){
            if(this.busy||this.config.gallery)return;
            this.clearGalleryError();
            const id=Number(item.id);
            if(type==='images'){
                this.assignmentImageGroups[id]=Object.prototype.hasOwnProperty.call(item,'group_id') ? item.group_id : (this.assignmentImageGroups[id] ?? null);
                if(on&&this.coveredByGroup(item))return;
            }
            if(on && !this.assigned(item,type)){
                if(item.assignable===false){this.galleryError='This image file is unavailable.';return;}
                if(!item.published || (type==='images'&&!item.is_design) || (type==='groups'&&this.config.manage)){
                    if(!this.config.manage){this.galleryError='A media administrator must publish this design first.';return;}
                    if(!await this.togglePublished(item,true,type,type==='groups'))return;
                }
            }
            this.assignments[type]=on?[...new Set([...this.assignments[type],id])]:this.assignments[type].filter(v=>v!==id);
            this.normalizeAssignments();
            if(this.assignedOnly&&!this.groupFilter&&!on){this.pager.rows=this.pager.rows.filter(row=>this.key(row)!==this.key(item));if(this.detail?.id===id&&this.detailType===type)this.closeDetails();}
        },
        select(item,type=this.kind(item)){this.detailType=type;this.detail=item;this.original=clean({...item,alt_text:item.alt_text||item.name});this.draft=clean(this.original);this.error='';this.message='';if(type==='images'){this.groupQuery='';if(!this.groupPager.rows.length || this.groupPager.error) this.groupPager.load({type:'groups',summary:1});}},
        edit(item){if(this.busy||item.supported===false)return;this.menuKey=null;this.select(item,this.kind(item));this.revealDetails();},
        closeDetails(){this.detail=null;this.original=null;this.draft=clean({});this.error='';this.message='';},
        revealDetails(){const panel=this.$refs?.detailsPanel;if(panel)this.$nextTick(()=>panel.scrollIntoView({block:'start',behavior:'auto'}));},
        reset(){this.draft=clean(this.original||{});},
        async request(url,method,body){const headers={Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content};if(!(body instanceof FormData)){headers['Content-Type']='application/json';body=JSON.stringify(body);}const response=await fetch(url,{method,headers,body});const result=await response.json().catch(()=>null);if(!response.ok)throw Error(Object.values(result?.errors||{}).flat()[0]||result?.message||(response.status===413?'Upload exceeds the server request limit.':'Unable to save. Please try again.'));if(!result)throw Error('Unexpected server response. Please try again.');return result;},
        async save(){if(this.busy||!this.config.manage)return;this.busy=true;this.error='';this.message='';try{const group=this.detailType==='groups';const payload={name:this.draft.name,description:this.draft.description,tags:this.draft.tags,published:!!this.draft.published};if(!group)Object.assign(payload,{alt_text:this.draft.alt_text,caption:this.draft.caption,group_id:this.draft.group_id||null});const url=group?(this.detail?.id?`${this.config.groups}/${this.detail.id}`:this.config.groups):`${this.config.images}/${this.detail.id}`;const result=await this.request(url,group&&!this.detail?.id?'POST':'PATCH',payload);if(group){this.groupPager.rows=[];this.tab='mixed';this.groupFilter=null;this.groupFilterName='';this.query='';}if(!group&&this.assigned(result.data,'images')){this.assignmentImageGroups[result.data.id]=result.data.group_id??null;this.normalizeAssignments();}this.select({...result.data,kind:this.detailType},this.detailType);if(this.assignedOnly&&!this.picker&&!this.assigned(result.data,this.detailType)){this.assignedOnly=false;}this.message='Details saved in Media Gallery.';await this.load();}catch(e){this.error=e.message;}finally{this.busy=false;}},
        isFileDrag(event){return Array.from(event?.dataTransfer?.types||[]).includes('Files');},
        startDrag(event){if(!this.busy&&this.isFileDrag(event)){this.dragDepth++;this.dragging=true;}},
        endDrag(event){if(this.isFileDrag(event)){this.dragDepth=Math.max(0,this.dragDepth-1);this.dragging=this.dragDepth>0;}},
        drop(event){this.dragDepth=0;this.dragging=false;this.pendingUploadTarget=null;this.pendingUploadName='';this.addFiles(event.dataTransfer?.files);},
        browse(){if(!this.busy&&this.config.manage){this.pendingUploadTarget=null;this.pendingUploadName='';this.$refs.designFiles.click();}},
        openUpload(groupId=null){
            if(this.busy||!this.config.manage)return;
            if(this.queue.length && Number(this.uploadTarget||0)!==Number(groupId||0)){this.uploadError='Finish or clear the current upload before changing groups.';this.$refs.queuePanel?.scrollIntoView({block:'start'});return;}
            this.pendingUploadTarget=groupId;this.pendingUploadName=groupId?(this.detail?.name||'Selected group'):'';
            this.$refs.designFiles.click();
        },
        handleFiles(event){const files=Array.from(event.target.files||[]);event.target.value='';const empty=!this.queue.length;this.addFiles(files);if(empty&&this.queue.length&&this.pendingUploadTarget){this.uploadTarget=this.pendingUploadTarget;this.uploadGroupName=this.pendingUploadName;this.uploadMode='individual';}this.pendingUploadTarget=null;this.pendingUploadName='';if(this.queue.length)this.$nextTick?.(()=>this.$refs.queuePanel?.scrollIntoView({block:'start',behavior:'auto'}));},
        fileSize(bytes){return bytes>=1048576?`${(bytes/1048576).toFixed(2)} MB`:`${Math.max(1,Math.round(bytes/1024))} KB`;},
        addFiles(files){
            if(this.busy||!this.config.manage)return;
            const incoming=Array.from(files||[]);if(!incoming.length)return;
            this.uploadError='';this.uploadMessage='';
            const seen=new Set(this.queue.map(f=>`${f.file.name}|${f.file.size}|${f.file.lastModified}`));
            const valid=[];
            for(const file of incoming){
                if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size<=0||file.size>20*1024*1024){this.uploadError='Choose JPG, PNG or WebP images, maximum 20 MB each.';return;}
                const key=`${file.name}|${file.size}|${file.lastModified}`;if(seen.has(key))continue;seen.add(key);valid.push(file);
            }
            if(this.queue.length+valid.length>20){this.uploadError='Choose up to 20 images at a time.';return;}
            if(!this.queue.length){this.uploadDone=0;this.uploadTotal=0;}
            for(const file of valid){const name=file.name.replace(/\.[^.]+$/,'').replace(/[_-]+/g,' ').trim()||'Design';this.queue.push({id:++this.queueId,file,previewUrl:URL.createObjectURL(file),title:name.slice(0,250),altText:name.slice(0,255),caption:'',description:'',tags:'',expanded:false});}
        },
        removeQueued(id){if(this.busy)return;const index=this.queue.findIndex(f=>f.id===id);if(index<0)return;const [file]=this.queue.splice(index,1);URL.revokeObjectURL(file.previewUrl);if(!this.queue.length)this.clearQueue();else if(this.queue.length<2&&!this.uploadTarget)this.uploadMode='individual';},
        clearQueue(){if(this.busy)return;this.queue.forEach(f=>URL.revokeObjectURL(f.previewUrl));this.queue=[];this.uploadMode='individual';this.uploadTarget=null;this.pendingUploadTarget=null;this.pendingUploadName='';this.uploadGroupName='';this.uploadGroup={name:'',description:'',tags:''};this.uploadDone=0;this.uploadTotal=0;this.uploadError='';this.uploadMessage='';},
        async submitQueue(){
            if(this.busy||!this.config.manage||!this.queue.length)return;
            if(this.queue.some(f=>!f.title.trim()||!f.altText.trim())){this.uploadError='Every image needs a design name and alt text.';return;}
            const creating=this.uploadMode==='group'&&!this.uploadTarget;
            if(creating&&(this.queue.length<2||!this.uploadGroup.name.trim())){this.uploadError='Enter a group name and select at least two images.';return;}
            this.uploadError='';this.uploadMessage='';this.busy=true;this.uploading=true;this.uploadTotal=this.uploadDone+this.queue.length;
            let last=null;
            try{
                if(creating){
                    const name=this.uploadGroup.name.trim();
                    const result=await this.request(this.config.groups,'POST',{name,description:this.uploadGroup.description.trim(),tags:this.uploadGroup.tags.trim(),published:!!this.uploadAssign&&!this.config.gallery});
                    this.uploadTarget=result.data.id;this.uploadGroupName=result.data.name;this.groupPager.rows=[];
                }
                if(this.uploadTarget&&this.uploadAssign&&!this.config.gallery&&!creating)await this.request(`${this.config.groups}/${this.uploadTarget}`,'PATCH',{published:true});
                while(this.queue.length){
                    const body=new FormData();body.append('is_design','1');body.append('category','products');if(this.uploadAssign&&!this.config.gallery)body.append('design_published','1');
                    if(this.uploadTarget)body.append('design_group_id',this.uploadTarget);
                    let bytes=0,count=0;
                    while(count<this.queue.length&&count<4&&(count===0||bytes+this.queue[count].file.size<=20*1024*1024)){
                        const f=this.queue[count];bytes+=f.file.size;body.append('files[]',f.file);
                        for(const [key,val] of Object.entries({title:f.title,alt_text:f.altText,caption:f.caption,description:f.description,tags:f.tags}))body.append(`metadata[${count}][${key}]`,val.trim());
                        count++;
                    }
                    const result=await this.request(this.config.upload,'POST',body);
                    if(!Array.isArray(result.data)||result.data.length!==count)throw Error('Unexpected upload response. Check Media Gallery before retrying.');
                    last=result.data.at(-1);this.uploadDone+=count;
                    if(this.uploadAssign&&!this.config.gallery){const type=this.uploadTarget?'groups':'images';const ids=this.uploadTarget?[Number(this.uploadTarget)]:result.data.map(x=>Number(x.id));this.assignments[type]=[...new Set([...this.assignments[type],...ids])];if(type==='images')result.data.forEach(item=>{this.assignmentImageGroups[item.id]=item.group_id??null;});this.normalizeAssignments();}
                    this.queue.splice(0,count).forEach(f=>URL.revokeObjectURL(f.previewUrl));
                }
                this.uploadMessage=`${this.uploadDone} image${this.uploadDone===1?'':'s'} uploaded. ${this.uploadAssign&&!this.config.gallery?'Save the product to apply assignments.':'Publish them when ready.'}`;
            }catch(e){this.uploadError=(this.uploadDone?`${this.uploadDone} of ${this.uploadTotal} images saved. Remaining images are retained. `:'')+e.message;}
            finally{
                this.uploading=false;
                try{
                    if(last){this.picker=false;this.assignedOnly=!this.config.gallery&&this.uploadAssign;this.closeDetails();this.tab='mixed';this.query='';this.groupFilter=null;this.groupFilterName='';await this.load();}
                    if(!this.queue.length){this.uploadTarget=null;this.pendingUploadTarget=null;this.pendingUploadName='';this.uploadGroupName='';this.uploadGroup={name:'',description:'',tags:''};this.uploadMode='individual';}
                }finally{this.busy=false;}
            }
        },
        async togglePublished(item,on,type=this.kind(item),publishMembers=false){
            if(this.busy||!this.config.manage)return false;
            const previous=!!item.published;this.busy=true;this.clearGalleryError();this.menuKey=null;item.published=on;
            try{
                const result=await this.request(`${type==='groups'?this.config.groups:this.config.images}/${item.id}`,'PATCH',{published:on,...(publishMembers?{publish_members:true}:{})});
                item.published=!!result.data.published;
                if(result.data.is_design!==undefined)item.is_design=result.data.is_design;
                const current=this.pager.rows.find(row=>this.kind(row)===type&&row.id===item.id);if(current){current.published=item.published;current.is_design=item.is_design;}
                if(result.data.skipped_count)this.temporaryGalleryWarning(`${result.data.skipped_count} group image(s) could not be published because their original files are unavailable or exceed the file limit.`);
                if(publishMembers){this.pager.rows.forEach(row=>{if(this.kind(row)==='images'&&Number(row.group_id)===Number(item.id)&&row.assignable===true)row.published=true;});}

                if(this.detailType===type&&this.detail?.id===item.id){
                    this.detail.published=item.published;
                    if(this.draft.published===this.original.published)this.draft.published=item.published;
                    this.original.published=item.published;
                }
                return true;
            }catch(e){item.published=previous;this.galleryError=e.message;return false;}
            finally{this.busy=false;}
        },
        viewGroup(item){if(this.busy)return;this.menuKey=null;this.groupFilter=item.id;this.groupFilterName=item.name||'';this.tab='images';this.query='';this.closeDetails();this.load();},
        async searchGroups(append=false){await this.groupPager.load({type:'groups',q:this.groupQuery,summary:1},append);}
    };
};
