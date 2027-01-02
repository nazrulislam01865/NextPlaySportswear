<?php

namespace App\Observers;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Services\Catalog\NavigationService;
use App\Support\HomepageSectionRegistry;
use Illuminate\Database\Eloquent\Model;

final class StorefrontNavigationObserver
{
    public function created(Model $model): void
    {
        $this->invalidate($model);
    }

    public function updated(Model $model): void
    {
        if ($model instanceof HomepageSection && ! $model->wasChanged(['key', 'items', 'settings', 'is_active'])) {
            return;
        }
        if (! $model instanceof Category || $model->wasChanged([
            'parent_id', 'name', 'slug', 'menu_label', 'category_type', 'sort_order', 'published_at',
            'status', 'is_active', 'is_visible_in_catalog', 'is_visible_in_menu', 'deleted_at',
            'icon_path', 'icon_url', 'thumbnail_path', 'thumbnail_url', 'image_path', 'image_url',
            'banner_path', 'banner_url',
        ])) {
            $this->invalidate($model);
        }
    }

    public function deleted(Model $model): void
    {
        $this->invalidate($model);
    }

    public function restored(Model $model): void
    {
        $this->invalidate($model);
    }

    private function invalidate(Model $model): void
    {
        if ($model instanceof HomepageSection && ! array_intersect(
            [$model->key, $model->getOriginal('key')],
            [HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS, 'shop_by_sport'],
        )) {
            return;
        }

        app(NavigationService::class)->flushCache();
    }
}
