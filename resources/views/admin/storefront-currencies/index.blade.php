<x-layouts.admin title="Currencies" subtitle="Manage independent storefront shopping markets." eyebrow="Master Data / Currencies">
    <div class="np-commerce-form">
    <x-admin.section-card title="Storefront currency master data">
        <p class="text-sm text-slate-600 mb-4">Create an independent price book for each currency. Enabling it makes it available in the product editor and for direct invoices. Shoppers can select a nondefault currency once a published product has complete pricing for that currency. Disabling does not delete prices, order history or currency records, and does not change Stripe configuration.</p>
        @if($errors->any())
            <div role="alert" class="mb-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-bold text-red-800">{{ $errors->first() }}</div>
        @endif
        @if($canManage)<div class="mb-4 flex justify-end"><a class="btn btn-red" href="{{ route('admin.storefront-currencies.create') }}">Add Currency</a></div>@endif
        <div class="admin-table-scroll" tabindex="0" aria-label="Storefront currency master data table">
            <table class="admin-table w-full min-w-[580px] text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-5 py-4">Code</th><th class="px-5 py-4">Shopping region</th><th class="px-5 py-4">Symbol</th><th class="px-5 py-4">Availability</th><th class="px-5 py-4">Order</th><th class="px-5 py-4">Action</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($storefrontCurrencies as $market)
                        <tr>
                            <td class="px-5 py-4 font-semibold">{{ $market->code }}</td>
                            <td class="px-5 py-4">
                                @if($market->storefront_flag_path)
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($market->storefront_flag_path) }}" alt="" class="inline-block h-4 w-auto align-middle rounded-sm">
                                @else
                                    {{ $market->storefront_flag }}
                                @endif
                                {{ $market->storefront_label ?: $market->name }}
                            </td>
                            <td class="px-5 py-4">{{ $market->storefront_symbol ?: $market->code }}</td>
                            <td class="px-5 py-4">{{ $market->storefront_enabled ? 'Enabled' : 'Disabled' }} @if($market->storefront_default) · Default @endif</td>
                            <td class="px-5 py-4">{{ $market->storefront_sort_order }}</td>
                            <td class="px-5 py-4">
                                @if($canManage)
                                    <div class="flex flex-wrap gap-2">
                                        <a class="btn btn-white" href="{{ route('admin.storefront-currencies.edit',$market) }}">Edit</a>
                                        @if($market->code !== \App\Support\MarketContext::DEFAULT && ! $market->storefront_default)
                                            <form method="POST" action="{{ route('admin.storefront-currencies.destroy',$market) }}" onsubmit="return confirm('Delete {{ $market->code }}? This removes only the currency record and is blocked if any prices, invoices or orders use it.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-white border-red-200 text-red-700 hover:bg-red-50">Delete</button>
                                            </form>
                                        @endif
                                    </div>
                                @else View only @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-admin.section-card>
    </div>
</x-layouts.admin>
