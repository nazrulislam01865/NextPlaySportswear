{{ config('transactional_email.brand.name', 'NextPlay Sportswear') }}
{{ $emailMessage->heading ?: "PROFORMA INVOICE" }}

Hi {{ trim((string) ($emailMessage->recipients[0]['name'] ?? '')) ?: 'there' }},

@foreach ($emailMessage->introLines as $line)
{{ $line }}

@endforeach
@foreach ($emailMessage->details as $label => $value)
{{ $label }}: {{ $value }}
@endforeach

@if (filled($emailMessage->actionUrl))
{{ $emailMessage->actionText ?: 'View invoice & pay' }}:
{!! $emailMessage->actionUrl !!}

@endif
@foreach ($emailMessage->secondaryActions ?? [] as $action)
@continue(!filled($action['url'] ?? null) || !filled($action['label'] ?? null))
{{ $action['label'] }}:
{!! $action['url'] !!}

@endforeach
@if(!empty($emailMessage->attachments))
Files included with this email:
@foreach($emailMessage->attachments as $attachment)
@continue(!filled($attachment['name'] ?? null))
- {{ basename(str_replace('\\', '/', (string) $attachment['name'])) }}
@endforeach

@endif
@foreach ($emailMessage->outroLines as $line)
{{ $line }}

@endforeach
@php
    $support = config('transactional_email.recipients.sales') ?: config('transactional_email.brand.support_email');
@endphp
@if (filled($support) && filter_var($support, FILTER_VALIDATE_EMAIL))
Need help with your invoice? Contact {{ $support }}.
@else
Need help with your invoice? Contact your NextPlay sales representative.
@endif
