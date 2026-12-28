@props(['url', 'label', 'fluid' => false])

<table role="presentation" cellpadding="0" cellspacing="0" border="0" @if($fluid) width="100%" @endif style="border-collapse:separate;margin:0;{{ $fluid ? 'width:100%;table-layout:fixed;' : '' }}">
    <tr>
        <td align="center" bgcolor="{{ config('transactional_email.design.orange') }}" style="background-color:{{ config('transactional_email.design.orange') }};background-image:linear-gradient(90deg,#D85A36,{{ config('transactional_email.design.orange') }});border-radius:9px;">
            <a href="{{ $url }}" @if($fluid) rel="noreferrer noopener" @endif style="display:block;padding:19px 47px;{{ $fluid ? 'box-sizing:border-box;min-width:0;max-width:100%;' : 'min-width:176px;' }}text-align:center;background-color:{{ config('transactional_email.design.orange') }};border-radius:9px;color:#ffffff;font-family:{{ config('transactional_email.design.font') }};font-size:20px;line-height:1.3;font-weight:700;text-decoration:none !important;{{ $fluid ? 'white-space:normal;word-wrap:break-word;overflow-wrap:anywhere;' : 'white-space:nowrap;' }}">{{ $label }}</a>
        </td>
    </tr>
</table>
