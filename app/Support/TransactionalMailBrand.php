<?php

namespace App\Support;

use App\Data\EmailMessage;
use App\Models\EmailGlobalBranding;
use Illuminate\Support\Facades\Storage;

/**
 * Presentation-only helpers for email clients. No database migration and no
 * change to the normal storefront header logo are required.
 */
final class TransactionalMailBrand
{
    public static function headerLogoUrl(?EmailMessage $message = null): string
    {
        // A worker may outlive a branding edit in the web process. Read the
        // shared settings cache when rendering instead of its process-local copy.
        // Resolve the current published artwork at send time: replacing an
        // email-specific upload deletes its previous file, even for queued mail.
        $emailLogo = isset($message?->metadata['template_key'])
            ? EmailGlobalBranding::query()->where('is_published', true)->value('logo_path')
            : null;
        $logoUrl = self::uploadedLogoUrl($emailLogo)
            ?? self::uploadedLogoUrl(StorefrontBranding::logoPath(fresh: true))
            ?? 'images/checkout-wordmark.png';

        if (preg_match('#^https?://#i', $logoUrl)) {
            return $logoUrl;
        }

        // /media/... links work in browsers, but an email needs an absolute URL.
        // Use configured APP_URL, not a request-supplied Host header.
        return rtrim((string) config('app.url'), '/').'/'.ltrim($logoUrl, '/');
    }

    private static function uploadedLogoUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $path = PublicMedia::normalizePath($path);

        // Match the public media route's safe raster formats. Branding SVGs
        // may exist in older settings but are intentionally not served there.
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)
            || array_intersect(explode('/', $path), ['', '.', '..'])) {
            return null;
        }

        // Check only local upload files. Do not issue remote storage requests
        // or HTTP probes on the critical mail-send path.
        if (config('filesystems.disks.public.driver') === 'local') {
            $file = Storage::disk('public')->path($path);
            if (! is_file($file) || ! is_readable($file)) {
                return null;
            }
        }

        return PublicMedia::storedPathUrl($path);
    }

    public static function lockIconUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/images/email/password-changed-lock.png';
    }
}
