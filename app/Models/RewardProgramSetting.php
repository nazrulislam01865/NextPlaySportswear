<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'is_active', 'default_progress_target', 'default_reward_amount', 'referral_enabled', 'regional_amounts',
    'referral_friend_reward_amount', 'referral_referrer_reward_amount', 'referral_minimum_order', 'updated_by',
])]
class RewardProgramSetting extends Model
{
    /** Previous offers and balances could only be used in the US market. */
    public const LEGACY_CURRENCY = 'USD';
    public const AMOUNT_FIELDS = [
        'default_progress_target', 'default_reward_amount', 'referral_friend_reward_amount',
        'referral_referrer_reward_amount', 'referral_minimum_order',
    ];

    /** Null means not configured, not a free offer and not a converted USD amount. */
    public function forCurrency(string $currency): ?array
    {
        if ($currency === self::LEGACY_CURRENCY) {
            return $this->only(self::AMOUNT_FIELDS);
        }
        $amounts = $this->regional_amounts[$currency] ?? null;
        if (! is_array($amounts)) return null;
        foreach (self::AMOUNT_FIELDS as $field) {
            if (! isset($amounts[$field]) || ! is_numeric($amounts[$field]) || $amounts[$field] < 0) return null;
        }

        return $amounts['default_progress_target'] > 0 ? $amounts : null;
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'is_active' => true,
            'default_progress_target' => 100,
            'default_reward_amount' => 5,
            'referral_enabled' => true,
            'referral_friend_reward_amount' => 5,
            'referral_referrer_reward_amount' => 5,
            'referral_minimum_order' => 50,
        ]);
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'referral_enabled' => 'boolean',
            'regional_amounts' => 'array',
            'default_progress_target' => 'decimal:2',
            'default_reward_amount' => 'decimal:2',
            'referral_friend_reward_amount' => 'decimal:2',
            'referral_referrer_reward_amount' => 'decimal:2',
            'referral_minimum_order' => 'decimal:2',
        ];
    }
}
