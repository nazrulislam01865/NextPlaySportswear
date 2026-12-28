<?php

namespace App\Services\Invoices;

use App\Models\DirectInvoice;
use App\Models\User;
use App\Services\Auth\CustomerPasswordResetService;
use App\Services\Auth\CustomerRegistrationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Accounts created from invoices use the existing customer signup and reset infrastructure. */
final class DirectInvoiceCustomerProvisioner
{
    public function __construct(
        private readonly CustomerRegistrationService $registration,
        private readonly CustomerPasswordResetService $passwords,
    ) {}

    /** Admin readiness is read-only; the authoritative issue check runs under the transaction lock. */
    public function readinessMessage(DirectInvoice $invoice, bool $lock = false): ?string
    {
        $matches = $this->matches($invoice, $lock);
        if ($matches->count() > 1) {
            return 'More than one account matches this email. Resolve the account records before issuing this invoice.';
        }
        $customer = $matches->first();
        // Some SQL collations also match accent-insensitive lookalikes.
        // Check the exact normalized address before linking any account.
        if ($customer && Str::lower(trim($customer->email)) !== Str::lower(trim($invoice->customer_email))) {
            return 'An account with a similar email exists. Confirm the exact customer email before issuing this invoice.';
        }
        if ($invoice->user_id && (! $customer || (int) $customer->id !== (int) $invoice->user_id)) {
            return 'Customer identity changed. Edit this draft and choose the intended customer again.';
        }
        if ($customer && ! $customer->isCustomer()) {
            return 'This email belongs to an inactive or non-customer account. Choose an active customer or use another customer email.';
        }
        if ($customer && $customer->email_verified_at === null && ! $customer->invoice_account_setup_pending) {
            return 'The linked customer must verify their email before this invoice can be issued.';
        }

        return null;
    }

    /** Must run inside the locked issue transaction. Never mutate an existing customer profile. */
    public function linkForIssuance(DirectInvoice $invoice): User
    {
        if ($message = $this->readinessMessage($invoice, true)) {
            throw ValidationException::withMessages(['invoice' => $message]);
        }
        $customer = $this->matches($invoice, true)->first();
        if (! $customer) {
            try {
                $customer = $this->registration->register([
                    'name' => $invoice->customer_name,
                    'email' => Str::lower(trim($invoice->customer_email)),
                    // Not sent, stored in plaintext, or used as a login credential.
                    'password' => Str::random(64),
                ], invoiceProvisioned: true);
            } catch (UniqueConstraintViolationException) {
                // The nested registration transaction rolls back its savepoint.
                // Never silently seize a concurrent account, especially across roles.
                throw ValidationException::withMessages(['invoice' => 'An account was created for this email concurrently. Refresh the draft and confirm the intended customer before issuing.']);
            }
        }
        $invoice->user_id = $customer->id;
        $invoice->setRelation('user', $customer);

        return $customer;
    }

    public function awaitsVerification(DirectInvoice $invoice): bool
    {
        $user = $this->linkedCustomer($invoice);

        return $user && $user->email_verified_at === null;
    }

    public function awaitsPasswordSetup(DirectInvoice $invoice): bool
    {
        return (bool) $this->linkedCustomer($invoice)?->invoice_account_setup_pending;
    }

    /** One-time existing password broker token, generated only when preparing delivery. */
    public function passwordSetupLink(DirectInvoice $invoice): ?string
    {
        $user = $this->linkedCustomer($invoice);
        if (! $user || ! $user->invoice_account_setup_pending) {
            return null;
        }

        return $this->passwords->pendingInvoiceSetupLink($user, $invoice->customer_email);
    }

    private function linkedCustomer(DirectInvoice $invoice): ?User
    {
        if (! $invoice->user_id) {
            return null;
        }
        $user = $invoice->user()->first();

        return $user && $user->isCustomer()
            && strcasecmp($invoice->customer_email, $user->email) === 0 ? $user : null;
    }

    private function matches(DirectInvoice $invoice, bool $lock): \Illuminate\Support\Collection
    {
        // Check all roles and case variants, not just active customers.
        return User::query()->whereRaw('LOWER(email) = ?', [Str::lower(trim($invoice->customer_email))])
            ->when($lock, fn ($query) => $query->lockForUpdate())->orderBy('id')->limit(2)->get();
    }
}
