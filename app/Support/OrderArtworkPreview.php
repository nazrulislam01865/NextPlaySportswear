<?php

namespace App\Support;

/**
 * Inline-preview policy for customer-uploaded order artwork.
 *
 * Previews are deliberately narrower than the accepted upload formats: only
 * raster images whose *actual* stored content is PNG, JPEG or WebP may be
 * rendered inline. SVG, PDF, HTML and unknown types are always offered as a
 * download only.
 */
final class OrderArtworkPreview
{
    /** @var array<int, string> */
    public const PREVIEWABLE_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    /** @var array<int, string> */
    private const PREVIEWABLE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'jpe', 'webp'];

    /**
     * Whether the view should attempt a thumbnail. This is only a hint from
     * stored metadata; the preview endpoint re-verifies the real content.
     *
     * @param  array<string, mixed>  $file
     */
    public static function isCandidate(array $file): bool
    {
        $mime = strtolower(trim((string) ($file['mime_type'] ?? '')));
        if (in_array($mime, self::PREVIEWABLE_MIME_TYPES, true)) {
            return true;
        }

        $extension = strtolower(pathinfo((string) ($file['original_name'] ?? ''), PATHINFO_EXTENSION));

        return in_array($mime, ['', 'application/octet-stream'], true)
            && in_array($extension, self::PREVIEWABLE_EXTENSIONS, true);
    }

    public static function underPrefix(string $path, string $prefix): bool
    {
        return str_starts_with($path, $prefix)
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\')
            && ! preg_match('/[[:cntrl:]]/', $path);
    }

    public static function allowsDetectedMime(?string $mime): bool
    {
        return in_array(strtolower((string) $mime), self::PREVIEWABLE_MIME_TYPES, true);
    }

    /** Short, user-facing file type label, e.g. "PDF" or "SVG". */
    public static function typeLabel(array $file): string
    {
        $extension = strtoupper(pathinfo((string) ($file['original_name'] ?? ''), PATHINFO_EXTENSION));

        return $extension !== '' && strlen($extension) <= 5 ? $extension : 'FILE';
    }
}
