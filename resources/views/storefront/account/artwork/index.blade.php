<x-storefront.account.page :seo="$seo" title="Artwork Approvals" subtitle="Review and approve your design proofs before production begins." :account="$account" :navigation="$navigation" content-only>
    <div class="np-artwork">
        <header class="np-artwork-heading">
            
            <p class="np-artwork-muted">Our design team will create your artwork based on your requirements. Once you're satisfied, approve the design to move forward.</p>
        </header>
        <div class="np-account-metric-grid np-account-metric-grid--3">
            <x-storefront.account.metric-card icon="clock" :value="$counts['pending_review'] ?? 0" label="Pending Review" caption="Needs your approval" tone="orange" :href="route('account.artwork.index', ['status' => 'pending_review'])" />
            <x-storefront.account.metric-card icon="check-circle" :value="$counts['approved'] ?? 0" label="Approved" caption="Ready for production" tone="green" :href="route('account.artwork.index', ['status' => 'approved'])" />
            <x-storefront.account.metric-card icon="refresh" :value="$counts['needs_revision'] ?? 0" label="Needs Revision" caption="Action required" tone="red" :href="route('account.artwork.index', ['status' => 'needs_revision'])" />
        </div>
        <div class="np-artwork-section-heading">
            <h2>Artwork Proofs <span>({{ $proofs->total() }})</span></h2>
            <form class="nps-form np-artwork-status-filter" action="{{ route('account.artwork.index') }}" method="GET"><label class="sr-only" for="artwork-status">Filter artwork proofs</label>
                <select id="artwork-status" name="status" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="pending_review" @selected(request('status') === 'pending_review')>Pending Review</option>
                    <option value="approved" @selected(request('status') === 'approved')>Approved</option>
                    <option value="needs_revision" @selected(request('status') === 'needs_revision')>Needs Revision</option>
                    <option value="rejected" @selected(request('status') === 'rejected')>Rejected</option>
                </select>
            </form>
        </div>
        <div class="np-artwork-list">
            @forelse($proofs as $proof)
                <x-storefront.account.artwork.list-card :proof="$proof" />
            @empty
                <div class="np-artwork-empty"><x-storefront.account.icon name="artwork" :size="38" />
                    <h3>No artwork proofs yet</h3><p>When our design team uploads a proof for your order, it will appear here for you to review.</p>
                    @if(request()->filled('status'))<a class="np-artwork-button" href="{{ route('account.artwork.index') }}">Clear Filter</a>@endif
                </div>
            @endforelse
        </div>
        @if($proofs->hasPages())<div class="np-artwork-pagination">{{ $proofs->links('pagination.nextplay') }}</div>@endif
    </div>
</x-storefront.account.page>
