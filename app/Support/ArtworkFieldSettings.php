<?php

namespace App\Support;

/** Definition settings shared by the admin editor and future order-line field renderer. */
final class ArtworkFieldSettings
{
    public const SECTION_TITLE = 'Artwork & Design Instructions';
    public const MAX_FILES = 12;
    public const MAX_REFERENCE_FILES = 15;
    public const MAX_FILE_SIZE_MB = 25;
    public const IMAGE_TYPES = ['png', 'jpg', 'jpeg', 'webp'];
    public const FILE_TYPES = ['pdf', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'doc', 'docx', 'txt', 'csv'];
    public const WIDTHS = ['half' => 'Half width', 'full' => 'Full width'];

    public static function forProduct(\App\Models\Product $product): ?array
    {
        $templates = $product->relationLoaded('artworkTemplates') ? $product->artworkTemplates : collect();
        if ($templates->isEmpty() && $product->relationLoaded('artworkTemplate') && $product->artworkTemplate) $templates = collect([$product->artworkTemplate]);
        $templates = $templates->filter(fn ($template) => $template->artwork_usable)->values();
        if ($templates->isEmpty()) return null;
        $multi = $templates->count() > 1;
        $fields = $templates->flatMap(function ($template) use ($multi) {
            return collect($template->artwork_fields)->filter(fn ($field) => is_array($field) && ($field['enabled'] ?? true))
                ->map(function (array $field) use ($template, $multi) {
                    $field['template_id'] = (int) $template->id;
                    $field['source_key'] = $field['key'];
                    if ($multi) $field['key'] = 't'.$template->id.'__'.$field['key'];
                    return $field;
                });
        })->values()->all();
        return ['id' => (int) $templates->first()->id, 'name' => $templates->pluck('name')->implode(' / '),
            'template_ids' => $templates->pluck('id')->map(fn ($id)=>(int)$id)->all(), 'fields' => $fields];
    }

    /** Preserve configured display order, pairing consecutive half-width fields even across group headings. */
    public static function layoutRows(array $fields): array
    {
        $rows = [];
        $pending = [];
        $lastGroup = null;
        foreach ($fields as $field) {
            $group = (string) ($field['group_label'] ?? '');
            $identity = [(int) ($field['template_id'] ?? 0), $group];
            $cell = ['field' => $field, 'heading' => $identity !== $lastGroup ? $group : ''];
            $lastGroup = $identity;
            if (($field['width'] ?? 'full') !== 'half') {
                if ($pending) $rows[] = $pending;
                $pending = [];
                $rows[] = [$cell];
                continue;
            }
            $pending[] = $cell;
            if (count($pending) === 2) { $rows[] = $pending; $pending = []; }
        }
        if ($pending) $rows[] = $pending;
        return $rows;
    }

    public static function matchesFile(array $template, array $field, array $file): bool
    {
        return (int) ($file['artwork_template_id'] ?? 0) === (int) ($field['template_id'] ?? $template['id'])
            && ($file['artwork_field_key'] ?? null) === ($field['source_key'] ?? $field['key']);
    }

    /** Look up an order-line snapshot by source identity, including the legacy single-template shape. */
    public static function savedValue(array $template, array $field, array $snapshot): mixed
    {
        foreach ($snapshot['fields'] ?? [] as $key => $saved) {
            if (!is_array($saved)) continue;
            if ((int) ($saved['template_id'] ?? $snapshot['template_id'] ?? 0) === (int) ($field['template_id'] ?? $template['id'])
                && ($saved['source_key'] ?? $key) === ($field['source_key'] ?? $field['key'])) return $saved['value'] ?? null;
        }
        return null;
    }

    /** Null is invalid; the empty string is a valid optional response. */
    public static function normalizeValue(array $field, mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) return null;
        $value = trim((string) $value);
        if ($value === '') return '';
        if ($field['type'] === 'color') {
            $value = strtoupper($value);
            return collect($field['color_options'] ?? [])->contains(fn ($color) => strtoupper((string) ($color['hex'] ?? '')) === $value) ? $value : null;
        }
        if (!in_array($field['type'], ['text', 'number', 'textarea'], true) || mb_strlen($value) > (int) ($field['max_length'] ?? 250)) return null;
        if ($field['type'] === 'number' && !preg_match('/^\d+$/D', $value)) return null;
        return $value;
    }

    public static function snapshot(array $template, array $values, array $files): array
    {
        $result = [];
        foreach ($template['fields'] ?? [] as $field) {
            $key = $field['key'];
            $value = in_array($field['type'], ['image', 'file'], true)
                ? array_values(array_map(fn ($file) => $file['original_name'], array_filter($files, fn ($file) => self::matchesFile($template, $field, $file))))
                : self::normalizeValue($field, $values[$key] ?? '');
            $result[$key] = ['label' => $field['label'], 'type' => $field['type'], 'value' => $value ?? '', 'template_id' => (int) ($field['template_id'] ?? $template['id']), 'source_key' => $field['source_key'] ?? $key];
        }
        return ['template_id' => (int) $template['id'], 'template_name' => $template['name'], 'fields' => $result];
    }

    public static function typesFor(string $type): array
    {
        return $type === 'image' ? self::IMAGE_TYPES : self::FILE_TYPES;
    }

    public static function defaultsFor(string $type): array
    {
        return [
            'accepted_types' => $type === 'image' ? self::IMAGE_TYPES : ['pdf', 'svg', 'png', 'jpg', 'jpeg', 'webp'],
            'max_file_size_mb' => $type === 'image' ? 5 : 10,
            'max_files' => 1,
        ];
    }

    public static function editorOptions(): array
    {
        return [
            'types' => ['image' => self::IMAGE_TYPES, 'file' => self::FILE_TYPES],
            'defaults' => ['image' => self::defaultsFor('image'), 'file' => self::defaultsFor('file')],
            'widths' => self::WIDTHS,
            'maxFiles' => self::MAX_FILES,
            'maxSizeMb' => self::MAX_FILE_SIZE_MB,
        ];
    }
}
