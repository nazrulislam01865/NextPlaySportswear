{{-- Use the same Master Data picker, option tile and selected-card pattern as item personalisation. --}}
<div class="grid gap-3 mb-4">
    <div class="np-option-tiles">
        <article>
            <span class="np-option-tiles__icon teal" aria-hidden="true">✎</span>
            <div>
                <strong>Artwork &amp; Design Template</strong>
                <small>Choose shared fields for Upload Artwork and Existing Design.</small>
            </div>
            <button type="button" class="np-secondary-button" @click="openPersonalizationPicker('artwork')" >＋ Add template</button>
        </article>
    </div>
    <details class="np-config-panel" open x-show="artworkTemplateIds.length" x-cloak>
        <summary>Artwork &amp; Design Fields</summary>
        <div class="mt-4 space-y-4">
            <template x-for="template in selectedArtworkTemplates()" :key="template.id"><div class="space-y-3">
            <article class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-4">
                <div class="min-w-0">
                    <h3 class="font-black text-brand-ink" x-text="template.name"></h3>
                    <p class="mt-1 text-xs text-slate-500" x-text="template.category_label || ''"></p>
                    <p class="mt-1 text-xs text-slate-500" x-show="!template.artwork_available">Unavailable in Master Data — existing artwork upload settings are used until the template is active.</p>
                </div>
                <button type="button" class="np-danger-button" @click="removeArtworkTemplate(template.id)">Remove</button>
            </article>
            <div class="pt-page" x-show="template.artwork_available" x-cloak x-data="{get fields() { return template.artwork_fields || []; }}">
                <x-admin.artwork-field-preview />
            </div>
            </div></template>
        </div>
    </details>
    @error('artwork_template_ids')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    @foreach($errors->get('artwork_template_ids.*') as $messages)@foreach($messages as $message)<p class="text-sm text-red-600">{{ $message }}</p>@endforeach @endforeach
    @error('artwork_template_id')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
</div>
