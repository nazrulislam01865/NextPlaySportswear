@if ($emailMessage->customerOrder !== null)
@php($order = $emailMessage->customerOrder)
<x-emails.customer-order.frame :message="$emailMessage">
    <x-emails.customer-order.summary :summary="$order['summary']" />
    <x-emails.customer-order.button :url="$emailMessage->actionUrl" :label="$emailMessage->actionText" />

    @if ($order['products'])
        <x-emails.customer-order.section title="Your order">
            <p style="margin:0 0 8px;color:#41536C;font-size:13px;">{{ $order['count'] }}</p>
            @foreach ($order['products'] as $product)
                @unless ($loop->first)<div style="height:10px;line-height:10px;">&nbsp;</div>@endunless
                <x-emails.customer-order.product :product="$product" full />
            @endforeach
        </x-emails.customer-order.section>
    @endif

    @if ($order['files'])
        <x-emails.customer-order.section title="Artwork & attachments">
            <p style="margin:0 0 8px;color:#41536C;font-size:13px;">Uploaded files associated with this order.</p>
            <x-emails.customer-order.panel>
                @foreach ($order['files'] as $file)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;{{ $loop->first ? '' : 'margin-top:12px;border-top:1px solid #DCE5EF;' }}">
                        <tr>
                            @if ($file['preview'])
                                <td class="np-order-mail-thumbnail" width="84" valign="top" style="width:84px;padding:{{ $loop->first ? '0' : '12px' }} 16px 0 0;">
                                    <a href="{{ $file['url'] }}"><img src="{{ $file['preview'] }}" alt="{{ $file['name'] }}" width="84" style="display:block;width:100%;height:auto;border:1px solid #DCE5EF;border-radius:4px;"></a>
                                </td>
                            @endif
                            <td valign="top" style="padding-top:{{ $loop->first ? '0' : '12px' }};overflow-wrap:anywhere;">
                                <strong>{{ $file['name'] }}</strong>
                                <div style="color:#41536C;">{{ $file['meta'] }}</div>
                                @if ($file['description'])
                                    <div style="color:#41536C;">{{ $file['description'] }}</div>
                                @endif
                                <a href="{{ $file['url'] }}" style="color:#A9492A;font-weight:700;text-decoration:underline;">{{ $file['label'] }}</a>
                            </td>
                        </tr>
                    </table>
                @endforeach
            </x-emails.customer-order.panel>
        </x-emails.customer-order.section>
    @endif

    @if ($order['totals'] || $order['summary']['amount'] !== null)
        <x-emails.customer-order.section title="Order summary">
            <x-emails.customer-order.panel padding="10px 15px">
                <x-emails.customer-order.rows :rows="$order['totals']" align="right" :total="$order['summary']['amount']" />
            </x-emails.customer-order.panel>
        </x-emails.customer-order.section>
    @endif

    <x-emails.customer-order.section title="Delivery & payment">
        <x-emails.customer-order.rows :rows="$order['delivery']" />
        @if ($order['delivery_note'])
            <p style="margin:6px 0 0;color:#41536C;font-size:12px;">{{ $order['delivery_note'] }}</p>
        @endif
    </x-emails.customer-order.section>

    @if ($order['addresses'])
        <x-emails.customer-order.section title="Your addresses">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;border:1px solid #DCE5EF;font-size:13px;line-height:1.45;">
                <tr>
                    @foreach ($order['addresses'] as $title => $lines)
                        <td class="np-order-mail-address" width="{{ count($order['addresses']) === 2 ? '50%' : '100%' }}" valign="top" style="padding:14px;overflow-wrap:anywhere;{{ $loop->first ? '' : 'border-left:1px solid #DCE5EF;' }}">
                            <strong>{{ $title }}</strong>
                            <div style="margin-top:4px;color:#41536C;">
                                @foreach ($lines as $line)
                                    <div>{{ $line }}</div>
                                @endforeach
                            </div>
                        </td>
                    @endforeach
                </tr>
            </table>
        </x-emails.customer-order.section>
    @endif

    <x-emails.customer-order.steps :steps="[
        'Payment' => $order['payment_step'],
        'Artwork approval' => 'Review and approve the final proof.',
        'Production' => 'We start after required approvals.',
        'Dispatch' => 'We notify you when your order ships.',
    ]" />
    <p style="margin:21px 0 0;color:#41536C;font-size:13px;">If anything is incorrect, please contact us before approving the artwork.</p>
</x-emails.customer-order.frame>
@else
{{-- Compatibility for messages queued before the order details were included. --}}
<x-emails.notification-layout :email-message="$emailMessage" icon="notification-order-received">
    @foreach ($emailMessage->introLines as $line)
        <p class="np-mail-paragraph" style="margin:0 0 {{ $loop->last ? '0' : '25px' }};color:{{ config('transactional_email.design.text') }};font-family:{{ config('transactional_email.design.font') }};font-size:20px;line-height:1.55;">{{ $line }}</p>
    @endforeach

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:27px 0 27px;border-collapse:collapse;"><tr><td>
        <x-emails.details-table :details="$emailMessage->details" label-width="43%" />
    </td></tr></table>

    <x-emails.help-card />
    @if (filled($emailMessage->actionUrl))
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0 0;"><tr><td>
            <x-emails.action-button :url="$emailMessage->actionUrl" :label="$emailMessage->actionText ?: 'View Order'" />
        </td></tr></table>
    @endif
</x-emails.notification-layout>
@endif
