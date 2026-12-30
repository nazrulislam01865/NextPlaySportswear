@if ($emailMessage->customerOrder !== null)
@php($artwork = $emailMessage->customerOrder)
<x-emails.customer-order.frame :message="$emailMessage">
    <x-emails.customer-order.summary :summary="$artwork['summary']" />
    <x-emails.customer-order.button :url="$emailMessage->actionUrl" :label="$emailMessage->actionText" />
    <p style="margin:8px 0 0;color:#41536C;font-size:13px;">Sign in to your NextPlay account to review the design, approve it or request changes.</p>

    <x-emails.customer-order.section title="Artwork for your review">
        <x-emails.customer-order.panel>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;">
                <tr>
                    @if ($artwork['proof']['preview'])
                        <td class="np-order-mail-proof-image" width="166" valign="top" style="width:166px;padding-right:24px;">
                            <a href="{{ $emailMessage->actionUrl }}"><img src="{{ $artwork['proof']['preview'] }}" width="166" alt="{{ $artwork['proof']['name'] }}" style="display:block;width:100%;height:auto;border:1px solid #DCE5EF;border-radius:4px;"></a>
                        </td>
                    @endif
                    <td valign="top" style="overflow-wrap:anywhere;">
                        <strong style="font-size:14px;">{{ $artwork['proof']['name'] }}</strong>
                        <div style="margin-top:4px;color:#41536C;">Artwork proof · Version {{ $artwork['proof']['version'] }}</div>
                        @if ($artwork['proof']['uploaded'])
                            <div style="margin-top:4px;color:#41536C;">Uploaded {{ $artwork['proof']['uploaded'] }}</div>
                        @endif
                        <div style="margin-top:7px;"><x-emails.customer-order.badge label="Awaiting your approval" /></div>
                    </td>
                </tr>
            </table>
            <p style="margin:15px 0 0;padding-top:14px;border-top:1px solid #DCE5EF;color:#41536C;">The complete artwork and any supporting files are available in your account. Review the current version before approving.</p>
        </x-emails.customer-order.panel>
    </x-emails.customer-order.section>

    @if ($artwork['product'])
        <x-emails.customer-order.section title="Product details">
            <x-emails.customer-order.product :product="$artwork['product']" />
        </x-emails.customer-order.section>
    @endif

    <x-emails.customer-order.section title="Before you approve">
        <x-emails.customer-order.panel soft>
            <p style="margin:0 0 8px;color:#41536C;">Please check the following against your order:</p>
            <x-emails.customer-order.rows :rows="[
                'Design' => 'Layout, artwork placement and print areas',
                'Colours' => 'Design colours and logo accuracy',
                'Personalization' => 'Names, numbers and spelling, where applicable',
                'Product' => 'Product type and any artwork-specific requirements',
            ]" />
        </x-emails.customer-order.panel>
    </x-emails.customer-order.section>

    <x-emails.customer-order.steps :steps="[
        'Review the proof' => 'Open the artwork using the secure link above.',
        'Approve or request changes' => 'Submit your decision directly in your account. If changes are needed, describe them in the revision request.',
        'Production' => 'We start production once the final artwork is approved and required checks are complete.',
    ]" />
    <p style="margin:22px 0 0;color:#41536C;font-size:13px;">Please do not approve until you are satisfied with the design. If you have any questions, contact our team.</p>
</x-emails.customer-order.frame>
@else
{{-- Compatibility for messages queued before the proof details were included. --}}
<x-emails.notification-layout :email-message="$emailMessage" icon="notification-artwork" heading="Let’s get your artwork right." :branded="true" badge="Artwork approval required" footer-label="NextPlay Sportswear · Artwork notification">
    @php($theme = config('transactional_email.design'))
    <p class="np-mail-paragraph" style="margin:0;color:{{ $theme['text'] }};font-family:{{ $theme['font'] }};font-size:20px;line-height:1.5;">Your artwork proof is ready. Please review the design and confirm that everything looks right before we start production.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:23px 0 22px;border-collapse:collapse;table-layout:fixed;"><tr><td>
        <x-emails.artwork-detail-card :details="$emailMessage->details" />
    </td></tr></table>

    @if (filled($emailMessage->actionUrl))
        <x-emails.action-button :url="$emailMessage->actionUrl" label="Review artwork" :fluid="true" />
    @endif
    <p class="np-mail-paragraph" style="margin:23px 0 0;color:{{ $theme['text'] }};font-family:{{ $theme['font'] }};font-size:20px;line-height:1.5;">Sign in to your NextPlay account to review, approve or request changes. Production starts only after artwork approval.</p>
    @foreach ($emailMessage->attachments as $file)
        @if (filled($file['name'] ?? null) && filled(($file['download_url'] ?? null) ?: $emailMessage->actionUrl))
        <p style="margin:12px 0 0;color:{{ $theme['muted'] }};font-family:{{ $theme['font'] }};font-size:16px;line-height:1.5;overflow-wrap:anywhere;">
            {{ $file['name'] }} · <a href="{{ ($file['download_url'] ?? null) ?: $emailMessage->actionUrl }}" rel="noreferrer noopener" style="color:{{ $theme['invoice_action'] }};text-decoration:underline;">{{ filled($file['download_url'] ?? null) ? 'Download' : 'View file' }}</a>
        </p>
        @endif
    @endforeach
    <p class="np-mail-paragraph" style="margin:23px 0 0;color:{{ $theme['text'] }};font-family:{{ $theme['font'] }};font-size:20px;line-height:1.5;">Thank you,<br><strong>NextPlay Sportswear Team</strong></p>
</x-emails.notification-layout>
@endif
