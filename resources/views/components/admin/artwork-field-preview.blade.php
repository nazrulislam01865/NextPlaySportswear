@once('personalization-preview-styles')
<link rel="stylesheet" href="{{ asset('assets/personalization-color-options-20261027.css') }}?v={{ filemtime(public_path('assets/personalization-color-options-20261027.css')) }}">
@endonce
@php
    // Resolve the existing global storefront design controls once, not per upload field.
    $artworkUi = \App\Support\ProductStorefrontUi::globalSettings();
    $artworkUi['artwork_drop_icon'] = filled($artworkUi['artwork_drop_icon'] ?? null)
        ? \App\Support\PublicMedia::url((string) $artworkUi['artwork_drop_icon']) : null;
@endphp
{{-- The parent supplies the same field definitions in the editor and review page. No uploads are submitted from previews. --}}
<div class="pt-mini-body" x-data="{get previewRows() { const rows=[]; let pending=[], lastGroup=null; for(const field of this.fields.filter(f=>f.enabled)) { const group=field.group_label || ''; const identity=JSON.stringify([field.template_id || 0,group]); const cell={field, heading:identity!==lastGroup?group:'', key:field._uid || field.key}; lastGroup=identity; if(field.width!=='half'){if(pending.length) rows.push(pending); pending=[];rows.push([cell]);}else{pending.push(cell);if(pending.length===2){rows.push(pending);pending=[];}} } if(pending.length) rows.push(pending);return rows; }}">
    <p class="pt-info">These details apply once to all items in the product configuration.</p>
    <div class="pt-artwork-group-grid">
    <template x-for="row in previewRows" :key="row.map(cell=>cell.key).join(':')">
        <div class="pt-form-two pt-artwork-preview-grid" :class="row.some(cell=>cell.heading) ? 'pt-artwork-layout-row--heading' : ''">
            <template x-for="cell in row" :key="cell.key">
                <div class="pt-artwork-layout-cell" :class="cell.field.width === 'half' ? '' : 'pt-preview-full'" x-data="{get field(){return cell.field}}">
                    <h3 class="pt-preview-group-heading" x-show="row.some(item=>item.heading)" :class="!cell.heading ? 'pt-artwork-layout-heading--empty' : ''" x-text="cell.heading"></h3>
                <div class="pt-label">
                    <label><span x-text="field.label || 'New field'"></span> <em x-show="field.required">*</em><small x-show="!field.required"> (Optional)</small>
                        <template x-if="['text','number'].includes(field.type)"><input class="pt-input" type="text" :inputmode="field.type === 'number' ? 'numeric' : 'text'" :placeholder="field.placeholder" :maxlength="field.max_length" readonly></template>
                        <template x-if="field.type === 'textarea'"><textarea class="pt-input pt-textarea" rows="3" :placeholder="field.placeholder" :maxlength="field.max_length" readonly></textarea></template>
                    </label>
                    <template x-if="field.type === 'color'"><div class="pt-color-options"><template x-for="color in field.color_options || []" :key="color.id || color.hex"><span class="pt-color-dot" :style="`background:${color.hex}`" :title="color.name"></span></template></div></template>
                    <template x-if="['image','file'].includes(field.type)">
                        <div>
                            <div class="pt-preview-upload-zone pt-artwork-preview-upload" aria-label="File upload preview">
                                <x-storefront.product.customizer.upload-dropzone-content :ui="$artworkUi" />
                            </div>
                            <small class="pt-help" x-text="`${Array.isArray(field.accepted_types) ? field.accepted_types.join(', ') : field.accepted_types || ''} · ${field.max_file_size_mb} MB / file · Up to ${field.max_files} file(s)`"></small>
                        </div>
                    </template>
                    <small class="pt-help" x-show="field.help_text" x-text="field.help_text"></small>
                </div>
                </div>
            </template>
        </div>
    </template>
    </div>
    <p class="pt-help" x-show="!fields.some(f => f.enabled)">No enabled artwork fields configured.</p>
</div>
