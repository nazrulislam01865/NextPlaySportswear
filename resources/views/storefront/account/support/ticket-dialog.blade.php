@php
    $ticketErrors = $errors->getBag('supportTicket');
    $ticketOld = static fn (string $key, string $default = '') => $ticketErrors->any() && is_string(old($key))
        ? old($key) : $default;
    $topics = ['order-support' => 'Order status'] + \App\Models\ContactMessage::topics();
@endphp
<x-storefront.account.modal id="support-ticket" title="Raise a Support Ticket"
    :open="request()->query('new') === '1' || $ticketErrors->any()" :close-url="route('account.support.index')">
    <form method="post" enctype="multipart/form-data" action="{{ route('account.support.store') }}" id="account-support-form">
        @csrf
        <div class="acct-modal-body">
            <div class="acct-modal-fields">
                <div class="acct-modal-field">
                    <label for="support-topic">Topic *</label>
                    <select id="support-topic" name="topic" required @if($ticketErrors->has('topic')) aria-invalid="true" aria-describedby="support-topic-err" @endif>
                        @foreach($topics as $value => $label)
                            <option value="{{ $value }}" @selected($ticketOld('topic', 'order-support') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('topic', 'supportTicket')<small id="support-topic-err" role="alert">{{ $message }}</small>@enderror
                </div>
                <div class="acct-modal-field">
                    <label for="support-related">Related order / quote (optional)</label>
                    <select id="support-related" name="related" @if($ticketErrors->has('related')) aria-invalid="true" aria-describedby="support-related-err" @endif>
                        <option value="">None</option>
                        @if($orders->isNotEmpty())<optgroup label="My orders">
                            @foreach($orders as $id => $reference)
                                <option value="order:{{ $id }}" @selected($ticketOld('related') === 'order:'.$id)>{{ $reference }}</option>
                            @endforeach
                        </optgroup>@endif
                        @if($quotes->isNotEmpty())<optgroup label="My quotes">
                            @foreach($quotes as $id => $reference)
                                <option value="quote:{{ $id }}" @selected($ticketOld('related') === 'quote:'.$id)>{{ $reference }}</option>
                            @endforeach
                        </optgroup>@endif
                    </select>
                    @error('related', 'supportTicket')<small id="support-related-err" role="alert">{{ $message }}</small>@enderror
                </div>
                <div class="acct-modal-field">
                    <label for="support-subject">Subject *</label>
                    <input id="support-subject" name="subject" required maxlength="160" placeholder="Short description" value="{{ $ticketOld('subject') }}" @if($ticketErrors->has('subject')) aria-invalid="true" aria-describedby="support-subject-err" @endif>
                    @error('subject', 'supportTicket')<small id="support-subject-err" role="alert">{{ $message }}</small>@enderror
                </div>
                <div class="acct-modal-field acct-modal-wide">
                    <label for="support-message">Message *</label>
                    <textarea id="support-message" name="message" rows="3" minlength="10" maxlength="5000" required placeholder="How can we help?" @if($ticketErrors->has('message')) aria-invalid="true" aria-describedby="support-message-err" @endif>{{ $ticketOld('message') }}</textarea>
                    @error('message', 'supportTicket')<small id="support-message-err" role="alert">{{ $message }}</small>@enderror
                </div>
                <x-storefront.account.attachment id="support-attachment" label="Attachment" error-bag="supportTicket"
                    help="Attach a screenshot or document that helps explain your request." />
            </div>
        </div>
        <div class="acct-modal-foot">
            <a href="{{ route('account.support.index') }}" class="acct-button" data-acct-modal-close>Cancel</a>
            <button type="submit" class="acct-button acct-button--navy">Submit Ticket</button>
        </div>
    </form>
</x-storefront.account.modal>
