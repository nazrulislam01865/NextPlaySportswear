@php
    $parts = ['heading' => 'Heading', 'description' => 'Description', 'breadcrumb' => 'Breadcrumb'];
    $initialColors = [];
    foreach ($parts as $part => $label) {
        $key = "banner_{$part}_color";
        $value = old($key, $category->getAttribute($key));
        $initialColors[$part] = is_string($value) ? $value : '';
    }
    $initialMobileShade = old('banner_mobile_shade', $category->banner_mobile_shade) === 'off' ? 'off' : '';
    $mobileBannerPreview = $category->uploadedBannerUrl(true);
    if ($mobileBannerPreview === $category->uploadedBannerUrl()) {
        $mobileBannerPreview = null;
    }
@endphp
<div class="space-y-4" x-data="{ colors: @js($initialColors), mobileShade: @js($initialMobileShade), previewMode: 'desktop', mobileBannerPreview: @js($mobileBannerPreview) }">
    <div class="flex flex-wrap items-center gap-2">
        <label for="banner_mobile_preview" class="admin-label">Banner preview</label>
        <select id="banner_mobile_preview" class="admin-input w-auto" x-model="previewMode">
            <option value="desktop">Desktop</option>
            <option value="mobile">Mobile</option>
        </select>
    </div>
    <div class="relative grid min-h-44 items-center overflow-hidden rounded-2xl border border-slate-200 text-white"
         :style="{...(bannerColor ? {backgroundColor: bannerColor} : {backgroundImage: 'linear-gradient(135deg,#15345d,#0d2545 58%,#071a31)'}), maxWidth: previewMode === 'mobile' ? '390px' : ''}">
        <template x-if="bannerPreview">
            <img :src="previewMode === 'mobile' && mobileBannerPreview ? mobileBannerPreview : bannerPreview" alt="Selected category banner preview" class="absolute inset-0 h-full w-full object-cover">
        </template>
        <div x-show="bannerPreview && previewMode === 'mobile' && mobileShade !== 'off'" class="absolute inset-0" aria-hidden="true"
             style="display:none;background:linear-gradient(90deg, rgba(7, 25, 52, .91) 0%, rgba(7, 25, 52, .79) 66%, rgba(7, 25, 52, .65) 100%)"></div>
        <div class="relative z-10 space-y-2 px-6 py-4">
            <span class="block text-xs" :style="{color: colors.breadcrumb || 'var(--nps-inverse-muted,#d1dceb)'}">Home / Categories</span>
            <strong class="block text-xl" :style="{color: colors.heading || ''}" x-text="name || 'Category heading'">{{ $category->name ?: 'Category heading' }}</strong>
            <span class="block text-sm" :style="{color: colors.description || 'var(--nps-inverse-muted,#d1dceb)'}">{{ $category->short_description ?: 'Category description preview' }}</span>
        </div>
    </div>
    <fieldset>
        <legend class="font-bold">Banner text colors</legend>
        <p class="mb-3 text-sm text-slate-500">Optional. Leave a field blank to use the storefront theme. Check that the text is readable on both banner images.</p>
        <div class="grid gap-4 lg:grid-cols-3">
            @foreach($parts as $part => $label)
                @php($field = "banner_{$part}_color")
                <div>
                    <label for="{{ $field }}" class="admin-label">{{ $label }} color</label>
                    <div class="flex items-center gap-2">
                        <input id="{{ $field }}" name="{{ $field }}" value="{{ $initialColors[$part] }}"
                               x-model="colors.{{ $part }}" type="text" class="admin-input min-w-0 font-mono"
                               pattern="#[0-9a-fA-F]{6}" maxlength="7" placeholder="Theme default" autocomplete="off">
                        <input type="color" class="h-10 w-12 shrink-0 cursor-pointer" aria-label="Pick {{ strtolower($label) }} color"
                               :value="/^#[0-9a-f]{6}$/i.test(colors.{{ $part }}) ? colors.{{ $part }} : '#ffffff'"
                               @input="colors.{{ $part }} = $event.target.value">
                    </div>
                    @error($field)<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </fieldset>
    <div>
        <label for="banner_mobile_shade" class="admin-label">Mobile banner shade</label>
        <select id="banner_mobile_shade" name="banner_mobile_shade" class="admin-input" x-model="mobileShade">
            <option value="" @selected($initialMobileShade === '')>Theme default (dark overlay)</option>
            <option value="off" @selected($initialMobileShade === 'off')>Off (no dark overlay)</option>
        </select>
        <p class="mt-1 text-sm text-slate-500">Turn off the dark overlay for light banner images with dark text. Use the mobile preview to check readability. Desktop and color-only banners are unaffected.</p>
        @error('banner_mobile_shade')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
</div>
