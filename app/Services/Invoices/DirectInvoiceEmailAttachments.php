<?php

namespace App\Services\Invoices;

use App\Models\DirectInvoice;
use App\Models\DirectInvoiceItem;
use App\Services\Email\MailDeliveryConfiguration;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Private artwork validation and bounded, deterministic email attachment plan. */
final class DirectInvoiceEmailAttachments
{
    private const TYPES = [
        'application/pdf'=>'pdf', 'image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp',
    ];

    public function __construct(private readonly MailDeliveryConfiguration $mailConfiguration) {}

    /**
     * Server-side use only. Caller must already authorize this specific invoice/item.
     * @return array{path:string,name:string,mime:string,size:int,sha256:?string}
     */
    public function privateArtwork(DirectInvoice $invoice, DirectInvoiceItem $item, bool $verifyHash = true): array
    {
        $meta = $item->attachment;
        $prefix = 'customer-artwork/direct-invoices/'.$invoice->id.'/';
        $path = is_array($meta) ? ($meta['path'] ?? null) : null;
        if ((int) $item->direct_invoice_id !== (int) $invoice->id || !is_string($path)
            || !preg_match('#^'.preg_quote($prefix,'#').'[A-Za-z0-9][A-Za-z0-9._-]{0,100}\.(pdf|jpe?g|png|webp)$#Di', $path)) {
            throw new RuntimeException('An invoice artwork file has invalid private storage metadata. Review the draft or contact Sales support.');
        }
        try {
            $disk = Storage::disk('local');
            $root = realpath($disk->path(''));
            $diskPath = $disk->path($path);
            $resolved = realpath($diskPath);
            if (!$root || !$resolved || is_link($diskPath)
                || !str_starts_with($resolved, $root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$prefix))
                || !is_file($resolved) || !$disk->exists($path)) {
                throw new RuntimeException('Missing artwork');
            }
            $size = $disk->size($path);
            $actualMime = @(new \finfo(FILEINFO_MIME_TYPE))->file($resolved);
        } catch (Throwable) {
            // Storage backends can include local paths in their exceptions.
            // Never forward those to the admin validation or customer page.
            throw new RuntimeException('An invoice artwork file is missing or unavailable. Review the saved artwork before sending.');
        }
        $expectedSize = filter_var($meta['size'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>25*1024*1024]]);
        $mime = $meta['mime_type'] ?? null;
        if ($expectedSize === false || $size !== $expectedSize || !is_string($mime)
            || !isset(self::TYPES[$mime]) || $actualMime !== $mime) {
            throw new RuntimeException('An invoice artwork file no longer matches its saved size or file type. Review the artwork before sending.');
        }
        $expectedHash = $meta['sha256'] ?? null;
        if ($expectedHash !== null && (!is_string($expectedHash) || !preg_match('/^[a-f0-9]{64}$/D',$expectedHash))) {
            throw new RuntimeException('An invoice artwork file has invalid integrity metadata. Review the artwork before sending.');
        }
        $actualHash = $verifyHash ? @hash_file('sha256',$resolved) : null;
        if ($verifyHash && (!is_string($actualHash) || ($expectedHash !== null && !hash_equals($expectedHash,$actualHash)))) {
            throw new RuntimeException('An invoice artwork file no longer matches its saved contents. Review the artwork before sending.');
        }
        $original = basename(str_replace('\\','/', (string) ($meta['original_name'] ?? 'artwork')));
        // Keep familiar names, without control characters, hidden names, unsafe
        // extensions or duplicate filenames that email clients may overwrite.
        $stem = preg_replace('/[^\p{L}\p{N} ._-]+/u','_',pathinfo($original,PATHINFO_FILENAME)) ?: 'artwork';
        $stem = trim(mb_substr($stem,0,100), " ._") ?: 'artwork';
        $extension = strtolower(pathinfo($original,PATHINFO_EXTENSION));
        $extension = $mime === 'image/jpeg' && in_array($extension,['jpeg','jpg'],true) ? $extension : self::TYPES[$mime];
        $name = $stem.'.'.$extension;

        return ['path'=>$path,'name'=>$name,'mime'=>$mime,'size'=>$size,'sha256'=>$actualHash ?? $expectedHash];
    }

    /** Readiness checks do not read large file bodies; locked issue repeats hash validation. */
    public function assertValid(DirectInvoice $invoice, bool $verifyHash = true): void
    {
        $invoice->loadMissing('items');
        foreach ($invoice->items as $item) {
            if ($item->attachment !== null) $this->privateArtwork($invoice,$item,$verifyHash);
        }
    }

    /** @return array{attachments:array,overflow:array,attachedArtwork:int} */
    public function plan(DirectInvoice $invoice, string $pdf): array
    {
        [$maxBytes,$maxFiles] = $this->limits();
        if ($pdf === '' || strlen($pdf) > $maxBytes) {
            throw new RuntimeException('The mandatory invoice PDF exceeds the safe message size. Review invoice delivery before sending.');
        }
        $attachments = [['type'=>'data','name'=>$invoice->number.'.pdf','mime'=>'application/pdf','data'=>$pdf,'size'=>strlen($pdf)]];
        $bytes = strlen($pdf);
        $overflow = [];
        $attachedArtwork = 0;
        $invoice->loadMissing('items');

        foreach ($invoice->items as $item) {
            if ($item->attachment === null) continue;
            $file = $this->privateArtwork($invoice,$item);
            $name = 'artwork-'.((int)$item->position+1).'-'.$file['name'];
            if (count($attachments) >= $maxFiles || $bytes + $file['size'] > $maxBytes) {
                // The customer can access the immutable private artwork only
                // from the authorized invoice. Never create a public file URL.
                $overflow[] = ['name'=>$name,'size'=>$file['size']];
                continue;
            }
            $stream = Storage::disk('local')->readStream($file['path']);
            if (!is_resource($stream)) {
                throw new RuntimeException('An invoice artwork file cannot be read. Review the saved artwork before sending.');
            }
            try {
                $data = stream_get_contents($stream,$file['size']+1);
            } finally {
                fclose($stream);
            }
            // Bounded immutable in-memory copy prevents a file disappearing,
            // changing or silently being skipped during MIME generation.
            if (!is_string($data) || strlen($data) !== $file['size']
                || !hash_equals((string)$file['sha256'],hash('sha256',$data))) {
                throw new RuntimeException('An invoice artwork file changed during preparation. Review the saved artwork before sending.');
            }
            $attachments[] = ['type'=>'data','name'=>$name,'mime'=>$file['mime'],'data'=>$data,'size'=>$file['size']];
            $bytes += $file['size'];
            $attachedArtwork++;
            unset($data);
        }

        return compact('attachments','overflow','attachedArtwork');
    }

    /** @return array{0:int,1:int} Provider/conservative runtime caps including mandatory PDF. */
    private function limits(): array
    {
        $isE2a = $this->usesE2a($this->mailConfiguration->mailerName());
        $safeBytes = $isE2a ? 6*1024*1024 : 14*1024*1024;
        $safeFiles = $isE2a ? 10 : 30;
        // Settings may lower a provider limit, never enlarge the safe ceiling.
        $configured = config('transactional_email.invoice_attachments',[]);
        $bytes = min($safeBytes, max(1,(int)($configured[$isE2a?'e2a_max_bytes':'max_bytes'] ?? $safeBytes)));
        $files = min($safeFiles, max(1,(int)($configured[$isE2a?'e2a_max_files':'max_files'] ?? $safeFiles)));
        $memoryLimit = ini_parse_quantity((string)ini_get('memory_limit'));
        if ($memoryLimit > 0) {
            // MIME and base64/JSON transport copies need headroom beyond raw bytes.
            $bytes = min($bytes, max(0,intdiv($memoryLimit-memory_get_usage(true)-8*1024*1024,6)));
        }

        return [$bytes,$files];
    }

    private function usesE2a(string $mailer, array $seen = []): bool
    {
        if (isset($seen[$mailer])) return false;
        $seen[$mailer] = true;
        $config = (array) config('mail.mailers.'.$mailer, []);
        if (($config['transport'] ?? '') === 'e2a') return true;
        foreach ((array)($config['mailers'] ?? []) as $child) {
            if ($this->usesE2a((string)$child,$seen)) return true;
        }
        return false;
    }
}
