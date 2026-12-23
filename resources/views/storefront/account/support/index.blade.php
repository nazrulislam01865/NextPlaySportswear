<x-storefront.account.page :seo="$seo" title="Help & Support" subtitle="Track your support requests in one place." :account="$account" :navigation="$navigation" content-only>
    <x-slot:actions><a class="acct-button acct-button--primary" href="{{ route('account.support.index', ['new' => 1]) }}" data-acct-modal-open="support-ticket">Raise a Ticket</a></x-slot:actions>
    <div class="aq-help">
        <section class="acct-panel aq-list" aria-labelledby="account-my-tickets">
            <header class="aq-list__heading">
                <h2 id="account-my-tickets">My Tickets</h2><span>{{ $open }} open</span>
            </header>
            @forelse($tickets as $ticket)
                <article class="aq-row">
                    <div class="aq-row__text">
                        <h3>{{ $ticket->subject ?: $ticket->customerTopicLabel() }}</h3>
                        <p>{{ $ticket->ticketReference() }}@if(filled($ticket->order_number ?: $ticket->quote_reference)) · {{ $ticket->order_number ?: $ticket->quote_reference }}@endif</p>
                    </div>
                    <div class="aq-row__actions">
                        <span class="aq-pill aq-pill--ticket-{{ $ticket->status }}">{{ $ticket->customerStatusLabel() }}</span>
                        <a class="acct-button acct-button--small" aria-label="View Ticket {{ $ticket->ticketReference() }}" href="{{ route('account.support.show', $ticket->id) }}">View Ticket</a>
                    </div>
                </article>
            @empty
                <p class="aq-empty">No tickets linked to your account yet.</p>
            @endforelse
            @if($tickets->hasPages())<div class="aq-pagination">{{ $tickets->links('pagination.nextplay') }}</div>@endif
        </section>
        <section class="acct-panel aq-links" aria-labelledby="account-order-help">
            <h2 id="account-order-help">Order Help</h2>
            <div class="aq-links__items">
                <a class="acct-button acct-button--small" href="{{ route('account.orders.index') }}">My Orders</a>
                <a class="acct-button acct-button--small" href="{{ route('account.returns.index') }}">Returns &amp; Exchanges</a>
                <a class="acct-button acct-button--small" href="{{ route('account.bulk-quotes.index') }}">Bulk Quotes</a>
            </div>
        </section>
    </div>
    @include('storefront.account.support.ticket-dialog')
</x-storefront.account.page>
