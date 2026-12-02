<?php

namespace App\Services\Listings;

use GdImage;
use RuntimeException;

/**
 * Re-encodes uploads to WebP in fixed sizes. Re-encoding strips EXIF (incl. GPS) and neutralises
 * anything that isn't a real image. Also computes a 64-bit difference hash for duplicate detection.
 */
class ImageProcessor
{
    public const SIZES = ['thumb' => 400, 'medium' => 960, 'large' => 1600];

    public const QUALITY = 80;

    /** @return array{variants: array<string,string>, width:int, height:int, phash:string} binary webp data per variant */
    public function process(string $sourcePath): array
    {
        $info = @getimagesize($sourcePath);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Unsupported or corrupt image.');
        }
        if ($info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('Image resolution too large.');
        }

        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
        };
        if (! $img) {
            throw new RuntimeException('Could not decode image.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $img = $this->orient($img, $sourcePath);
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $variants = [];
        foreach (self::SIZES as $name => $maxW) {
            $variants[$name] = $this->encode($this->resize($img, min($maxW, $w)));
        }
        $phash = $this->dhash($img);
        imagedestroy($img);

        return ['variants' => $variants, 'width' => $w, 'height' => $h, 'phash' => $phash];
    }

    private function resize(GdImage $img, int $targetW): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $targetH = max(1, (int) round($h * $targetW / $w));
        $out = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $targetW, $targetH, $w, $h);

        return $out;
    }

    private function encode(GdImage $img): string
    {
        ob_start();
        imagewebp($img, null, self::QUALITY);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    private function orient(GdImage $img, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => null,
        };

        return $rotated ?: $img;
    }

    /** Difference hash: 9x8 greyscale, compare adjacent pixels → 64 bits as 16 hex chars. */
    public function dhash(GdImage $img): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $img, 0, 0, 0, 0, 9, 8, imagesx($img), imagesy($img));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= $this->grey($small, $x, $y) > $this->grey($small, $x + 1, $y) ? '1' : '0';
            }
        }
        imagedestroy($small);

        return str_pad(implode('', array_map(fn ($b) => dechex(bindec($b)), str_split($bits, 4))), 16, '0', STR_PAD_LEFT);
    }

    private function grey(GdImage $img, int $x, int $y): int
    {
        $c = imagecolorat($img, $x, $y);

        return (int) ((($c >> 16) & 0xFF) * 0.299 + (($c >> 8) & 0xFF) * 0.587 + ($c & 0xFF) * 0.114);
    }
}
