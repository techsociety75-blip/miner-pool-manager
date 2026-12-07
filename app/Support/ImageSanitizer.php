<?php

namespace App\Support;

class ImageSanitizer
{
    /** Largest side we keep; bigger images are scaled down. */
    public const MAX_SIDE = 512;

    /**
     * Decode with GD and re-encode as a brand-new JPEG.
     * Returns null if the bytes are not a real JPEG/PNG/WebP image.
     */
    public static function toJpeg(string $path): ?string
    {
        $info = @getimagesize($path);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }

        $src = @imagecreatefromstring((string) file_get_contents($path));
        if ($src === false) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        // White background so transparent PNGs don't turn black.
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 85);
        $out = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $out !== '' ? $out : null;
    }
}
