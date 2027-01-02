<?php

namespace App\ViewModels\Catalog;

use App\Support\PublicUrl;
use Illuminate\Support\Collection;

/**
 * Immutable storefront navigation item hydrated from an array-only cache payload.
 *
 * Keeping framework models out of persistent cache avoids unsafe object
 * unserialization and remains compatible with cache.serializable_classes=false.
 */
final class NavigationItem
{
    /**
     * @param  Collection<int, self>  $childrenRecursive
     * @param  list<array{heading: ?self, groups: Collection<int, self>}>|null  $selectedSportSections
     */
    public function __construct(
        public readonly string $label,
        public readonly string $link_type,
        public readonly ?string $category,
        public readonly ?string $icon_url,
        public readonly ?string $route_name,
        public readonly ?string $url,
        public readonly string $target,
        public readonly string $css_class,
        public readonly Collection $childrenRecursive,
        public readonly ?string $image_url = null,
        public readonly ?string $category_type = null,
        public readonly ?array $selectedSportSections = null,
    ) {
    }

    /**
     * @param  array{
     *     label?: mixed,
     *     link_type?: mixed,
     *     category_slug?: mixed,
     *     icon_url?: mixed,
     *     image_url?: mixed,
     *     category_type?: mixed,
     *     route_name?: mixed,
     *     url?: mixed,
     *     target?: mixed,
     *     css_class?: mixed,
     *     children?: mixed
     * }  $payload
     */
    public static function fromArray(array $payload): self
    {
        $children = is_array($payload['children'] ?? null)
            ? collect($payload['children'])
                ->filter(fn (mixed $child): bool => is_array($child))
                ->map(fn (array $child): self => self::fromArray($child))
                ->values()
            : collect();

        $linkType = in_array($payload['link_type'] ?? null, ['category', 'route', 'custom'], true)
            ? (string) $payload['link_type']
            : 'custom';

        $target = ($payload['target'] ?? '_self') === '_blank' ? '_blank' : '_self';

        return new self(
            label: trim((string) ($payload['label'] ?? '')),
            link_type: $linkType,
            category: filled($payload['category_slug'] ?? null) ? (string) $payload['category_slug'] : null,
            icon_url: filled($payload['icon_url'] ?? null) ? (string) $payload['icon_url'] : null,
            route_name: filled($payload['route_name'] ?? null) ? (string) $payload['route_name'] : null,
            url: filled($payload['url'] ?? null) ? (string) $payload['url'] : null,
            target: $target,
            css_class: trim((string) ($payload['css_class'] ?? '')),
            childrenRecursive: $children,
            image_url: PublicUrl::isAllowed($payload['image_url'] ?? null) ? (string) $payload['image_url'] : null,
            category_type: filled($payload['category_type'] ?? null) ? (string) $payload['category_type'] : null,
        );
    }

    /** Apply authored header-only captions after reading the shared navigation snapshot. */
    public function withHeaderCaption(array $settings): self
    {
        $caption = match (true) {
            $this->link_type === 'custom' && $this->url === route('categories.index', [], false).'#sports' => $settings['nav_sports_label'],
            $this->isHeaderDestination('sale.index') => $settings['nav_sale_label'],
            $this->isHeaderDestination('categories.index') => $settings['nav_index_label'],
            default => '',
        };
        return !filled($caption) || $caption === $this->label ? $this : new self(
            $caption, $this->link_type, $this->category, $this->icon_url, $this->route_name,
            $this->url, $this->target, $this->css_class, $this->childrenRecursive,
            $this->image_url, $this->category_type, $this->selectedSportSections,
        );
    }

    /** The synthetic category-index slot, or its explicitly labelled merchant equivalent. */
    public function isSportIndex(): bool
    {
        return in_array(str($this->label)->lower()->squish()->toString(), ['shop by sport', 'shop by sports'], true)
            || ($this->link_type === 'custom' && $this->url === route('categories.index', [], false).'#sports');
    }

