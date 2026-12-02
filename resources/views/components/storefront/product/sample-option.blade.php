@props(['sample'])

@if(!empty($sample['available']))
    <div id="sample-order" class="np-product-single-quantity mt-3">
        <div>
            <strong>Sample Available</strong>
            <small id="sample-order-help">Add one sample to this configured product. The fee is added once to the product total.</small>
        </div>
        <label class="flex cursor-pointer items-center gap-2">
            <input type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
                :checked="sampleRequested" @change="toggleSample($event.target.checked)" aria-describedby="sample-order-help">
            <span class="grid gap-1">
                <strong>Add a sample</strong>
                <small x-text="sampleChargeLabel()"></small>
            </span>
        </label>
    </div>
@endif
