<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HomepageSectionRequest;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Services\Catalog\HomepageSectionMediaService;
use App\Services\Storefront\HomepageSectionService;
use App\Support\HomepageSectionRegistry;
use App\Support\StorefrontDisplaySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class HomepageSectionController extends Controller
{
    public function __construct(
        private readonly HomepageSectionMediaService $media,
        private readonly HomepageSectionService $sections,
    ) {
    }

    public function index(): View
    {
        HomepageSectionRegistry::ensureRows(auth('admin')->id());

        $sections = HomepageSection::query()
            ->whereIn('key', array_keys(HomepageSectionRegistry::STUDIO_SLOTS))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (HomepageSection $section): array => HomepageSectionRegistry::mergeForView((string) $section->key, $section));

        $sections = $sections->map(function (array $section): array {
            $slot = HomepageSectionRegistry::STUDIO_SLOTS[$section['key']];
            $section['studio_order'] = $slot;
            $section['studio_slot'] = $slot === 0 ? 'Banner' : ($slot === 3 && $section['key'] !== 'product_gallery' ? 'Tab' : 'Body '.$slot);
            return $section;
        })->sortBy(fn ($section) => $section['studio_order'] * 100 + ($section['key'] === 'product_gallery' ? 0 : 1))->values();
        return view('admin.homepage-sections.index', ['sections' => $sections]);
    }

    public function edit(string $key): View
    {
        $homepageSection = $this->sectionForKey($key);
        $definition = HomepageSectionRegistry::definition((string) $homepageSection->key);

        abort_unless($definition !== null, 404);

        $viewSection = HomepageSectionRegistry::mergeForView(
            (string) $homepageSection->key, $homepageSection
        );

        $savedIds = collect($homepageSection->items ?? [])
            ->concat($viewSection['items'] ?? [])
            ->concat((array) old('items', []))
            ->pluck('category_id')
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return view('admin.homepage-sections.edit', [
            'section' => $homepageSection,
            'definition' => $definition,
            'viewSection' => $viewSection,
            'categoryOptions' => in_array('category_id', $definition['item_fields'] ?? [], true)
                ? $this->categoryOptions($savedIds)
                : [],
        ]);
    }

    public function update(HomepageSectionRequest $request, string $key): RedirectResponse
    {
        DB::transaction(function () use ($request, $key): void {
            $homepageSection = $this->sectionForKey($key, true);
            $existingItems = is_array($homepageSection->items) ? $homepageSection->items : [];
            $existingSettings = is_array($homepageSection->settings) ? $homepageSection->settings : [];
            $payload = $request->payload();
            $payload['updated_by'] = $request->user()->id;

            if ((string) $homepageSection->key === 'process' && array_key_exists('items', $payload)) {
                $payload['items'] = $this->media->preserveItemMedia(
                    (string) $homepageSection->key,
                    $existingItems,
                    is_array($payload['items'] ?? null) ? $payload['items'] : [],
                );
            }

            if (!in_array($homepageSection->key, ['hero', 'slider', 'testimonials'], true)) {
                $explicit = array_intersect(['title','description','primary_label','primary_url','secondary_label','secondary_url'], array_keys($payload));
                if ($homepageSection->key === 'faq') {
                    $explicit = array_merge($explicit, array_intersect(['quick_help_cards','quick_help_title','quick_help_description'], array_keys($payload['settings'] ?? [])));
                }
                if ($explicit) $payload['settings']['_studio_explicit'] = array_values(array_unique([...($existingSettings['_studio_explicit'] ?? []), ...$explicit]));
            }
            if (isset($payload['settings'])) {
                $payload['settings'] = array_replace($existingSettings, $payload['settings']);
            }
            // An edit to exposed fields must not discard hidden legacy metadata.
            if (array_key_exists($homepageSection->key, HomepageSectionRegistry::DISCOVERY_LIMITS) && isset($payload['items'])) {
                $oldById = collect($existingItems)->filter(fn ($row) => is_array($row))->keyBy('category_id');
                $exposed = HomepageSectionRegistry::definition($homepageSection->key)['item_fields'] ?? [];
                foreach ($payload['items'] as &$row) {
                    $previous = $oldById->get($row['category_id'] ?? 0, []);
                    $row += array_diff_key($previous, array_flip($exposed));
                }
                unset($row);
            }
            $homepageSection->update($payload);
            if ($key !== HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS) {
                $this->media->sync($homepageSection, $request, $existingItems, $existingSettings);
            }
        });

        $this->sections->flushCache();
        StorefrontDisplaySettings::flushCache();

        return redirect()
            ->route('admin.homepage.sections.edit', $key)
            ->with('status', $key === HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS
                ? 'Browse Categories sport selection updated successfully.'
                : 'Homepage section updated successfully.');
    }


    /**
     * Pickable options are storefront-reachable categories. Saved picks that are
     * currently hidden (inactive, catalog off, scheduled) are appended with their
     * live name so the editor never falls back to "Item 2 / #74"; they are marked
     * not selectable and stay hidden on the storefront.
     *
     * @param list<int> $savedIds
     * @return array<int, array{id:int,label:string,display_label:string,level:string,level_label:string,type:string,parent_id:int|null,depth:int,selectable:bool}>
     */
    private function categoryOptions(array $savedIds = []): array
    {
        $columns = ['id', 'parent_id', 'name', 'short_title', 'depth', 'tree_path', 'sort_order', 'deleted_at'];
        $categories = Category::query()->storefrontReachable()->orderBy('tree_path')->ordered()->get($columns);
        $byId = $categories->keyBy('id');
        $missing = array_values(array_diff(array_unique(array_map('intval', $savedIds)), $byId->keys()->map(fn ($id) => (int) $id)->all()));
        $hidden = $missing ? Category::withTrashed()->whereIn('id', $missing)->orderBy('tree_path')->ordered()->get($columns) : collect();
        // Hidden picks may sit under hidden parents; load just those ancestors for the path.
        $lookup = $byId->union($hidden->keyBy('id'));
        for ($guard = 0, $pending = $hidden->pluck('parent_id'); $guard < 8; $guard++) {
            $pending = $pending->filter()->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $lookup->has($id))->values();
            if ($pending->isEmpty()) break;
            $parents = Category::withTrashed()->whereIn('id', $pending->all())->get($columns);
            $lookup = $lookup->union($parents->keyBy('id'));
            $pending = $parents->pluck('parent_id');
        }

        $describe = function (Category $category, bool $selectable) use ($lookup): array {
            $depth = max(0, (int) ($category->depth ?? ($category->parent_id ? 1 : 0)));
            $level = $depth === 0 ? 'category' : ($depth === 1 ? 'subcategory' : 'sub_subcategory');
            $levelLabel = $depth === 0 ? 'Category' : ($depth === 1 ? 'Subcategory' : 'Sub-subcategory');
            $name = (string) ($category->name ?: 'Category #'.$category->id);
            $prefix = str_repeat('— ', min($depth, 5));
            $chain = [];
            for ($node = $category; $node && !isset($chain[$node->id]); $node = $lookup->get($node->parent_id)) {
                $chain[$node->id] = $node->name ?: 'Category #'.$node->id;
            }
            $path = implode(' › ', array_reverse($chain));
            $levelLabel = $selectable
                ? $levelLabel
                : $levelLabel.($category->trashed()
                    ? ' · deleted category (saved reference)'
                    : ' · hidden on storefront');

            return [
                'id' => (int) $category->id,
                'parent_id' => $category->parent_id ? (int) $category->parent_id : null,
                'label' => $prefix.$name,
                'display_label' => $name,
                'path' => $path,
                'level' => $level,
                'level_label' => $levelLabel,
                'type' => $levelLabel,
                'depth' => $depth,
                'selectable' => $selectable,
            ];
        };

        return $categories->map(fn (Category $category) => $describe($category, true))
            ->concat($hidden->map(fn (Category $category) => $describe($category, false)))
            ->concat(collect(array_values(array_diff(
                $missing, $hidden->pluck('id')->all()
            )))->map(fn (int $id): array => [
                'id' => $id,
                'parent_id' => null,
                'label' => 'Unavailable category #'.$id,
                'display_label' => 'Unavailable category #'.$id,
                'path' => 'Category #'.$id.' not found',
                'level' => 'category',
                'level_label' => 'Missing from catalog',
                'type' => 'Missing from catalog',
                'depth' => 0,
                'selectable' => false,
            ]))
            ->values()
            ->all();
    }

    private function sectionForKey(string $key, bool $persist = false): HomepageSection
    {
        abort_unless(isset(HomepageSectionRegistry::STUDIO_SLOTS[$key]) || in_array($key, ['testimonials', HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS], true), 404);

        if ($key === HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS) {
            $section = HomepageSection::query()->where('key', $key)->first();
            if ($section) {
                return $section;
            }
            $defaults = HomepageSectionRegistry::payloadForStorage(HomepageSectionRegistry::definition($key), auth('admin')->id());
            // Viewing the editor is not a publishing action. Start with live
            // inheritance; never copy homepage choices into a custom list.
            return $persist
                ? HomepageSection::query()->firstOrCreate(['key' => $key], $defaults)
                : new HomepageSection(['key' => $key, ...$defaults]);
        }

        HomepageSectionRegistry::ensureRows(auth('admin')->id());

        return HomepageSection::query()
            ->whereNotIn('key', HomepageSectionRegistry::retiredKeys())
            ->where('key', $key)
            ->firstOrFail();
    }
}