    /**
     * Apply the requested collection order only inside Shop by Sport.
     * Keep all other visible roots in their existing relative order.
     *
     * @return Collection<int, self>
     */
    public function menuChildren(): Collection
    {
        if (! $this->isSportIndex() || $this->selectedSportSections !== null) {
            return $this->childrenRecursive;
        }

        return $this->childrenRecursive->sortBy(function (self $child): int {
            $slug = $child->category ?? str($child->label)->slug()->toString();

            return match ($slug) {
                'sports-uniforms' => 0,
                'fan-event-gear' => 1,
                default => 2,
            };
        })->values();
    }

    /** A collection such as Sports Uniforms owns families, which themselves own links. */
    public function hasCategoryFamilies(): bool
    {
        return $this->childrenRecursive->contains(fn (self $child): bool => $child->childrenRecursive->isNotEmpty());
    }

    /**
     * Preserve ordered roots and their links. A deep collection gets one card per
     * direct family (including leaf siblings); adjacent shallow roots stay ordinary cards.
     * This is only a projection of the already visibility-filtered navigation tree.
     *
     * @return array<int, array{heading: ?self, groups: Collection<int, self>}>
     */
    public function sportSections(): array
    {
        if ($this->selectedSportSections !== null) {
            return $this->selectedSportSections;
        }

        $sections = [];
        $shallow = collect();
        foreach ($this->menuChildren() as $root) {
            if (! $root->hasCategoryFamilies()) {
                $shallow->push($root);
                continue;
            }
            if ($shallow->isNotEmpty()) {
                $sections[] = ['heading' => null, 'groups' => $shallow];
                $shallow = collect();
            }
            $sections[] = ['heading' => $root, 'groups' => $root->childrenRecursive];
        }
        if ($shallow->isNotEmpty()) {
            $sections[] = ['heading' => null, 'groups' => $shallow];
        }

        return $sections;
    }

    /** Prefer this family's photo/icon; otherwise use only a visible descendant's photo. */
    public function sportCardMedia(): ?self
    {
        if (filled($this->image_url) || filled($this->icon_url)) {
            return $this;
        }

        return $this->firstVisiblePhoto();
    }

    private function firstVisiblePhoto(): ?self
    {
        foreach ($this->childrenRecursive as $child) {
            if (filled($child->image_url)) {
                return $child;
            }
        }
        foreach ($this->childrenRecursive as $child) {
            if (($photo = $child->firstVisiblePhoto()) !== null) {
                return $photo;
            }
        }

        return null;
    }

    public function isHeaderDestination(string $routeName): bool
    {
        if ($this->link_type === 'route') {
            return $this->route_name === $routeName;
        }

        // Only exact local direct-link aliases, not filtered URLs, external
        // pages or independently configured nested custom menus.
        return $this->link_type === 'custom'
            && $this->childrenRecursive->isEmpty()
            && in_array(rtrim(trim((string) $this->url), '/'), [
                rtrim(route($routeName, [], false), '/'), rtrim(route($routeName), '/'),
            ], true);
    }

    public function hasHeaderAccent(): bool
    {
        return $this->isHeaderDestination('sale.index') || $this->isHeaderDestination('quote.request');
    }

    /** Keep merchant classes except the old Bulk Quote color, which conflicts with the shared header accent. */
    public function desktopHeaderClasses(): string
    {
        if (! $this->hasHeaderAccent()) {
            return $this->css_class;
        }

        $classes = preg_split('/\s+/', $this->css_class, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_merge(array_diff($classes, ['text-brand-red']), ['nph-nav__accent']));
    }

    public function resolvedUrl(): string
    {
        if ($this->link_type === 'category' && filled($this->category)) {
            return route('categories.show', $this->category);
        }

        if ($this->link_type === 'route' && filled($this->route_name) && app('router')->has($this->route_name)) {
            return route($this->route_name);
        }

        return PublicUrl::isAllowed($this->url) ? (string) $this->url : '#';
    }
}
