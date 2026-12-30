@props(['label', 'tone' => 'pending'])
<span style="display:inline-block;padding:2px 8px;border:1px solid {{ $tone === 'paid' ? '#C8E7D4' : '#F1D7AB' }};border-radius:4px;background:{{ $tone === 'paid' ? '#E8F5EC' : '#FFF3DF' }};color:{{ $tone === 'paid' ? '#17623E' : '#805014' }};font-size:12px;line-height:1.35;font-weight:700;">{{ $label }}</span>
