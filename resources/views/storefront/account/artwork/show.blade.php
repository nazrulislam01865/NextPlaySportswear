<x-storefront.account.page :seo="$seo" title="Review Artwork Proof" subtitle="Review the latest proof carefully before approving production." :account="$account" :navigation="$navigation" :ancestors="['Artwork Approvals' => route('account.artwork.index')]" content-only>
    <div class="np-artwork">
        
        <div class="np-artwork-detail-grid">
            <div class="np-artwork-detail-main">
                <section class="np-artwork-panel np-artwork-proof-panel">
                    <div class="np-artwork-proof-toolbar">
                        <div class="np-artwork-version-tabs">
                            <span class="np-artwork-version-active">Version v{{ $proof->version }}</span>
                            @if($versions->count() > 1)
                                <details class="np-artwork-version-menu"><summary>Previous Versions ({{ $versions->count() - 1 }})</summary>
                                    <div class="np-artwork-version-menu__list">
                                        @foreach($versions as $version)
                                            @if($version->id !== $proof->id)<a href="{{ route('account.artwork.show', $version) }}">Version v{{ $version->version }} · {{ \App\Support\ViewerTime::render($version->created_at, 'M j, Y') }}</a>@endif
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </div>
                        <div class="np-artwork-proof-tools">
                            <a href="{{ route('account.artwork.file', $proof) }}" target="_blank" rel="noopener"><x-storefront.account.icon name="zoom-in" :size="18" /> Zoom In</a>
                            <a href="{{ route('account.artwork.file', $proof) }}?download=1"><x-storefront.account.icon name="downloads" :size="18" /> Download</a>
                            <a href="{{ route('account.artwork.file', $proof) }}" target="_blank" rel="noopener" aria-label="View fullscreen"><x-storefront.account.icon name="expand" :size="18" /></a>
                        </div>
                    </div>
                    <x-storefront.account.artwork.preview :proof="$proof" class="np-artwork-proof-large" />
                    <div class="np-artwork-download-banner"><x-storefront.account.icon name="downloads" :size="21" />
                        <span><strong>Proof files available:</strong> Download {{ $proof->mime_type === 'application/pdf' ? 'PDF' : 'image' }} to view full resolution.</span>
                        <a class="np-artwork-button" href="{{ route('account.artwork.file', $proof) }}?download=1">Download {{ $proof->mime_type === 'application/pdf' ? 'PDF' : 'Image' }}</a>
                    </div>
                </section>
                <section class="np-artwork-panel np-artwork-note-panel">
                    <div class="np-artwork-panel-title"><x-storefront.account.icon name="message" :size="24" /><h2>Designer Notes</h2><span>{{ \App\Support\ViewerTime::render($proof->created_at, 'M j, Y') }}</span><b>v{{ $proof->version }}</b></div>
                    <p>{{ $proof->designer_notes ?: 'Please review the attached artwork proof and let us know if any adjustments are needed.' }}</p>
                </section>
                <section class="np-artwork-panel np-artwork-history-panel">
                    <div class="np-artwork-panel-title"><x-storefront.account.icon name="refresh" :size="24" /><h2>Revision History</h2></div>
                    <ol class="np-artwork-history">
                        @foreach($versions as $version)
                            <li class="{{ $version->id === $proof->id ? 'is-current' : '' }}">
                                <span class="np-artwork-history-dot"></span>
                                <b>v{{ $version->version }}</b>
                                <div><span>{{ \App\Support\ViewerTime::render($version->created_at, 'M j, Y · g:i A') }}</span><p>{{ $version->designer_notes ?: 'Artwork proof uploaded for review.' }}</p></div>
                                @if($version->id === $versions->first()->id)<small>Current Version</small>@endif
                            </li>
                        @endforeach
                    </ol>
                </section>
                @if($proof->customer_feedback)
                    <section class="np-artwork-panel np-artwork-feedback" id="proof-feedback">
                        <div class="np-artwork-panel-title"><x-storefront.account.icon name="message" :size="24" /><h2>Your Feedback</h2></div>
                        <p>{{ $proof->customer_feedback }}</p>
                        @if($proof->reference_path)<a href="{{ route('account.artwork.file', $proof) }}?type=reference&amp;download=1" class="np-artwork-button">Download Your Reference File</a>@endif
                    </section>
                @endif
                <section id="designer-messages" class="np-artwork-panel np-artwork-messages" aria-label="Messages with design team">
                    <div class="np-artwork-panel-title np-artwork-messages__heading">
                        <x-storefront.account.icon name="message" :size="22" />
                        <h2>Messages with Design Team</h2>
                        @if($messages->isNotEmpty())<span>{{ $messages->count() }} {{ \Illuminate\Support\Str::plural('message', $messages->count()) }}</span>@endif
                    </div>
                    <div class="np-artwork-messages__body">
                        @forelse($messages as $message)
                            <div class="np-artwork-message {{ $message->sender_role === 'designer' ? 'is-designer' : 'is-customer' }}">
                                <div class="np-artwork-message__meta"><strong>{{ $message->sender_role === 'designer' ? 'Design Team' : 'You' }}</strong><small>{{ \App\Support\ViewerTime::render($message->created_at, 'M j, Y · g:i A') }}</small></div>
                                <p>{{ $message->message }}</p>
                            </div>
                        @empty
                            <p class="np-artwork-messages__empty">No messages yet. Questions or updates about your proof will appear here.</p>
                        @endforelse
                        <form class="nps-form" method="POST" action="{{ route('account.artwork.message', $proof) }}">@csrf
                            <label for="designer-message">Message the design team</label>
                            <textarea id="designer-message" name="message" minlength="5" maxlength="2000" required rows="3" placeholder="Ask a question or reply to the design team...">{{ old('message') }}</textarea>
                            @error('message')<p role="alert" class="np-artwork-form-error">{{ $message }}</p>@enderror
                            <button class="np-artwork-button np-artwork-button--primary" type="submit">Send Message</button>
                        </form>
                    </div>
                </section>
            </div>
            <aside class="np-artwork-detail-side">
                <section class="np-artwork-panel np-artwork-order-summary">
                    <div class="np-artwork-order-summary__head"><h2>Order #{{ $proof->order->order_number }}</h2><x-storefront.account.artwork.status :status="$proof->status" /></div>
                    <div class="np-artwork-order-summary__product"><x-storefront.account.artwork.preview :proof="$proof" compact /><strong>{{ $proof->orderItem->product_name }}</strong></div>
                    <dl class="np-artwork-definition"><dt>Quantity</dt><dd>{{ $proof->quantityLabel() }}</dd><dt>Submitted Date</dt><dd>{{ \App\Support\ViewerTime::render($proof->created_at, 'M j, Y') }}</dd><dt>Design Name</dt><dd>{{ $proof->design_name }}</dd><dt>Current Version</dt><dd>v{{ $versions->first()->version }}</dd></dl>
                </section>
                <section class="np-artwork-panel np-artwork-review-checklist">
                    <h2>Review Checklist</h2><p>Please review the following details to ensure everything is correct.</p>
                    <ul>
                        @foreach(['Colors match your request', 'Logo placement and size', 'Names and numbers (spelling & style)', 'Sizing and layout', 'Sponsor details (if applicable)'] as $check)
                            <li><x-storefront.account.icon name="check-circle" :size="19" />{{ $check }}</li>
                        @endforeach
                    </ul>
                    @if($isCurrent && $proof->status === 'pending_review')
                        <form method="POST" id="np-artwork-approve-form" action="{{ route('account.artwork.approve', $proof) }}">@csrf
                            <input type="hidden" name="confirm" value="1">
                            <button type="submit" class="np-artwork-button np-artwork-button--primary np-artwork-button--block"><x-storefront.account.icon name="check-circle" :size="20" /> Approve Artwork</button>
                        </form>
                        @if($proof->customerMayRequestRevision())
                            <a class="np-artwork-button np-artwork-button--block" href="{{ route('account.artwork.changes', $proof) }}"><x-storefront.account.icon name="message" :size="20" /> Request Revision</a>
                        @endif
                        <details class="np-artwork-reject"><summary class="np-artwork-button np-artwork-button--reject np-artwork-button--block"><x-storefront.account.icon name="alert" :size="20" /> Reject Proof</summary>
                            <form method="POST" action="{{ route('account.artwork.reject', $proof) }}">@csrf
                                <label for="reject-reason">Reason for rejection *</label>
                                <textarea id="reject-reason" name="feedback" required minlength="10" maxlength="500" rows="3" placeholder="Explain why you cannot accept this proof."></textarea>
                                <button class="np-artwork-button np-artwork-button--reject np-artwork-button--block" type="submit">Confirm Rejection</button>
                            </form>
                        </details>
                        <p class="np-artwork-aside-notice"><x-storefront.account.icon name="info" :size="20" /> Approving this artwork confirms your design. Production can begin once the remaining order requirements are met.</p>
                    @else
                        <div class="np-artwork-review-state"><x-storefront.account.artwork.status :status="$proof->status" /><p>{{ $isCurrent ? 'This proof has already been reviewed.' : 'You are viewing an earlier proof version.' }}</p></div>
                        @if($proof->status === 'approved')<a class="np-artwork-button np-artwork-button--block" href="{{ route('account.artwork.approved', $proof) }}">View Approval Confirmation</a>@endif
                    @endif
                </section>
            </aside>
        </div>
    </div>

    @if($isCurrent && $proof->status === 'pending_review')
    <dialog class="np-approve-dialog" id="np-artwork-approve-dialog" aria-labelledby="np-approve-title" aria-describedby="np-approve-desc">
        <div class="np-approve-dialog__body">
            <span class="np-approve-dialog__badge" aria-hidden="true"><x-storefront.account.icon name="check-circle" :size="30" /></span>
            <h2 id="np-approve-title">Approve this artwork?</h2>
            <p id="np-approve-desc">You're approving <strong>{{ $proof->design_name }}</strong> (version v{{ $proof->version }}) for order #{{ $proof->order->order_number }}.</p>
            <ul class="np-approve-dialog__facts">
                <li><x-storefront.account.icon name="check-circle" :size="18" /> Your design is locked in and moves toward production.</li>
                <li><x-storefront.account.icon name="clock" :size="18" /> Production starts once the remaining order requirements are met.</li>
                <li><x-storefront.account.icon name="alert" :size="18" /> Approval is final. Later changes are not guaranteed, so please check colors, names, numbers and sizing first.</li>
            </ul>
            <label class="np-approve-dialog__check"><input type="checkbox" id="np-approve-ack"> <span>I've reviewed the proof and everything looks correct.</span></label>
        </div>
        <div class="np-approve-dialog__foot">
            <button type="button" class="np-approve-dialog__btn" data-approve-cancel>Keep Reviewing</button>
            <button type="button" class="np-approve-dialog__btn np-approve-dialog__btn--primary" data-approve-confirm disabled><x-storefront.account.icon name="check-circle" :size="19" /> <span>Yes, Approve Artwork</span></button>
        </div>
    </dialog>
    <style>
        .np-approve-dialog { width: min(28rem, calc(100% - 2rem)); max-height: calc(100dvh - 2rem); padding: 0; border: 1px solid #e3e9f2; border-radius: 12px; background: #fff; color: var(--np-color-primary, #051e44); box-shadow: 0 24px 60px rgba(5, 30, 68, .28); font-family: var(--np-font-body, inherit); overflow: auto; }
        .np-approve-dialog::backdrop { background: rgba(5, 30, 68, .55); backdrop-filter: blur(2px); }
        .np-approve-dialog[open] { animation: np-approve-in .18s ease-out; }
        @keyframes np-approve-in { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }
        .np-approve-dialog__body { padding: 28px 28px 8px; text-align: center; }
        .np-approve-dialog__badge { display: inline-grid; place-items: center; width: 60px; height: 60px; margin-bottom: 14px; border-radius: 50%; background: color-mix(in srgb, var(--np-color-secondary, #CF5D38) 13%, #fff); color: var(--np-color-secondary, #CF5D38); }
        .np-approve-dialog h2 { margin: 0 0 8px; font-size: 1.35rem; font-weight: 700; letter-spacing: -.01em; color: var(--np-color-primary, #051e44); }
        .np-approve-dialog__body > p { margin: 0 0 16px; color: #4a5f80; font-size: .95rem; line-height: 1.5; }
        .np-approve-dialog__facts { list-style: none; margin: 0 0 16px; padding: 12px 14px; display: grid; gap: 10px; text-align: left; border: 1px solid #e3e9f2; border-radius: 8px; background: #f7f9fc; font-size: .875rem; line-height: 1.45; color: #314d77; }
        .np-approve-dialog__facts li { display: flex; gap: 10px; align-items: flex-start; }
        .np-approve-dialog__facts svg { flex: none; margin-top: 1px; color: #647c9e; }
        .np-approve-dialog__facts li:last-child svg { color: var(--np-color-secondary, #CF5D38); }
        .np-approve-dialog__check { display: flex; gap: 10px; align-items: flex-start; text-align: left; font-size: .9rem; line-height: 1.4; cursor: pointer; }
        .np-approve-dialog__check input { flex: none; width: 18px; height: 18px; margin-top: 1px; accent-color: var(--np-color-secondary, #CF5D38); }
        .np-approve-dialog__foot { display: flex; gap: 10px; padding: 18px 28px 24px; }
        .np-approve-dialog__btn { flex: 1 1 0; display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 46px; padding: 0 14px; border: 1px solid #d6e0ec; border-radius: 6px; background: #fff; color: var(--np-color-primary, #051e44); font: 600 .95rem var(--np-font-body, inherit); cursor: pointer; transition: background .15s, border-color .15s, opacity .15s; }
        .np-approve-dialog__btn:hover { border-color: var(--np-color-secondary, #CF5D38); color: var(--np-color-secondary, #CF5D38); }
        .np-approve-dialog__btn--primary { flex-grow: 1.4; background: var(--np-color-secondary, #CF5D38); border-color: var(--np-color-secondary, #CF5D38); color: #fff; }
        .np-approve-dialog__btn--primary:hover { background: var(--np-color-secondary-hover, #b44c2a); border-color: var(--np-color-secondary-hover, #b44c2a); color: #fff; }
        .np-approve-dialog__btn:disabled { opacity: .5; cursor: not-allowed; }
        .np-approve-dialog__btn:disabled:hover { border-color: var(--np-color-secondary, #CF5D38); background: var(--np-color-secondary, #CF5D38); color: #fff; }
        .np-approve-dialog :focus-visible { outline: 2px solid var(--np-color-secondary, #CF5D38); outline-offset: 2px; }
        html:has(.np-approve-dialog:modal) { overflow: hidden; }
        @media (max-width: 30rem) { .np-approve-dialog__body { padding: 22px 18px 6px; } .np-approve-dialog__foot { flex-direction: column-reverse; padding: 16px 18px 20px; } }
        @media (prefers-reduced-motion: reduce) { .np-approve-dialog[open] { animation: none; } }
    </style>
    <script>
        (function () {
            var form = document.getElementById('np-artwork-approve-form');
            var dialog = document.getElementById('np-artwork-approve-dialog');
            if (!form || !dialog || typeof dialog.showModal !== 'function') { return; }
            var ack = dialog.querySelector('#np-approve-ack');
            var confirmBtn = dialog.querySelector('[data-approve-confirm]');
            var opener = null;
            form.addEventListener('submit', function (event) {
                if (form.dataset.confirmed === '1') { return; }
                event.preventDefault();
                opener = document.activeElement;
                ack.checked = false; confirmBtn.disabled = true;
                dialog.showModal();
                ack.focus();
            });
            ack.addEventListener('change', function () { confirmBtn.disabled = !ack.checked; });
            dialog.querySelector('[data-approve-cancel]').addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) { if (event.target === dialog) { dialog.close(); } });
            dialog.addEventListener('close', function () { if (opener && form.dataset.confirmed !== '1') { opener.focus(); } });
            confirmBtn.addEventListener('click', function () {
                if (!ack.checked || form.dataset.confirmed === '1') { return; }
                form.dataset.confirmed = '1';
                confirmBtn.disabled = true;
                confirmBtn.querySelector('span').textContent = 'Approving…';
                form.submit();
            });
        })();
    </script>
    @endif
</x-storefront.account.page>
