<?php

namespace App\Services\Storefront;

use App\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ContactMessageWriter
{
    /** Called only with validated, explicitly selected fields. */
    public function save(Request $request, array $attributes): ContactMessage
    {
        $hashKey = (string) config('app.key');
        $ip = $request->ip();
        $userAgent = trim((string) $request->userAgent());

        // A contact attachment is private, never published under /storage or /media.
        // Keep the database and uploaded file together; delete any orphan on failure.
        $storedPath = null;
        try {
            $contact = DB::transaction(function () use ($request, $attributes, $ip, $hashKey, $userAgent, &$storedPath): ContactMessage {
                $customer = $request->user('web');
                $contact = new ContactMessage([
                    ...$attributes,
                    'status' => ContactMessage::STATUS_NEW,
                    'ip_hash' => $ip ? hash_hmac('sha256', $ip, $hashKey) : null,
                    'user_agent_hash' => $userAgent !== '' ? hash_hmac('sha256', $userAgent, $hashKey) : null,
                ]);

                // Ownership is assigned by the authenticated session, never the submitted email or ID.
                if ($customer && $customer->isCustomer() && $customer->hasVerifiedEmail()) {
                    $contact->customer_user_id = $customer->getKey();
                }
                $contact->save();

                if ($request->hasFile('attachment')) {
                    $file = $request->file('attachment');
                    $storedPath = $file->store('contact-messages/'.$contact->id, 'local');
                    if (! is_string($storedPath) || $storedPath === '') {
                        throw new RuntimeException('The contact attachment could not be saved.');
                    }

                    $contact->update([
                        'attachment_path' => $storedPath,
                        'attachment_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, ''),
                        'attachment_mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                        'attachment_size' => $file->getSize(),
                    ]);
                }

                return $contact;
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath) && $storedPath !== '') {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }

        return $contact;
    }
}
