@php
    $order = $emailMessage->staffOrder;
    $paid = $order['event'] === 'paid';
@endphp
<x-emails.staff-order.frame :message="$emailMessage">
    <x-emails.customer-order.summary :summary="$order['summary']" />
    <x-emails.customer-order.button :url="$emailMessage->actionUrl" :label="$emailMessage->actionText" />

    @if ($paid)
        <x-emails.customer-order.section title="Next action">
            <x-emails.staff-order.panel warning>
                <strong>Prepare artwork</strong>
                <p style="margin:4px 0 0;color:#41536C;">Confirm the order requirements, check uploaded files and prepare the final proof. Upload it against the correct order line and version, then send it for customer approval.</p>
                @include('emails.admin.order-lifecycle.forward-notice')
            </x-emails.staff-order.panel>
        </x-emails.customer-order.section>

        <x-emails.customer-order.section title="Payment confirmation">
            <x-emails.staff-order.panel>
                <x-emails.staff-order.rows :rows="$order['confirmation']" spacious />
            </x-emails.staff-order.panel>
        </x-emails.customer-order.section>
    @else
        <x-emails.customer-order.section title="Review before confirmation">
            @include('emails.admin.order-lifecycle.review')
        </x-emails.customer-order.section>
    @endif

    <x-emails.customer-order.section title="Customer information">
        <x-emails.staff-order.rows :rows="$order['customer']" />
        @if (filled($order['customer_note']))
            <p style="margin:8px 0;color:#41536C;font-size:13px;"><strong>Customer note</strong> {{ $order['customer_note'] }}</p>
        @endif
        @if (! $paid && $order['addresses'])
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;margin-top:8px;table-layout:fixed;border:1px solid #DCE5EF;font-size:13px;line-height:1.45;">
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
        @endif
    </x-emails.customer-order.section>

    @if ($order['products'])
        <x-emails.customer-order.section title="Product & customization">
            <p style="margin:0 0 8px;color:#41536C;font-size:13px;">{{ $order['count'] }}</p>
            @foreach ($order['products'] as $product)
                @unless ($loop->first)<div style="height:10px;line-height:10px;">&nbsp;</div>@endunless
                <x-emails.staff-order.product :product="$product" />
            @endforeach
        </x-emails.customer-order.section>
    @endif

    @if ($order['files'] || $order['documents'])
        <x-emails.customer-order.section title="Artwork & attachments">
            @if ($order['files'])
                <p style="margin:0 0 8px;color:#41536C;font-size:13px;">Uploaded files associated with this order.</p>
            @endif
            <x-emails.staff-order.panel>
                @foreach ($order['files'] as $file)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;{{ $loop->first ? '' : 'margin-top:12px;border-top:1px solid #DCE5EF;' }}">
                        <tr>
                            @if ($file['preview'])
                                <td class="np-staff-file-image" width="112" valign="top" style="width:112px;padding:{{ $loop->first ? '0' : '12px' }} 16px 0 0;">
                                    <a href="{{ $file['url'] }}"><img src="{{ $file['preview'] }}" alt="{{ $file['name'] }}" width="112" style="display:block;width:100%;height:auto;max-height:112px;object-fit:contain;border:1px solid #DCE5EF;border-radius:4px;"></a>
                                </td>
                            @endif
                            <td valign="top" style="padding-top:{{ $loop->first ? '0' : '12px' }};overflow-wrap:anywhere;">
                                <strong>{{ $file['name'] }}</strong>
                                <div style="color:#41536C;">{{ $file['meta'] }}</div>
                                @if ($file['description'])<div style="color:#41536C;">{{ $file['description'] }}</div>@endif
                                @if ($file['url'])<a href="{{ $file['url'] }}" style="color:#A9492A;font-weight:700;text-decoration:underline;">View file in admin</a>@endif
                            </td>
                        </tr>
                    </table>
                @endforeach

                @if ($order['documents'])
                    <div style="{{ $order['files'] ? 'margin-top:12px;padding-top:12px;border-top:1px solid #DCE5EF;' : '' }}font-weight:700;">Supporting documents</div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;font-size:13px;">
                        @foreach ($order['documents'] as $label => $document)
                            <tr>
                                <td width="43%" valign="top" style="padding:4px 8px 4px 0;color:#41536C;">{{ $label }}</td>
                                <td valign="top" style="padding:4px 0;overflow-wrap:anywhere;">
                                    @if (!empty($document['attached']))
                                        {{ $document['name'] }} (attached)
                                    @elseif ($document['url'])
                                        <a href="{{ $document['url'] }}" style="color:#A9492A;text-decoration:underline;">{{ $document['name'] }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </x-emails.staff-order.panel>
        </x-emails.customer-order.section>
    @endif

    @if ($paid)
        <x-emails.customer-order.section title="Check before artwork preparation">
            @include('emails.admin.order-lifecycle.review')
        </x-emails.customer-order.section>
    @else
        <x-emails.customer-order.section title="Shipping & fulfilment">
            <x-emails.staff-order.rows :rows="$order['shipping']" />
        </x-emails.customer-order.section>

        <x-emails.customer-order.section title="Payment & order value">
            @if ($order['totals'])
                <x-emails.staff-order.panel padding="10px 15px">
                    <x-emails.staff-order.rows :rows="$order['totals']" align="right" :total="$order['summary']['amount']" />
                </x-emails.staff-order.panel>
            @endif
            <div style="margin-top:6px;"><x-emails.staff-order.rows :rows="$order['payment']" /></div>
        </x-emails.customer-order.section>
    @endif

    <x-emails.customer-order.section title="Required team actions">
        <x-emails.staff-order.panel soft>
            @if ($paid)
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;">
                    @foreach ($order['actions'] as $title => $description)
                        <tr>
                            <td width="43" valign="top" style="padding:5px 0;"><span style="display:inline-block;width:19px;text-align:center;line-height:19px;background:#FFFFFF;border:1px solid #DCE5EF;border-radius:4px;font-size:12px;font-weight:700;">{{ $loop->iteration }}</span></td>
                            <td valign="top" style="padding:5px 0;"><strong>{{ $title }}</strong><div style="color:#41536C;">{{ $description }}</div></td>
                        </tr>
                    @endforeach
                </table>
            @else
                <x-emails.staff-order.rows :rows="$order['actions']" />
            @endif
        </x-emails.staff-order.panel>
    </x-emails.customer-order.section>
</x-emails.staff-order.frame>
