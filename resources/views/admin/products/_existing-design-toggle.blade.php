<div class="flex flex-wrap items-center gap-3">
    <span class="text-sm font-semibold text-brand-ink">Show on storefront</span>
    <label class="np-sample-toggle" title="Show existing designs on the storefront">
        <input type="hidden" name="existing_design_enabled" value="0">
        <input type="checkbox" class="np-sample-toggle__input" name="existing_design_enabled" value="1" aria-label="Show Existing Designs" role="switch" @checked(filter_var(old('existing_design_enabled', $product->existing_design_enabled ?? true), FILTER_VALIDATE_BOOL))>
        <span class="np-sample-toggle__track" aria-hidden="true"><span class="np-sample-toggle__thumb"></span></span>
        <span class="np-sample-toggle__status"><span class="np-sample-toggle__off">Disabled</span><span class="np-sample-toggle__on">Enabled</span></span>
    </label>
</div>
