<?php

namespace App\Services\Demo\Vertical;

/**
 * Generates simple, original product tiles and business logos with GD
 * (coloured card, initials and a short label). No external or copyrighted
 * images are used. The text font is DejaVu Sans Bold, bundled with dompdf
 * under the Bitstream Vera / DejaVu free licence (see
 * database/demo/IMAGE-LICENSES.md). Without GD or the font, it returns null
 * and products keep the app's default image.
 */
final class VerticalDemoImages
{
    private const PALETTE = [
        '#2e7d5b', '#3559c7', '#b5482b', '#7a3fb0', '#0f7c8c', '#a06a00',
        '#c2185b', '#455a64', '#5d7a1f', '#8d4e2a', '#1f6f9f', '#6b4fa0',
    ];

    public static function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagettftext') && is_file(self::font());
    }

    /**
     * @param array $storefrontSizes extra copies for the eCommerce storefront
     *                               (images/product/{small,large,medium,xlarge}/)
     */
    public static function product(string $vertical, string $code, string $name, string $category, array $storefrontSizes = []): ?string
    {
        if (!self::available()) {
            return null;
        }
        $file = 'demo-'.$vertical.'-'.strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code)).'.png';
        $path = public_path('images/product/'.$file);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        $size = 320;
        $img = imagecreatetruecolor($size, $size);
        $base = self::color($img, self::PALETTE[crc32($category) % count(self::PALETTE)]);
        $light = self::tint($img, self::PALETTE[crc32($category) % count(self::PALETTE)], 0.86);
        imagefilledrectangle($img, 0, 0, $size, $size, $light);
        imagefilledellipse($img, $size / 2, 128, 170, 170, $base);
        $white = imagecolorallocate($img, 255, 255, 255);
        self::centred($img, self::initials($name), 54, $size / 2, 148, $white);
        $label = mb_strimwidth($name, 0, 26, '…');
        self::centred($img, $label, 15, $size / 2, 262, $base);
        self::centred($img, mb_strimwidth($category, 0, 30, '…'), 11, $size / 2, 292, $base);
        imagepng($img, $path, 6);
        foreach ($storefrontSizes as $dir => $px) {
            $target = public_path('images/product/'.$dir.'/'.$file);
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            $copy = imagecreatetruecolor($px, $px);
            imagecopyresampled($copy, $img, 0, 0, 0, 0, $px, $px, $size, $size);
            imagepng($copy, $target, 6);
            imagedestroy($copy);
        }
        imagedestroy($img);

        return $file;
    }

    /** Square tile for a storefront category (large image and icon copies). */
    public static function category(string $vertical, string $slug, string $name): ?string
    {
        if (!self::available()) {
            return null;
        }
        $file = 'demo-'.$vertical.'-'.$slug.'.png';
        $hex = self::PALETTE[crc32($slug) % count(self::PALETTE)];
        foreach (['images/category/large' => 400, 'images/category/icons' => 120, 'images/category' => 400] as $dir => $px) {
            $img = imagecreatetruecolor($px, $px);
            imagefilledrectangle($img, 0, 0, $px, $px, self::tint($img, $hex, 0.82));
            imagefilledellipse($img, $px / 2, (int) ($px * 0.42), (int) ($px * 0.56), (int) ($px * 0.56), self::color($img, $hex));
            self::centred($img, self::initials($name), (int) ($px * 0.15), $px / 2, (int) ($px * 0.49), imagecolorallocate($img, 255, 255, 255));
            if ($px >= 200) {
                self::centred($img, mb_strimwidth($name, 0, 22, '…'), (int) ($px * 0.055), $px / 2, (int) ($px * 0.86), self::color($img, $hex));
            }
            if (!is_dir(public_path($dir))) {
                mkdir(public_path($dir), 0755, true);
            }
            imagepng($img, public_path($dir.'/'.$file), 6);
            imagedestroy($img);
        }

        return $file;
    }

    /** Wordmark-style brand logo for brand sliders. */
    public static function brand(string $vertical, string $title): ?string
    {
        if (!self::available()) {
            return null;
        }
        $file = 'demo-'.$vertical.'-'.\Illuminate\Support\Str::slug($title).'.png';
        $img = imagecreatetruecolor(300, 150);
        imagefilledrectangle($img, 0, 0, 300, 150, imagecolorallocate($img, 255, 255, 255));
        $hex = self::PALETTE[crc32($title) % count(self::PALETTE)];
        self::centred($img, mb_strimwidth($title, 0, 20, ''), 20, 150, 88, self::color($img, $hex));
        if (!is_dir(public_path('images/brand'))) {
            mkdir(public_path('images/brand'), 0755, true);
        }
        imagepng($img, public_path('images/brand/'.$file), 6);
        imagedestroy($img);

        return $file;
    }

    /** Wide hero banner with a headline, written for desktop, tablet and mobile sliders. */
    public static function banner(string $vertical, string $key, string $headline, string $subline, string $hex): ?string
    {
        if (!self::available()) {
            return null;
        }
        $file = 'demo-'.$vertical.'-'.$key.'.png';
        foreach (['desktop' => [1600, 600], 'tab' => [1000, 520], 'mobile' => [640, 640]] as $dir => [$w, $h]) {
            $img = imagecreatetruecolor($w, $h);
            for ($y = 0; $y < $h; $y++) {
                $mix = $y / $h;
                [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
                $line = imagecolorallocate($img, (int) ($r + (255 - $r) * (0.15 + 0.35 * $mix)), (int) ($g + (255 - $g) * (0.15 + 0.35 * $mix)), (int) ($b + (255 - $b) * (0.15 + 0.35 * $mix)));
                imageline($img, 0, $y, $w, $y, $line);
            }
            $white = imagecolorallocate($img, 255, 255, 255);
            $size = (int) min($w / 18, 64);
            imagettftext($img, $size, 0, (int) ($w * 0.07), (int) ($h * 0.45), $white, self::font(), $headline);
            imagettftext($img, (int) ($size * 0.42), 0, (int) ($w * 0.07), (int) ($h * 0.45 + $size * 1.1), $white, self::font(), $subline);
            imagefilledellipse($img, (int) ($w * 0.82), (int) ($h * 0.5), (int) ($h * 0.7), (int) ($h * 0.7), self::tint($img, $hex, 0.55));
            $target = public_path('frontend/images/slider/'.$dir.'/'.$file);
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            imagepng($img, $target, 6);
            imagedestroy($img);
        }

        return $file;
    }

    public static function logo(string $vertical, string $initials, string $hex): ?string
    {
        if (!self::available()) {
            return null;
        }
        $file = 'demo-'.$vertical.'-logo.png';
        $path = public_path('logo/'.$file);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        $img = imagecreatetruecolor(240, 240);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledellipse($img, 120, 120, 228, 228, self::color($img, $hex));
        self::centred($img, strtoupper($initials), 84, 120, 152, imagecolorallocate($img, 255, 255, 255));
        imagepng($img, $path, 6);
        imagedestroy($img);

        return $file;
    }

    private static function font(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY);
        $letters = '';
        foreach ($words as $word) {
            if (!ctype_digit($word)) {
                $letters .= strtoupper($word[0]);
            }
            if (strlen($letters) === 2) {
                break;
            }
        }

        return $letters ?: 'SP';
    }

    private static function centred($img, string $text, int $size, float $cx, float $baseline, int $color): void
    {
        $box = imagettfbbox($size, 0, self::font(), $text);
        $width = abs($box[2] - $box[0]);
        imagettftext($img, $size, 0, (int) round($cx - $width / 2), (int) $baseline, $color, self::font(), $text);
    }

    private static function color($img, string $hex): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return imagecolorallocate($img, $r, $g, $b);
    }

    private static function tint($img, string $hex, float $amount): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        $mix = fn (int $c) => (int) round($c + (255 - $c) * $amount);

        return imagecolorallocate($img, $mix($r), $mix($g), $mix($b));
    }
}
