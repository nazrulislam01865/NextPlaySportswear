@props(['name' => null, 'value' => ''])
<textarea {{ $attributes->class(['admin-textarea', 'np-tags-textarea'])->merge(['rows' => 3, 'placeholder' => 'Add tags separated by commas']) }} @if($name) name="{{ $name }}" @endif>{{ $value }}</textarea>
<small class="np-field-help">Separate multiple tags with commas. The field wraps to new lines automatically.</small>
