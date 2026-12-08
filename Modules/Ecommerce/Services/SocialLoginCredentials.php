<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client ID and secret for customer "Continue with Google/Facebook".
 *
 * Stored in this database's external_services table (type social_login),
 * in the same "label,label;value,value" layout as payment gateways, so a
 * SaaS tenant always uses its own keys. The secret is stored encrypted.
 * The callback URL is always this store's own callback route.
 */
class SocialLoginCredentials
{
    public const PROVIDERS = ['google', 'facebook'];

    private const TYPE = 'social_login';

    private const NAMES = ['google' => 'Google Login', 'facebook' => 'Facebook Login'];

    private const KEYS = 'Client ID,Client Secret';

    /** @var array<string, array{client_id: ?string, client_secret: ?string}> */
    private array $loaded = [];

    public function enabled(string $provider, ?object $setting = null): bool
    {
        $setting ??= $this->setting();

        return in_array($provider, self::PROVIDERS, true)
            && (bool) ($setting->{$provider.'_login_enabled'} ?? false)
            && $this->configured($provider);
    }

    public function configured(string $provider): bool
    {
        $credentials = $this->credentials($provider);

        return filled($credentials['client_id']) && filled($credentials['client_secret']);
    }

    /** @return array{client_id: ?string, client_secret: ?string, redirect: string} */
    public function credentials(string $provider): array
    {
        return $this->stored($provider) + ['redirect' => $this->callbackUrl($provider)];
    }

    public function clientId(string $provider): ?string
    {
        return $this->stored($provider)['client_id'];
    }

    public function hasSecret(string $provider): bool
    {
        return filled($this->stored($provider)['client_secret']);
    }

    /** Point Socialite at this store's credentials for this request. */
    public function apply(string $provider): void
    {
        foreach ($this->credentials($provider) as $key => $value) {
            config(["services.$provider.$key" => $value]);
        }
    }

    public function callbackUrl(string $provider): string
    {
        return route('customer.social.callback', $provider);
    }

    /**
     * Save a provider's keys. A null secret keeps the saved one; $clear
     * removes both. $active mirrors the store's on/off switch.
     */
    public function save(string $provider, ?string $clientId, ?string $secret, bool $clear, bool $active): void
    {
        if (!isset(self::NAMES[$provider]) || !Schema::hasTable('external_services')) {
            return;
        }

        $row = $this->row($provider);
        $current = $row ? $this->parse($row->details) : ['client_id' => '', 'client_secret' => ''];
        $clientId = $clear ? '' : trim((string) $clientId);
        $storedSecret = $clear ? '' : (filled($secret) ? Crypt::encryptString(trim($secret)) : $current['client_secret']);

        // Commas and semicolons separate the stored values.
        $clientId = str_replace([',', ';'], '', $clientId);
        $values = [
            'details' => self::KEYS.';'.$clientId.','.$storedSecret,
            'active' => $active ? 1 : 0,
            'updated_at' => now(),
        ];

        if ($row) {
            DB::table('external_services')->where('id', $row->id)->update($values);
        } else {
            DB::table('external_services')->insert($values + [
                'name' => self::NAMES[$provider],
                'type' => self::TYPE,
                'created_at' => now(),
            ]);
        }
        unset($this->loaded[$provider]);
    }

    /** @return array{client_id: ?string, client_secret: ?string} */
    private function stored(string $provider): array
    {
        if (array_key_exists($provider, $this->loaded)) {
            return $this->loaded[$provider];
        }

        $row = isset(self::NAMES[$provider]) && Schema::hasTable('external_services') ? $this->row($provider) : null;
        $raw = $row ? $this->parse($row->details) : ['client_id' => '', 'client_secret' => ''];

        return $this->loaded[$provider] = [
            'client_id' => $raw['client_id'] !== '' ? $raw['client_id'] : null,
            'client_secret' => $this->decrypt($raw['client_secret']),
        ];
    }

    private function row(string $provider): ?object
    {
        return DB::table('external_services')
            ->where('type', self::TYPE)
            ->where('name', self::NAMES[$provider])
            ->first();
    }

    /** @return array{client_id: string, client_secret: string} */
    private function parse(?string $details): array
    {
        [, $values] = array_pad(explode(';', (string) $details, 2), 2, '');
        [$clientId, $secret] = array_pad(explode(',', $values, 2), 2, '');

        return ['client_id' => trim($clientId), 'client_secret' => trim($secret)];
    }

    private function decrypt(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            $secret = Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }

        return $secret === '' ? null : $secret;
    }

    private function setting(): ?object
    {
        return Schema::hasTable('ecommerce_settings')
            ? DB::table('ecommerce_settings')->latest('id')->first()
            : null;
    }
}
