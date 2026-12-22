@props(['proofs'])
<section class="mb-4 rounded-xl border border-slate-200 bg-white p-4 text-sm" aria-label="Artwork review for this order">
    <h3 class="font-bold text-brand-ink">Artwork review</h3>
    @forelse($proofs as $proof)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 break-words">
                <strong>{{ $proof->design_name ?: $proof->orderItem?->product_name }}</strong>
                <p class="text-xs text-slate-600">Version {{ $proof->version }} · {{ $proof->statusLabel() }}</p>
            </div>
            <a class="btn {{ $proof->status === 'pending_review' ? 'btn-primary' : 'btn-outline' }}" href="{{ route('account.artwork.show', $proof) }}">{{ $proof->status === 'pending_review' ? 'Review artwork' : 'View reviewed proof' }}<span class="sr-only">: {{ $proof->design_name ?: $proof->orderItem?->product_name }}, version {{ $proof->version }}</span></a>
        </div>
    @empty
        <p class="mt-1 text-slate-600">No artwork proof has been sent for this order yet. Your proof will appear here when it is ready.</p>
    @endforelse
</section>
