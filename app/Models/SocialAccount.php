<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maps one external sign-in identity to one local customer. OAuth tokens and
 * provider profile data are deliberately not stored.
 */
#[Fillable(['user_id', 'provider', 'provider_user_id'])]
#[Hidden(['provider_user_id'])]
class SocialAccount extends Model
{
    public const PROVIDER_GOOGLE = 'google';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
