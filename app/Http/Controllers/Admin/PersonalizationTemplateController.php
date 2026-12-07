<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\PersonalizationTemplate;
use App\Models\ArtworkPreference;
use App\Services\Storefront\ProductCatalogCacheService;
use App\Support\ArtworkFieldSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PersonalizationTemplateController extends Controller
{
    public function __construct(private readonly ProductCatalogCacheService $catalogCache)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'draft'])],
        ]);
        $query = PersonalizationTemplate::query()->with('category.ancestors')
            ->withCount(['products', 'artworkProducts'])->latest('id');
        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $escaped = str_replace(['%', '_'], ['\\%', '\\_'], $term);
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$escaped.'%')
                ->orWhere('section_title', 'like', '%'.$escaped.'%')
                ->orWhere('fields', 'like', '%'.$escaped.'%')
                ->orWhere('artwork_fields', 'like', '%'.$escaped.'%'));
        }
        if (! empty($filters['category'])) {
            $query->where('category_id', (int) $filters['category']);
        }
        if (! empty($filters['status'])) {
            if ($filters['status'] === 'draft') {
                $query->where('is_published', false);
            } else {
                $query->where('is_published', true)->where('is_active', $filters['status'] === 'active');
            }
        }

        return view('admin.personalization-templates.index', [
            'templates' => $query->paginate(15)->withQueryString(),
            'categories' => $this->categories(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return $this->basicView(new PersonalizationTemplate([
            'section_title' => 'Custom Text & Number',
            'description' => 'Add custom text and a number to your item.',
            'shared_entry_label' => 'Use the same text & number for all items',
            'shared_entry_enabled' => true,
            'is_active' => true,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateBasic($request);
        $template = PersonalizationTemplate::query()->create($data + ['fields' => [], 'is_published' => false]);
        if ($request->input('action') === 'draft') {
            return redirect()->route('admin.personalization-templates.index')->with('status', 'Template draft saved.');
        }
        return redirect()->route('admin.personalization-templates.fields', $template);
    }

    public function edit(PersonalizationTemplate $personalizationTemplate): View
    {
        return $this->basicView($personalizationTemplate);
    }

    public function update(Request $request, PersonalizationTemplate $personalizationTemplate): RedirectResponse
    {
        $data = $this->validateBasic($request, $personalizationTemplate);
        $personalizationTemplate->update($data);
        $this->flushIfAssigned($personalizationTemplate);
        if ($request->input('action') === 'draft') {
            return redirect()->route('admin.personalization-templates.index')->with('status', 'Template saved.');
        }
        return redirect()->route('admin.personalization-templates.fields', $personalizationTemplate);
    }

    public function fields(Request $request, PersonalizationTemplate $personalizationTemplate): View
    {
        $group = $this->fieldGroup($request);
        $groups = [];
        $oldPayload = old('field_groups_json', '');
        $oldGroups = is_string($oldPayload) ? json_decode($oldPayload, true) : null;
        foreach (PersonalizationTemplate::FIELD_GROUPS as $key => $definition) {
            $fields = is_array($oldGroups) && array_key_exists($key, $oldGroups)
                ? $oldGroups[$key] : $personalizationTemplate->fieldDefinitions($key);
            if (!is_array($oldGroups) && ($key === old('field_group') || ($key === 'individual' && old('field_group') === null)) && old('fields') !== null) {
                $fields = old('fields');
            }
            $groups[$key] = is_array($fields) ? array_values(array_filter($fields, 'is_array')) : [];
        }
        $group = old('active_field_group', $group);
        if (!is_string($group) || !isset($groups[$group])) $group = 'individual';
        return view('admin.personalization-templates.fields', [
            'template' => $personalizationTemplate->load('category.ancestors'),
            'existingPantones' => $this->existingPantones(array_merge(...array_values($groups))),
            'fieldGroup' => $group,
            'editorFields' => $groups[$group],
            'editorGroups' => $groups,
            'artworkOptions' => ArtworkFieldSettings::editorOptions(),
        ]);
    }

    /** Search only active Pantone master records; never send the full catalog to the browser. */
    public function searchPantones(Request $request, PersonalizationTemplate $personalizationTemplate): \Illuminate\Http\JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $term = trim((string) ($filters['q'] ?? ''));
        $query = ArtworkPreference::query()->where('type', ArtworkPreference::PANTONE)
            ->active()->whereNotNull('hex_color');
        if ($term !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
            $query->where(function ($matching) use ($escaped) {
                $matching->where('name', 'like', '%'.$escaped.'%')
                    ->orWhere('code', 'like', '%'.$escaped.'%')
                    ->orWhere('hex_color', 'like', '%'.$escaped.'%');
            });
        }
        $page = $query->ordered()->simplePaginate(30, ['id', 'name', 'code', 'hex_color'], 'page', (int) ($filters['page'] ?? 1));

        return response()->json([
            'colors' => $page->getCollection()->map(fn (ArtworkPreference $color) => $this->pantoneData($color))->values(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    public function saveFields(Request $request, PersonalizationTemplate $personalizationTemplate): RedirectResponse
    {
        $group = $this->fieldGroup($request);
        $artwork = $group === 'artwork';
        abort_if($request->has('field_group') && $request->input('field_group') !== $group, 422);
        if ($artwork && $request->input('field_group') === 'artwork' && $request->input('fields_ready') === '1' && ! $request->has('fields')) {
            $request->merge(['fields' => []]);
        }
        if ($request->has('field_groups_json')) {
            $request->validate(['field_groups_json' => ['required', 'string', 'max:700000']]);
            $groups = json_decode($request->input('field_groups_json'), true);
            if (!is_array($groups) || count($groups) !== count(PersonalizationTemplate::FIELD_GROUPS) || array_diff_key(PersonalizationTemplate::FIELD_GROUPS, $groups)) {
                throw ValidationException::withMessages(['fields' => 'Invalid field groups. Reload the editor and try again.']);
            }
            $changes = [];
            $errors = [];
            foreach (PersonalizationTemplate::FIELD_GROUPS as $key => $definition) {
                try {
                    $changes[$definition['column']] = $this->normalizeFields($groups[$key], $key === 'artwork', true);
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $path => $messages) $errors[$key.'.'.$path] = $messages;
                }
            }
            if ($errors) throw ValidationException::withMessages($errors);
            if (!collect($changes['fields'])->concat($changes['artwork_fields'])->contains(fn ($field) => $field['enabled'])) {
                throw ValidationException::withMessages(['fields' => 'Enable at least one individual or artwork field.']);
            }
            // Validate both groups before a single write; neither group can partially save.
            $personalizationTemplate->update($changes);
            $this->flushIfAssigned($personalizationTemplate);
            return redirect()->route('admin.personalization-templates.preview', $personalizationTemplate);
        }
        $fields = $this->normalizeFields($request->input('fields'), $artwork);
        $personalizationTemplate->update([PersonalizationTemplate::FIELD_GROUPS[$group]['column'] => $fields]);
        $this->flushIfAssigned($personalizationTemplate);
        if ($artwork && ! $fields && ! $personalizationTemplate->fields) {
            return redirect()->route('admin.personalization-templates.fields', ['personalizationTemplate' => $personalizationTemplate, 'group' => 'artwork'])->with('status', 'Artwork fields saved.');
        }
        return redirect()->route('admin.personalization-templates.preview', $personalizationTemplate);
    }

    private function normalizeFields(mixed $input, bool $artwork, bool $allowEmpty = false): array
    {
        $rules = [
            'fields' => ($artwork || $allowEmpty) ? ['present', 'array', 'max:20'] : ['required', 'array', 'min:1', 'max:20'],
            'fields.*.key' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/'],
            'fields.*.label' => ['required', 'string', 'max:120'],
            'fields.*.type' => ['required', Rule::in(array_keys(PersonalizationTemplate::FIELD_TYPES))],
            'fields.*.placeholder' => ['nullable', 'string', 'max:160'],
            'fields.*.max_length' => ['nullable', 'integer', 'min:0'],
            'fields.*.color_options' => ['nullable', 'string', 'max:15000'],
            'fields.*.additional' => ['sometimes', 'boolean'],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.enabled' => ['required', 'boolean'],
        ];
        if ($artwork) {
            $rules += [
                'fields.*.group_label' => ['nullable', 'string', 'max:120'],
                'fields.*.width' => ['nullable', Rule::in(array_keys(ArtworkFieldSettings::WIDTHS))],
                'fields.*.help_text' => ['nullable', 'string', 'max:250'],
                'fields.*.accepted_types' => ['required_if:fields.*.type,image,file', 'nullable', 'string', 'max:120'],
                'fields.*.max_file_size_mb' => ['required_if:fields.*.type,image,file', 'nullable', 'integer', 'min:1', 'max:'.ArtworkFieldSettings::MAX_FILE_SIZE_MB],
                'fields.*.max_files' => ['required_if:fields.*.type,image,file', 'nullable', 'integer', 'min:1', 'max:'.ArtworkFieldSettings::MAX_FILES],
            ];
        }
        $data = \Illuminate\Support\Facades\Validator::make(['fields' => $input], $rules)->validate();
        $requestedIds = collect($data['fields'])->filter(fn ($field) => $field['type'] === 'color')
            ->flatMap(function ($field) {
                $ids = json_decode((string) ($field['color_options'] ?? '[]'), true);
                return is_array($ids) ? $ids : [];
            })->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
        $masterColors = $requestedIds ? ArtworkPreference::query()->where('type', ArtworkPreference::PANTONE)
            ->active()->whereIn('id', $requestedIds)->get()->keyBy('id') : collect();
        $used = [];
        $fields = [];
        foreach ($data['fields'] as $position => $field) {
            if (in_array($field['type'], ['text', 'number', 'textarea'], true) && (int) ($field['max_length'] ?? 0) < 1) {
                throw ValidationException::withMessages(['fields.'.$position.'.max_length' => 'Enter a positive whole number for the maximum character count.']);
            }
            if ($field['type'] === 'number' && (int) ($field['max_length'] ?? 0) > 250) {
                throw ValidationException::withMessages(['fields.'.$position.'.max_length' => 'Enter a maximum of 250 characters for a number field.']);
            }
            $key = (string) (($field['key'] ?? '') ?: Str::slug($field['label'], '_'));
            if ($key === '' || strlen($key) > 80 || ! preg_match('/^[a-z0-9_]+$/', $key) || isset($used[$key])) {
                throw ValidationException::withMessages(['fields' => 'Each field needs a distinct name and key. Please check field '.($position + 1).'.']);
            }
            $used[$key] = true;
            $chosenColors = [];
            if ($field['type'] === 'color') {
                $decoded = json_decode((string) ($field['color_options'] ?? '[]'), true);
                if (! is_array($decoded) || count($decoded) > 100) {
                    throw ValidationException::withMessages(['fields.'.$position.'.color_options' => 'Choose valid colors from Master Data.']);
                }
                foreach ($decoded as $id) {
                    if (! is_scalar($id) || ! ctype_digit((string) $id)
                        || (int) $id < 1 || ! $masterColors->has((int) $id)) {
                        throw ValidationException::withMessages(['fields.'.$position.'.color_options' => 'Choose active Pantone colors from Master Data.']);
                    }
                    $color = $masterColors->get((int) $id);
                    if (! preg_match('/^#[0-9A-F]{6}$/', strtoupper((string) $color->hex_color))) {
                        throw ValidationException::withMessages(['fields.'.$position.'.color_options' => 'Choose a Pantone color with a valid HEX value.']);
                    }
                    $chosenColors[$color->id] = $this->pantoneData($color);
                }
                if (! count($chosenColors) && (bool) $field['enabled']) {
                    throw ValidationException::withMessages(['fields.'.$position.'.color_options' => 'Select at least one available color.']);
                }
            }
            $definition = [
                'key' => $key, 'label' => trim($field['label']), 'type' => $field['type'],
                'placeholder' => trim((string) ($field['placeholder'] ?? '')),
                'max_length' => in_array($field['type'], ['text', 'number', 'textarea'], true) ? (int) ($field['max_length'] ?? 60) : 0,
                'additional' => ! $artwork && ! (bool) $field['required'],
                'required' => (bool) $field['required'], 'enabled' => (bool) $field['enabled'],
                'color_options' => array_values($chosenColors),
            ];
            if ($artwork) {
                $definition += [
                    'group_label' => trim((string) ($field['group_label'] ?? '')),
                    'width' => $field['width'] ?? 'full',
                    'help_text' => trim((string) ($field['help_text'] ?? '')),
                ];
                if (in_array($field['type'], ['file', 'image'], true)) {
                    $defaults = ArtworkFieldSettings::defaultsFor($field['type']);
                    $types = array_values(array_unique(array_filter(array_map(
                        fn ($type) => strtolower(trim($type)),
                        explode(',', (string) ($field['accepted_types'] ?? implode(',', $defaults['accepted_types'])))
                    ), fn ($type) => $type !== '')));
                    if (! $types || array_diff($types, ArtworkFieldSettings::typesFor($field['type']))) {
                        throw ValidationException::withMessages(['fields.'.$position.'.accepted_types' => 'Choose at least one supported file extension for this field type.']);
                    }
                    $definition += [
                        'accepted_types' => $types,
                        'max_file_size_mb' => (int) ($field['max_file_size_mb'] ?? $defaults['max_file_size_mb']),
                        'max_files' => (int) ($field['max_files'] ?? $defaults['max_files']),
                    ];
                }
            }
            $fields[] = $definition;
        }
        if (! $artwork && ! $allowEmpty && ! collect($fields)->contains(fn ($field) => $field['enabled'])) {
            throw ValidationException::withMessages(['fields' => 'Enable at least one field before continuing.']);
        }
        return $fields;
    }

    public function preview(PersonalizationTemplate $personalizationTemplate): View|RedirectResponse
    {
        if (collect($personalizationTemplate->fields)->isEmpty() && collect($personalizationTemplate->artwork_fields)->isEmpty()) {
            return redirect()->route('admin.personalization-templates.fields', $personalizationTemplate)
                ->with('status', 'Add the customer fields before previewing.');
        }
        return view('admin.personalization-templates.preview', [
            'template' => $personalizationTemplate->load('category'),
        ]);
    }

    public function publish(PersonalizationTemplate $personalizationTemplate): RedirectResponse
    {
        if (! collect($personalizationTemplate->fields)->concat($personalizationTemplate->artwork_fields ?? [])->contains(fn ($field) => ($field['enabled'] ?? true))) {
            throw ValidationException::withMessages(['fields' => 'Configure at least one enabled individual or artwork field before publishing.']);
        }
        $personalizationTemplate->update(['is_published' => true]);
        $this->flushIfAssigned($personalizationTemplate);
        return redirect()->route('admin.personalization-templates.index')->with('status', 'Personalization template saved. Assign it in the product options.');
    }

    public function duplicate(PersonalizationTemplate $personalizationTemplate): RedirectResponse
    {
        $clone = $personalizationTemplate->replicate();
        $clone->name = Str::limit($clone->name.' (Copy)', 160, '');
        $clone->is_published = false;
        $clone->save();
        return redirect()->route('admin.personalization-templates.edit', $clone)->with('status', 'Template duplicated as a draft.');
    }

    public function destroy(PersonalizationTemplate $personalizationTemplate): RedirectResponse
    {
        if ($personalizationTemplate->products()->exists() || $personalizationTemplate->artworkProducts()->exists()) {
            return back()->withErrors(['template' => 'This template is assigned to products. Unassign it from those products before deleting.']);
        }
        $personalizationTemplate->delete();
        return redirect()->route('admin.personalization-templates.index')->with('status', 'Template deleted.');
    }

    /** Resolve only previously chosen colors so editing retains existing choices. */
    private function fieldGroup(Request $request): string
    {
        $group = $request->query('group', 'individual');
        abort_unless(is_string($group) && isset(PersonalizationTemplate::FIELD_GROUPS[$group]), 404);

        return $group;
    }

    private function existingPantones(array $existing): array
    {
        $ids = [];
        $hexes = [];
        foreach ($existing as $field) {
            if (! is_array($field)) continue;
            $choices = $field['color_options'] ?? [];
            if (is_string($choices)) $choices = json_decode($choices, true);
            if (! is_array($choices)) continue;
            foreach ($choices as $choice) {
                if (is_array($choice)) {
                    if (! empty($choice['id'])) $ids[] = (int) $choice['id'];
                    if (! empty($choice['hex'])) $hexes[] = strtoupper((string) $choice['hex']);
                } elseif (is_scalar($choice) && ctype_digit((string) $choice)) {
                    $ids[] = (int) $choice;
                } elseif (is_string($choice) && preg_match('/^#[0-9a-fA-F]{6}$/', $choice)) {
                    $hexes[] = strtoupper($choice);
                }
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));
        $hexes = array_values(array_unique($hexes));
        if (! $ids && ! $hexes) return [];

        return ArtworkPreference::query()->where('type', ArtworkPreference::PANTONE)->active()
            ->where(function ($query) use ($ids, $hexes) {
                if ($ids) $query->whereIn('id', $ids);
                if ($hexes) $query->{$ids ? 'orWhereIn' : 'whereIn'}('hex_color', $hexes);
            })->get(['id', 'name', 'code', 'hex_color'])->map(fn (ArtworkPreference $color) => $this->pantoneData($color))->all();
    }

    private function pantoneData(ArtworkPreference $color): array
    {
        return [
            'id' => $color->id,
            'name' => $color->name,
            'code' => $color->code,
            'hex' => strtoupper((string) $color->hex_color),
        ];
    }

    private function basicView(PersonalizationTemplate $template): View
    {
        $configuredCategoryIds = PersonalizationTemplate::query()->distinct()->pluck('category_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true]);

        // Do not offer already configured categories for another new setup.
        // Preserve the existing category when editing, including old duplicates.
        $categories = $this->categories()->filter(fn (Category $category) =>
            ! $configuredCategoryIds->has($category->id)
            || ($template->exists && (int) $template->category_id === $category->id)
        )->values();

        return view('admin.personalization-templates.basic', [
            'template' => $template, 'categories' => $categories,
        ]);
    }

    private function categories()
    {
        // One eager-loaded ancestor lookup, never one query per displayed category.
        return Category::query()->leaf()->with('ancestors:id,name')->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->each(fn (Category $category) => $category->setAttribute('display_path',
                $category->ancestors->pluck('name')->push($category->name)->implode(' › ')))
            ->sortBy('display_path', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    private function flushIfAssigned(PersonalizationTemplate $template): void
    {
        if ($template->products()->exists() || $template->artworkProducts()->exists()) {
            $this->catalogCache->flush();
        }
    }

    private function validateBasic(Request $request, ?PersonalizationTemplate $template = null): array
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'section_title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'shared_entry_label' => ['nullable', 'string', 'max:180'],
            'shared_entry_enabled' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
        $category = Category::query()->findOrFail((int) $data['category_id']);
        if (! $category->isLeaf()) {
            throw ValidationException::withMessages(['category_id' => 'Select a last-level product category.']);
        }
        if ((! $template?->exists || (int) $template->category_id !== $category->id)
            && PersonalizationTemplate::query()->where('category_id', $category->id)->exists()) {
            throw ValidationException::withMessages([
                'category_id' => 'Personalization has already been added for this category. Edit the existing setup instead.',
            ]);
        }
        if ($template?->exists && ! $data['is_active'] && $template->is_active && ($template->products()->exists() || $template->artworkProducts()->exists())) {
            throw ValidationException::withMessages(['is_active' => 'Unassign this template from its products before deactivating it.']);
        }
        if ($template?->exists && (int) $template->category_id !== $category->id && ($template->products()->exists() || $template->artworkProducts()->exists())) {
            throw ValidationException::withMessages(['category_id' => 'Unassign this template from its products before changing the category.']);
        }
        return $data;
    }
}
