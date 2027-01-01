@props(['product'=>null])
@php
    $galleryMode = $product === null;
    $canManage = (bool) auth('admin')->user()?->canAdmin('media.manage');
    $assignments = $galleryMode ? [] : (json_decode(old('existing_designs', json_encode($product->existing_designs ?? [])), true) ?: []);
    // Only fetch membership of individually assigned images, not the entire library.
    $assignedImageIds = array_slice(array_filter((array) ($assignments['images'] ?? []), fn ($id) => is_scalar($id) && ctype_digit((string) $id)), 0, 500);
    $assignedImageGroups = $assignedImageIds ? \App\Models\MediaLibraryImage::query()->whereIn('id', $assignedImageIds)->pluck('design_group_id', 'id')->all() : [];
    $config = ['assignmentImageGroups'=>$assignedImageGroups,'gallery'=>$galleryMode,'manage'=>$canManage,'assignments'=>$assignments,'index'=>route('admin.media-library.designs.index'),'upload'=>route('admin.media-library.store'),'images'=>dirname(route('admin.media-library.designs.update', ['media'=>0])),'groups'=>route('admin.media-library.designs.store')];
@endphp
@once
    @push('admin-page-styles')
        <link rel="stylesheet" href="{{ asset('css/admin-media-upload.css') }}?v=82af8084ad">
        @unless($galleryMode)<link rel="stylesheet" href="{{ asset('css/admin-media-gallery.css') }}?v=d5f9508c3d">@endunless
        <link rel="stylesheet" href="{{ asset('css/nextplay-design-gallery.css') }}?v={{ filemtime(public_path('css/nextplay-design-gallery.css')) }}">
        <script src="{{ asset('js/nextplay-design-gallery.js') }}?v=20261205-ui7"></script>
    @endpush
