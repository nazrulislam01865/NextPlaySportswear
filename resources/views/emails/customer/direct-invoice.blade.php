<x-emails.notification-layout :email-message="$emailMessage" icon="notification-order-received">
    @foreach ($emailMessage->introLines as $line)
        @if(filled($line))
            <p class="np-mail-paragraph" style="margin:0 0 {{ $loop->last ? '0' : '13px' }};color:{{ config('transactional_email.design.text') }};font-family:{{ config('transactional_email.design.font') }};font-size:20px;line-height:1.5;">{{ $line }}</p>
        @endif
    @endforeach

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:23px 0 22px;border-collapse:collapse;">
        <tr><td><x-emails.details-table :details="$emailMessage->details" /></td></tr>
    </table>

    @if (filled($emailMessage->actionUrl))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:20px 0 0;table-layout:fixed;"><tr><td>
            <x-emails.action-button :url="$emailMessage->actionUrl" :label="$emailMessage->actionText ?: 'View invoice & pay'" :fluid="true" />
        </td></tr></table>
    @endif

    @foreach ($emailMessage->secondaryActions ?? [] as $action)
        @continue(!filled($action['url'] ?? null) || !filled($action['label'] ?? null))
        @if(($action['role'] ?? null) === 'setup')
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:12px 0 0;table-layout:fixed;"><tr><td>
                <x-emails.action-button :url="$action['url']" :label="$action['label']" :fluid="true" />
            </td></tr></table>
        @else
            <p class="np-mail-paragraph" style="margin:13px 0 0;color:{{ config('transactional_email.design.text') }};font-family:{{ config('transactional_email.design.font') }};font-size:20px;line-height:1.55;"><a href="{{ $action['url'] }}" rel="noreferrer noopener" style="color:{{ config('transactional_email.design.navy') }};font-weight:700;text-decoration:underline;word-wrap:break-word;">{{ $action['label'] }}</a></p>
        @endif
    @endforeach

    <x-emails.attachment-files :attachments="$emailMessage->attachments" :fluid="true" />

    @foreach ($emailMessage->outroLines as $line)
        @if(filled($line))
            <p class="np-mail-paragraph" style="margin:{{ $loop->first ? '24px' : '13px' }} 0 0;color:{{ config('transactional_email.design.muted') }};font-family:{{ config('transactional_email.design.font') }};font-size:16px;line-height:1.5;">{{ $line }}</p>
        @endif
    @endforeach

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:27px;border-collapse:collapse;"><tr><td>
        <x-emails.help-card title="Need help with your invoice?" description="Contact your NextPlay sales representative or our support team." />
    </td></tr></table>
</x-emails.notification-layout>
