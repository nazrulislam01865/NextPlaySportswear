<?php

namespace App\Models;

use App\Services\Storefront\ProductCatalogInvalidation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    /** Transient read model marker; never persisted. */
    public ?string $marketProjectionCurrency = null;
    public bool $marketProjectionHasDetails = false;

    protected $fillable = [
        'category_id', 'subcategory_id', 'name', 'slug', 'sku', 'status', 'product_type', 'gender_id', 'product_profile', 'brand',
        'badge_label', 'badge_color', 'short_description', 'description_html', 'detail_information_html',
        'customization_artwork_html', 'fulfillment_html', 'features', 'feature_icons', 'feature_storefront',
        'specifications', 'base_price', 'compare_at_price', 'cost_price', 'currency',
        'rating_average', 'reviews_count', 'recent_viewers_count', 'favorites_count', 'recent_orders_count',
        'minimum_quantity', 'maximum_quantity', 'is_featured', 'is_customizable', 'is_active',
        'track_inventory', 'stock_quantity', 'low_stock_threshold', 'allow_backorder', 'weight',
        'dimensions', 'shipping_class', 'production_methods_enabled', 'shipping_methods_enabled', 'jersey_roster_enabled',
        'jersey_roster_optional', 'jersey_roster_title', 'jersey_roster_fields', 'personalization_template_id', 'artwork_template_id',
        'sample_available', 'sample_charge',
        'artwork_upload_enabled', 'artwork_upload_required', 'artwork_upload_title',
        'artwork_upload_description', 'artwork_upload_max_files', 'artwork_upload_max_file_size_mb',
        'artwork_upload_accepted_types', 'existing_design_enabled', 'existing_designs', 'storefront_ui_settings', 'tax_class', 'tags',
        'price_table_headers', 'price_table_rows', 'size_price_tables', 'main_price_scope',
        'price_table_highlight_column', 'price_table_note', 'production_table_headers', 'production_table_rows', 'meta_title', 'meta_description',
        'meta_keywords', 'canonical_url', 'og_title', 'og_description', 'og_image_url',
        'robots_index', 'robots_follow', 'schema_json', 'sort_order', 'published_at',
        'created_by', 'updated_by', 'last_update_summary',
    ];

    protected static function booted(): void
    {
        static::created(static fn () => ProductCatalogInvalidation::afterCommit(categoryTree: true));
        static::updated(static function (Product $product): void {
            // Publication/lifecycle and assignment changes can also alter the
            // cached category tree's product counts. Price-only and stock-only
            // edits do not need to advance that separate generation.
            $categoryAffected = $product->wasChanged([
                'status', 'is_active', 'published_at', 'deleted_at', 'category_id', 'subcategory_id',
            ]);

            // Price and inventory writes can come from services, not just the admin form.
            if ($categoryAffected || $product->wasChanged([
                'currency', 'market_default_currency',
                'base_price', 'compare_at_price', 'minimum_quantity', 'maximum_quantity',
                'price_table_headers', 'price_table_rows', 'price_table_highlight_column',
                'price_table_note', 'size_price_tables', 'main_price_scope',
                'sample_available', 'sample_charge', 'track_inventory', 'stock_quantity',
                'low_stock_threshold', 'allow_backorder',
            ])) {
                ProductCatalogInvalidation::afterCommit(categoryTree: $categoryAffected);
            }
        });
        static::deleted(static fn () => ProductCatalogInvalidation::afterCommit(categoryTree: true));
        // SoftDeletes::restore saves the changed deleted_at and therefore
        // reaches the updated hook above without issuing a second notification.
    }

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'feature_icons' => 'array',
            'feature_storefront' => 'array',
            'specifications' => 'array',
            'dimensions' => 'array',
            'tags' => 'array',
            'price_table_headers' => 'array',
            'price_table_rows' => 'array',
            'size_price_tables' => 'array',
            'main_price_scope' => 'array',
            'production_table_headers' => 'array',
            'production_table_rows' => 'array',
            'schema_json' => 'array',
            'jersey_roster_fields' => 'array',
            'storefront_ui_settings' => 'array',
            'base_price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'rating_average' => 'decimal:2',
            'reviews_count' => 'integer',
            'recent_viewers_count' => 'integer',
            'favorites_count' => 'integer',
            'recent_orders_count' => 'integer',
            'weight' => 'decimal:3',
            'is_featured' => 'boolean',
            'is_customizable' => 'boolean',
            'is_active' => 'boolean',
            'track_inventory' => 'boolean',
            'allow_backorder' => 'boolean',
            'production_methods_enabled' => 'boolean',
            'shipping_methods_enabled' => 'boolean',
            'jersey_roster_enabled' => 'boolean',
            'jersey_roster_optional' => 'boolean',
            'sample_available' => 'boolean',
            'sample_charge' => 'decimal:2',
            'artwork_upload_enabled' => 'boolean',
            'existing_designs' => 'array',
            'existing_design_enabled' => 'boolean',
            'artwork_upload_required' => 'boolean',
            'artwork_upload_max_files' => 'integer',
            'artwork_upload_max_file_size_mb' => 'integer',
            'robots_index' => 'boolean',
            'robots_follow' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where('is_active', true)
            ->where(function (Builder $builder): void {
                $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function personalizationTemplate(): BelongsTo
    {
        return $this->belongsTo(PersonalizationTemplate::class, 'personalization_template_id');
    }

    public function artworkTemplate(): BelongsTo
    {
        return $this->belongsTo(PersonalizationTemplate::class, 'artwork_template_id');
    }

    public function artworkTemplates(): BelongsToMany
    {
        return $this->belongsToMany(PersonalizationTemplate::class, 'product_artwork_template')
            ->withPivot('sort_order')->orderByPivot('sort_order')->orderBy('personalization_templates.id');
    }

    public function personalizationTemplates(): BelongsToMany
    {
        return $this->belongsToMany(PersonalizationTemplate::class, 'product_personalization_template')
            ->withPivot('sort_order')->orderByPivot('sort_order')->orderBy('personalization_templates.id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(Gender::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)
            ->withPivot(['is_primary', 'is_featured', 'sort_order'])
            ->withTimestamps()
            ->orderBy('category_product.sort_order');
    }

    public function primaryCategory(): BelongsToMany
    {
        return $this->categories()->wherePivot('is_primary', true);
    }

    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(
            CatalogAttributeValue::class,
            'attribute_value_product',
            'product_id',
            'attribute_value_id'
        )->withPivot('sort_order')->with('attribute');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(ProductWishlist::class);
    }

    /** Fingerprint the saved gallery so a stale edit form cannot remove newer images. */
    public function imageGalleryRevision(): string
    {
        $images = $this->relationLoaded('images') ? $this->images : $this->images()->get();
        $rows = $images->sortBy('id')->values()->map(static fn ($image): array => [
            (int) $image->id,
            (string) ($image->path ?? ''),
            (string) ($image->url ?? ''),
            (int) ($image->media_library_image_id ?? 0),
            (int) ($image->sort_order ?? 0),
            (int) (bool) $image->is_primary,
        ])->all();

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function optionGroups(): HasMany
    {
        return $this->hasMany(ProductOptionGroup::class)->orderBy('sort_order');
    }

    public function sizeGroups(): HasMany
    {
        return $this->hasMany(ProductSizeGroup::class)->orderBy('sort_order');
    }

    public function marketPrices(): HasMany
    {
        return $this->hasMany(ProductMarketPrice::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('minimum_quantity');
    }

    public function fabricPriceTables(): HasMany
    {
        return $this->hasMany(ProductFabricPriceTable::class)->orderBy('sort_order')->orderBy('fabric_label');
    }

    public function artworkPreferences(): BelongsToMany
    {
        return $this->belongsToMany(ArtworkPreference::class, 'artwork_preference_product');
    }

    public function artworkMethods(): HasMany
    {
        return $this->hasMany(ProductArtworkMethod::class)->orderBy('sort_order');
    }

    public function productionSpeeds(): HasMany
    {
        return $this->hasMany(ProductProductionSpeed::class)->orderBy('sort_order');
    }

    /**
     * Return the names of active production methods without creating an N+1
     * query when the productionSpeeds relation has already been eager loaded.
     *
     * @return Collection<int, string>
     */
    public function activeProductionMethodNames(): Collection
    {
        $names = $this->relationLoaded('productionSpeeds')
            ? $this->productionSpeeds->where('is_active', true)->pluck('name')
            : $this->productionSpeeds()->where('is_active', true)->pluck('name');

        return $names
            ->map(static fn ($name): string => trim((string) $name))
            ->filter(static fn (string $name): bool => $name !== '')
            ->unique()
            ->values();
    }

    public function shippingMethods(): HasMany
    {
        return $this->hasMany(ProductShippingMethod::class)->orderBy('sort_order');
    }

    public function faqs(): BelongsToMany
    {
        return $this->belongsToMany(Faq::class)
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderBy('faqs.sort_order')
            ->orderBy('faqs.question');
    }

    public function primaryImageUrl(): string
    {
        $image = $this->images->firstWhere('is_primary', true) ?? $this->images->first();

        if (! $image) {
            return asset('images/product-placeholder.svg');
        }

        return $image->publicUrl();
    }
}
