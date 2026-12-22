<?php

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;

final class PrivateFileType
{
    /** Read only a bounded header from private storage; do not materialize the original file. */
    public static function detect(FilesystemAdapter $disk, string $path): ?string
    {
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }
        try {
            $header = fread($stream, 65536);
            return is_string($header) && $header !== ''
                ? ((new \finfo(FILEINFO_MIME_TYPE))->buffer($header) ?: null)
                : null;
        } finally {
            fclose($stream);
        }
    }
}
