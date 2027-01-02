<div data-footer-row class="flex flex-wrap items-end gap-2">
    <label class="grow"><span class="admin-label">Label</span><input class="admin-input" name="{{ $prefix }}[label]" value="{{ $link['label'] ?? '' }}" maxlength="120"></label>
    <label class="grow"><span class="admin-label">URL</span><input class="admin-input" name="{{ $prefix }}[url]" value="{{ $link['url'] ?? '' }}" maxlength="500" placeholder="/page or https://…"></label>
    @if($isLegal)
        @include('admin.storefront-footer._toggle',['field'=>$prefix.'[enabled]', 'checked'=>$link['enabled'] ?? true,'caption'=>'Show'])
    @endif
    @include('admin.storefront-footer._row-actions')
</div>
