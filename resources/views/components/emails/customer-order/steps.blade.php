@props(['steps'])
<x-emails.customer-order.section title="What happens next?">
    <x-emails.customer-order.panel soft padding="15px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;">
            @foreach ($steps as $title => $description)
                <tr>
                    <td width="43" valign="top" style="padding:5px 0;">
                        <span style="display:inline-block;width:19px;text-align:center;line-height:19px;background:#FFFFFF;border:1px solid {{ config('transactional_email.design.divider') }};border-radius:4px;font-size:12px;font-weight:700;">{{ $loop->iteration }}</span>
                    </td>
                    <td valign="top" style="padding:5px 0;">
                        <strong>{{ $title }}</strong>
                        <div style="color:#41536C;">{{ $description }}</div>
                    </td>
                </tr>
            @endforeach
        </table>
    </x-emails.customer-order.panel>
</x-emails.customer-order.section>
