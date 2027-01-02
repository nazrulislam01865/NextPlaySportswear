<div class="grid gap-4 p-5 sm:grid-cols-2">
    @foreach($section['fields'] as $key => $field)
        @php($current = session()->getOldInput('section') === ($scope ?? null) ? old($key, $settings[$key] ?? $field['default']) : ($settings[$key] ?? $field['default']))
        <div>
            @if($field['type'] === 'toggle')
                <input type="hidden" name="{{ $key }}" value="0">
                <label class="inline-flex items-center gap-2 text-sm font-semibold text-brand-ink">
                    <input type="checkbox" name="{{ $key }}" value="1" @checked($current) @disabled(! $canManage)>
                    {{ $field['label'] }}
                </label>
            @else
                <label class="admin-label" for="chrome-{{ $key }}">{{ $field['label'] }}</label>
                <input id="chrome-{{ $key }}" class="admin-input" name="{{ $key }}" value="{{ $current }}"
                    type="{{ $field['type'] === 'integer' ? 'number' : ($field['type'] === 'tel' ? 'tel' : 'text') }}"
                    @if($field['type'] === 'url') inputmode="url" @endif
                    @required(in_array('required', $field['rules'], true)) @disabled(! $canManage)>
            @endif
            @error($key)<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
