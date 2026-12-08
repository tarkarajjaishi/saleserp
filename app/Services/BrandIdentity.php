<?php

namespace App\Services;

class BrandIdentity
{
    public static function applicationName(?object $settings = null): string
    {
        $settings ??= function_exists('gen_setting') ? gen_setting() : null;

        $siteTitle = trim((string) data_get($settings, 'site_title'));
        if ($siteTitle !== '') {
            return $siteTitle;
        }

        $configuredName = function_exists('app') && app()->bound('config')
            ? trim((string) config('app.name'))
            : '';

        return $configuredName !== '' ? $configuredName : 'SalePro';
    }

    public static function businessName(?object $settings = null): string
    {
        $settings ??= function_exists('gen_setting') ? gen_setting() : null;

        return trim((string) data_get($settings, 'company_name'));
    }

    public static function replaceProductName(mixed $value, ?object $settings = null): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => self::replaceProductName($item, $settings), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        return str_ireplace(['Sale Pro', 'SalePro'], self::applicationName($settings), $value);
    }

}
