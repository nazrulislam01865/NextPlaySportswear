@props(['fields' => []])
@php($visibleFields = collect($fields)->filter(fn ($field) => is_array($field) && filled($field['value'] ?? null) && !in_array($field['type'] ?? '', ['image', 'file'], true)))
@if($visibleFields->isNotEmpty())
    <dl class="mt-3 grid gap-2 text-sm">
        @foreach($visibleFields as $field)
            <div class="min-w-0 break-words"><dt class="font-bold">{{ $field['label'] }}</dt><dd class="whitespace-pre-wrap">{{ $field['value'] }}</dd></div>
        @endforeach
    </dl>
@endif
