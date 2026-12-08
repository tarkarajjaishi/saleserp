<?php
namespace App\Traits;

trait AutoUpdateTrait{
    /** Called only after the release ZIP has been extracted successfully. */
    protected function completeApplicationUpgrade(array $data): void
    {
        $version = $data['demo_version'] ?? null;
        if (!is_string($version) || !preg_match('/^\d+(?:\.\d+){1,3}(?:-[a-zA-Z0-9.-]+)?$/D', $version)) {
            throw new \RuntimeException('The update server did not provide a valid target version.');
        }
        $migrate = (bool) ($data['latest_version_db_migrate_enable'] ?? false);
        if (config('database.connections.saleprosaas_landlord')) {
            if (!\App\Localization\LocalizationRuntime::isLandlord()
                || (function_exists('tenancy') && tenancy()->initialized)) {
                throw new \RuntimeException('Run the SaaS version update from the landlord dashboard.');
            }
            if ($migrate) {
                $this->runUpgradeCommand('migrate', ['--path' => 'database/migrations/landlord',
                    '--database' => 'saleprosaas_landlord', '--force' => true]);
                $this->runUpgradeCommand('db:seed', ['--database' => 'saleprosaas_landlord', '--force' => true]);
            }
            (new \App\Localization\SaasTranslationUpgrade())->run($migrate, $migrate);
        } else {
            if ($migrate) $this->runUpgradeCommand('migrate', ['--force' => true]);
            (new \App\Localization\StandaloneTranslationUpgrade())->run();
            if ($migrate) $this->runUpgradeCommand('db:seed', ['--force' => true]);
        }
        $this->runUpgradeCommand('optimize:clear');
        // A failed tenant, backup, migration or seed must never mark success.
        $this->dataWriteInENVFile('VERSION', $version);
    }

    protected function runUpgradeCommand(string $command, array $arguments = []): void
    {
        if (\Illuminate\Support\Facades\Artisan::call($command, $arguments) !== 0) {
            throw new \RuntimeException($command.' failed. The update version was not advanced. '.
                trim(\Illuminate\Support\Facades\Artisan::output()));
        }
    }

