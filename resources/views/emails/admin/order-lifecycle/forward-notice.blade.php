@foreach (['note', 'attachment_notice', 'forward_context'] as $line)
    @if (filled($order[$line] ?? null))
        <p style="margin:8px 0 0;color:#41536C;">{{ $order[$line] }}</p>
    @endif
@endforeach
