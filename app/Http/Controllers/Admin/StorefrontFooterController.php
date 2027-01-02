<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorefrontFooterRequest;
use App\Models\Menu;
use App\Services\Storefront\StorefrontFooterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class StorefrontFooterController extends Controller
{
    public function edit(StorefrontFooterService $service): View
    {
        $admin = auth('admin')->user();
        abort_unless($admin?->canAdmin('header_topbar.view'), 403);
        $menus = Menu::query()->whereIn('location', array_map(static fn ($key) => str_replace('_', '-', $key), array_keys(StorefrontFooterService::SOURCES)))
            ->orderBy('id')->get(['id', 'location'])->groupBy('location')->map->first();

        return view('admin.storefront-footer.edit', [
            'settings' => $service->settings(), 'canManage' => $admin->canAdmin('header_topbar.manage'),
            'menus' => $admin->canAdmin('menus.manage') ? $menus : collect(),
            'configuredSources' => $menus->keys()->map(static fn ($location) => str_replace('-', '_', $location))->all(),
        ]);
    }

    public function update(StorefrontFooterRequest $request, StorefrontFooterService $service): RedirectResponse
    {
        $service->update($request->validated('block'), $request->validated(), $request->user('admin')->id);

        return redirect()->route('admin.footer-settings.edit')->with('status', 'Footer section saved.');
    }
}
