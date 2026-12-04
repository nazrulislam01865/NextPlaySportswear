@props(['heading'=>'Drag & drop files here', 'hint'=>'You can upload multiple files, documents, and videos. Max file size: 20 MB per file.', 'formats'=>'Supported: JPG, JPEG, PNG, GIF, WebP, AVIF, PDF, Office, TXT, MP4, MOV, WebM (SVG excluded for security).'])
<div class="np-mu-dropzone" :class="{ 'is-dragging': dragging }"
                     @dragenter.stop.prevent="startDrag($event)"
                     @dragover.stop.prevent="dragging = isFileDrag($event)"
                     @dragleave.stop.prevent="endDrag($event)"
                     @drop.stop.prevent="drop($event)">
                    <svg class="np-mu-cloud" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 46H14a12 12 0 0 1-1.3-23.9A20 20 0 0 1 52 26a11 11 0 0 1-2 20h-4"/><path d="M32 51V22m-9 9 9-9 9 9"/></svg>
                    <h2>{{ $heading }}</h2>
                    <p>or click to browse from your computer</p>
                    <button type="button" class="btn btn-red np-mu-browse" @click="browse()" :disabled="busy">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 9V5a2 2 0 0 1 2-2h5l2 3"/></svg>
                        Browse Files
                    </button>
                    <small>{{ $hint }}<br>{{ $formats }}</small>
                </div>
