<x-storefront.account.page :seo="$seo" :title="($ticket->subject ?: $ticket->customerTopicLabel())" :subtitle="$ticket->ticketReference()" :account="$account" :navigation="$navigation" content-only>
    <x-slot:actions><a class="acct-button" href="{{ route('account.support.index') }}">Back to My Tickets</a></x-slot:actions>
    <section class="acct-panel aq-list" aria-labelledby="account-ticket-message">
        <header class="aq-list__heading">
            <h2 id="account-ticket-message">Your request</h2>
            <span class="aq-pill aq-pill--ticket-{{ $ticket->status }}">{{ $ticket->customerStatusLabel() }}</span>
        </header>
        <div class="aq-detail">
            <p class="aq-detail__meta">Submitted {{ \App\Support\ViewerTime::render($ticket->created_at, 'd M Y') }}@if(filled($ticket->order_number ?: $ticket->quote_reference)) · {{ $ticket->order_number ?: $ticket->quote_reference }}@endif</p>
            <p class="aq-detail__message">{{ $ticket->message }}</p>
        </div>
    </section>
</x-storefront.account.page>