@endonce
<section id="{{ $galleryMode ? 'gallery-existing-designs' : 'product-existing-designs' }}" class="np-design-library" x-data="npDesignLibrary(@js($config))" x-cloak>
    @unless($galleryMode)<input type="hidden" name="existing_designs" :value="JSON.stringify(assignments)">@endunless
    <div class="np-design-layout">
        <div class="np-design-main">
            <div class="np-design-head np-design-main-head">
                <div><h3>Existing Designs</h3><p class="np-design-note">{{ $galleryMode ? 'Manage reusable designs and groups.' : 'Add reusable artwork for this product from Media Gallery.' }}</p></div>
                @unless($galleryMode)
                    <p class="np-design-note">Use Our Design appears automatically when an assigned, published design is available.</p>
                @endunless
            </div>
            @if($canManage)
            <div class="np-design-upload-workspace">
                <input class="np-design-file-input" type="file" x-ref="designFiles" accept="image/jpeg,image/png,image/webp" multiple hidden style="display:none!important" x-on:change="handleFiles($event)" aria-label="Choose design images">
                <x-admin.media-upload.dropzone heading="Drag and drop design images here" hint="Select multiple images at once. Maximum 20 MB per image." formats="JPG, PNG, WebP" />
                <div x-show="queue.length" x-cloak class="np-design-queue" x-ref="queuePanel" x-on:keydown.enter="if ($event.target.matches('input')) $event.preventDefault()">
                    <div class="np-mu-file-header"><h3>Selected images (<span x-text="queue.length"></span>)</h3><button type="button" class="btn btn-white" :disabled="busy" x-on:click="clearQueue()">Clear all</button></div>
                    <div x-show="uploadTarget" class="np-design-note" x-text="'Adding images to '+uploadGroupName"></div>
                    <div x-show="queue.length>1&&!uploadTarget" class="np-design-upload-mode">
                        <span class="admin-label">Upload as</span>
                        <div class="np-design-mode-switch" role="group" aria-label="Upload as">
                            <button type="button" class="btn" :class="uploadMode==='individual'?'btn-red':'btn-white'" :aria-pressed="uploadMode==='individual'" :disabled="busy" x-on:click="uploadMode='individual'">Individual designs</button>
                            <button type="button" class="btn" :class="uploadMode==='group'?'btn-red':'btn-white'" :aria-pressed="uploadMode==='group'" :disabled="busy" x-on:click="uploadMode='group'">Create group</button>
                        </div>
                    </div>
                    <div x-show="uploadMode==='group'&&!uploadTarget" class="np-design-group-form np-design-fields">
                        <label class="admin-label">Group name *<input class="admin-input" maxlength="255" x-model="uploadGroup.name" :disabled="busy"></label>
                        <label class="admin-label">Group tags<x-admin.tags-field maxlength="500" x-model="uploadGroup.tags" x-bind:disabled="busy" /></label>
                        <label class="admin-label np-design-full">Group description<textarea class="admin-textarea" rows="2" maxlength="2000" x-model="uploadGroup.description" :disabled="busy"></textarea></label>
                    </div>
                    <div class="np-design-queue-list">
                        <template x-for="file in queue" :key="file.id">
                            <article class="np-design-queue-item">
                                <div class="np-design-queue-row">
                                    <div class="np-mu-file-identity">
                                        <x-shared.loading-image class="np-design-queue-preview" src="file.previewUrl" alt="file.altText || file.file.name" />
                                        <div class="np-mu-file-name-wrap"><strong x-text="file.file.name" :title="file.file.name"></strong><small x-text="fileSize(file.file.size)"></small></div>
                                    </div>
                                    <label class="admin-label">Design name *<input class="admin-input" maxlength="250" x-model="file.title" :disabled="busy"></label>
                                    <label class="admin-label">Alt text *<input class="admin-input" maxlength="255" x-model="file.altText" :disabled="busy"></label>
                                    <div class="np-design-queue-actions"><button type="button" class="btn btn-white" x-on:click="file.expanded=!file.expanded" :aria-expanded="file.expanded" x-text="file.expanded?'Less':'Details'"></button><button type="button" class="btn btn-white" :disabled="busy" x-on:click="removeQueued(file.id)" :aria-label="'Remove '+file.file.name">×</button></div>
                                </div>
                                <div x-show="file.expanded" class="np-design-group-form np-design-fields">
                                    <label class="admin-label">Caption<input class="admin-input" maxlength="255" x-model="file.caption" :disabled="busy"></label>
                                    <label class="admin-label">Tags<x-admin.tags-field maxlength="500" x-model="file.tags" x-bind:disabled="busy" /></label>
                                    <label class="admin-label np-design-full">Description<textarea class="admin-textarea" rows="2" maxlength="2000" x-model="file.description" :disabled="busy"></textarea></label>
                                </div>
                            </article>
                        </template>
                    </div>
                    <div class="np-design-queue-footer">
                        @unless($galleryMode)<label class="np-design-setting"><input type="checkbox" x-model="uploadAssign" :disabled="busy||uploadDone>0"> Assign and publish for this product</label>@endunless
                        <button type="button" class="btn btn-red" :disabled="busy" x-on:click="submitQueue()" x-text="uploading?'Uploading…':(uploadError&&uploadDone?'Retry remaining images':`Upload ${queue.length} image${queue.length===1?'':'s'}`)"></button>
                    </div>
                    <small class="np-design-note">{{ $galleryMode ? 'Images are saved as drafts in Media Gallery.' : 'Images are saved in Media Gallery. Select assignment to publish them now; otherwise they remain drafts.' }}</small>
                </div>
            </div>
            <div class="np-design-upload-feedback" x-show="uploading||uploadMessage||uploadError" x-cloak>
                <div x-show="uploading" class="np-design-upload-progress" role="status"><span x-text="`Uploading ${uploadDone} of ${uploadTotal} images…`"></span><progress :value="uploadDone" :max="uploadTotal||1" aria-label="Upload progress"></progress></div>
                <p class="np-design-note" x-show="uploadMessage" x-text="uploadMessage" role="status"></p>
                <p class="np-design-error" x-show="uploadError" x-text="uploadError" role="alert"></p>
            </div>
            @endif
            <div class="np-design-browser-head">
                <div class="np-design-browser-label"><strong x-text="assignedOnly ? 'Assigned to this product' : 'Design library'"></strong><small class="np-design-note" x-show="!config.gallery" x-text="`${assignments.images.length} images · ${assignments.groups.length} groups selected`"></small></div>
                <div class="np-design-tabs" aria-label="Design library">
                    <button type="button" :class="{'is-active':!assignedOnly}" :aria-pressed="!assignedOnly" x-on:click="switchTab('mixed')">All designs</button>
                    @unless($galleryMode)<button type="button" :class="{'is-active':assignedOnly}" :aria-pressed="assignedOnly" x-on:click="showAssigned()">Assigned (<span x-text="assignments.images.length+assignments.groups.length"></span>)</button>@endunless
                </div>
                @unless($galleryMode)<p class="np-design-note np-design-assignment-hint">Select images or groups. Group members are included automatically. Save the product to apply assignments.</p>@endunless
                <div class="np-design-toolbar np-design-filter-row">
                    <x-admin.filter-search :name="null" label="Search designs" placeholder="Search designs..." :maxlength="150" x-model="query" x-bind:disabled="busy" x-bind:placeholder="groupFilter?'Search group images…':'Search images or groups…'" x-on:input.debounce.350ms="load()" x-on:keydown.enter.prevent="$event.preventDefault()" />
                    <div class="np-design-view-switch"><button type="button" class="btn btn-white" :class="{'is-active':!listMode}" x-on:click="listMode=false" aria-label="Grid view" :aria-pressed="!listMode"><x-admin.dashboard-icon name="grid" /></button><button type="button" class="btn btn-white" :class="{'is-active':listMode}" x-on:click="listMode=true" aria-label="List view" :aria-pressed="listMode"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 6h13M8 12h13M8 18h13M3 6h1M3 12h1M3 18h1"/></svg></button></div>
                </div>
            </div>
            <div x-show="groupFilter" class="np-design-toolbar np-design-group-context"><button type="button" class="btn btn-white" x-on:click="switchTab('mixed',assignedOnly)">← Back to designs</button><span class="np-design-note" x-text="groupFilterName||'Group images'"></span></div>
            <p class="np-design-error" x-show="pager.error" x-text="pager.error" role="alert"></p>
            <p class="np-design-error" x-show="galleryError" x-text="galleryError" role="alert"></p>
            <div class="np-design-scroll" x-ref="galleryScroll" tabindex="0" aria-label="Design results">
            <div class="np-design-grid" :class="{'is-list':listMode}">
                <template x-for="item in pager.rows" :key="key(item)">
                    <article class="np-mg-card np-design-card" :class="{'is-selected':!config.gallery&&assigned(item),'is-group':kind(item)==='groups','is-menu-open':menuKey===key(item)}">
                        <div class="np-design-card-select">
                            <div class="np-design-card-media np-mg-card-image">
                                <template x-if="kind(item)==='images'"><x-shared.loading-image src="item.thumbnail_url || item.url" alt="item.alt_text || item.name" /></template>
                                <template x-if="kind(item)==='groups'"><x-admin.design-group-cover covers="item.covers" count="item.count" /></template>
                                @unless($galleryMode)
                                <label class="np-mg-card-check np-design-card-check" :title="coveredByGroup(item)?'Included in an assigned group':(!item.published&&!assigned(item)?'Assign and publish':'Assign to this product')">
                                    <input type="checkbox" :checked="assigned(item)" :disabled="busy||!canAssign(item)" :aria-label="(coveredByGroup(item)?'Included in assigned group: ':(!item.published&&!assigned(item)?'Assign and publish ':'Assign '))+item.name" x-on:change="changeAssignment(item,$event.target)">
                                    <svg x-show="assigned(item)" viewBox="0 0 24 24" width="15" height="15" stroke="white" fill="none" stroke-width="3" aria-hidden="true"><path d="m4 12 5 5 11-11"/></svg>
                                </label>
                                @endunless
                                <span class="np-design-type-icon" :title="kind(item)==='groups'?'Design group':'Image'" aria-hidden="true"><template x-if="kind(item)==='groups'"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="15" height="15" rx="2"/><path d="M7 18v3h14V7h-3M5 14l4-4 3 3 3-4"/></svg></template><template x-if="kind(item)==='images'"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="1.5"/><path d="m3 17 6-6 4 4 4-6 4 5"/></svg></template></span>
                            </div>
                            <div class="np-mg-card-body np-design-card-body"><strong x-text="item.name || item.filename" :title="item.name || item.filename"></strong><small><span x-text="kind(item)==='groups'?`${item.count} ${item.count===1?'image':'images'}`:[item.type_label,item.size_label].filter(Boolean).join(' · ')"></span><span class="np-design-status-text" :title="coveredByGroup(item)?'Included in an assigned group':''" x-text="item.supported===false?'Unsupported':(item.assignable===false?'Unavailable':(coveredByGroup(item)?'In assigned group':(kind(item)==='images'&&!item.is_design?'Gallery':(item.published?'Published':'Draft'))))"></span></small></div>
                        </div>
                        <div class="np-design-card-menu" x-on:click.outside="if(menuKey===key(item))menuKey=null" x-on:keydown.escape.stop="menuKey=null">
                            <button type="button" class="np-design-menu-trigger" :aria-label="'Actions for '+item.name" :aria-expanded="menuKey===key(item)" x-on:click="menuKey=menuKey===key(item)?null:key(item)"> <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></button>
                            <div class="np-design-menu" x-show="menuKey===key(item)" x-cloak>
                                <button type="button" x-show="item.supported!==false" x-on:click="edit(item)" x-text="kind(item)==='groups'?'Edit group details':'Edit image details'"></button>
                                <button type="button" x-show="kind(item)==='groups'" x-on:click="viewGroup(item)">View / edit images</button>
                                <a x-show="kind(item)==='images'&&item.url" :href="item.url" target="_blank" rel="noopener" x-on:click="menuKey=null">View image</a>
                                @if($canManage)
                                <button type="button" x-show="!item.published" :disabled="busy||item.assignable===false" x-on:click="togglePublished(item,true,kind(item),kind(item)==='groups')" x-text="kind(item)==='groups'?'Publish group & images':'Publish'"></button>
                                <button type="button" x-show="item.published&&kind(item)==='groups'" :disabled="busy" x-on:click="togglePublished(item,true,'groups',true)">Publish all group images</button>
                                <button type="button" x-show="item.published" :disabled="busy" x-on:click="togglePublished(item,false,kind(item))">Move to draft</button>
                                @endif
                            </div>
                        </div>
                    </article>
                </template>
                <template x-for="n in (pager.loading ? 3 : 0)" :key="n"><div class="np-image-loading np-design-skeleton" aria-hidden="true"></div></template>
                <div x-show="started&&!pager.loading&&!pager.rows.length&&!pager.error" class="np-design-empty np-design-empty-state">
                    <span class="np-design-empty-icon"><x-admin.dashboard-icon name="package" size="24" /></span>
                    <strong x-text="pager.next ? 'No available images in this batch' : query ? 'No matching results' : (groupFilter ? 'No images in this group' : (assignedOnly&&!picker ? 'No designs assigned' : 'No designs yet'))"></strong>
                    <p class="np-design-note" x-text="pager.next ? 'Load more to continue browsing.' : query ? 'Try another search.' : (assignedOnly&&!picker&&!groupFilter ? 'Choose existing designs from the design library or Media Gallery.' : 'Upload images to get started.')"></p>
                    <button type="button" class="btn btn-white" x-show="query" x-on:click="query='';load()">Clear search</button>
                    @unless($galleryMode)<button type="button" class="btn btn-white" x-show="!query&&assignedOnly&&!groupFilter" x-on:click="togglePicker()">Browse all designs</button>@endunless
                </div>
            </div>
            <div class="np-design-load-more" x-show="pager.next||pager.error"><button type="button" class="btn btn-white" :disabled="busy||pager.loading" x-on:click="load(!!pager.next)" x-text="pager.loading?'Loading…':(pager.error?'Retry':'Load more')"></button></div>
            </div>
        </div>
        <aside class="np-design-details" :class="{'has-detail':!!detail}" x-ref="detailsPanel" x-show="detail" x-cloak>
            <div class="np-design-head"><h3 x-text="detailType==='groups'?'Group details':'Design details'"></h3><div class="np-design-actions np-design-close-actions"><small class="np-design-note">Media → Gallery</small><button type="button" class="btn btn-white" x-on:click="closeDetails()" :disabled="busy" aria-label="Close details">Close</button></div></div>
            <div x-show="detail" class="np-design-fields">
                <div x-show="detailType==='groups'&&detail?.id" class="np-design-actions np-design-group-actions"><button type="button" class="btn btn-white" @click="viewGroup(detail)">View / edit group images</button>@if($canManage)<button type="button" class="btn btn-white" x-on:click="openUpload(detail.id)" :disabled="busy">Add images</button>@endif</div>
                <div class="np-design-detail-top" :class="{'has-preview':detail?.url||detail?.covers?.length}">
                    <div class="np-design-detail-image" x-show="detail?.url||detail?.covers?.length">
                        <template x-if="detailType==='groups' && detail?.covers?.length"><x-admin.design-group-cover class="np-design-preview" covers="detail.covers" count="detail.count" /></template>
                        <template x-if="detail?.url"><x-shared.loading-image class="np-design-preview" src="detail.thumbnail_url || detail.url" alt="detail.alt_text || detail.name" /></template>
                    </div>
                    <div class="np-design-fields">
                        <label class="admin-label"><span x-text="detailType==='groups'?'Group name *':'Design name *'"></span><input class="admin-input" maxlength="250" x-model="draft.name" :readonly="!config.manage"></label>
                        <label class="admin-label">Description<textarea class="admin-textarea" rows="3" maxlength="2000" x-model="draft.description" :readonly="!config.manage"></textarea></label>
                    </div>
                </div>
                <label x-show="detailType==='images'" class="admin-label">Alt text *<input class="admin-input" maxlength="255" x-model="draft.alt_text" :readonly="!config.manage"></label>
                <label x-show="detailType==='images'" class="admin-label">Caption<input class="admin-input" maxlength="255" x-model="draft.caption" :readonly="!config.manage"></label>
                <label class="admin-label np-design-full">Tags<x-admin.tags-field maxlength="500" x-model="draft.tags" x-bind:readonly="!config.manage" /></label>
                <div x-show="detailType==='images'" class="np-design-fields"><div><span class="admin-label">Group</span><x-admin.filter-search :name="null" label="Search groups" placeholder="Search groups..." :maxlength="150" x-model="groupQuery" x-on:input.debounce.350ms="searchGroups()" x-on:keydown.enter.prevent="$event.preventDefault()" x-bind:disabled="!config.manage" /></div><select class="admin-input" x-model="draft.group_id" :disabled="!config.manage" aria-label="Design group"><option value="">No group</option><template x-if="draft.group_id&&!groupPager.rows.some(g=>String(g.id)===String(draft.group_id))"><option :value="draft.group_id" x-text="detail?.group_name || ('Group #'+draft.group_id)"></option></template><template x-for="group in groupPager.rows" :key="group.id"><option :value="group.id" x-text="group.name"></option></template></select><button type="button" class="btn btn-white" x-show="groupPager.next" @click="searchGroups(true)">More groups</button></div>
                @if($canManage)<div class="np-design-actions np-design-detail-actions"><button type="button" class="btn btn-red" x-on:click="save()" :disabled="busy" x-text="detailType==='groups'&&!detail?.id?'Create group':(detailType==='images'&&!detail?.is_design?'Save as design':'Save details')"></button><button type="button" class="btn btn-white" x-on:click="reset()" :disabled="busy">Reset</button></div>@endif
            </div>
            <p class="np-design-error" x-show="error" x-text="error" role="alert"></p><p class="np-design-note" x-show="message" x-text="message" role="status"></p>
        </aside>
    </div>
</section>
