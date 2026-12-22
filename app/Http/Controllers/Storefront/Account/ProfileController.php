<?php

namespace App\Http\Controllers\Storefront\Account;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Http\Requests\Storefront\Account\UpdatePasswordRequest;
use App\Http\Requests\Storefront\Account\UpdateProfileRequest;
use App\Services\Email\TransactionalEmailManager;
use App\Services\Storefront\CustomerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    public function __construct(
        private readonly CustomerAccountService $accountService,
        private readonly TransactionalEmailManager $emails,
    ) {
    }

    public function edit(Request $request): View
    {
        return view('storefront.account.profile', [
            'seo' => [
                'title' => 'Profile & Security | NextPlay Sportswear',
                'description' => 'Update your customer profile and password securely.',
                'robots' => 'noindex, nofollow',
            ],
            'account' => $this->accountService->dashboard($request->user()),
            'navigation' => $this->accountService->accountNavigation(),
            'options' => $this->accountService->profileOptions(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        [$updated, $oldEmail, $emailChanged] = DB::transaction(function () use ($user, $data, $request): array {
            $locked = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->isCustomer(), 403);
            $oldEmail = (string) $locked->email;
            $submittedEmail = Str::lower($data['email']);
            $emailChanged = Str::lower($oldEmail) !== $submittedEmail;

            if ($emailChanged) {
                $password = $request->input('current_password');
                if (! is_string($password) || Str::length($password) > 255
                    || ! Hash::check($password, $locked->getAuthPassword())) {
                    throw ValidationException::withMessages([
                        'current_password' => 'Enter your current password to change your email address.',
                    ])->errorBag('profileEmailChange');
                }

                // A link issued for the previous address must not survive the change.
                Password::broker('users')->deleteToken($locked);
                $locked->email_verified_at = config('security.email_verification.enabled', false) ? null : now();
                $locked->remember_token = Str::random(60);
                $locked->auth_session_version = ((int) $locked->auth_session_version) + 1;
            }

            $locked->fill([
                'name' => $this->clean($data['name']),
                'email' => $emailChanged ? $submittedEmail : $oldEmail,
                'phone' => $this->clean($data['phone'] ?? ''),
                'company_name' => $this->clean($data['company_name'] ?? ''),
                'preferred_sport' => $data['preferred_sport'] ?? null,
                'marketing_consent' => $request->boolean('marketing_consent'),
            ])->save();

            return [$locked, $oldEmail, $emailChanged];
        });

        $user->setRawAttributes($updated->getAttributes(), true);

        if ($emailChanged) {
            $this->rotateCurrentSession($request, (int) $user->auth_session_version);
            $this->emails->emailAddressChanged($user, $oldEmail);

            if (! config('security.email_verification.enabled', false)) {
                return back()->with(
                    'status',
                    'Your profile and email address have been updated successfully.'
                );
            }

            try {
                $user->sendEmailVerificationNotification();

                return redirect()
                    ->route('verification.notice')
                    ->with('status', 'verification-link-sent');
            } catch (Throwable $exception) {
                report($exception);

                return redirect()
                    ->route('verification.notice')
                    ->with(
                        'verification_delivery_failed',
                        'Your profile was updated, but we could not send the verification email to your new address. Please use the resend button.'
                    );
            }
        }

        return back()->with('status', 'Your profile has been updated securely.');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        $newPasswordHash = Hash::make($request->validated('password'));
        $updated = DB::transaction(function () use ($user, $newPasswordHash) {
            $locked = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->isCustomer(), 403);
            // Validation checked the authenticated snapshot. Do not update a
            // credential that another request changed before this write.
            if (! hash_equals($user->getAuthPassword(), $locked->getAuthPassword())
                || (int) $user->auth_session_version !== (int) $locked->auth_session_version) {
                throw ValidationException::withMessages([
                    'current_password' => 'Your account security changed. Sign in again before changing your password.',
                ]);
            }

            $locked->forceFill([
                'password' => $newPasswordHash,
                'remember_token' => Str::random(60),
                'auth_session_version' => ((int) $locked->auth_session_version) + 1,
            ])->save();
            Password::broker('users')->deleteToken($locked);

            return $locked;
        });

        // The current browser stays signed in, but its old session ID and all
        // other sessions/remember cookies are no longer valid.
        $user->setRawAttributes($updated->getAttributes(), true);
        $this->rotateCurrentSession($request, (int) $user->auth_session_version);

        $this->emails->passwordChanged($user);

        return back()->with('password_status', 'Your password has been updated.');
    }

    private function rotateCurrentSession(Request $request, int $version): void
    {
        $request->session()->regenerate(true);
        $request->session()->put(EnforceCustomerSessionVersion::SESSION_KEY, $version);
    }

    private function clean(?string $value): ?string
    {
        $cleaned = trim(strip_tags((string) $value));

        return $cleaned === '' ? null : $cleaned;
    }
}
