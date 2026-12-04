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
        $product=Product::query()->published()->where('slug',$slug)->where('artwork_upload_enabled',true)->firstOrFail(['id','existing_designs']);
        $assignments=$product->existing_designs ?? [];
        if (($data['type'] ?? 'images') === 'groups') {
            $page=\App\Models\MediaDesignGroup::query()->where('published',true)->whereIn('id',$assignments['groups'] ?? [])
                ->whereHas('images',fn($q)=>$q->where('design_published',true)->whereIn('mime_type',ExistingDesigns::MIMES)->whereNotNull('path')->where('path','<>',''))
                ->orderBy('id')->simplePaginate(9,['id','name']);
            return response()->json(['data'=>$page->items(),'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null]);
        }
        $query=ExistingDesigns::available($assignments);
        if (!empty($data['group'])) $query->where('design_group_id',$data['group']);
        if (!empty($data['q'])) { $like='%'.addcslashes(trim($data['q']),'%_\\').'%'; $query->where(fn($q)=>$q->where('name','like',$like)->orWhere('design_tags','like',$like)->orWhere('alt_text','like',$like)); }
        $page=$query->orderByDesc('id')->simplePaginate(9);
        return response()->json(['data'=>$page->getCollection()->map(fn($image)=>['id'=>$image->id,'name'=>$image->name,'alt_text'=>$image->alt_text,'url'=>$image->design_thumbnail_path ? \App\Support\PublicMedia::storedPathUrl($image->design_thumbnail_path) : $image->publicUrl(),'description'=>$image->description,'group_id'=>$image->design_group_id]),'next_page'=>$page->hasMorePages()?$page->currentPage()+1:null]);
    }
}
