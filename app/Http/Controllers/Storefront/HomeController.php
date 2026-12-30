<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\HomePageService;
use App\Services\Storefront\CategoryCatalogService;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class HomeController extends Controller
{
    public function __construct(
        private readonly HomePageService $homePageService
    ) {
    }

    public function __invoke(Request $request): View
    {
        $tab = $request->query('gear');
        $page = filter_var($request->query('gear_page', 1), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => ProductCatalogService::HOMEPAGE_GEAR_MAX_PAGE],
        ]) ?: 1;
        return view('storefront.home', $this->homePageService->getHomePageData(is_string($tab) ? $tab : null, $page));
    }

    public function gear(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'gear' => ['required', 'string', 'in:featured,latest,best-selling'],
            'gear_page' => ['sometimes', 'integer', 'min:1', 'max:'.ProductCatalogService::HOMEPAGE_GEAR_MAX_PAGE],
            // An already-open page from the previous build must not replace
            // its accumulated cards with a stale/background refresh response.
            'refresh' => ['prohibited'], 'signature' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return response()->json(['message'=>'Invalid homepage collection request.', 'errors'=>$validator->errors()], 422)->header('Cache-Control', 'private, no-store');
        }
        $data = $validator->validated();
        $tab = $data['gear'];
        $page = (int) ($data['gear_page'] ?? 1);
        $feed = $this->homePageService->gear($tab, $page, true);
        if ($feed['active'] !== $tab) {
            return response()->json(['message' => 'This collection is unavailable.'], 404)
                ->header('Cache-Control', 'private, no-store');
        }
        $payload = [
            'active' => $feed['active'],
            'page' => $feed['page'],
            'nextPage' => $feed['nextPage'],
            'html' => view('components.storefront.home.studio.gear-cards', ['products' => $feed['products']])->render(),
        ];
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    public function categoryPreview(Request $request, string $slug, CategoryCatalogService $catalog): JsonResponse
    {
        $category = $catalog->findBySlug($slug, false);
        abort_if($category === null, 404);
        $items = $request->query('view') === 'sport'
            ? $catalog->homepageSportPreview($category)
            : $catalog->homepagePreview($category);
        return response()->json(['items' => $items])->header('Cache-Control', 'private, no-store');
    }

    public function latestProducts(Request $request): JsonResponse
    {
        $feed = $this->homePageService->latestProductsFeed();
        $currentSignature = trim((string) $request->query('signature', ''));
        $changed = $currentSignature === '' || ! hash_equals($feed['signature'], $currentSignature);

        $payload = [
            'changed' => $changed,
            'signature' => $feed['signature'],
            'checked_at' => now()->toIso8601String(),
        ];

        if ($changed) {
            $payload['html'] = view('components.storefront.home.latest-products', [
                'products' => $feed['products'],
                'section' => $feed['section'],
                'signature' => $feed['signature'],
            ])->render();
        }

        return response()->json($payload)->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
