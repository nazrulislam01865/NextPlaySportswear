<?php

namespace App\Http\Controllers\Storefront\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\Account\StoreAddressRequest;
use App\Models\CustomerAddress;
use App\Services\Storefront\CustomerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AddressController extends Controller
{
    public function __construct(private readonly CustomerAccountService $accountService)
    {
    }

    public function index(Request $request): View
    {
        $book = $this->accountService->addressBook($request->user());
        $editingAddress = null;
        if ($request->has('edit')) {
            $editingAddress = $book['addresses']->firstWhere('id', $request->integer('edit'));
            abort_unless($editingAddress, 404);
        }

        return view('storefront.account.addresses', [
            'seo' => $this->seo(),
            'account' => $this->accountService->dashboard($request->user()),
            'navigation' => $this->accountService->accountNavigation(),
            'addressBook' => $book,
            'editingAddress' => $editingAddress,
            'showAddressForm' => $editingAddress !== null || $request->boolean('add'),
        ]);
    }

    public function store(StoreAddressRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $this->cleanAddressData($request->validated());
        $makeDefault = $request->boolean('is_default') || $user->customerAddresses()->doesntExist();

        if ($makeDefault) {
            $user->customerAddresses()->where('type', $data['type'])->update(['is_default' => false]);
        }

        $user->customerAddresses()->create(array_merge($data, ['is_default' => $makeDefault]));

        return redirect()->route('account.addresses.index')->with('status', 'Address saved successfully.');
    }

    public function update(StoreAddressRequest $request, CustomerAddress $address): RedirectResponse
    {
        $user = $request->user();
        abort_unless($address->user_id === $user->id, 404);
        $data = $this->cleanAddressData($request->validated());
        $data['is_default'] = $request->boolean('is_default');

        DB::transaction(function () use ($user, $address, $data): void {
            $ownedAddress = $user->customerAddresses()->whereKey($address->getKey())->lockForUpdate()->firstOrFail();
            if ($data['is_default']) {
                $user->customerAddresses()->where('type', $data['type'])->where('id', '!=', $ownedAddress->getKey())
                    ->update(['is_default' => false]);
            }
            $ownedAddress->update($data);
        });

        return redirect()->route('account.addresses.index')->with('status', 'Address updated successfully.');
    }

    public function makeDefault(Request $request, CustomerAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 404);

        $request->user()->customerAddresses()
            ->where('type', $address->type)
            ->update(['is_default' => false]);

        $address->forceFill(['is_default' => true])->save();

        return back()->with('status', 'Default address updated.');
    }

    public function destroy(Request $request, CustomerAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 404);

        $address->delete();

        return back()->with('status', 'Address removed from your account.');
    }

    /**
     * @return array<string, string>
     */
    private function seo(): array
    {
        return [
            'title' => 'Saved Addresses | NextPlay Sportswear',
            'description' => 'Manage saved shipping and billing addresses for faster NextPlay checkout.',
            'robots' => 'noindex, nofollow',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanAddressData(array $data): array
    {
        unset($data['recipient_name']); // Display-only combination, stored in the existing name columns.

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = Str::of($value)->stripTags()->trim()->toString();
            }
        }

        return $data;
    }
}
