<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RewardProgramSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class RewardProgramController extends Controller
{
    public function edit(): View
    {
        return view('admin.rewards.edit', [
            'settings' => RewardProgramSetting::current(),
            'canManageRewards' => (bool) auth('admin')->user()?->canAdmin('customers.manage'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $fields = RewardProgramSetting::AMOUNT_FIELDS;
        $hasGbp = is_array($request->input('regional_amounts.GBP'))
            && collect($request->input('regional_amounts.GBP'))->contains(fn ($value) => filled($value));
        $rules = [
            'is_active' => ['nullable', 'boolean'],
            'referral_enabled' => ['nullable', 'boolean'],
            'regional_amounts' => ['sometimes', 'array:GBP'],
            'regional_amounts.GBP' => ['sometimes', 'array:'.implode(',', $fields)],
        ];
        foreach ($fields as $field) {
            $range = ['numeric', 'decimal:0,2', $field === 'default_progress_target' ? 'min:0.01' : 'min:0', 'max:999999.99'];
            $rules[$field] = ['required', ...$range];
            $rules['regional_amounts.GBP.'.$field] = [$hasGbp ? 'required' : 'nullable', ...$range];
        }

        $validated = $request->validate($rules, [
            'regional_amounts.GBP.*.required' => 'Enter all five UK amounts, or leave all five blank to disable the UK offer.',
        ]);
        $settings = RewardProgramSetting::current();
        $changes = [
            ...Arr::only($validated, $fields), // The original columns are USD, not a currency-neutral fallback.
            'is_active' => $request->boolean('is_active'),
            'referral_enabled' => $request->boolean('referral_enabled'),
            'updated_by' => $request->user('admin')?->id,
        ];
        if (isset($validated['regional_amounts']['GBP'])) {
            $regional = $settings->regional_amounts ?? [];
            if ($hasGbp) {
                $regional['GBP'] = Arr::only($validated['regional_amounts']['GBP'], $fields);
            } else {
                unset($regional['GBP']);
            }
            $changes['regional_amounts'] = $regional ?: null;
        }
        $settings->update($changes);

        return redirect()->route('admin.reward-program.edit')->with('status', 'Rewards programme settings updated.');
    }
}