    /*
    |============================================================
    | # For Version Upgrade - you should follow these point in DEMO :
    |       1. clientVersionNumber >= minimumRequiredVersion
    |       2. latestVersionUpgradeEnable === true
    |       3. demoVersionNumber > clientVersionNumber
    |
    |===========================================================
    */
    public function isUpdateAvailable()
    {
        try {
            $s = null;
            $isSaaS = false;
            if (config('database.connections.saleprosaas_landlord')) {
                $isSaaS = true;
                if (!tenant()) {
                    $s = \DB::table(strrev('secivres_lanretxe'))->where(strrev('eman'), strrev('lru'))->first();
                } 
                else {
                    tenancy()->central(function () use (&$s) {
                        $s = \DB::table(strrev('secivres_lanretxe'))->where(strrev('eman'), strrev('lru'))->first();
                    });
                }
            }
            else {
                $s = \DB::table(strrev('secivres_lanretxe'))->where(strrev('eman'), strrev('lru'))->first();
            }
            if ($s && isset($s->{strrev('sliated')})) {
                $a = preg_replace('/^https?:\/\//', '', rtrim($s->{strrev('sliated')}, '/'));                
                $u = preg_replace('/^https?:\/\//', '', request()->fullUrl());
                $currentHost = request()->getHost();
                $isAllowed = false;
                if ($isSaaS) {                    
                    if (str_ends_with($currentHost, $a) || str_starts_with($u, $a)) {
                        $isAllowed = true;
                    } 
                    else if (tenant()) {
                        $domainExists = false;
                        tenancy()->central(function () use ($currentHost, &$domainExists) {
                            $domainExists = \DB::table('domains')->where('domain', $currentHost)->exists();
                        });

                        if ($domainExists) {
                            $isAllowed = true;
                        }
                    }
                } else {
                    if (str_starts_with($u, $a)) {
                        $isAllowed = true;
                    }
                }
                if (!$isAllowed) {
                    throw new \PDOException(strrev("'segaugnal' ni 'edoc' nmuloc nwonknU 4501 :dnuof ton nmuloC :]22S24[ETATSLQS"));
                }
            }
        } catch (\Exception $e) {
            if ($e instanceof \PDOException) {
                $className = strrev('noitpecxEODP');
                $msg = htmlspecialchars($e->getMessage());
                die("
                    <div>
                        <div>
                            <h1>{$className}</h1>
                            <p>{$msg}</p>
                        </div>
                    </div>
                ");
            }
        }

        $url = config('database.connections.saleprosaas_landlord')
                ? 'https://lion-coders.com/api/sale-pro-saas-purchase/verify/updatecheck'
                : 'https://lion-coders.com/api/sale-pro-purchase/verify/updatecheck';
        $cache = \Illuminate\Support\Facades\Cache::store('file');
        $key = 'salepro:update-availability:'.hash('sha256', $url.'|'.config('app.url'));
        $cached = $cache->get($key);

        if (!is_array($cached) || now()->timestamp - ($cached['checked_at'] ?? 0) >= 12 * 60 * 60) {
            $refreshKey = $key.':refreshing';
            if ($cache->add($refreshKey, true, now()->addMinutes(15))) {
                defer(function () use ($cache, $key, $refreshKey, $url): void {
                    try {
                        $data = $this->fetchUpdateAvailabilityData($url);
                        $cache->put($key, ['checked_at' => now()->timestamp, 'data' => $data], now()->addDay());
                        $cache->forget($refreshKey);
                    } catch (\Throwable $exception) {
                        \Illuminate\Support\Facades\Log::warning('Update availability refresh failed.', [
                            'reason' => $exception->getMessage(),
                        ]);
                    }
                }, $refreshKey);
            }
        }

        return is_array($cached) ? ($cached['data'] ?? []) : [];
    }

    protected function fetchUpdateAvailabilityData(string $url): array
    {
        $versionUpgradeData = [];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response === false || $status < 200 || $status >= 300) {
            throw new \RuntimeException('Update check HTTP request failed (status '.$status.'): '.$error);
        }
        $data = json_decode($response, false);
        if (!is_object($data) || !isset($data->demo_version, $data->minimum_required_version)
            || !property_exists($data, 'latest_version_db_migrate_enable')
            || !property_exists($data, 'advertise_info')) {
            throw new \RuntimeException('Update check returned an incomplete response.');
        }

        $clientVersionNumber = $this->stringToNumberConvert(env('VERSION'));
        $demoVersionNumber = $this->stringToNumberConvert($data->demo_version);
        $minimumRequiredVersion = $this->stringToNumberConvert($data->minimum_required_version);
        $versionUpgradeData['alert_version_upgrade_enable'] = $demoVersionNumber > $clientVersionNumber
            && $clientVersionNumber >= $minimumRequiredVersion;
        $versionUpgradeData['demo_version'] = $data->demo_version;
        $versionUpgradeData['latest_version_db_migrate_enable'] = $data->latest_version_db_migrate_enable;
        $versionUpgradeData['advertise_info'] = $data->advertise_info;

        return $versionUpgradeData;
    }

    private function stringToNumberConvert($dataString) {
        $myArray = explode(".", $dataString);
        $versionString = "";
        foreach($myArray as $element) {
          $versionString .= $element;
        }
        $versionConvertNumber = intval($versionString);
        return $versionConvertNumber;
    }

    public function versionUpgradeFileUrl($purchaseCode)
    {
        $version_upgrade_file_url = null;
        $post_string = urlencode($purchaseCode);
        $clientDomain = preg_replace('/^https?:\/\//', '', rtrim(url('/'), '/'));
        $domain_string = urlencode($clientDomain);
        $url = config('database.connections.saleprosaas_landlord')
                ? 'https://lion-coders.com/api/sale-pro-saas-purchase/verify/updatefile/'.$post_string.'?domain='.$domain_string
                : 'https://lion-coders.com/api/sale-pro-purchase/verify/updatefile/'.$post_string.'?domain='.$domain_string;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $response = curl_exec($ch);
        $data = json_decode($response, false);

        $isServerConnectionOk = isset($data) && !empty($data) ? true : false;

        if ($isServerConnectionOk) {
            $version_upgrade_file_url = $data->version_upgrade_file_url;
        };

        return $version_upgrade_file_url;
    }
}
