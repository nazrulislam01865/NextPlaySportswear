(() => {
    window.studioArtworkUpload=source=>({
        proofSource:source, dragging:false,busy:false,fileName:'',fileSize:'',error:'',selectedFile:null,
        browse(){this.$refs.input.click();},
        isFileDrag(event){return Array.from(event.dataTransfer?.types??[]).includes('Files');},
        startDrag(event){this.dragging=this.isFileDrag(event);},
        endDrag(event){if(!event.currentTarget.contains(event.relatedTarget))this.dragging=false;},
        validate(files){
            this.error='';
            if(files.length!==1){this.error='Choose exactly one artwork file.';return false;}
            const file=files[0];
            if(!/\.(png|jpe?g|webp|pdf)$/i.test(file.name)){this.error='Choose a PNG, JPG, JPEG, WebP or PDF file.';return false;}
            if(!file.size||file.size>20*1024*1024){this.error='Choose a non-empty file no larger than 20 MB.';return false;}
            return true;
        },
        accept(file){
            this.selectedFile=file;
            this.fileName=file.name;
            this.fileSize=file.size<1024?file.size+' B':(file.size<1024*1024?(file.size/1024).toFixed(1)+' KB':(file.size/(1024*1024)).toFixed(1)+' MB');
            this.error='';
        },
        choose(files){if(!files?.length)return;if(!this.validate(files)){
            if(this.selectedFile){try{const transfer=new DataTransfer();transfer.items.add(this.selectedFile);this.$refs.input.files=transfer.files;return;}catch{}}
            this.$refs.input.value='';this.selectedFile=null;this.fileName=this.fileSize='';return;
        }this.accept(files[0]);this.$nextTick(()=>this.$refs.replace?.focus());},
        drop(event){
            this.dragging=false;const files=event.dataTransfer?.files;
            if(!files?.length||!this.validate(files))return;
            try{const transfer=new DataTransfer();transfer.items.add(files[0]);this.$refs.input.files=transfer.files;this.accept(files[0]);}catch{this.error='Use Browse Files to select the attachment in this browser.';}
        },
        remove(){this.$refs.input.value='';this.selectedFile=null;this.fileName=this.fileSize=this.error='';this.$nextTick(()=>this.$el.querySelector('.np-mu-browse')?.focus());}
    });

    function initialize() {
        const root=document.querySelector('[data-order-studio]');
        if(!root || root.dataset.studioReady==='true') return;
        root.dataset.studioReady='true';
        let returnFocus=null, queued=false;
        const anchors=[...root.querySelectorAll('.np-os-anchors a')];
        const syncAnchor=()=>{
            queued=false;
            if(!root.isConnected)return;
            const limit=(root.querySelector('.np-os-anchor-wrap')?.getBoundingClientRect().bottom||0)+24;
            const index=anchors.reduce((last,link,i)=>{const id=link.getAttribute('href').slice(1);const target=document.getElementById(id);return target&&target.getBoundingClientRect().top<=limit?i:last;},0);
            anchors.forEach((link,i)=>{link.classList.toggle('is-active',i===index);i===index?link.setAttribute('aria-current','location'):link.removeAttribute('aria-current');});
        };
        const schedule=()=>{if(!root.isConnected){window.removeEventListener('scroll',schedule);return;}if(!queued){queued=true;requestAnimationFrame(syncAnchor);}};
        window.addEventListener('scroll',schedule,{passive:true});
        root.addEventListener('click',async event=>{
            const open=event.target.closest('[data-studio-open]');
            if(open){const dialog=document.getElementById(open.dataset.studioOpen);if(dialog instanceof HTMLDialogElement&&!dialog.open){returnFocus=open;dialog.showModal();}}
            if(event.target.closest('[data-studio-close]'))event.target.closest('dialog')?.close();
            if(event.target.closest('[data-studio-print]')){event.target.closest('details')?.removeAttribute('open');window.print();}
            const copy=event.target.closest('[data-studio-copy]');
            if(copy){const content=document.getElementById(copy.dataset.studioCopy)?.textContent||'';try{await navigator.clipboard.writeText(content);const before=copy.textContent;copy.textContent='Copied';setTimeout(()=>{if(copy.isConnected)copy.textContent=before;},1200);}catch{copy.textContent='Select reference to copy';}}
            const anchor=event.target.closest('.np-os-anchors a');if(anchor){anchors.forEach(link=>{link.classList.toggle('is-active',link===anchor);if(link===anchor)link.setAttribute('aria-current','location');else link.removeAttribute('aria-current');});}
        });
        root.querySelectorAll('dialog').forEach(dialog=>{
            let backdropStart=false;
            dialog.addEventListener('pointerdown',event=>backdropStart=event.target===dialog);
            dialog.addEventListener('pointerup',event=>{if(backdropStart&&event.target===dialog)dialog.close();backdropStart=false;});
            dialog.addEventListener('close',()=>{if(returnFocus?.isConnected)returnFocus.focus();returnFocus=null;});
        });
        root.querySelectorAll('.np-os-artwork-form').forEach(form=>form.addEventListener('submit',event=>{
            if(form.dataset.sending==='true'){event.preventDefault();return;}
            form.dataset.sending='true';
            const submit=root.querySelector('button[form="'+form.id+'"][type="submit"]');
            if(submit){submit.disabled=true;submit.setAttribute('aria-busy','true');}
        }));
        const auto=root.querySelector('dialog[data-studio-auto-open]');
        if(auto instanceof HTMLDialogElement&&!auto.open)auto.showModal();
        syncAnchor();
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initialize,{once:true});else initialize();
    if(!document.documentElement.dataset.orderStudioListener){document.documentElement.dataset.orderStudioListener='1';document.addEventListener('nextplay:admin-navigated',initialize);}
})();
