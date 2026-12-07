<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PersonalizationTemplate extends Model
{
    protected $fillable = [
        'category_id', 'name', 'section_title', 'description', 'shared_entry_label',
        'shared_entry_enabled', 'is_active', 'is_published', 'fields', 'artwork_fields',
    ];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'artwork_fields' => 'array',
            'shared_entry_enabled' => 'boolean',
            'is_active' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_personalization_template');
    }

    public function artworkProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_artwork_template');
    }

    public function getArtworkUsableAttribute(): bool
    {
        return $this->is_active && $this->is_published && collect($this->artwork_fields)->contains(fn ($field) => ($field['enabled'] ?? true));
    }

    public const FIELD_TYPES = [
        'text' => 'Text', 'number' => 'Number', 'textarea' => 'Multiline text',
        'color' => 'Selectable colors', 'image' => 'Image upload', 'file' => 'File upload',
    ];

    public const FIELD_GROUPS = [
        'individual' => ['column' => 'fields', 'label' => 'Individual Item Personalisation Fields'],
        'artwork' => ['column' => 'artwork_fields', 'label' => 'Artwork & Design Fields'],
    ];

    public function fieldDefinitions(string $group): array
    {
        return (array) $this->getAttribute(self::FIELD_GROUPS[$group]['column']);
    }

    public function getUsableAttribute(): bool
    {
        return $this->is_published && $this->is_active && collect($this->fields)->contains(fn ($field) => ($field['enabled'] ?? true));
    }
}
