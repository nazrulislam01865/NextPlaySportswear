<div data-footer-row class="flex items-end gap-2">
    <label><span class="admin-label">Country code</span><input class="admin-input uppercase" list="np-footer-countries" name="stripe_countries[]" maxlength="2" value="{{ $code }}"></label>
    @include('admin.storefront-footer._row-actions')
</div>
