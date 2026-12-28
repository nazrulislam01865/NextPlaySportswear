<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

final class CustomerPasswordResetService
{
    public function __construct(
        private readonly TransactionalEmailManager $emails,
    ) {
    }

    public function sendResetLink(string $email): string
    {
        $broker = Password::broker('users');
        $recipient = null;
        $resetToken = null;

        // Serialize token creation with invoice setup, but do not hold a DB
        // lock during email delivery. Laravel's timing floor remains in use.
        $status = DB::transaction(function () use ($email, $broker, &$recipient, &$resetToken): string {
            User::query()->where('email', $email)->lockForUpdate()->first(['id']);

            return $broker->sendResetLink($this->customerCredentials($email),
                function (User $user, #[\SensitiveParameter] string $token) use (&$recipient, &$resetToken): void {
                    $recipient = $user;
                    $resetToken = $token;
                });
        });

        if ($status === Password::ResetLinkSent && $recipient instanceof User && is_string($resetToken)) {
            try {
                $recipient->sendPasswordResetNotification($resetToken);
                event(new PasswordResetLinkSent($recipient));
            } catch (Throwable $exception) {
                // Do not delete a newer token requested during delivery.
                DB::transaction(function () use ($recipient, $broker, $resetToken): void {
                    $current = User::query()->whereKey($recipient->id)->lockForUpdate()->first();
                    if ($current && $current->email === $recipient->email && $broker->tokenExists($current, $resetToken)) {
                        $broker->deleteToken($current);
                    }
                });
                throw $exception;
            }
        }

        return $status;
    }

    /** Only invoice-provisioned accounts may receive an automatic setup token. */
    public function pendingInvoiceSetupLink(User $user, string $invoiceEmail): ?string
    {
        return DB::transaction(function () use ($user, $invoiceEmail): ?string {
            $customer = User::query()->whereKey($user->id)->lockForUpdate()->first();
            if (! $customer || ! $customer->isCustomer() || ! $customer->invoice_account_setup_pending
                || strcasecmp($customer->email, $invoiceEmail) !== 0) {
                return null;
            }
            $broker = Password::broker('users');
            // Never replace a still-valid password-reset token, regardless of
            // whether it came from a previous invoice email or a user request.
            $createdAt = DB::connection(config('auth.passwords.users.connection'))
                ->table(config('auth.passwords.users.table', 'password_reset_tokens'))
                ->where('email', $customer->getEmailForPasswordReset())->value('created_at');
            $expiration = max(1, (int) config('auth.passwords.users.expire', 15));
            if (($createdAt && Carbon::parse($createdAt)->addMinutes($expiration)->isFuture())
                || $broker->getRepository()->recentlyCreatedToken($customer)) {
                return null;
            }
            $token = $broker->createToken($customer);

            return route('password.reset', ['token' => $token, 'email' => $customer->getEmailForPasswordReset()]);
        });
    }

    public function resetLinkIsValid(string $email, string $token): bool
    {
        $broker = Password::broker('users');

        return $broker->getTimebox()->call(function () use ($broker, $email, $token): bool {
            $customer = $this->activeCustomer($email);

            return $customer !== null && $broker->tokenExists($customer, $token);
        }, (int) config('auth.timebox_duration', 200000));
    }

    public function resetPassword(string $email, string $token, #[\SensitiveParameter] string $password): string
    {
        $changedCustomer = null;
        $verifiedNow = false;

        $status = DB::transaction(function () use ($email, $token, $password, &$changedCustomer, &$verifiedNow): string {
            // Serialize token use with other resets and signed-in password or
            // email changes. Keep Laravel's token consumption inside the lock.
            User::query()->where('email', $email)->lockForUpdate()->first(['id']);

            return Password::broker('users')->reset(
                [
                    ...$this->customerCredentials($email),
                    'password' => $password,
                    'password_confirmation' => $password,
                    'token' => $token,
                ],
                function (User $user, #[\SensitiveParameter] string $newPassword) use (&$changedCustomer, &$verifiedNow): void {
                    $attributes = [
                        'password' => Hash::make($newPassword),
                        'remember_token' => Str::random(60),
                        'auth_session_version' => ((int) $user->auth_session_version) + 1,
                    ];
                    if ($user->invoice_account_setup_pending) {
                        // A successfully consumed, emailed, single-use broker
                        // token proves ownership of the current recovery email.
                        $attributes['invoice_account_setup_pending'] = false;
                        if ($user->email_verified_at === null) {
                            $attributes['email_verified_at'] = now();
                            $verifiedNow = true;
                        }
                    }
                    $user->forceFill($attributes)->save();

                    $changedCustomer = $user;
                },
            );
        });

        if ($status === Password::PasswordReset && $changedCustomer instanceof User) {
            event(new PasswordReset($changedCustomer));
            if ($verifiedNow) {
                event(new Verified($changedCustomer));
            }
            $this->emails->passwordChanged($changedCustomer);
        }

        return $status;
    }

    /** @return array{email: string, role: string, is_active: bool} */
    private function customerCredentials(string $email): array
    {
        return ['email' => $email, 'role' => 'customer', 'is_active' => true];
    }

    private function activeCustomer(string $email): ?User
    {
        return User::query()->where($this->customerCredentials($email))->first();
    }
}
