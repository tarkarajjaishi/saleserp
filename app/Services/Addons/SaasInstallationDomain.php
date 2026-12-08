<?php

namespace App\Services\Addons;

/**
 * The SaaS setup wizard only accepts a root domain with no sub-folder (tenants
 * get sub-domains of it). This mirrors that rule so the add-on is refused
 * before any files change, instead of leaving a half-converted installation.
 */
class SaasInstallationDomain
{
    private const COMPOUND_SECOND_LEVEL = ['com', 'co', 'org', 'net', 'gov', 'edu', 'ac', 'mil', 'res'];

    public static function problem(string $baseUrl): ?string
    {
        $parts = parse_url($baseUrl);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if ($host === '') {
            return __('The application address could not be read.');
        }
        if ($path !== '' && $path !== '/') {
            return __('SalePro SaaS must run at the root of a domain, not in a sub-folder (:path). Move SalePro to the domain root first.', ['path' => $path]);
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return __('SalePro SaaS needs a domain name, not an IP address.');
        }

        $labels = explode('.', $host);
        $allowed = 2;
        if (count($labels) > 2) {
            $tld = $labels[count($labels) - 1];
            $second = $labels[count($labels) - 2];
            if (strlen($tld) === 2 && in_array($second, self::COMPOUND_SECOND_LEVEL, true)) {
                $allowed = 3;
            }
        }
        if (count($labels) > $allowed) {
            return __('SalePro SaaS must run on a root domain such as example.com, not on a sub-domain (:host). Tenants get sub-domains of it.', ['host' => $host]);
        }

        return null;
    }
}
