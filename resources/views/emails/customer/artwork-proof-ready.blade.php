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
