<section class="np-os-card np-os-artwork-conversation" id="order-artwork-conversation" aria-label="Conversation">
    <x-admin.orders.studio-heading title="Conversation" icon="message" subtitle="Messages and feedback for this order’s artwork" />
    <div class="np-os-card-body np-os-stack">
        @php $hasThread = false; @endphp
        @foreach($order->items as $item)
            @foreach($proofsByItem->get($item->id, collect()) as $proof)
                @php
                    $canReply = $currentIds->has($proof->id) && $canManageOrders && blank($order->flowtrack_job_id);
                    $hasFeedback = filled($proof->customer_feedback) || filled($proof->reference_path);
                    $hasMessages = $proof->messages->isNotEmpty();
                    $replyFailed = (string) old('artwork_reply_proof_id') === (string) $proof->id && $errors->has('message');
                @endphp
                @continue(!$canReply && !$hasFeedback && !$hasMessages && blank($proof->designer_notes))
                @php $hasThread = true; @endphp
                <article class="np-os-artwork-thread" data-artwork-thread-id="{{ $proof->id }}" aria-labelledby="artwork-thread-{{ $proof->id }}">
                    <h3 id="artwork-thread-{{ $proof->id }}">V{{ $proof->version }} · {{ $item->product_name ?: $proof->design_name ?: 'Order item' }}</h3>
                    @if(filled($proof->designer_notes))
                        <div class="np-os-soft">
                            <strong>Designer notes</strong>
                            <p class="np-os-message-text">{{ $proof->designer_notes }}</p>
                        </div>
                    @endif
                    @if($hasFeedback)
                        <div class="np-os-soft">
                            <strong>Customer Feedback</strong>
                            @if(filled($proof->customer_feedback))<p class="np-os-message-text">{{ $proof->customer_feedback }}</p>@endif
                            @if(filled($proof->priority))<p class="np-os-muted">Priority: {{ ucfirst($proof->priority) }}</p>@endif
                            @if(!empty($proof->change_types))<p class="np-os-muted">{{ implode(', ', $proof->change_types) }}</p>@endif
                            @if(filled($proof->reference_path))
                                <a class="np-os-file-view" href="{{ route('admin.orders.artwork-proofs.file', [$order, $proof, 'type' => 'reference', 'download' => 1]) }}"><x-admin.dashboard-icon name="download" :size="16" /> Customer Reference</a>
                            @endif
                        </div>
                    @endif
                    @foreach($proof->messages as $entry)
                        <div class="np-os-soft">
                            <div class="np-os-row">
                                <strong>{{ $entry->sender_role === 'designer' ? 'Design Team' : 'Customer' }}</strong>
                                <span class="np-os-muted">{{ \App\Support\ViewerTime::render($entry->created_at, 'd M Y, H:i') }}</span>
                            </div>
                            <p class="np-os-message-text">{{ $entry->message }}</p>
                        </div>
                    @endforeach
                    @if(!$hasFeedback && !$hasMessages && blank($proof->designer_notes))<p class="np-os-muted">No messages for this version yet.</p>@endif
                    @if($canReply)
                        <form method="POST" action="{{ route('admin.orders.artwork-proofs.reply', [$order, $proof]) }}" class="np-os-form">
                            @csrf
                            <input type="hidden" name="artwork_reply_proof_id" value="{{ $proof->id }}">
                            <label for="proof-reply-{{ $proof->id }}"><span class="admin-label">Reply to customer</span>
                                <textarea id="proof-reply-{{ $proof->id }}" class="admin-textarea" name="message" rows="2" minlength="5" maxlength="2000" required @if($replyFailed) aria-invalid="true" aria-describedby="proof-reply-error-{{ $proof->id }}" @endif>{{ $replyFailed ? old('message') : '' }}</textarea>
                            </label>
                            @if($replyFailed)<p id="proof-reply-error-{{ $proof->id }}" class="text-red-700" role="alert">{{ $errors->first('message') }}</p>@endif
                            <div class="np-os-actions"><button type="submit" class="btn btn-red">Send Reply</button></div>
                        </form>
                    @endif
                </article>
            @endforeach
        @endforeach
        @unless($hasThread)<p class="np-os-muted">No artwork conversation yet.</p>@endunless
    </div>
</section>
