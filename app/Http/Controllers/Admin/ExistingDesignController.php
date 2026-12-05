<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaDesignGroup;
use App\Models\MediaLibraryImage;
use App\Support\ExistingDesigns;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use App\Support\PublicMedia;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ExistingDesignController extends Controller
{
    public function index(Request $request)
    {
        $data=$request->validate(['type'=>'nullable|in:images,groups,gallery,mixed','q'=>'nullable|string|max:150','page'=>'nullable|integer|min:1','ids'=>'nullable|array|max:500','ids.*'=>'integer|min:1','group'=>'nullable|integer|min:1','summary'=>'nullable|boolean','assigned'=>'nullable|boolean','image_ids'=>'nullable|array|max:500','image_ids.*'=>'integer|min:1','group_ids'=>'nullable|array|max:500','group_ids.*'=>'integer|min:1']);
        $type=$data['type'] ?? 'images'; $search=trim($data['q'] ?? '');
        $like='%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search, 'UTF-8')).'%';
        if ($type==='mixed') return $this->mixed($request,$data,$search,$like);
        if ($type==='groups') {
            $query=MediaDesignGroup::query();
            if (!$request->boolean('summary')) $query->withCount('images')->with(['images'=>fn($q)=>$q->orderByDesc('id')->limit(3)]);
            if ($search!=='') $query->where(function (Builder $q) use ($like) {
                $this->matchText($q, ['name','tags','slug','description'], $like);
                $q->orWhereHas('images', fn (Builder $images) => $this->matchText($images, ['name','alt_text','design_tags','description','caption','original_filename'], $like));
            });
        } else {
            $query=ExistingDesigns::images()->with('designGroup:id,name');
            if ($type==='images') $query->where('is_design',true);
            if (!empty($data['group'])) $query->where('design_group_id',$data['group']);
            if ($search!=='') $query->where(function (Builder $q) use ($like) {
                $this->matchText($q, ['name','alt_text','design_tags','description','caption','original_filename'], $like);
                $q->orWhereHas('designGroup', fn (Builder $group) => $this->matchText($group, ['name','tags'], $like));
            });
        }
        if (array_key_exists('ids',$data)) $query->whereIn('id',$data['ids'] ?? []);
        $page=$query->orderByDesc('id')->simplePaginate(9);
        $items = $page->getCollection();
        // The explicit Media Gallery picker can include legacy product images. Do not
        // offer ordinary records whose local originals are absent. Keep the check
        // bounded to this page, and retain the original pagination cursor.
        if ($type === 'gallery') {
            $disk = Storage::disk('public');
            $items = $items->filter(fn ($image) => $image->is_design || $disk->exists(PublicMedia::normalizePath($image->path)));
        }
        return response()->json(['data'=>$items->map(fn($item)=>$type==='groups'?($request->boolean('summary')?['id'=>$item->id,'name'=>$item->name]:$this->groupPayload($item)):ExistingDesigns::payload($item))->values(), 'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null])->header('Cache-Control', 'no-store');
    }
    private function mixed(Request $request, array $data, string $search, string $like)
    {
        $images=$this->galleryImages();
        $groups=MediaDesignGroup::query();
        if (!empty($data['group'])) {
            $images->where('design_group_id',$data['group'])->where('is_design',true);
            $groups->whereRaw('1 = 0');
        }
        if ($request->boolean('assigned')) {
            $images->whereIn('id',$data['image_ids'] ?? []);
            $groups->whereIn('id',$data['group_ids'] ?? []);
        }
        if ($search !== '') {
            $images->where(function (Builder $q) use ($like) {
                $this->matchText($q,['name','alt_text','design_tags','description','caption','original_filename'],$like);
                $q->orWhereHas('designGroup',fn (Builder $group)=>$this->matchText($group,['name','tags','description'],$like));
            });
            $groups->where(function (Builder $q) use ($like) {
                $this->matchText($q,['name','tags','slug','description'],$like);
                $q->orWhereHas('images',fn (Builder $members)=>$this->matchText($members,['name','alt_text','design_tags','description','caption','original_filename'],$like));
            });
        }
        // Page the combined identifiers in SQL, then hydrate only this batch.
        $keys=$images->select('id','created_at')->selectRaw("'images' as kind")->toBase();
        if (empty($data['group'])) $keys->unionAll($groups->select('id','created_at')->selectRaw("'groups' as kind")->toBase());
        $page=DB::query()->fromSub($keys,'design_entries')->orderByDesc('created_at')->orderByDesc('id')->orderBy('kind')->simplePaginate(9);
        $entries=$page->getCollection();
        $imageIds=$entries->where('kind','images')->pluck('id');
        $groupIds=$entries->where('kind','groups')->pluck('id');
        $images=$imageIds->isEmpty()?collect():$this->galleryImages()->whereIn('id',$imageIds)->with('designGroup:id,name')->get()->keyBy('id');
        $groups=$groupIds->isEmpty()?collect():MediaDesignGroup::query()->whereIn('id',$groupIds)->withCount('images')->with(['images'=>fn($q)=>$q->orderByDesc('id')->limit(3)])->get()->keyBy('id');
        $disk=Storage::disk('public');
        $items=$entries->map(function ($entry) use ($images,$groups,$disk) {
            if ($entry->kind==='groups') {
                $group=$groups->get($entry->id);
                return $group?['kind'=>'groups']+$this->groupPayload($group):null;
            }
            $image=$images->get($entry->id);
            if (!$image) return null;
            $path=PublicMedia::normalizePath((string)$image->path);
            $supported=in_array($image->mime_type,ExistingDesigns::MIMES,true)&&$path!==''&&!str_contains($path,'product-placeholder.svg');
            $available=$supported&&$disk->exists($path)&&($size=$disk->size($path))>0&&$size<=20*1024*1024;
            return ['kind'=>'images','assignable'=>$available,'supported'=>$supported]+ExistingDesigns::payload($image);
        })->filter()->values();
        return response()->json(['data'=>$items,'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null])->header('Cache-Control','no-store');
    }

    private function galleryImages(): Builder
    {
        // Same image scope as Media Gallery, including legacy and external images.
        // Unsupported formats can be browsed but cannot become order artwork.
        return MediaLibraryImage::query()->where(fn (Builder $q)=>$q->whereNull('mime_type')->orWhere('mime_type','like','image/%'))
            ->where(function (Builder $q) {
                $q->where(fn (Builder $path)=>$path->whereNotNull('path')->where('path','<>','')->where('path','not like','%product-placeholder.svg%'))
                    ->orWhere(fn (Builder $url)=>$url->whereNotNull('url')->where('url','<>','')->where('url','not like','%product-placeholder.svg%'));
            });
    }

    private function matchText(Builder $query, array $columns, string $like): Builder
    {
        // Columns are internal constants, never request input. The explicit escape
        // character keeps literal percent/underscore searches portable across DBs.
        return $query->where(function (Builder $text) use ($columns, $like) {
            foreach ($columns as $column) $text->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$like]);
        });
    }

    private function validatePublishable(MediaLibraryImage $media): void
    {
        $path = PublicMedia::normalizePath((string) $media->path);
        $disk = Storage::disk('public');
        if (!$path || !$disk->exists($path) || ($size=$disk->size($path)) <= 0 || $size > 20*1024*1024) {
            throw ValidationException::withMessages(['published'=>'The original image must exist in Media Gallery and be no larger than 20 MB.']);
        }
    }

    public function updateImage(Request $request, MediaLibraryImage $media)
    {
        abort_unless(in_array($media->mime_type,ExistingDesigns::MIMES,true)&&filled($media->path)&&!str_contains($media->path,'product-placeholder.svg'),422,'Only stored JPG, PNG and WebP images can be used as designs.');
        if ($request->has('published') && count($request->except('_token', '_method')) === 1) {
            $data = $request->validate(['published'=>'required|boolean']);
            if ($data['published']) $this->validatePublishable($media);
            $changes=['design_published'=>$data['published']];
            if ($data['published'] && !$media->is_design) {
                $name=trim((string)$media->name) ?: $media->filename();
                $changes+=['is_design'=>true,'name'=>$name,'alt_text'=>$media->alt_text ?: $name,'design_slug'=>$media->design_slug ?: ExistingDesigns::newSlug($name)];
            }
            $media->update($changes);
            return response()->json(['data'=>['id'=>$media->id,'published'=>(bool)$media->design_published,'is_design'=>(bool)$media->is_design]]);
        }
        $data=$request->validate(['name'=>'required|string|max:250','description'=>'nullable|string|max:2000','alt_text'=>'required|string|max:255','caption'=>'nullable|string|max:255','tags'=>'nullable|string|max:500','group_id'=>'nullable|integer|exists:media_design_groups,id','published'=>'required|boolean']);
        if ($data['published']) $this->validatePublishable($media);
        $thumbnail = $media->design_thumbnail_path ?: \App\Support\DesignThumbnail::create($media->path);
        $media->update(['design_thumbnail_path'=>$thumbnail,'name'=>$data['name'],'description'=>$data['description'] ?? null,'alt_text'=>$data['alt_text'],... (array_key_exists('caption',$data)?['caption'=>$data['caption']]:[]),'design_slug'=>$media->design_slug ?: ExistingDesigns::newSlug($data['name']),'design_tags'=>$data['tags'] ?? null,'design_group_id'=>$data['group_id'] ?? null,'design_published'=>$data['published'],'is_design'=>true]);
        return response()->json(['data'=>ExistingDesigns::payload($media->load('designGroup:id,name'))]);
    }
    public function storeGroup(Request $request) { return $this->saveGroup($request,new MediaDesignGroup); }
    public function updateGroup(Request $request, MediaDesignGroup $group)
    {
        if ($request->boolean('publish_members')) {
            $request->validate(['published'=>'required|boolean|accepted','publish_members'=>'required|boolean']);
            $skipped=0;
            DB::transaction(function () use ($group,&$skipped) {
                // Only this explicitly requested group is published. Process originals
                // in bounded chunks; missing/oversized files remain drafts.
                $disk=Storage::disk('public');
                $group->images()->whereIn('mime_type',ExistingDesigns::MIMES)->where('design_published',false)->select('id','path')->chunkById(100,function ($images) use ($disk,&$skipped) {
                    $ids=$images->filter(function ($image) use ($disk) {
                        $path=PublicMedia::normalizePath((string)$image->path);
                        return $path!=='' && $disk->exists($path) && ($size=$disk->size($path))>0 && $size<=20*1024*1024;
                    })->pluck('id');
                    $skipped += $images->count()-$ids->count();
                    if ($ids->isNotEmpty()) MediaLibraryImage::query()->whereIn('id',$ids)->update(['design_published'=>true]);
                });
                $group->update(['published'=>true]);
            });
            return response()->json(['data'=>['id'=>$group->id,'published'=>true,'skipped_count'=>$skipped]]);
        }
        if ($request->has('published') && count($request->except('_token', '_method')) === 1) {
            $data = $request->validate(['published'=>'required|boolean']);
            $group->update($data);
            return response()->json(['data'=>['id'=>$group->id,'published'=>(bool)$group->published]]);
        }
        return $this->saveGroup($request,$group);
    }
    private function saveGroup(Request $request,MediaDesignGroup $group)
    {
        $data=$request->validate(['name'=>'required|string|max:255','description'=>'nullable|string|max:2000','tags'=>'nullable|string|max:500','published'=>'required|boolean']);
        $group->fill($data);
        $group->slug = $group->slug ?: ExistingDesigns::newSlug($data['name']);
        $group->save();
        return response()->json(['data'=>$this->groupPayload($group->loadCount('images')->load(['images'=>fn($q)=>$q->orderByDesc('id')->limit(3)]))]);
    }
    private function groupPayload(MediaDesignGroup $group): array
    {
        return ['id'=>$group->id,'name'=>$group->name,'slug'=>$group->slug,'description'=>$group->description,'tags'=>$group->tags,'published'=>$group->published,'count'=>$group->images_count,'covers'=>$group->images->map(fn($image)=>ExistingDesigns::payload($image))->all()];
    }
}
