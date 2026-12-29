<x-layouts.admin :title="$currency->exists ? 'Edit Storefront Currency' : 'Add Currency'" eyebrow="Master Data / Currencies"
    subtitle="Manage a separate storefront price book. No exchange rates or payment settings are changed.">
    <form method="POST" enctype="multipart/form-data" action="{{ $currency->exists ? route('admin.storefront-currencies.update', $currency) : route('admin.storefront-currencies.store') }}" class="np-commerce-form space-y-4">
        @csrf
        @if($currency->exists) @method('PUT') @endif
        <x-admin.section-card title="Currency identity">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="admin-label" for="currency-code">ISO currency code *</label>
                    @if($currency->exists)
                        <input class="admin-input" id="currency-code" value="{{ $currency->code }}" readonly>
                        <p class="np-field-help">Immutable so saved prices and orders keep their denomination.</p>
                    @else
                        <input class="admin-input" id="currency-code" name="code" type="text"
                            value="{{ old('code') }}" required maxlength="3" minlength="3" autocomplete="off"
                            inputmode="text" placeholder="e.g. CAD" style="text-transform:uppercase"
                            @error('code') aria-invalid="true" @enderror>
                        <p class="np-field-help">Enter a 3-letter ISO code (e.g. CAD, USD, EUR). Only supported currencies with two decimal places are accepted.</p>
                        @error('code')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                    @endif
                </div>
                <div>
                    <label class="admin-label" for="currency-name">Currency name *</label>
                    <input class="admin-input" id="currency-name" @unless($currency->exists) name="name" required maxlength="100" @else readonly @endunless value="{{ old('name',$currency->name) }}">
                    @error('name')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-admin.section-card>
        <x-admin.section-card title="Shopping region" description="Labels and currency symbol shown in the public shopping region selector.">
            @php($flagUrl = $currency->storefront_flag_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($currency->storefront_flag_path) : null)
            <div class="grid gap-4 md:grid-cols-2">
                @foreach([
                    'storefront_region'=>['Short region code','text','CA',12],
                    'storefront_label'=>['Region name','text','Canada',100],
                    'storefront_symbol'=>['Currency symbol','text','CA$',12],
                    'storefront_sort_order'=>['Display order','number','100',4],
                ] as $key=>$field)
                    <div>
                        <label class="admin-label" for="{{ $key }}">{{ $field[0] }}</label>
                        <input class="admin-input" id="{{ $key }}" name="{{ $key }}" type="{{ $field[1] }}"
                            value="{{ old($key,$currency->{$key}) }}" placeholder="{{ $field[2] }}"
                            @if($field[1]==='number') min="0" max="9999" @else maxlength="{{ $field[3] }}" @endif
                            required
                            @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>
                        @error($key)<p id="{{ $key }}-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <label class="admin-label" for="storefront_flag">Flag emoji (optional)</label>
                    <input class="admin-input" id="storefront_flag" name="storefront_flag" type="text"
                        value="{{ old('storefront_flag',$currency->storefront_flag) }}" placeholder="🇨🇦" maxlength="12"
                        @if($errors->has('storefront_flag')) aria-invalid="true" aria-describedby="storefront_flag-error" @endif>
                    <p class="np-field-help">Shown when no flag image is uploaded.</p>
                    @error('storefront_flag')<p id="storefront_flag-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div x-data="{
                        name: '', size: '', preview: '', dragging: false, tooBig: false, max: 512 * 1024,
                        pick(files) {
                            this.tooBig = false;
                            const f = files && files[0];
                            if (! f) { this.clear(); return; }
                            this.name = f.name;
                            this.size = Math.max(1, Math.round(f.size / 1024)) + ' KB';
                            this.tooBig = f.size > this.max;
                            if (this.preview) URL.revokeObjectURL(this.preview);
                            this.preview = URL.createObjectURL(f);
                        },
                        drop(e) {
                            this.dragging = false;
                            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                                this.$refs.file.files = e.dataTransfer.files;
                                this.pick(e.dataTransfer.files);
                            }
                        },
                        clear() {
                            this.$refs.file.value = '';
                            if (this.preview) URL.revokeObjectURL(this.preview);
                            this.preview = ''; this.name = ''; this.size = ''; this.tooBig = false;
                        }
                    }">
                    <span class="admin-label" id="storefront_flag_file-label">Flag image (optional)</span>
                    @if($flagUrl)
                        <div class="mt-1 mb-2 flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            <img src="{{ $flagUrl }}" alt="Current flag for {{ $currency->code }}" class="h-6 w-auto rounded border border-slate-200 bg-white">
                            <span class="text-xs font-semibold text-slate-500">Current image</span>
                            <label class="ml-auto inline-flex items-center gap-2 text-sm text-slate-600">
                                <input type="checkbox" name="storefront_flag_remove" value="1"> Remove
                            </label>
                        </div>
                    @endif
                    <div role="button" tabindex="0" aria-describedby="storefront_flag_file-hint"
                        class="mt-1 flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-2xl border-2 border-dashed px-4 py-5 text-center transition focus:outline-none focus:ring-2 focus:ring-brand-red/40"
                        :class="dragging ? 'border-brand-red bg-red-50' : 'border-slate-300 bg-slate-50 hover:border-slate-400 hover:bg-slate-100'"
                        @click="$refs.file.click()"
                        @keydown.enter.prevent="$refs.file.click()" @keydown.space.prevent="$refs.file.click()"
                        @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop($event)">
                        <template x-if="! preview">
                            <div class="flex flex-col items-center gap-1.5 text-slate-500">
                                <svg class="h-7 w-7 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4"/><path d="M4 14v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                                <span class="text-sm font-bold text-slate-700">Click to choose or drag an image here</span>
                                <span class="text-xs">PNG, JPG or WebP · up to 512&nbsp;KB · 512×512&nbsp;px</span>
                            </div>
                        </template>
                        <template x-if="preview">
                            <div class="flex flex-col items-center gap-1.5">
                                <img :src="preview" alt="Selected flag preview" class="h-12 w-auto rounded border border-slate-200 bg-white">
                                <span class="text-sm font-bold text-slate-700" x-text="name"></span>
                                <span class="text-xs text-slate-500" x-text="size"></span>
                                <button type="button" class="text-xs font-bold text-red-700 underline" @click.stop.prevent="clear()">Remove selection</button>
                            </div>
                        </template>
                    </div>
                    <input class="sr-only" id="storefront_flag_file" name="storefront_flag_file" type="file" x-ref="file"
                        accept="image/png,image/jpeg,image/webp" aria-labelledby="storefront_flag_file-label" @change="pick($event.target.files)"
                        @if($errors->has('storefront_flag_file')) aria-invalid="true" aria-describedby="storefront_flag_file-error" @endif>
                    <p class="mt-1.5 text-sm font-bold text-red-700" x-show="tooBig" x-cloak role="alert">This image is larger than 512&nbsp;KB. Please choose a smaller file.</p>
                    <p id="storefront_flag_file-hint" class="np-field-help">Overrides the emoji wherever flags are shown. The image is only saved when you save the currency.</p>
                    @error('storefront_flag_file')<p id="storefront_flag_file-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-admin.section-card>
        <x-admin.section-card title="Storefront availability">
            <div class="space-y-4">
                @foreach(['storefront_enabled'=>'Enable for product pricing and storefront browsing','storefront_default'=>'Use as the default shopping currency'] as $key=>$label)
                    <div>
                        <label class="inline-flex items-center gap-2">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" @checked((bool) old($key,$currency->{$key}))> {{ $label }}
                        </label>
                        @error($key)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <p class="np-field-help">The current default cannot be disabled until another active currency is made the default. Nondefault currencies also need at least one published product with a complete price book before customers can select them. Checkout requires independently configured payment support.</p>
            </div>
        </x-admin.section-card>
        <div class="flex flex-wrap justify-end gap-3">
            <a href="{{ route('admin.storefront-currencies.index') }}" class="btn btn-white">Cancel</a>
            <button type="submit" class="btn btn-red">{{ $currency->exists ? 'Save Currency' : 'Add Currency' }}</button>
        </div>
    </form>
</x-layouts.admin>
