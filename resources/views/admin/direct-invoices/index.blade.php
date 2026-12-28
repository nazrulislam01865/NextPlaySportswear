@include('admin.direct-invoices._assets')
<x-layouts.admin title="Sales Management" eyebrow="Commerce" :compact-header="true">
    @php
        $canManage = $canManage ?? auth('admin')->user()?->canAdmin('direct_invoices.manage');
        $currencies = ['GBP' => '£', 'USD' => 'US$', 'AUD' => 'A$', 'EUR' => '€'];
        $metricAmount = static fn ($values) => collect($values ?? [])->map(fn ($minor, $currency) => ($currencies[$currency] ?? $currency.' ').number_format((int) $minor / 100, 2))->implode(' · ') ?: '—';
    @endphp
    <div class="np-commerce-form np-direct-invoice">
        <div class="np-di-breadcrumb">Sales Management / Invoices</div>
        <div class="np-di-page-head">
            <div><h1>Proforma invoices</h1><p>Create direct-sales invoices, collect payment and track the resulting orders.</p></div>
            @if($canManage)<a class="btn btn-red" href="{{ route('admin.direct-invoices.create') }}"><x-admin.dashboard-icon name="plus" /> Create invoice</a>@endif
        </div>
        <section class="np-di-metrics" aria-label="Invoice statistics">
            <article class="np-di-metric"><p class="np-di-muted">Issued invoices</p><strong>{{ number_format((int) ($stats['issued_count'] ?? 0)) }}</strong><p class="np-di-muted">Excludes drafts and cancellations</p></article>
            <article class="np-di-metric"><p class="np-di-muted">Payment received</p><strong>{{ $metricAmount($stats['payment_received'] ?? []) }}</strong><p class="np-di-muted">By invoice currency</p></article>
            <article class="np-di-metric"><p class="np-di-muted">Outstanding</p><strong>{{ $metricAmount($stats['outstanding'] ?? []) }}</strong><p class="np-di-muted">Remaining payment</p></article>
            <article class="np-di-metric"><p class="np-di-muted">Orders created</p><strong>{{ number_format((int) ($stats['orders_count'] ?? 0)) }}</strong><p class="np-di-muted">{{ number_format((int) ($stats['fully_paid_count'] ?? 0)) }} fully paid invoices</p></article>
        </section>
        <section class="np-di-card np-di-card--flush">
            <div class="np-di-card-header"><h2>All invoices</h2><span class="np-di-muted">{{ number_format($invoices->total()) }} {{ \Illuminate\Support\Str::plural('invoice', $invoices->total()) }}</span></div>
            <form method="GET" action="{{ route('admin.direct-invoices.index') }}" class="np-di-filters" x-data="{}" @change="if ($event.target.tagName === 'SELECT' && $event.target.name === 'status') $el.requestSubmit()" aria-label="Invoice filters" novalidate>
                <div class="np-di-field np-di-filter-search">
                    <x-admin.filter-search id="invoice-search" name="q" :value="is_string(request('q')) ? request('q') : ''" label="Search invoices"
                        placeholder="Search invoice, customer or NPS code" :maxlength="100"
                        :aria-invalid="$errors->has('q') ? 'true' : 'false'" :aria-describedby="$errors->has('q') ? 'invoice-search-error' : null" />
                    @error('q')<p id="invoice-search-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="np-di-field np-di-filter-status">
                    <x-admin.searchable-select id="invoice-status" name="status" label="Status"
                        :aria-invalid="$errors->has('status') ? 'true' : 'false'" :aria-describedby="$errors->has('status') ? 'invoice-status-error' : null">
                        <option value="">All</option>
                        @foreach(['draft'=>'Draft','awaiting_payment'=>'Awaiting payment','partial'=>'Partial','paid'=>'Paid','processing'=>'Processing','cancelled'=>'Cancelled'] as $value=>$label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-admin.searchable-select>
                    @error('status')<p id="invoice-status-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-white" type="submit">Search</button>
                @if(request()->filled('q') || request()->filled('status'))<a class="btn btn-white" href="{{ route('admin.direct-invoices.index') }}">Clear</a>@endif
            </form>
            <div class="np-di-table-wrap" tabindex="0" aria-label="Proforma invoices table">
                <table class="np-di-table">
                    <thead><tr><th>Invoice number</th><th>Customer</th><th>Type</th><th class="np-di-number">Invoice total</th><th class="np-di-number">Balance</th><th>Status</th><th>Order</th><th><span class="sr-only">Action</span></th></tr></thead>
                    <tbody>
                    @forelse($invoices as $invoice)
                        <tr>
                            <td><a class="font-bold text-brand-blue hover:underline whitespace-nowrap" href="{{ route('admin.direct-invoices.show', $invoice) }}">{{ $invoice->number ?: 'Draft #'.$invoice->id }}</a><p class="np-di-muted">{{ $invoice->issue_date?->format('d M Y') ?: $invoice->created_at?->format('d M Y') }}</p></td>
                            <td><p class="font-bold">{{ $invoice->customer_name }}</p><p class="np-di-muted">{{ $invoice->customer_email }}</p></td>
                            <td>{{ $invoice->orderType() }}</td>
                            <td class="np-di-number font-semibold">{{ $invoice->money((int)$invoice->total_minor) }}</td>
                            <td class="np-di-number font-semibold">{{ $invoice->money($invoice->balanceMinor()) }}</td>
                            <td>@include('admin.direct-invoices._status', ['status'=>$invoice->status])</td>
                            <td>@if($invoice->order) @if(auth('admin')->user()?->canAdmin('orders.view'))<a class="text-brand-blue font-semibold hover:underline whitespace-nowrap" href="{{ route('admin.orders.show', ['order'=>$invoice->order,'view'=>'direct']) }}">{{ $invoice->order->order_number }}</a>@else {{ $invoice->order->order_number }} @endif @else — @endif</td>
                            <td class="text-right whitespace-nowrap"><a class="btn btn-white" href="{{ $invoice->status === 'draft' && $canManage ? route('admin.direct-invoices.edit', $invoice) : route('admin.direct-invoices.show', $invoice) }}">{{ $invoice->status === 'draft' && $canManage ? 'Edit' : 'View' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center py-10 np-di-muted">No invoices match the selected filters.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $invoices->withQueryString()->links('pagination.nextplay') }}</div>
        </section>
    </div>
</x-layouts.admin>
