@php
    $canUseSavedArtwork = (bool)($sourceOption['available']??false);
    $savedFiles=collect($sourceOption['files']??[]);
    $selectedIndex = old('order_item_id')==$item->id && $savedFiles->contains('index',(int)old('artwork_file_index',-1)) ? (int)old('artwork_file_index') : $savedFiles->first()['index']??0;
    $selectedSource = $canUseSavedArtwork
        ? (old('order_item_id') == $item->id && old('proof_source') === 'upload' ? 'upload' : 'saved') : 'upload';
@endphp
<form id="upload-artwork-form-{{ $item->id }}" method="POST" action="{{ route('admin.orders.artwork-proofs.store',$order) }}" enctype="multipart/form-data" class="np-os-form np-os-artwork-form" x-data="studioArtworkUpload(@js($selectedSource))">
    @csrf
    <input type="hidden" name="order_item_id" value="{{ $item->id }}">
    @if($canUseSavedArtwork)
        <fieldset class="np-os-source-options">
            <legend class="admin-label">Artwork source</legend>
            <label class="np-os-source-option" :class="{'is-selected':proofSource==='saved'}">
                <input type="radio" name="proof_source" value="saved" x-model="proofSource" @checked($selectedSource==='saved')>
                <span><strong>Use uploaded artwork</strong><small>Already attached to this order. No re-upload needed.</small></span>
            </label>
            <label class="np-os-source-option" :class="{'is-selected':proofSource==='upload'}">
                <input type="radio" name="proof_source" value="upload" x-model="proofSource" @checked($selectedSource==='upload')>
                <span><strong>Upload a new artwork file</strong><small>Use a different or corrected file instead.</small></span>
            </label>
        </fieldset>
        <div x-show="proofSource==='saved'" @if($selectedSource==='upload') x-cloak @endif>
            <fieldset class="np-os-source-options">
                <legend class="admin-label">{{ $savedFiles->count()>1?'Choose artwork to send':'Uploaded artwork' }}</legend>
                @foreach($savedFiles as $file)
                    @php
                        $index=$file['index'];
                        $url=route('admin.orders.artwork.show',[$order,$item,$index]);
                    @endphp
                    <div class="np-os-file-row">
                        @if($savedFiles->count()>1)<label class="np-os-file-choice"><input type="radio" name="artwork_file_index" value="{{ $index }}" @checked($selectedIndex===$index) x-bind:disabled="proofSource!=='saved'"><span class="sr-only">Choose {{ $file['name'] }}</span></label>
                        @else<input type="hidden" name="artwork_file_index" value="{{ $index }}" x-bind:disabled="proofSource!=='saved'">@endif
                        @if(in_array($file['mime'],['image/png','image/jpeg','image/webp'],true))<img class="np-os-file-thumb" src="{{ $url }}" loading="lazy" alt="">
                        @else<span class="np-os-file-icon"><x-admin.dashboard-icon name="file" :size="18" /></span>@endif
                        <div class="np-os-file-copy"><strong>{{ $file['name'] }}</strong><p>{{ number_format($file['size']/1024,1) }} KB · Saved artwork</p></div>
                        <div class="np-os-actions"><a href="{{ $url }}" target="_blank" rel="noopener" class="np-os-file-view">View</a><a href="{{ $url }}?download=1" class="btn btn-white">Download</a></div>
                    </div>
                @endforeach
            </fieldset>
            @error('artwork_file_index')<p class="text-red-700" role="alert">{{ $message }}</p>@enderror
            <p class="np-os-muted np-os-artwork-help">Check the file before sending. The selected file will become a new pending artwork version for customer approval.</p>
        </div>
    @else
        <input type="hidden" name="proof_source" value="upload">
        @if($item->artworkFiles()!==[] && !$currentProof)
            <p class="np-os-muted">Original artwork is saved in this order. {{ $sourceOption['message'] ?: 'Upload an eligible artwork version for approval.' }}</p>
        @endif
    @endif
    @error('proof_source')<p class="text-red-700" role="alert">{{ $message }}</p>@enderror
    <label><span class="admin-label">Design name <span class="np-os-muted">(optional)</span></span><input class="admin-input" name="design_name" maxlength="190" value="{{ old('order_item_id')==$item->id ? old('design_name') : '' }}" placeholder="{{ $item->product_name }}">@error('design_name')<p class="text-red-700">{{ $message }}</p>@enderror</label>
    <div class="np-os-artwork-upload" x-show="proofSource==='upload'" @if($selectedSource==='saved') x-cloak @endif>
        <label class="admin-label" for="studio-proof-file-{{ $item->id }}"><span>Artwork image / PDF <span class="text-red-700">*</span></span></label>
        <input class="np-os-file-input" x-ref="input" id="studio-proof-file-{{ $item->id }}" name="proof_file" type="file" accept=".png,.jpg,.jpeg,.webp,.pdf" tabindex="-1" @if($selectedSource==='saved') disabled @endif x-bind:disabled="proofSource==='saved'" x-bind:required="proofSource==='upload'" @change="choose($event.target.files)" @invalid.prevent="error='Choose an artwork file before sending.'; $nextTick(()=>$el.closest('form').querySelector('.np-mu-browse')?.focus())" aria-describedby="studio-proof-file-help-{{ $item->id }}">
        <div x-show="!fileName">
            <x-admin.media-upload.dropzone heading="Drag and drop artwork here" hint="One file · maximum 20 MB." formats="PNG, JPG, JPEG, WebP or PDF" />
        </div>
        <div class="np-os-file-row" x-show="fileName" x-cloak :class="{'is-dragging':dragging}" @dragenter.stop.prevent="startDrag($event)" @dragover.stop.prevent="dragging=isFileDrag($event)" @dragleave.stop.prevent="endDrag($event)" @drop.stop.prevent="drop($event)">
            <span class="np-os-file-icon"><x-admin.dashboard-icon name="file" :size="18" /></span>
            <div class="np-os-file-copy" role="status" aria-live="polite"><strong x-text="fileName"></strong><p x-text="fileSize+' · Ready to send'"></p></div>
            <div class="np-os-actions"><button type="button" class="btn btn-white" @click="browse()" x-ref="replace">Replace</button><button type="button" class="btn btn-white" @click="remove()">Remove</button></div>
        </div>
        <p class="np-os-muted" id="studio-proof-file-help-{{ $item->id }}">The file stays private and uploads only when you send the artwork for review.</p>
        <p class="text-red-700" x-show="error" x-text="error" role="alert" x-cloak></p>
    </div>
    @error('proof_file')<p class="text-red-700" role="alert">{{ $message }}</p>@enderror
    <label><span class="admin-label">Designer notes (visible to customer)</span><textarea class="admin-textarea" name="designer_notes" rows="3" maxlength="3000" placeholder="Explain what the customer should review.">{{ old('order_item_id')==$item->id?old('designer_notes'):'' }}</textarea>@error('designer_notes')<p class="text-red-700">{{ $message }}</p>@enderror</label>
    @error('order_item_id')<p class="text-red-700">{{ $message }}</p>@enderror
    <x-admin.orders.studio-notice>Artwork is stored privately. Sending it creates an artwork review version and notifies the customer. Nothing is approved automatically.</x-admin.orders.studio-notice>
</form>
