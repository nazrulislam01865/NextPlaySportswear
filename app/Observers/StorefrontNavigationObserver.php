<?php

namespace App\Observers;

use App\Models\Category;
use App\Services\Catalog\NavigationService;
use Illuminate\Database\Eloquent\Model;

final class StorefrontNavigationObserver
{
    public function created(Model $model): void
    {
        $this->invalidate();
    }

    public function updated(Model $model): void
    {
        if (! $model instanceof Category || $model->wasChanged([
            'parent_id', 'name', 'slug', 'menu_label', 'category_type', 'sort_order', 'published_at',
            'status', 'is_active', 'is_visible_in_catalog', 'is_visible_in_menu', 'deleted_at',
            'icon_path', 'icon_url', 'thumbnail_path', 'thumbnail_url', 'image_path', 'image_url',
            'banner_path', 'banner_url',
        ])) {
            $this->invalidate();
        }
    }

    public function deleted(Model $model): void
    {
        $this->invalidate();
    }

    public function restored(Model $model): void
    {
        $this->invalidate();
    }

    private function invalidate(): void
    {
        app(NavigationService::class)->flushCache();
    }
}
