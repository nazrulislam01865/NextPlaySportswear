<?php
namespace App\Http\Controllers\Storefront;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ExistingDesigns;
use Illuminate\Http\Request;
class ExistingDesignController extends Controller
{
    public function index(Request $request,string $slug)
    {
        $data=$request->validate(['q'=>'nullable|string|max:150','page'=>'nullable|integer|min:1','group'=>'nullable|integer|min:1','type'=>'nullable|in:images,groups']);
        $product=Product::query()->published()->where('slug',$slug)->firstOrFail(['id','existing_designs']);
        $assignments=$product->existing_designs ?? [];
        if (($data['type'] ?? 'images') === 'groups') {
            $groups=\App\Models\MediaDesignGroup::query()->where('published',true)->whereIn('id',$assignments['groups'] ?? [])
                ->whereIn('id', ExistingDesigns::available($assignments)->select('design_group_id'))
                ->orderBy('id');
            $pageNumber = $data['page'] ?? 1;
            do {
                $page = (clone $groups)->simplePaginate(9, ['id','name'], 'page', $pageNumber++);
                $eligible = $page->getCollection()->filter(fn($group)=>ExistingDesigns::hasAvailable(['groups'=>[$group->id]]))->values();
            } while ($eligible->isEmpty() && $page->hasMorePages());
            return response()->json(['data'=>$eligible,'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null]);
        }
        $query=ExistingDesigns::available($assignments);
        if (!empty($data['group'])) $query->where('design_group_id',$data['group']);
        if (trim($data['q'] ?? '') !== '') {
            $like='%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($data['q']), 'UTF-8')).'%';
            $query->where(function ($q) use ($like) {
                foreach (['name','design_tags','alt_text','description','caption','original_filename'] as $column) $q->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'",[$like]);
                $q->orWhereHas('designGroup',fn($group)=>$group->whereRaw("LOWER(name) LIKE ? ESCAPE '!'",[$like]));
            });
        }
        $query->orderByDesc('id');
        $pageNumber = $data['page'] ?? 1;
        do {
            $page = (clone $query)->simplePaginate(9, ['*'], 'page', $pageNumber++);
            $eligible = $page->getCollection()->filter(fn($image)=>ExistingDesigns::hasStoredOriginal($image))->values();
        } while ($eligible->isEmpty() && $page->hasMorePages());
        return response()->json(['data'=>$eligible->map(fn($image)=>['id'=>$image->id,'name'=>$image->name,'alt_text'=>$image->alt_text,'url'=>$image->design_thumbnail_path && \Illuminate\Support\Facades\Storage::disk('public')->exists(\App\Support\PublicMedia::normalizePath($image->design_thumbnail_path)) ? \App\Support\PublicMedia::storedPathUrl($image->design_thumbnail_path) : $image->publicUrl(),'preview_url'=>$image->publicUrl(),'description'=>$image->description,'group_id'=>$image->design_group_id]),'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null]);
    }
}
