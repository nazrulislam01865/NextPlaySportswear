/* One regional editor for the existing product/size/fabric grids and import dialog.
 * Only the active book is mounted; money is never copied across currencies. */
window.nextPlayProductMarkets = function(initial = {}) {
    const clone = object => JSON.parse(JSON.stringify(object));
    const codes = Object.keys(initial.markets || {});
    const native = initial.native || Object.keys(initial.markets||{})[0] || '';
    const emptyTable = () => ({headers:['Product price','Normal shipping','Urgent shipping'], rows:[{minimum_quantity:1,maximum_quantity:'',maximum_quantity_auto:true,cells:['','','']}],highlight_column:1,note:''});
    const unpack = table => {
        if (!Array.isArray(table?.headers) || !table.headers.length) return emptyTable();
        const headers = table.headers.slice(1);
        if (!headers.length) return emptyTable();
        return {headers, rows: (table.rows || []).map((row,i) => {
            const range = table.ranges?.[i] || {}; const tier = table.price_tiers?.[i] || {};
            const min = range.minimum_quantity ?? tier.min ?? 1;
            const max = range.maximum_quantity ?? tier.max ?? '';
            return {minimum_quantity:min,maximum_quantity:max,maximum_quantity_auto: max === '',cells:headers.map((_,j)=>String(row[j+1] ?? ''))};
        }),highlight_column:Number(table.highlight_column || 1),note:table.note || ''};
    };
    const pack = t => {
        const rows = (t.rows || []).filter(r => String(r.minimum_quantity??'').trim() !== '' || (r.cells || []).some(c=>String(c??'').trim()!==''));
        return {headers:['Quantity',...(t.headers || [])],rows:rows.map(r=>[r.maximum_quantity ? r.minimum_quantity+'-'+r.maximum_quantity : r.minimum_quantity+'+',...r.cells.map(c=>String(c??''))]),ranges:rows.map(r=>({minimum_quantity:r.minimum_quantity,maximum_quantity:r.maximum_quantity === '' ? null : (r.maximum_quantity??null)})),highlight_column:Number(t.highlight_column||1),note:t.note||''};
    };
    // Copy only table structure, never any authored price/fee/discount or note.
    // Regional tabs therefore use the same rows, headings, scopes and fabric rules.
    const blankBook = (source, code) => {
        const blankTable = t => {
            const sourceHeaders = Array.isArray(t?.headers) && t.headers.length > 1 ? t.headers : ['Quantity','Product price','Normal shipping','Urgent shipping'];
            const headers = sourceHeaders.map((h,i)=>i===0 ? 'Quantity' : String(h).replace(/\s*\((?:[A-Z]{3}|(?:US|AU|CA|A|C)?\$|£|€)\)\s*$/i,'').trim());
            return {...t, headers, rows:(t?.rows || []).map(r=>[r[0],...headers.slice(1).map(()=> '')]),
                ranges:clone(t?.ranges || []),price_tiers:[],note:'',highlight_column:Number(t?.highlight_column||1)};
        };
        return {general:blankTable(source?.general||{}),main_price_scope:source?.main_price_scope||null,
            size_price_tables:(source?.size_price_tables||[]).map(blankTable),
            fabrics:(source?.fabrics||[]).map(blankTable),adjustments:{},compare_at_price:null};
    };
    return {
        marketNative:native, marketActive:native, marketMounted:false, marketBusy:false,
        marketOptions:initial.markets||{}, marketEnabled:[...(initial.enabled || [native])], marketDefault:initial.default || native,
        marketBooks:{...clone(initial.books || {})}, marketReady:initial.ready || {}, marketChargeFields:initial.charges || {},
        marketInlineCharges:{}, marketInlineChargeSubmitted:{}, marketStoredCharges:Object.fromEntries(Object.entries(initial.books || {}).map(([code,book])=>[code,{...(book.adjustments||{})}])),
        marketEnabledCharges(){ return Object.keys(this.marketOptions).filter(c=>this.marketEnabled.includes(c) && c!==native); },
        marketChargeSymbol(code){ return this.marketOptions[code]?.symbol || initial.configured?.[code]?.symbol || code; },
        marketOptionChargeKey(group,value){
            const optionKey='option:'+String(group.code||'')+':'+String(value.code||'');
            if(group.display_mode==='quantity' || group.size_usage==='quantity') {
                // Legacy quantity-mode books may store only the real derived size charge.
                return ['size:feature-size-'+String(group.jersey_customization_type||'').replace(/_/g,'-')+':'+String(value.code||''),optionKey];
            }
            return optionKey;
        },
        marketSizeChargeKey(group,size){ return 'size:'+String(group.code||'')+':'+this.sizeCode(group,size); },
        marketProductionChargeKey(methodId,rule){
            // Existing bands retain the exact (possibly legacy) stored speed identity.
            if(rule.market_charge_key) return rule.market_charge_key;
            const min=Math.max(1,Number(rule.minimum_quantity||1));
            const max=rule.maximum_quantity ? Math.max(min,Number(rule.maximum_quantity)) : null;
            return 'production:pm-'+methodId+'-q'+min+'-'+(max??'plus')+':'+min+':'+(max??'open');
        },
        marketStoredChargeKey(code,key){
            const stored=this.marketStoredCharges[code] || {};
            return (Array.isArray(key)?key:[key]).find(k=>Object.prototype.hasOwnProperty.call(stored,k));
        },
        marketInlineChargeValue(code,key,editorKey=key){
            const state=this.marketInlineCharges[editorKey];
            if(state && Object.prototype.hasOwnProperty.call(state,code)) return state[code];
            const stored=this.marketStoredCharges[code] || {};
            const actual=this.marketStoredChargeKey(code,key);
            return actual===undefined ? '' : (stored[actual]??'');
        },
        rememberMarketInlineCharge(code,key,editorKey=key,oldValues=null){
            // Capture an existing band's amount before editing its quantity range.
            if(!this.marketInlineCharges[editorKey]) this.marketInlineCharges[editorKey]={};
            if(!Object.prototype.hasOwnProperty.call(this.marketInlineCharges[editorKey],code)) {
                const submitted=oldValues && typeof oldValues==='object' && Object.prototype.hasOwnProperty.call(oldValues,code);
                this.marketInlineCharges[editorKey][code]=submitted ? (oldValues[code]??'') : this.marketInlineChargeValue(code,key,editorKey);
                if(!this.marketInlineChargeSubmitted[editorKey]) this.marketInlineChargeSubmitted[editorKey]={};
                this.marketInlineChargeSubmitted[editorKey][code]=Boolean(submitted || this.marketStoredChargeKey(code,key)!==undefined);
            }
        },
        updateMarketInlineCharge(code,key,editorKey,amount){
            if(!this.marketInlineCharges[editorKey]) this.marketInlineCharges[editorKey]={};
            this.marketInlineCharges[editorKey][code]=String(amount??'');
            if(!this.marketInlineChargeSubmitted[editorKey]) this.marketInlineChargeSubmitted[editorKey]={};
            this.marketInlineChargeSubmitted[editorKey][code]=true;
        },
        marketInlineChargeShouldPost(code,editorKey){
            // Untouched absent amounts are not explicit clears of a previously optional charge.
            return this.marketInlineChargeSubmitted[editorKey]?.[code]===true;
        },
        initializeMarketSizeChargeVisibility(){
            for(const group of this.sizeGroups||[]){
                const stored=(group.sizes||[]).some(size=>Object.values(this.marketStoredCharges).some(amounts=>Number(amounts[this.marketSizeChargeKey(group,size)]||0)>0));
                if(stored && (group.size_charges===undefined || group.size_charges===null)) group.has_size_extra_charges=true;
            }
        },
        marketNativeFingerprint:'', marketNote:initial.nativeNote || '', marketDiscount:'', marketAmounts:{}, marketWarning:'', marketSavedActive:'',
        initializeMarketEditor() {
            if(this.marketMounted)return;
            this.marketMounted=true;
            this.marketEnabled=this.marketEnabled.filter(c=>codes.includes(c));
            this.marketBooks[native]=this.captureMarketBook();
            this.marketNativeFingerprint=JSON.stringify(this.marketBooks[native]);
            this.initializeMarketSizeChargeVisibility();
            const wanted=initial.active || this.marketDefault;
            if(wanted!==native && this.marketEnabled.includes(wanted)) this.switchMarket(wanted);
        },
        marketChangeEnabled(code,checked) {
            if(this.priceImportBusy || this.priceImportMappingOpen) return;
            this.marketWarning='';
            if(!codes.includes(code)) return;
            if(!checked && this.marketEnabled.length===1) {
                this.marketWarning='Keep at least one shopping market selected.'; return;
            }
            if(checked) { if(!this.marketEnabled.includes(code)) this.marketEnabled.push(code); }
            else {
                this.marketEnabled=this.marketEnabled.filter(c=>c!==code);
                if(this.marketDefault===code) this.marketDefault=this.marketEnabled[0];
                if(this.marketActive===code) this.switchMarket(this.marketDefault);
            }
        },
        captureMarketBook() {
            const old=this.marketBooks[this.marketActive] || {};
            const scope = key => this.allSizePriceOptions?.find(o=>o.key===key) || (key? {key}:null);
            // Disabled fabric overrides are not published, but the current input remains in the tab
            // during a switching session. Already-saved, disabled markets remain on the server.
            const fabrics=this.fabricPricingValues().filter(v=>v.fabric_price_table?.has_custom_pricing)
                .map(v=>({key:this.fabricPriceKey(v),label:v.label||'',fabric_code:v.code||'',fabric_id:v.jersey_customization_option_id || null,
                    ...pack(v.fabric_price_table)}));
            const allFabric=this.fabricPricingValues();
            const primaryFabric=allFabric.find(v=>v.is_default) || allFabric[0];
            const defaultTable=(this.marketActive!==native && allFabric.length && allFabric.every(v=>v.fabric_price_table?.has_custom_pricing)) ? primaryFabric?.fabric_price_table : null;
            return {...old, general:pack(defaultTable || {headers:this.priceHeaders,rows:this.priceRows,highlight_column:this.priceHighlightColumn,note:this.marketNote}),
                main_price_scope:scope(this.mainPriceScopeKey),
                size_price_tables:(this.sizePriceTables||[]).map(t=>({...scope(t.key),key:t.key,...pack(t)})),
                fabrics,adjustments:clone(this.marketAmounts || {}),compare_at_price:this.marketDiscount === '' ? null : this.marketDiscount};
        },
        switchMarket(code, saving=false) {
            if(code===this.marketActive || (code!==native && !codes.includes(code)) || (!saving && !this.marketEnabled.includes(code))) return;
            if(this.priceImportBusy || this.priceImportMappingOpen) return;
            this.marketBooks[this.marketActive]=this.captureMarketBook();
            this.marketActive=code;
            const book=this.marketBooks[code] || blankBook(this.marketBooks[native],code);
            const general=unpack(book.general);
            this.priceHeaders=general.headers; this.priceRows=general.rows.length?general.rows:emptyTable().rows.map(r=>({...r,cells:Array(this.priceHeaders.length).fill('')}));
            this.priceHighlightColumn=general.highlight_column;this.marketNote=general.note;
            this.marketDiscount=book.compare_at_price ?? '';this.marketAmounts={...(book.adjustments||{})};
            this.mainPriceScopeKey=book.main_price_scope?.key || '';this.mainPriceScopeLabel=book.main_price_scope?.label || '';
            this.sizePriceTables=(book.size_price_tables||[]).map((t,i)=>({...unpack(t),key:t.key,saved_label:t.label||'',client_key:'size-price-'+i}));
            this.sizePriceSequence=this.sizePriceTables.length;this.activeSizePriceEditor=this.sizePriceTables[0]?.client_key||'';
            const byKey={};
            for(const t of book.fabrics||[]) byKey[t.key]={...unpack(t),fabric_key:t.key,has_custom_pricing:true};
            this.fabricPriceTables=byKey;
            for(const v of this.fabricPricingValues()) { v.fabric_price_table=this.fabricPriceTableTemplate(v); }
            this.priceImportStatus='';this.priceImportError='';
        },
        marketBooksForSave(){
            const books={...this.marketBooks,[this.marketActive]:this.captureMarketBook()};
            delete books[native];
            // Disabled currencies are intentionally omitted. The server retains their exact saved books.
            return Object.fromEntries(Object.entries(books).filter(([c])=>this.marketEnabled.includes(c)));
        },
        prepareMarketSubmit(event) {
            if(this.marketBusy) return true;
            const form=event.currentTarget;
            this.$refs.marketBooksPayload.value=JSON.stringify(this.marketBooksForSave());
            this.$refs.marketActivePayload.value=this.marketActive;
            if (this.$refs.marketKeepNative) {
                const nativeBook=this.marketActive===native ? this.captureMarketBook() : this.marketBooks[native];
                this.$refs.marketKeepNative.value=initial.preserveNative && JSON.stringify(nativeBook)===this.marketNativeFingerprint ? '1' : '0';
            }
            if(this.marketActive===native) return true;
            // Existing Laravel validation normalizes the native book and its fabric/size relations.
            // Never accidentally post another market grid into those native columns.
            event.preventDefault();const submitter=event.submitter;
            this.marketSavedActive=this.marketActive;
            this.switchMarket(native,true);
            this.marketBusy=true;
            this.$nextTick(()=>{
                try { submitter ? form.requestSubmit(submitter) : form.requestSubmit(); }
                finally { this.marketBusy=false; if(this.marketSavedActive) this.switchMarket(this.marketSavedActive);this.marketSavedActive=''; }
            });
            return false;
        },
    };
};
