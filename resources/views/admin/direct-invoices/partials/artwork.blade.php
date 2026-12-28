<div class="np-di-field np-di-artwork mt-4" x-data="directInvoiceArtwork(row)">
    <div class="np-di-artwork-heading">
        <label class="admin-label" :for="'invoice-artwork-'+row.key">Artwork or requirement file <span class="np-di-muted">(optional)</span></label>
        <span class="np-di-artwork-private">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15v2"/></svg>
            Private attachment
        </span>
    </div>
    {{-- Keep the native multipart input in the form, not a separate public or immediate upload. --}}
    <input class="sr-only" x-ref="input" data-direct-invoice-artwork-input type="file" :id="'invoice-artwork-'+row.key"
        :name="'items['+index+'][artwork]'" accept=".pdf,.jpg,.jpeg,.png,.webp" tabindex="-1"
        :aria-describedby="'invoice-artwork-help-'+row.key+' invoice-artwork-error-'+row.key"
        :aria-invalid="Boolean(error || fieldError('items.'+index+'.artwork') || fieldError('items.'+index+'.remove_artwork'))"
        @change="choose($event.target.files)">
    <input type="hidden" :name="'items['+index+'][remove_artwork]'" :value="row.remove_artwork ? 1 : 0">

    <div x-show="!fileName && (!row.artwork_name || row.remove_artwork)">
        <x-admin.media-upload.dropzone
            heading="Drag and drop artwork here"
            hint="One file per item · max 25 MB per file."
            formats="PDF, JPG, JPEG, PNG or WebP" />
    </div>

    <div class="np-di-artwork-file" x-show="fileName || (row.artwork_name && !row.remove_artwork)"
        :class="{'is-dragging':dragging}" @dragenter.stop.prevent="startDrag($event)"
        @dragover.stop.prevent="dragging = isFileDrag($event)" @dragleave.stop.prevent="endDrag($event)" @drop.stop.prevent="drop($event)">
        <div class="np-di-artwork-file-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/></svg>
        </div>
        <div class="np-di-artwork-file-info" role="status" aria-live="polite">
            <strong x-text="fileName || row.artwork_name"></strong>
            <p class="np-di-muted" x-text="fileName ? fileType+' · '+fileSize+' · Ready to upload' : savedType(row.artwork_name)+(row.artwork_size ? ' · '+formatFileSize(row.artwork_size) : '')+' · Saved in this draft'"></p>
            <p class="np-di-muted" x-show="fileName && row.artwork_name">This file will replace the saved attachment when you save the draft.</p>
            <p class="np-di-muted" x-show="fileName && !row.artwork_name">Uploaded when you save the draft.</p>
        </div>
        <div class="np-di-artwork-file-actions">
            <button type="button" class="btn btn-white" x-ref="replace" @click="browse()" :aria-label="'Replace artwork for item '+(index+1)">Replace</button>
            <button type="button" class="btn btn-white np-di-artwork-remove" @click="remove()" :aria-label="'Remove artwork for item '+(index+1)">Remove</button>
        </div>
    </div>
    <div class="np-di-artwork-undo" x-show="row.remove_artwork && row.artwork_name && !fileName" role="status">
        <p><strong x-text="row.artwork_name"></strong> will be removed when you save the draft.</p>
        <button type="button" class="btn btn-white" x-ref="undo" @click="undoRemove()">Undo remove</button>
    </div>
    <p class="np-di-muted" :id="'invoice-artwork-help-'+row.key">Maximum 50 MB for all new files in this invoice. Files stay private; reselect any new file after a validation error.</p>
    <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-artwork-error-'+row.key" x-text="error || fieldError('items.'+index+'.artwork') || fieldError('items.'+index+'.remove_artwork')" x-show="error || fieldError('items.'+index+'.artwork') || fieldError('items.'+index+'.remove_artwork')"></p>
</div>
