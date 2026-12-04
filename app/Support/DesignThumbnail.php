<?php
namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** Generate small previews on writes only; originals remain the gallery asset. */
final class DesignThumbnail
{
    public static function create(?string $path): ?string
    {
        if (!$path || !function_exists('imagewebp') || !function_exists('imagecreatefromstring')) return null;
        $disk=Storage::disk('public');
        $path=PublicMedia::normalizePath($path);
        try {
            if (!$disk->exists($path) || $disk->size($path)>20*1024*1024) return null;
            $file=$disk->path($path);
            $dimensions=@getimagesize($file);
            if (!$dimensions || $dimensions[0]*$dimensions[1]>12000000) return null;
            if (max($dimensions[0],$dimensions[1])<=480) return null;
            $source=@imagecreatefromstring($disk->get($path));
            if (!$source) return null;
            $scale=480/max($dimensions[0],$dimensions[1]);
            $width=max(1,(int) round($dimensions[0]*$scale));
            $height=max(1,(int) round($dimensions[1]*$scale));
            $target=imagecreatetruecolor($width,$height);
            if (!$target) { imagedestroy($source); return null; }
            imagealphablending($target,false); imagesavealpha($target,true);
            imagecopyresampled($target,$source,0,0,0,0,$width,$height,$dimensions[0],$dimensions[1]);
            ob_start();
            try { $ok=imagewebp($target,null,82); $bytes=ob_get_contents(); }
            finally { ob_end_clean(); imagedestroy($source); imagedestroy($target); }
            if (!$ok || !$bytes) return null;
            $thumbnail=dirname($path).'/design-thumbnails/'.hash('sha256',$path).'.webp';
            return $disk->put($thumbnail,$bytes) ? $thumbnail : null;
        } catch (\Throwable $exception) { report($exception); return null; }
    }
}
