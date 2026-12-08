<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Configuration diagnostics, not a production certification or network test. */
class ZatcaHostingReadiness
{
    public static function retryKey(string $database): string
    {
        return 'zatca:retry-last-completed:'.sha1($database);
    }

    public static function retryCheck(?int $completedAt, int $now): array
    {
        $recent = $completedAt !== null && $completedAt <= $now && $now - $completedAt <= 300;

        return [
            'label' => 'Automatic retry',
            'status' => $recent ? 'info' : 'warning',
            'detail' => $recent
                ? 'A retry command completed within the last 5 minutes. A manual run also counts; this does not prove automatic scheduling is installed.'
                : 'No recent completed retry run was observed. Ask your host to run Laravel schedule:run every minute, then verify repeated runs without manual commands.',
        ];
    }

    public function recordRetryCompletion(): bool
    {
        try {
            return (bool) Cache::store(config('zatcaintegrationksa.processing_lock_store', 'file'))
                ->put(self::retryKey(DB::connection()->getDatabaseName()), time(), 86400);
        } catch (Throwable) {
            // Monitoring must not turn an already submitted invoice into a failure.
            return false;
        }
    }

    public function checks(): array
    {
        $checks = [];
        $checks[] = ['label' => 'PHP version', 'status' => PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 90000 ? 'ok' : 'warning',
            'detail' => 'This application release requires PHP 8.3 or later in the 8.x series. Web PHP: '.PHP_VERSION.'. Scheduled PHP must meet the same requirement.'];
        $missing = array_values(array_filter(['openssl', 'dom', 'mbstring', 'zip', 'bcmath'], fn ($extension) => ! extension_loaded($extension)));
        $checks[] = ['label' => 'PHP extensions', 'status' => $missing === [] ? 'ok' : 'warning',
            'detail' => $missing === [] ? 'OpenSSL, DOM, mbstring, ZIP and BCMath are available in this web process. Also run Composer platform checks on the server.' : 'Missing: '.implode(', ', $missing)];
        $safe = app()->environment('production') && ! config('app.debug');
        $checks[] = ['label' => 'Live server settings', 'status' => $safe ? 'ok' : 'warning',
            'detail' => $safe ? 'Production environment with debug disabled.' : 'Before real invoicing, use production environment and disable debug. Development settings are acceptable for isolated testing only.'];
        $checks[] = ['label' => 'TLS verification', 'status' => config('zatcaintegrationksa.http.verify_ssl', true) === true ? 'ok' : 'warning',
            'detail' => 'Certificate verification must remain enabled. Outbound HTTPS and the certificate trust store still need a connection test on each host.'];
        $writable = is_writable(storage_path()) && is_writable(base_path('bootstrap/cache'));
        $checks[] = ['label' => 'Application directories', 'status' => $writable ? 'ok' : 'warning',
            'detail' => $writable ? 'Storage and bootstrap/cache are writable by web PHP. Scheduled PHP must also have access.' : 'The host must grant web and scheduled PHP access to storage and bootstrap/cache.'];

        try {
            $schema = DB::connection()->getSchemaBuilder();
            $installed = $schema->hasTable('zatca_return_requests') && $schema->hasColumn('zatca_return_requests', 'recovery_attempts');
            if (!$installed) {
                $checks[] = ['label' => 'Fiscal return request protection', 'status' => 'warning',
                    'detail' => 'Pending ZATCA return-request migrations. Install them in this database before fiscal returns; do not bypass the save guard.'];
            } else {
                $missing = DB::table('zatca_return_requests as r')->whereNotNull('r.return_id')
                    ->where('r.created_at', '<=', now()->subSeconds((int) config('zatcaintegrationksa.retry.stale_after_seconds', 300)))
                    ->whereNotExists(fn ($query) => $query->selectRaw(1)->from('zatca_ksa_documents as d')
                        ->where('d.source_type', 'return')->whereColumn('d.source_id', 'r.return_id'))->count();
                $checks[] = ['label' => 'Committed return delivery', 'status' => $missing ? 'warning' : 'ok',
                    'detail' => $missing ? "{$missing} saved fiscal return(s) have no ZATCA document. Review retry recovery/configuration; do not issue duplicate refunds."
                        : 'No aged committed return request is missing its fiscal document. This does not prove document acceptance.'];
            }
        } catch (Throwable) {
            $checks[] = ['label' => 'Committed return delivery', 'status' => 'warning', 'detail' => 'Return delivery could not be checked. Verify module migrations and the active database.'];
        }

        try {
            $exhausted = \Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument::query()
                ->whereIn('status', ZatcaRetryPolicy::STATUSES)
                ->where('attempts', '>=', (new ZatcaRetryPolicy)->maxAttempts())->count();
            $checks[] = ['label' => 'Automatic retry limit', 'status' => $exhausted ? 'warning' : 'ok',
                'detail' => $exhausted ? "{$exhausted} document(s) reached the automatic attempt limit. Review their errors and retry the original documents after resolving the cause; do not recreate sales or refunds."
                    : 'No pending document has reached the automatic attempt limit. This does not prove delivery or acceptance.'];
        } catch (Throwable) {
            $checks[] = ['label' => 'Automatic retry limit', 'status' => 'warning',
                'detail' => 'Retry limits could not be checked. Verify module migrations and the active database.'];
        }

        try {
            $cache = Cache::store(config('zatcaintegrationksa.processing_lock_store', 'file'));
            $store = $cache->getStore();
            $persistent = ! $store instanceof ArrayStore && $store instanceof LockProvider;
            $checks[] = ['label' => 'Invoice processing locks', 'status' => $persistent ? 'info' : 'warning',
                'detail' => $persistent ? 'A persistent lock-capable store is configured. File locks require one shared server filesystem; multiple servers need shared Redis/database locks. Connectivity and contention must be tested on the deployment.' : 'Unsafe lock store. Configure a persistent store with atomic locks; array/null stores cannot protect concurrent invoices.'];
            $lastRun = $cache->get(self::retryKey(DB::connection()->getDatabaseName()));
            $checks[] = self::retryCheck(is_int($lastRun) ? $lastRun : null, time());
        } catch (Throwable) {
            $checks[] = ['label' => 'Locks and retry monitoring', 'status' => 'warning',
                'detail' => 'The configured cache could not be read. Ask the host to check cache connectivity, permissions and tenant configuration.'];
        }

        return $checks;
    }
}
