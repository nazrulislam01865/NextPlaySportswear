<x-storefront.account.page :seo="$seo" title="Bulk Quotes" subtitle="Review quotations and communicate with our team." :account="$account" :navigation="$navigation" content-only>
    <x-slot:actions><a class="acct-button acct-button--primary" href="{{ route('quote.request') }}" data-acct-modal-open="quote-request" aria-haspopup="dialog">Request a Quote</a></x-slot:actions>

    <section class="acct-panel aq-list" aria-label="Bulk quotes">
        <nav class="acct-tabs aq-tabs" aria-label="Filter bulk quotations">
            @foreach(['all' => 'All Quotes', 'pending' => 'Pending review', 'sent' => 'Quotation sent', 'discussion' => 'In discussion', 'confirmed' => 'Confirmed', 'converted' => 'Converted'] + ($hasClosed ? ['closed' => 'Closed'] : []) as $key => $label)
                <a href="{{ route('account.bulk-quotes.index', $key === 'all' ? [] : ['status' => $key]) }}"
                    @if($filter === $key) aria-current="page" class="is-active" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @forelse($quotes as $quote)
            @php
                $isPublished = \App\Support\FlowTrackQuoteCustomerProgress::published($quote);
                $quantity = $isPublished ? (int) data_get($quote->quotation_details, 'quantity', 0) : 0;
                $showPrice = $isPublished && !data_get($quote->quotation_details, 'pricing_pending') && $quantity > 0 && (float) $quote->quoted_amount > 0;
                $currency = strtoupper($quote->quote_currency ?: 'USD');
            @endphp
            <article class="aq-row">
                <div class="aq-row__text">
                    <h2>{{ $quote->reference }}@if(filled($quote->organization)) · {{ $quote->organization }}@endif</h2>
                    <p>{{ $quote->product_type }} · {{ $quantity > 0 ? number_format($quantity).' pcs' : $quote->estimatedQuantityLabel() }} · {{ \App\Support\ViewerTime::render($quote->created_at, 'd M Y') }}</p>
                </div>
                <div class="aq-row__actions">
                    <x-storefront.account.bulk-quote.status :quote="$quote" compact />
                    @if($showPrice)
                        <strong class="aq-price">{{ ['USD' => '$', 'GBP' => '£', 'EUR' => '€'][$currency] ?? $currency.' ' }}{{ number_format((float) $quote->quoted_amount, 2) }}</strong>
                    @endif
                    <a class="acct-button acct-button--small" href="{{ route('account.bulk-quotes.show', $quote->reference) }}" aria-label="View Quote {{ $quote->reference }}">View Quote</a>
                </div>
            </article>
        @empty
            <p class="aq-empty">No bulk quotes in this category.</p>
        @endforelse
        @if($quotes->hasPages())<div class="aq-pagination">{{ $quotes->links('pagination.nextplay') }}</div>@endif
    </section>
    @include('storefront.account.bulk-quotes.request-dialog')
</x-storefront.account.page>
