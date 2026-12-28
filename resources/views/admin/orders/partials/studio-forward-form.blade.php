@php
    $forward = app(\App\Services\Email\ForwardingSettings::class)->get();
@endphp
<form id="studio-forward-order-form" method="POST" action="{{ route('admin.orders.forward',$order) }}" class="np-os-form">
    @csrf
    <label><span class="admin-label">Recipient email(s) <span class="text-red-700">*</span></span><input class="admin-input" name="recipients" value="{{ old('recipients',$forward['recipients']) }}" placeholder="name@example.com" required maxlength="1300" autocomplete="off"><p class="np-os-muted">Separate up to five addresses with commas.</p>@error('recipients')<p class="text-red-700">{{ $message }}</p>@enderror</label>
    <label>
        <span class="admin-label">Confirmation message</span>
        <textarea class="admin-textarea" name="message" rows="5" maxlength="1000">{{ old('artwork_reply_proof_id') ? $forward['message'] : old('message', $forward['message']) }}</textarea>
        @unless(old('artwork_reply_proof_id'))
            @error('message')
                <p class="text-red-700">{{ $message }}</p>
            @enderror
        @endunless
    </label>
    <div class="np-os-soft"><h3>Included with email</h3><p>Order summary, invoice PDF, product specifications and available original artwork files.</p></div>
    <x-admin.orders.studio-notice>Recipient addresses are configured in Email Customization. E2A: up to 10 files / 9 MB; other providers: up to 30 files / 14 MB. No automatic customer notification.</x-admin.orders.studio-notice>
    @error('forward')<p class="text-red-700">{{ $message }}</p>@enderror
</form>
