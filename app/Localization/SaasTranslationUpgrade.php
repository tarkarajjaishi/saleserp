<?php

namespace App\Localization;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/** Central coordinator: migrate -> preserve translations -> seed, one tenant at a time. */
class SaasTranslationUpgrade
{
    public function run(bool $migrate = false, bool $seed = false, ?array $tenantIds = null): array
    {
        if (!LocalizationRuntime::isLandlord() || !function_exists('tenancy') || tenancy()->initialized) {
            throw new \RuntimeException('Start the tenant translation upgrade from the SaaS landlord context.');
        }
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) @set_time_limit(3600);
        $identity = (new LocalizationContext('installation', 'salepro', 'saleprosaas_landlord'))->identity();
        $lock = Cache::store()->lock('localization:saas-upgrade:'.$identity, 3600);
        if (!$lock->get()) throw new \RuntimeException('A SaaS translation upgrade is already running. Retry after it finishes.');
        $report = ['started_at' => gmdate('c'), 'status' => 'running', 'migrate' => $migrate, 'seed' => $seed, 'tenants' => []];
        $path = storage_path('app/private/localization-upgrades/'.date('Ymd-His').'-'.bin2hex(random_bytes(5)).'.json');
        try {
            $this->writeReport($path, $report);
            $model = config('tenancy.tenant_model', \App\Models\landlord\Tenant::class);
            $query = $model::query()->orderBy('id');
            if ($tenantIds !== null) {
                $query->whereIn('id', $tenantIds);
                $missing = array_diff($tenantIds, $query->pluck('id')->map(fn ($id) => (string) $id)->all());
                if ($missing) throw new \RuntimeException('Unknown tenant IDs: '.implode(', ', $missing));
            }
            foreach ($query->cursor() as $tenant) {
                $id = (string) $tenant->getTenantKey();
                $report['tenants'][$id] = ['status' => 'running'];
                $this->writeReport($path, $report);
                try {
                    tenancy()->initialize($tenant);
                    if ($migrate) {
                        $parameters = config('tenancy.migration_parameters', []);
                        $parameters['--database'] = 'tenant';
                        $parameters['--force'] = true;
                        $parameters['--path'] = array_merge([base_path('database/migrations/tenant')],
                            glob(base_path('Modules/*/Database/Migrations'), GLOB_ONLYDIR) ?: []);
                        $parameters['--realpath'] = true;
                        $this->command('migrate', $parameters);
                    }
                    $result = (new TenantTranslationUpgrade())->run();
                    if ($seed) {
                        $parameters = config('tenancy.seeder_parameters', []);
                        $parameters['--database'] = 'tenant';
                        // The generic DatabaseSeeder is the landlord seeder in
                        // SaaS. Tenant upgrades always use the shared main seeder.
                        $parameters['--class'] = \Database\Seeders\Tenant\TenantDatabaseSeeder::class;
                        $parameters['--force'] = true;
                        $this->command('db:seed', $parameters);
                    }
                    $report['tenants'][$id] = ['status' => 'completed', 'translation' => $result];
                } catch (\Throwable $error) {
                    // Details belong in the private log; the report and HTTP error
                    // identify the tenant without leaking SQL or customer values.
                    report($error);
                    $report['tenants'][$id] = ['status' => 'failed', 'error_type' => get_class($error)];
                } finally {
                    // Stancl's runForMultiple does not revert on callback errors.
                    // Revert explicitly before the next tenant or any central write.
                    if (tenancy()->initialized) tenancy()->end();
                    LocalizationRuntime::reset();
                }
                $this->writeReport($path, $report);
            }
            $failed = array_keys(array_filter($report['tenants'], fn ($row) => $row['status'] === 'failed'));
            $report['status'] = $failed ? 'failed' : 'completed';
            $report['finished_at'] = gmdate('c');
            $this->writeReport($path, $report);
            if ($failed) {
                throw new \RuntimeException('Tenant translation upgrade failed for: '.implode(', ', $failed).
                    '. The update version was not advanced. Retry the update or Update Client DB after fixing the error. Private report: '.$path);
            }
            return $report + ['report_path' => $path];
        } catch (\Throwable $error) {
            if ($report['status'] === 'running') {
                $report['status'] = 'failed';
                $report['finished_at'] = gmdate('c');
                $report['error_type'] = get_class($error);
                try { $this->writeReport($path, $report); }
                catch (\Throwable $reportError) { report($reportError); }
            }
            throw $error;
        } finally {
            $lock->release();
        }
    }

    private function command(string $command, array $arguments): void
    {
        if (Artisan::call($command, $arguments) !== 0) {
            throw new \RuntimeException($command.' failed during the tenant upgrade. '.trim(Artisan::output()));
        }
    }

    private function writeReport(string $path, array $report): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true)) {
            throw new \RuntimeException('Cannot create the private tenant-upgrade report directory.');
        }
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($path, $json, LOCK_EX) !== strlen($json) || @file_get_contents($path) !== $json) {
            throw new \RuntimeException('Cannot write and verify the private tenant-upgrade report.');
        }
    }
}
