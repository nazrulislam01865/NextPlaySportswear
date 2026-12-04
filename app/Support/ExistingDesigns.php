<?php
namespace App\Support;

use App\Models\MediaLibraryImage;
use App\Models\MediaDesignGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ExistingDesigns
{
    public const MIMES = ['image/jpeg','image/png','image/webp'];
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
        if ($images && self::images()->where('is_design',true)->whereIn('id',$images)->count() !== count($images)) {
            throw ValidationException::withMessages(['existing_designs'=>'One or more selected designs are no longer available.']);
        }
        if ($groups && MediaDesignGroup::query()->whereIn('id',$groups)->count() !== count($groups)) {
            throw ValidationException::withMessages(['existing_designs'=>'One or more selected design groups are no longer available.']);
        }
        return ['images'=>$images, 'groups'=>$groups];
    }
    public static function hasAssignments(array $assignments): bool
    { return !empty($assignments['images']) || !empty($assignments['groups']); }
    public static function images(): Builder
    { return MediaLibraryImage::query()->whereIn('mime_type',self::MIMES)->whereNotNull('path')->where('path','<>','')->where('path','not like','%product-placeholder.svg%'); }
    public static function available(array $assignments): Builder
    {
        return self::images()->where('is_design',true)->where('design_published',true)
            ->where(function (Builder $q) use ($assignments) {
                $q->whereIn('id',$assignments['images'] ?? [])->orWhereIn('design_group_id',
                    MediaDesignGroup::query()->select('id')->where('published',true)->whereIn('id',$assignments['groups'] ?? []));
            });
    }
    public static function payload(MediaLibraryImage $image): array
    {
        return ['id'=>$image->id,'name'=>$image->name,'description'=>$image->description,'alt_text'=>$image->alt_text,'caption'=>$image->caption,
            'slug'=>$image->design_slug,'tags'=>$image->design_tags,'group_id'=>$image->design_group_id,
            'published'=>(bool)$image->design_published,'is_design'=>(bool)$image->is_design,'url'=>$image->publicUrl(),
            'thumbnail_url'=>$image->design_thumbnail_path ? PublicMedia::storedPathUrl($image->design_thumbnail_path) : $image->publicUrl(),
            'group_name'=>$image->relationLoaded('designGroup') ? $image->designGroup?->name : null];
    }
}
