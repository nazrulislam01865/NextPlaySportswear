<div data-footer-row class="space-y-3 rounded-xl border border-slate-200 p-3">
    <div class="flex flex-wrap items-end gap-3">
        <label class="grow"><span class="admin-label">Column heading</span><input class="admin-input" name="{{ $prefix }}[title]" maxlength="120" value="{{ $column['title'] ?? '' }}"></label>
        <label class="grow"><span class="admin-label">Link source</span><select data-footer-source class="admin-input" name="{{ $prefix }}[source]">
            <option value="">Custom links below</option>
            @foreach(\App\Services\Storefront\StorefrontFooterService::SOURCES as $key=>$label)
                <option data-has-menu="{{ (int) in_array($key, $configuredSources, true) }}" value="{{ $key }}" @selected(($column['source'] ?? '')===$key)>{{ $label }}</option>
            @endforeach
        </select></label>
        @include('admin.storefront-footer._toggle',['field'=>$prefix.'[enabled]', 'checked'=>$column['enabled'] ?? true,'caption'=>'Show column'])
        @include('admin.storefront-footer._row-actions')
    </div>
    @php($usesMenu = in_array($column['source'] ?? '', $configuredSources, true))
    <p class="text-sm text-slate-600" data-footer-menu-note @if(!$usesMenu) hidden @endif>Links for this column are managed by its navigation menu. Clearing or disabling that menu does not add starter links. Optional Support actions are controlled separately below.</p>
    <div data-custom-footer-links @if($usesMenu) hidden @endif>
        <p class="text-xs text-slate-600">These links appear for a custom column, or until a navigation menu has been created for the selected location.</p>
        @include('admin.storefront-footer._links',['links'=>$column['links'] ?? [], 'linkPrefix'=>$prefix.'[links]','isLegal'=>false])
    </div>
</div>
