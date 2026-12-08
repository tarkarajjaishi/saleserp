<?php

namespace Modules\VCardNfc\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

final class ProfilePhoto
{
    public const DIRECTORY = 'modules/vcard';
    private const IMAGE_EXTENSIONS = 'jpe?g|png|webp';

    public static function store(UploadedFile $photo): string
    {
        $directory = public_path(self::DIRECTORY);

        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $filename = $photo->hashName();
        $photo->move($directory, $filename);

        return self::DIRECTORY . '/' . $filename;
    }

    public static function delete(?string $path): void
    {
        if (self::isPublicPath($path)) {
            File::delete(public_path($path));
            return;
        }

        if (self::isLegacyStoragePath($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public static function url(?string $path, string $assetPrefix = ''): ?string
    {
        if (self::isPublicPath($path)) {
            return asset($assetPrefix . $path);
        }

        if (self::isLegacyStoragePath($path)) {
            return asset($assetPrefix . 'storage/' . $path);
        }

        return null;
    }

    public static function contents(?string $path): ?string
    {
        if (self::isPublicPath($path)) {
            $absolutePath = public_path($path);
            return File::isFile($absolutePath) ? File::get($absolutePath) : null;
        }

        if (self::isLegacyStoragePath($path) && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->get($path);
        }

        return null;
    }

    public static function mimeType(?string $path): ?string
    {
        if (self::isPublicPath($path)) {
            $absolutePath = public_path($path);
            if (!File::isFile($absolutePath)) {
                return null;
            }

            $mimeType = File::mimeType($absolutePath);
            return is_string($mimeType) ? $mimeType : null;
        }

        if (self::isLegacyStoragePath($path) && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->mimeType($path);
        }

        return null;
    }

    public static function isSupportedPath(?string $path): bool
    {
        return self::isPublicPath($path) || self::isLegacyStoragePath($path);
    }

    private static function isPublicPath(?string $path): bool
    {
        return is_string($path)
            && preg_match('~^modules/vcard/[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:'.self::IMAGE_EXTENSIONS.')$~iD', $path) === 1;
    }

    private static function isLegacyStoragePath(?string $path): bool
    {
        return is_string($path)
            && preg_match('~^vcards/profiles/[a-zA-Z0-9][a-zA-Z0-9._/-]*\.(?:'.self::IMAGE_EXTENSIONS.')$~iD', $path) === 1
            && !str_contains($path, '..');
    }
}
