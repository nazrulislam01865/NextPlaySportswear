<?php

namespace App\Support;

use App\Models\CountryCallingCode;
use Illuminate\Support\Collection;

/** Length rules only: we do not claim a number is assigned or reachable. */
final class PhoneNumberPlan
{
    public static function metadata(string $iso): ?array
    {
        static $plans;
        $plans ??= json_decode(file_get_contents(resource_path('data/phone/plans.json')), true, 512, JSON_THROW_ON_ERROR)['countries'];
        return $plans[strtoupper($iso)] ?? null;
    }

    public static function lengths(string $iso, string $dial): array
    {
        $plan = self::metadata($iso);
        if (! $plan) return [];
        $base = $plan['dial'];
        // Existing territory records can include a documented area prefix (e.g. +1268).
        if ($base !== $dial && (! str_starts_with($dial, $base) || (CountryCatalog::find($iso)['dial'] ?? null) !== $dial)) return [];
        $offset = strlen($dial) - strlen($base);
        return array_values(array_filter(array_map(fn (int $n) => $n - $offset, $plan['lengths']), fn (int $n) => $n > 0));
    }

    public static function active(): Collection
    {
        // Request scoped: admins' changes take effect on the next render/POST.
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, CountryCallingCode::query()->active()->ordered()->get(['id','iso_code','country_name','dial_code'])
                ->filter(fn ($c) => self::lengths($c->iso_code, $c->dial_code) !== [])->keyBy('id'));
        }
        return $attributes->get(self::class);
    }

    public static function selected(mixed $id): ?CountryCallingCode
    {
        return (is_int($id) || (is_string($id) && ctype_digit($id))) ? self::active()->get($id) : null;
    }

    public static function accepts(CountryCallingCode $code, mixed $digits): bool
    {
        return is_string($digits) && preg_match('/\A[0-9]+\z/D', $digits)
            && in_array(strlen($digits), self::lengths($code->iso_code, $code->dial_code), true);
    }

    /** Older callers post a single formatted international value. Check it too. */
    public static function acceptsInternational(string $value, ?CountryCallingCode $country = null): bool
    {
        if (! preg_match('/\A\+[0-9][0-9 ().-]*\z/D', $value)) return false;
        $full = '+'.preg_replace('/[^0-9]/', '', $value);
        foreach ($country ? [$country] : self::active() as $code) {
            if (str_starts_with($full, $code->dial_code) && self::accepts($code, substr($full, strlen($code->dial_code)))) return true;
        }
        return false;
    }

    /** Only the submitted active choice and national digits determine the saved value. */
    public static function joinFields(array $data, ?string $stored = null): mixed
    {
        if (! array_key_exists('phone_national', $data) && ! array_key_exists('phone_country_code_id', $data)) return $data['phone'] ?? null;
        $national = $data['phone_national'] ?? null;
        $id = $data['phone_country_code_id'] ?? null;
        if ($stored !== null && $id === 'keep' && is_string($national)
            && $national === preg_replace('/[^0-9]/', '', $stored)) return $stored;
        if ($national === null || $national === '') return null;
        $code = self::selected($data['phone_country_code_id'] ?? null);
        if ($code && $stored !== null && str_starts_with($stored, '+') && is_string($national)
            && self::accepts($code, $national)
            && '+'.preg_replace('/[^0-9]/', '', $stored) === $code->dial_code.$national) return $stored;
        // Preserve invalid strings for the validator and error redisplay; don't silently clean them.
        return ($code?->dial_code ?? '').' '.(is_string($national) ? $national : '?');
    }
}
