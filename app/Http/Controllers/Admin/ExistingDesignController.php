<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaDesignGroup;
use App\Models\MediaLibraryImage;
use App\Support\ExistingDesigns;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;

class ExistingDesignController extends Controller
{
    public function index(Request $request)
    {
        $data=$request->validate(['type'=>'nullable|in:images,groups,gallery','q'=>'nullable|string|max:150','page'=>'nullable|integer|min:1','ids'=>'nullable|array|max:500','ids.*'=>'integer|min:1','group'=>'nullable|integer|min:1','summary'=>'nullable|boolean']);
        $type=$data['type'] ?? 'images'; $search=trim($data['q'] ?? '');
        $like='%'.addcslashes($search,'%_\\').'%';
        if ($type==='groups') {
            $query=MediaDesignGroup::query();
            if (!$request->boolean('summary')) $query->withCount('images')->with(['images'=>fn($q)=>$q->orderByDesc('id')->limit(3)]);
            if ($search!=='') $query->where(fn($q)=>$q->where('name','like',$like)->orWhere('tags','like',$like)->orWhere('slug','like',$like));
        } else {
            $query=ExistingDesigns::images()->with('designGroup:id,name');
            if ($type==='images') $query->where('is_design',true);
            if (!empty($data['group'])) $query->where('design_group_id',$data['group']);
            if ($search!=='') $query->where(fn($q)=>$q->where('name','like',$like)->orWhere('alt_text','like',$like)->orWhere('design_tags','like',$like));
        }
        if (array_key_exists('ids',$data)) $query->whereIn('id',$data['ids'] ?? []);
        $page=$query->orderByDesc('id')->simplePaginate(9);
        return response()->json(['data'=>$page->getCollection()->map(fn($item)=>$type==='groups'?($request->boolean('summary')?['id'=>$item->id,'name'=>$item->name]:$this->groupPayload($item)):ExistingDesigns::payload($item)), 'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null]);
    }
    public function updateImage(Request $request, MediaLibraryImage $media)
    {
        abort_unless(ExistingDesigns::images()->whereKey($media->id)->exists(),422,'Only stored JPG, PNG and WebP images can be used as designs.');
        $data=$request->validate(['name'=>'required|string|max:250','description'=>'nullable|string|max:2000','alt_text'=>'required|string|max:255','caption'=>'nullable|string|max:255','slug'=>['required','string','max:255','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',Rule::unique('media_library_images','design_slug')->ignore($media->id)],'tags'=>'nullable|string|max:500','group_id'=>'nullable|integer|exists:media_design_groups,id','published'=>'required|boolean']);
        if ($data['published']) {
            $path = \App\Support\PublicMedia::normalizePath((string) $media->path);
            if (!$path || !Storage::disk('public')->exists($path) || Storage::disk('public')->size($path) > 20*1024*1024) {
                throw ValidationException::withMessages(['published'=>'The original image must exist in Media Gallery and be no larger than 20 MB.']);
            }
        }
        $thumbnail = $media->design_thumbnail_path ?: \App\Support\DesignThumbnail::create($media->path);
        $media->update(['design_thumbnail_path'=>$thumbnail,'name'=>$data['name'],'description'=>$data['description'] ?? null,'alt_text'=>$data['alt_text'],... (array_key_exists('caption',$data)?['caption'=>$data['caption']]:[]),'design_slug'=>$data['slug'],'design_tags'=>$data['tags'] ?? null,'design_group_id'=>$data['group_id'] ?? null,'design_published'=>$data['published'],'is_design'=>true]);
        return response()->json(['data'=>ExistingDesigns::payload($media->load('designGroup:id,name'))]);
    }
    public function storeGroup(Request $request) { return $this->saveGroup($request,new MediaDesignGroup); }
    public function updateGroup(Request $request, MediaDesignGroup $group) { return $this->saveGroup($request,$group); }
    private function saveGroup(Request $request,MediaDesignGroup $group)
    {
        $data=$request->validate(['name'=>'required|string|max:255','description'=>'nullable|string|max:2000','slug'=>['required','string','max:255','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',Rule::unique('media_design_groups','slug')->ignore($group->id)],'tags'=>'nullable|string|max:500','published'=>'required|boolean']);
        $group->fill($data)->save();
        return response()->json(['data'=>$this->groupPayload($group->loadCount('images')->load(['images'=>fn($q)=>$q->orderByDesc('id')->limit(3)]))]);
    }
    private function groupPayload(MediaDesignGroup $group): array
    {
        return ['id'=>$group->id,'name'=>$group->name,'slug'=>$group->slug,'description'=>$group->description,'tags'=>$group->tags,'published'=>$group->published,'count'=>$group->images_count,'covers'=>$group->images->map(fn($image)=>ExistingDesigns::payload($image))->all()];
    }
}
