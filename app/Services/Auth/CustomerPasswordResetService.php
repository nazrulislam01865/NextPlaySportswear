<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Auth\Events\PasswordReset;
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

        try {
            // Scope the lookup inside Laravel's broker for both active and
            // unknown emails so all rejections use its timing floor.
            return $broker->sendResetLink($this->customerCredentials($email));
        } catch (Throwable $exception) {
            // The broker creates the token before delivery. Clear it when
            // delivery fails so the customer can retry rather than wait.
            if ($customer = $this->activeCustomer($email)) {
                $broker->deleteToken($customer);
            }

            throw $exception;
        }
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

        $status = DB::transaction(function () use ($email, $token, $password, &$changedCustomer): string {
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
                function (User $user, #[\SensitiveParameter] string $newPassword) use (&$changedCustomer): void {
                    $user->forceFill([
                        'password' => Hash::make($newPassword),
                        'remember_token' => Str::random(60),
                        'auth_session_version' => ((int) $user->auth_session_version) + 1,
                    ])->save();

                    $changedCustomer = $user;
                },
            );
        });

        if ($status === Password::PasswordReset && $changedCustomer instanceof User) {
            event(new PasswordReset($changedCustomer));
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
