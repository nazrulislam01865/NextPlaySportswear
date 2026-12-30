<x-emails.staff-order.panel warning>
    @foreach ($order['checks'] as $label => $value)
        <p style="margin:{{ $loop->first ? '0' : '6px 0 0' }};color:#41536C;"><strong style="color:#11243C;">{{ $label }}</strong> — {{ $value }}</p>
    @endforeach
    @unless ($paid)
        @include('emails.admin.order-lifecycle.forward-notice')
    @endunless
</x-emails.staff-order.panel>
