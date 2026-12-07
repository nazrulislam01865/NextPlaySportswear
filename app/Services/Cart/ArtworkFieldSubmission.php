<?php

namespace App\Services\Cart;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Validate template-scoped files before the existing private artwork pipeline stores them. */
final class ArtworkFieldSubmission
{
    public static function prepare(Request $request, array $product, array $configuration, Collection $retained): Collection
    {
        $template = $product['artwork_template'] ?? null;
        $incoming = (array) $request->file('shared_artwork_files', []);
        $active = $template && ($configuration['artwork_mode'] ?? 'upload') !== 'help';
        $fields = collect($active ? $template['fields'] : [])->keyBy('key');
        $values = (array) ($configuration['shared_artwork_values'] ?? []);
        $uploads = collect();
        foreach ($incoming as $key => $files) {
            $field = $fields->get($key);
            if (!$field || !in_array($field['type'], ['image', 'file'], true) || !is_array($files)) {
                throw ValidationException::withMessages(['shared_artwork_files' => 'An upload does not match an enabled artwork field.']);
            }
            $valid = Validator::make(['files' => $files], [
                'files' => ['array', 'max:'.(int) $field['max_files']],
                'files.*' => ['required', 'file', 'mimes:'.implode(',', $field['accepted_types']), 'max:'.((int) $field['max_file_size_mb'] * 1024)],
            ]);
            if ($valid->fails()) throw ValidationException::withMessages(['shared_artwork_files.'.$key => $field['label'].': choose supported files within the configured limit.']);
            foreach ($files as $file) {
                if (!in_array(strtolower($file->getClientOriginalExtension()), $field['accepted_types'], true)) {
                    throw ValidationException::withMessages(['shared_artwork_files.'.$key => $field['label'].': unsupported file extension.']);
                }
                $uploads->push([$file, 'artwork', ['artwork_template_id' => (int) ($field['template_id'] ?? $template['id']), 'artwork_field_key' => (string) ($field['source_key'] ?? $key), 'artwork_field_label' => $field['label']]]);
            }
        }
        foreach ($fields as $key => $field) {
            $errorKey = 'shared_artwork_values.'.$key;
            if (in_array($field['type'], ['image', 'file'], true)) {
                $old = $retained->filter(fn ($file) => \App\Support\ArtworkFieldSettings::matchesFile($template, $field, $file));
                foreach ($old as $file) {
                    if (!Storage::disk('local')->exists($file['path']) || !in_array(strtolower(pathinfo($file['original_name'], PATHINFO_EXTENSION)), $field['accepted_types'], true) || $file['size'] > $field['max_file_size_mb'] * 1024 * 1024) {
                        throw ValidationException::withMessages([$errorKey => 'Remove or replace the saved file for '.$field['label'].'.']);
                    }
                }
                $count = $old->count() + count($incoming[$key] ?? []);
                if ($count > $field['max_files'] || (($field['required'] ?? false) && !$count)) {
                    throw ValidationException::withMessages([$errorKey => 'Choose '.(($field['required'] ?? false) ? 'at least one and ' : '').'up to '.$field['max_files'].' file(s) for '.$field['label'].'.']);
                }
                continue;
            }
            $value = $values[$key] ?? '';
            $normalized = \App\Support\ArtworkFieldSettings::normalizeValue($field, $value);
            if ($normalized === null || (($field['required'] ?? false) && $normalized === '')) {
                throw ValidationException::withMessages([$errorKey => 'Enter a valid value for '.$field['label'].'.']);
            }
        }
        return $uploads;
    }
}
