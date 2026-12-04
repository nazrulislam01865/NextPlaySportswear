@props(['product'=>null])
@php
    $galleryMode = $product === null;
    $canManage = (bool) auth('admin')->user()?->canAdmin('media.manage');
    $assignments = $galleryMode ? [] : (json_decode(old('existing_designs', json_encode($product->existing_designs ?? [])), true) ?: []);
    $config = ['gallery'=>$galleryMode,'manage'=>$canManage,'assignments'=>$assignments,'index'=>route('admin.media-library.designs.index'),'upload'=>route('admin.media-library.store'),'images'=>dirname(route('admin.media-library.designs.update', ['media'=>0])),'groups'=>route('admin.media-library.designs.store')];
@endphp
@once
    @push('admin-page-styles')
        <link rel="stylesheet" href="{{ asset('css/admin-media-upload.css') }}?v=20261026c">
        <link rel="stylesheet" href="{{ asset('css/nextplay-design-gallery.css') }}?v=20261204-ui3">
        <script src="{{ asset('js/nextplay-design-gallery.js') }}?v=20261204-ui3"></script>
    @endpush
@endonce
<section id="{{ $galleryMode ? 'gallery-existing-designs' : 'product-existing-designs' }}" class="np-design-library" x-data="npDesignLibrary(@js($config))" x-cloak>
    @unless($galleryMode)<input type="hidden" name="existing_designs" :value="JSON.stringify(assignments)">@endunless
    <div class="np-design-layout">
        <div class="np-design-main">
            <div class="np-design-head np-design-main-head">
                <div><h3>Existing Designs</h3><p class="np-design-note">{{ $galleryMode ? 'Manage reusable designs and groups.' : 'Add reusable artwork for this product from Media Gallery.' }}</p></div>
                <div class="np-design-actions np-design-header-actions">
                    <button type="button" class="btn btn-white" x-on:click="togglePicker()" :disabled="busy" :aria-pressed="picker"><x-admin.dashboard-icon name="grid" /><span x-text="picker ? (config.gallery ? 'Designs only' : 'Back to assigned') : 'Media Gallery'"></span></button>
                </div>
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
                        <label class="admin-label">Group tags<input class="admin-input" maxlength="500" x-model="uploadGroup.tags" :disabled="busy" placeholder="Jersey, Teamwear"></label>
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
                                    <label class="admin-label">Tags<input class="admin-input" maxlength="500" x-model="file.tags" :disabled="busy"></label>
                                    <label class="admin-label np-design-full">Description<textarea class="admin-textarea" rows="2" maxlength="2000" x-model="file.description" :disabled="busy"></textarea></label>
                                </div>
                            </article>
                        </template>
                    </div>
                    <div class="np-design-queue-footer">
                        @unless($galleryMode)<label class="np-design-setting"><input type="checkbox" x-model="uploadAssign" :disabled="busy||uploadDone>0"> Assign to this product</label>@endunless
                        <button type="button" class="btn btn-red" :disabled="busy" x-on:click="submitQueue()" x-text="uploading?'Uploading…':(uploadError&&uploadDone?'Retry remaining images':`Upload ${queue.length} image${queue.length===1?'':'s'}`)"></button>
                    </div>
                    <small class="np-design-note">Uploaded designs are saved as drafts in Media Gallery. Publish them when ready.</small>
                </div>
            </div>
            <div class="np-design-upload-feedback" x-show="uploading||uploadMessage||uploadError" x-cloak>
                <div x-show="uploading" class="np-design-upload-progress" role="status"><span x-text="`Uploading ${uploadDone} of ${uploadTotal} images…`"></span><progress :value="uploadDone" :max="uploadTotal||1" aria-label="Upload progress"></progress></div>
                <p class="np-design-note" x-show="uploadMessage" x-text="uploadMessage" role="status"></p>
                <p class="np-design-error" x-show="uploadError" x-text="uploadError" role="alert"></p>
            </div>
            @endif
            <div class="np-design-browser-head">
                <div class="np-design-browser-label"><strong x-text="picker ? 'Media Gallery' : (config.gallery ? 'Design library' : 'Assigned to this product')"></strong><small class="np-design-note" x-show="!config.gallery" x-text="`${assignments.images.length} images · ${assignments.groups.length} groups selected`"></small></div>
                <div class="np-design-tabs" aria-label="Design type"><button type="button" :class="{'is-active':tab==='images'}" :aria-pressed="tab==='images'" x-on:click="switchTab('images')">Individual designs <span x-show="!config.gallery&&!picker" x-text="`(${assignments.images.length})`"></span></button><button type="button" :class="{'is-active':tab==='groups'}" :aria-pressed="tab==='groups'" x-on:click="switchTab('groups')">Design groups <span x-show="!config.gallery&&!picker" x-text="`(${assignments.groups.length})`"></span></button></div>
                <div class="np-design-toolbar np-design-filter-row">
                    <x-admin.filter-search :name="null" label="Search designs" placeholder="Search designs..." :maxlength="150" x-model="query" x-bind:placeholder="tab==='groups'?'Search groups…':'Search designs…'" x-on:input.debounce.350ms="load()" x-on:keydown.enter.prevent="$event.preventDefault()" />
                    <div class="np-design-view-switch"><button type="button" class="btn btn-white" :class="{'is-active':!listMode}" x-on:click="listMode=false" aria-label="Grid view" :aria-pressed="!listMode"><x-admin.dashboard-icon name="grid" /></button><button type="button" class="btn btn-white" :class="{'is-active':listMode}" x-on:click="listMode=true" aria-label="List view" :aria-pressed="listMode"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 6h13M8 12h13M8 18h13M3 6h1M3 12h1M3 18h1"/></svg></button></div>
                </div>
            </div>
            <div x-show="groupFilter" class="np-design-toolbar np-design-group-context"><button type="button" class="btn btn-white" x-on:click="switchTab('groups')">← All groups</button><span class="np-design-note" x-text="groupFilterName||'Group images'"></span></div>
            <p class="np-design-error" x-show="pager.error" x-text="pager.error" role="alert"></p>
            <div class="np-design-grid" :class="{'is-list':listMode}">
                <template x-for="item in pager.rows" :key="tab+'-'+item.id">
                    <article class="np-design-card" :class="{'is-selected':detail?.id===item.id && detailType===tab}">
                        <button type="button" class="np-design-card-select" x-on:click="edit(item)" :aria-pressed="detail?.id===item.id && detailType===tab">
                            <div class="np-design-card-media">
                                <template x-if="tab==='images'"><x-shared.loading-image src="item.thumbnail_url || item.url" alt="item.alt_text || item.name" /></template>
                                <template x-if="tab==='groups'"><div class="np-design-card-media"><template x-for="cover in (item.covers||[])" :key="cover.id"><x-shared.loading-image src="cover.thumbnail_url || cover.url" alt="cover.alt_text || cover.name" /></template><span x-show="!item.covers?.length" class="np-design-empty">No images</span></div></template>
                            </div>
                            <div class="np-design-card-body"><strong x-text="item.name"></strong><small x-text="tab==='groups' ? `${item.count} images` : (item.alt_text||'')"></small><small x-show="item.tags" x-text="item.tags||''"></small></div>
                        </button>
                        <div class="np-design-card-foot">
                            <div class="np-design-card-status"><small class="np-design-note" x-text="tab==='images'&&!item.is_design?'Gallery image':(item.published?'Published':'Draft')"></small>
                                @if($canManage)<label class="np-design-switch" title="Publish design"><input type="checkbox" :checked="item.published" :disabled="busy||(tab==='images'&&!item.is_design)" x-on:change="togglePublished(item,$event.target.checked,tab)" :aria-label="'Publish '+item.name"><span></span></label>@endif
                            </div>
                            <div class="np-design-card-actions">
                                <button type="button" class="btn btn-white np-design-card-action" x-on:click="edit(item)" x-text="tab==='images'&&!item.is_design?'Set up design':'Edit details'"></button>
                                <button type="button" x-show="tab==='groups'" x-on:click="viewGroup(item)" class="btn btn-white np-design-card-action">View images</button>
                                @unless($galleryMode)<label class="np-design-assign"><input type="checkbox" :checked="assigned(item)" :disabled="busy||(tab==='images'&&!item.is_design)" x-on:change="assign(item,$event.target.checked,tab)"><span x-text="assigned(item)?'Assigned':'Assign'"></span></label>@endunless
                            </div>
                        </div>
                    </article>
                </template>
                <template x-for="n in (pager.loading ? 3 : 0)" :key="n"><div class="np-image-loading np-design-skeleton" aria-hidden="true"></div></template>
                <div x-show="started&&!pager.loading&&!pager.rows.length&&!pager.error" class="np-design-empty np-design-empty-state">
                    <span class="np-design-empty-icon"><x-admin.dashboard-icon name="package" size="24" /></span>
                    <strong x-text="query ? 'No matching results' : (groupFilter ? 'No images in this group' : (!config.gallery&&!picker ? (tab==='groups'?'No groups assigned':'No designs assigned') : (tab==='groups'?'No groups yet':'No designs yet')))"></strong>
                    <p class="np-design-note" x-text="query ? 'Try another search.' : (!config.gallery&&!picker&&!groupFilter ? 'Choose existing designs from Media Gallery.' : (tab==='groups'?'Upload multiple images and choose Create group.':'Upload images to get started.'))"></p>
                    <button type="button" class="btn btn-white" x-show="query" x-on:click="query='';load()">Clear search</button>
                    @unless($galleryMode)<button type="button" class="btn btn-white" x-show="!query&&!picker&&!groupFilter" x-on:click="togglePicker()">Browse Media Gallery</button>@endunless
                </div>
            </div>
            <div class="np-design-load-more" x-show="pager.next||pager.error"><button type="button" class="btn btn-white" :disabled="pager.loading" @click="load(!!pager.next)" x-text="pager.error?'Retry':'Load more'"></button></div>
        </div>
        <aside class="np-design-details" :class="{'has-detail':!!detail}" x-ref="detailsPanel" x-show="detail" x-cloak>
            <div class="np-design-head"><h3 x-text="detailType==='groups'?'Group details':'Design details'"></h3><small class="np-design-note">Media → Gallery</small></div>
            <div x-show="detail" class="np-design-fields">
                <div x-show="detailType==='groups'&&detail?.id" class="np-design-actions"><button type="button" class="btn btn-white" @click="viewGroup(detail)">View group images</button>@if($canManage)<button type="button" class="btn btn-white" x-on:click="openUpload(detail.id)" :disabled="busy">Add images</button>@endif</div>
                <div class="np-design-detail-top" :class="{'has-preview':detail?.url||detail?.covers?.length}">
                    <div class="np-design-detail-image" x-show="detail?.url||detail?.covers?.length">
                        <div class="np-design-card-media np-design-preview" x-show="detailType==='groups' && detail?.covers?.length"><template x-for="cover in (detail?.covers||[])" :key="cover.id"><x-shared.loading-image src="cover.thumbnail_url || cover.url" alt="cover.alt_text || cover.name" /></template></div>
                        <template x-if="detail?.url"><x-shared.loading-image class="np-design-preview" src="detail.thumbnail_url || detail.url" alt="detail.alt_text || detail.name" /></template>
                    </div>
                    <div class="np-design-fields">
                        <label class="admin-label"><span x-text="detailType==='groups'?'Group name *':'Design name *'"></span><input class="admin-input" maxlength="250" x-model="draft.name" :readonly="!config.manage"></label>
                        <label class="admin-label">Description<textarea class="admin-textarea" rows="3" maxlength="2000" x-model="draft.description" :readonly="!config.manage"></textarea></label>
                    </div>
                </div>
                <label x-show="detailType==='images'" class="admin-label">Alt text *<input class="admin-input" maxlength="255" x-model="draft.alt_text" :readonly="!config.manage"></label>
                <label x-show="detailType==='images'" class="admin-label">Caption<input class="admin-input" maxlength="255" x-model="draft.caption" :readonly="!config.manage"></label>
                <label class="admin-label">SEO slug *<input class="admin-input" maxlength="255" x-model="draft.slug" :readonly="!config.manage"></label>
                <label class="admin-label">Tags<input class="admin-input" maxlength="500" placeholder="Jersey, Teamwear, Sports" x-model="draft.tags" :readonly="!config.manage"></label>
                <div x-show="detailType==='images'" class="np-design-fields"><div><span class="admin-label">Group</span><x-admin.filter-search :name="null" label="Search groups" placeholder="Search groups..." :maxlength="150" x-model="groupQuery" x-on:input.debounce.350ms="searchGroups()" x-on:keydown.enter.prevent="$event.preventDefault()" x-bind:disabled="!config.manage" /></div><select class="admin-input" x-model="draft.group_id" :disabled="!config.manage" aria-label="Design group"><option value="">No group</option><template x-if="draft.group_id&&!groupPager.rows.some(g=>String(g.id)===String(draft.group_id))"><option :value="draft.group_id" x-text="detail?.group_name || ('Group #'+draft.group_id)"></option></template><template x-for="group in groupPager.rows" :key="group.id"><option :value="group.id" x-text="group.name"></option></template></select><button type="button" class="btn btn-white" x-show="groupPager.next" @click="searchGroups(true)">More groups</button></div>
                <label class="np-design-setting"><span class="np-design-switch"><input type="checkbox" x-model="draft.published" :disabled="!config.manage"><span></span></span><span><strong>Published</strong><small class="np-design-note">Available on assigned products</small></span></label>
                @unless($galleryMode)<label class="np-design-setting"><input type="checkbox" :checked="detail?.id&&assigned(detail,detailType)" :disabled="!detail?.id||(detailType==='images'&&!detail.is_design)" @change="assign(detail,$event.target.checked,detailType)"> <span>Assign to this product</span></label><small class="np-design-note">Assignments are applied when you save the product.</small>@endunless
                @if($canManage)<div class="np-design-actions np-design-detail-actions"><button type="button" class="btn btn-red" x-on:click="save()" :disabled="busy" x-text="detailType==='groups'&&!detail?.id?'Create group':(detailType==='images'&&!detail?.is_design?'Save as design':'Save details')"></button><button type="button" class="btn btn-white" x-on:click="reset()" :disabled="busy">Reset</button></div>@endif
            </div>
            <p class="np-design-error" x-show="error" x-text="error" role="alert"></p><p class="np-design-note" x-show="message" x-text="message" role="status"></p>
        </aside>
    </div>
</section>
