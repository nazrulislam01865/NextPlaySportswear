<?php
namespace App\Support;

use App\Models\MediaLibraryImage;
use App\Models\MediaDesignGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExistingDesigns
{
    public const MIMES = ['image/jpeg','image/png','image/webp'];

    public static function newSlug(string $name): string
    {
        return (rtrim(Str::limit(Str::slug($name), 180, ''), '-') ?: 'design').'-'.Str::lower(Str::random(12));
    }
    public static function validateAssignments(?string $json): array
    {
        $data = json_decode($json ?? '{}', true);
        if (!is_array($data)) throw ValidationException::withMessages(['existing_designs'=>'Invalid design assignments.']);
        $valid = Validator::make($data, [
            'images'=>['sometimes','array','max:500'],
            'images.*'=>['integer','distinct','min:1'],
            'groups'=>['sometimes','array','max:500'],
            'groups.*'=>['integer','distinct','min:1'],
        ])->validate();
        $images = array_values(array_map('intval',$valid['images'] ?? []));
        $groups = array_values(array_map('intval',$valid['groups'] ?? []));
        $selected = $images ? self::images()->where('is_design',true)->whereIn('id',$images)->get(['id','design_group_id']) : collect();
        if ($selected->count() !== count($images)) {
            throw ValidationException::withMessages(['existing_designs'=>'One or more selected designs are no longer available.']);
        }
        if ($groups && MediaDesignGroup::query()->whereIn('id',$groups)->count() !== count($groups)) {
            throw ValidationException::withMessages(['existing_designs'=>'One or more selected design groups are no longer available.']);
        }
        // A group assignment owns its members, even if submitted twice by an older client.
        $covered = $selected->filter(fn ($image) => in_array((int) $image->design_group_id, $groups, true))->pluck('id')->map(fn ($id) => (int) $id)->all();
        return ['images'=>array_values(array_diff($images, $covered)), 'groups'=>$groups];
    }
    public static function hasAssignments(array $assignments): bool
    { return !empty($assignments['images']) || !empty($assignments['groups']); }
    public static function images(): Builder
    { return MediaLibraryImage::query()->whereIn('mime_type',self::MIMES)->whereNotNull('path')->where('path','<>','')->where('path','not like','%product-placeholder.svg%'); }
    public static function available(array $assignments): Builder
    {
        return self::images()->where('is_design',true)->where('design_published',true)
            ->where(function (Builder $q) use ($assignments) {
                $groups = $assignments['groups'] ?? [];
                // Also protect existing products saved before assignment normalization.
                $q->where(function (Builder $individual) use ($assignments, $groups) {
                    $individual->whereIn('id', $assignments['images'] ?? []);
                    if ($groups) $individual->where(fn (Builder $scope) => $scope->whereNull('design_group_id')->orWhereNotIn('design_group_id', $groups));
                })->orWhereIn('design_group_id',
                    MediaDesignGroup::query()->select('id')->where('published',true)->whereIn('id',$groups));
            });
    }
    // Keep the availability probe scoped to this product and stop on the first
    // selectable original. No thumbnail download or entire gallery hydration.
    public static function hasAvailable(array $assignments): bool
    {
        if (!self::hasAssignments($assignments)) return false;
        foreach (self::available($assignments)->select('id', 'path')->lazyById(50) as $image) {
            if (self::hasStoredOriginal($image)) return true;
        }
        return false;
    }

    public static function hasStoredOriginal(MediaLibraryImage $image): bool
    {
        $path = PublicMedia::normalizePath((string) $image->path);
        if ($path === '' || str_contains($path, 'product-placeholder.svg')) return false;
        try {
            $disk = Storage::disk('public');
            if (!$disk->exists($path)) return false;
            $size = $disk->size($path);
            return $size > 0 && $size <= 20 * 1024 * 1024;
        } catch (\League\Flysystem\FilesystemException $exception) {
            return false;
        }
    }

    public static function payload(MediaLibraryImage $image): array
    {
        return ['id'=>$image->id,'filename'=>$image->filename(),'size_label'=>$image->sizeLabel(),'type_label'=>strtoupper(pathinfo($image->filename(),PATHINFO_EXTENSION)),'name'=>$image->name,'description'=>$image->description,'alt_text'=>$image->alt_text,'caption'=>$image->caption,
            'slug'=>$image->design_slug,'tags'=>$image->design_tags,'group_id'=>$image->design_group_id,
            'published'=>(bool)$image->design_published,'is_design'=>(bool)$image->is_design,'url'=>$image->publicUrl(),
            'thumbnail_url'=>$image->design_thumbnail_path ? PublicMedia::storedPathUrl($image->design_thumbnail_path) : $image->publicUrl(),
            'group_name'=>$image->relationLoaded('designGroup') ? $image->designGroup?->name : null];
    }
}
