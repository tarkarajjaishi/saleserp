<?php

namespace Modules\VCardNfc\Support;

use Modules\VCardNfc\Entities\VCardProfile;
use stdClass;

/** Explicit public-data allowlist: never expose linked users, employees or creator data. */
final class ProfileData
{
    public static function fromProfile(VCardProfile $profile): stdClass
    {
        $data = new stdClass();
        foreach (['slug', 'name', 'company', 'phone', 'whatsapp', 'address', 'bio'] as $field) {
            $data->{$field} = $profile->{$field};
        }
        $data->title = $profile->designation;
        $data->website = self::http($profile->website);
        $data->email = filter_var($profile->email, FILTER_VALIDATE_EMAIL) ? $profile->email : null;
        $path = $profile->profile_photo;
        $data->profile_photo = ProfilePhoto::isSupportedPath($path) ? $path : null;
        $assetPrefix = !config('database.connections.saleprosaas_landlord') ? '' : '../../';
        $data->profile_photo_url = ProfilePhoto::url($data->profile_photo, $assetPrefix);
        $data->cover_image = null;
        $data->cover_image_url = null;
        $data->services = collect();
        $data->socialLinks = $profile->socialLinks->sortBy('sort_order')->map(function ($link) {
            $url = self::http($link->url);
            return $url ? (object) ['platform' => $link->platform, 'url' => $url] : null;
        })->filter()->values();

        return $data;
    }

    public static function http(?string $url): ?string
    {
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }
        return $url;
    }
}
