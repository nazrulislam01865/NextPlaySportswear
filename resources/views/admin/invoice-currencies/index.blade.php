<x-layouts.admin title="Invoice Currencies" subtitle="Manage supported currencies available for new direct invoice drafts.">
    <div class="np-commerce-form">
    <x-admin.section-card title="Invoice currency master data">
        <p class="text-sm text-slate-600 mb-4">The supported codes are fixed to the project's existing two-decimal currencies. Choose which codes appear for new invoices and their order. No exchange rates are applied. Current Stripe settlement currency: <strong>{{ $settlementCurrency ?: 'Not configured' }}</strong>. Issued invoices retain their agreed currency even if you deactivate it.</p>
        <p class="text-sm text-slate-600 mb-4">A draft can be saved in any active currency, but issue and payment remain subject to the verified checkout configuration. If all currencies are inactive, no new invoice can be saved or issued.</p>
        <div class="admin-table-scroll" tabindex="0" aria-label="Invoice currency master data table">
            <table class="admin-table w-full min-w-[580px] text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-5 py-4">Code</th><th class="px-5 py-4">Currency</th><th class="px-5 py-4">Status / Order</th><th class="px-5 py-4">Action</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($currencies as $currency)
                    <tr>
                        <td class="px-5 py-4 font-semibold">{{ $currency->code }}</td>
                        <td class="px-5 py-4">{{ $currency->name }}</td>
                        @if($canManage)
                            <td class="px-5 py-4">
                                @php($failedRow = old('_currency_row') === $currency->code)
                                <form id="currency-{{ $currency->code }}" action="{{ route('admin.invoice-currencies.update', $currency) }}" method="POST" class="flex flex-wrap items-start gap-3" novalidate>
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="_currency_row" value="{{ $currency->code }}">
                                    <div class="grid gap-1">
                                        <label class="inline-flex items-center gap-2">
                                            <input type="hidden" name="is_active" value="0">
                                            <input type="checkbox" name="is_active" value="1" @checked($failedRow ? old('is_active') == 1 : $currency->is_active)
                                                @if($failedRow && $errors->has('is_active')) aria-invalid="true" aria-describedby="currency-{{ $currency->code }}-active-error" @endif> Active
                                        </label>
                                        @if($failedRow) @error('is_active')<p class="mt-1 text-sm text-red-700" role="alert" id="currency-{{ $currency->code }}-active-error">{{ $message }}</p>@enderror @endif
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="inline-flex items-center gap-2">
                                            <span>Order</span>
                                            <span class="w-28"><input class="admin-input" type="number" name="sort_order" min="0" max="9999" value="{{ $failedRow && is_scalar(old('sort_order')) ? old('sort_order') : $currency->sort_order }}" required aria-label="Sort order for {{ $currency->code }}"
                                                @if($failedRow && $errors->has('sort_order')) aria-invalid="true" aria-describedby="currency-{{ $currency->code }}-sort-error" @endif></span>
                                        </label>
                                        @if($failedRow) @error('sort_order')<p class="mt-1 text-sm text-red-700" role="alert" id="currency-{{ $currency->code }}-sort-error">{{ $message }}</p>@enderror @endif
                                    </div>
                                </form>
                            </td>
                            <td class="px-5 py-4"><button form="currency-{{ $currency->code }}" type="submit" class="btn btn-white">Save</button></td>
                        @else
                            <td class="px-5 py-4">{{ $currency->is_active ? 'Active' : 'Inactive' }} · {{ $currency->sort_order }}</td>
                            <td class="px-5 py-4 text-slate-500">View only</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @foreach($errors->getMessages() as $field => $messages)
            @unless(in_array($field, ['is_active','sort_order'], true) && $currencies->contains(fn($currency) => old('_currency_row') === $currency->code))
                @foreach($messages as $message)<p class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>@endforeach
            @endunless
        @endforeach
    </x-admin.section-card>
    </div>
</x-layouts.admin>
