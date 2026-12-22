<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Data\EmailMessage;
use App\Http\Controllers\Controller;
use App\Services\Email\CentralEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Verify ownership before any customer account is created. No database schema changes. */
final class RegistrationEmailCodeController extends Controller
{
    public const SESSION_KEY = 'storefront.registration.email_code';
    private const CODE_SECONDS = 600;
    private const VERIFIED_SECONDS = 1200;
    private const RESEND_SECONDS = 45;
    private const MAX_ATTEMPTS = 5;

    /** The test code is available ONLY with an explicit local/testing preview flag. */
    public static function localPreviewEnabled(): bool
    {
        return app()->environment('local', 'testing')
            && (bool) config('security.registration_otp_preview', false);
    }

    public function send(Request $request, CentralEmailService $emails): RedirectResponse
    {
        $email = strtolower(trim((string) $request->input('email')));
        $validator = Validator::make(['email' => $email], [
            // Account existence is not disclosed until the mailbox is proven.
            'email' => ['required', 'email:rfc', 'max:255'],
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(route('register'));
        }

        $existing = $request->session()->get(self::SESSION_KEY);
        if (is_array($existing) && (int) ($existing['resend_after'] ?? 0) > now()->getTimestamp()) {
            throw ValidationException::withMessages(['email' => 'Please wait before requesting another verification code.'])
                ->redirectTo(route('register'));
        }

        $preview = self::localPreviewEnabled();
        if (! $preview && ! $emails->enabled()) {
            throw ValidationException::withMessages(['email' => 'Email verification is temporarily unavailable. Please try again later.'])
                ->redirectTo(route('register'));
        }

        $code = $preview ? '123456' : (string) random_int(100000, 999999);
        if (! $preview) {
            try {
                // In normal mode, show step 2 only after transport acceptance.
                $emails->sendNow(new EmailMessage(
                key: 'customer.pre-registration-code',
                recipients: [['email' => $email]],
                subject: 'Your NextPlay Sportswear verification code',
                heading: 'Verify your email address',
                introLines: [
                    'Use this six-digit code to continue creating your NextPlay Sportswear account.',
                    'Do not share this code with anyone.',
                ],
                details: [
                    'Verification Code' => $code,
                    'Code Expires' => '10 minutes',
                ],
                outroLines: ['If you did not request this code, you can safely ignore this email.'],
                ));
            } catch (Throwable $exception) {
                report($exception);
                throw ValidationException::withMessages(['email' => 'We could not send your verification code. Please try again shortly.'])
                    ->redirectTo(route('register'));
            }
        }

        $request->session()->put(self::SESSION_KEY, [
            'email' => $email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->getTimestamp() + self::CODE_SECONDS,
            'resend_after' => now()->getTimestamp() + self::RESEND_SECONDS,
            'attempts' => 0,
            'verified_at' => null,
        ]);

        return $preview
            ? redirect()->route('register')
            : redirect()->route('register')->with('status', 'Check your inbox for the six-digit verification code.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->only('code'), ['code' => ['required', 'digits:6']]);
        // A submitted one-time code must not be flashed back into the session.
        $request->merge(['code' => null]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(route('register'));
        }
        $data = $validator->validated();
        $state = $request->session()->get(self::SESSION_KEY);
        if (! is_array($state) || empty($state['code_hash']) || (int) ($state['expires_at'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::SESSION_KEY);
            throw ValidationException::withMessages(['code' => 'Your code has expired. Request a new verification code.'])
                ->redirectTo(route('register'));
        }
        if ((int) ($state['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Change your email to start again.'])
                ->redirectTo(route('register'));
        }

        if (! Hash::check((string) $data['code'], (string) $state['code_hash'])) {
            $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
            $request->session()->put(self::SESSION_KEY, $state);
            throw ValidationException::withMessages(['code' => 'Incorrect verification code. Please try again.'])
                ->redirectTo(route('register'));
        }

        $state['verified_at'] = now()->getTimestamp();
        unset($state['code_hash']);
        $request->session()->put(self::SESSION_KEY, $state);

        return redirect()->route('register');
    }

    public function change(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('register');
    }

    public static function verifiedEmail(Request $request): ?string
    {
        $state = $request->session()->get(self::SESSION_KEY);
        if (! is_array($state) || empty($state['verified_at'])
            || (int) $state['verified_at'] + self::VERIFIED_SECONDS < now()->getTimestamp()) {
            return null;
        }
        $email = $state['email'] ?? null;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function step(Request $request): int
    {
        if (self::verifiedEmail($request) !== null) {
            return 3;
        }
        $state = $request->session()->get(self::SESSION_KEY);

        return is_array($state) && ! empty($state['code_hash']) && (int) ($state['expires_at'] ?? 0) >= now()->getTimestamp() ? 2 : 1;
    }
}
