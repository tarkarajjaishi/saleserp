<?php

namespace App\Http\Controllers;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Throwable;

class MaintenanceController extends Controller
{
    public function migrate(Request $request): View
    {
        $this->authorizeMaintenance($request);

        return view('maintenance.migrate', $this->migrationStatus());
    }

    public function runMigrations(Request $request): RedirectResponse
    {
        $this->authorizeMaintenance($request);

        try {
            if ((bool) config('database.connections.saleprosaas_landlord')) {
                $this->runArtisan('tenants:migrate', ['--force' => true]);
                $this->runArtisan('tenants:seed', ['--force' => true]);
            } else {
                $this->runArtisan('migrate', ['--force' => true]);
                $this->runArtisan('db:seed', ['--force' => true]);
            }

            return redirect()->route('maintenance.migrate')->with('maintenance_success', 'Database migrations completed successfully.');
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('maintenance.migrate')->with(
                'maintenance_error',
                str($exception->getMessage())->limit(1500)->toString()
            );
        }
    }

    public function clearCaches(Request $request): RedirectResponse
    {
        $this->authorizeMaintenance($request);
        $this->runArtisan('optimize:clear');

        foreach ([
            'biller_list', 'brand_list', 'category_list', 'coupon_list', 'customer_list',
            'customer_group_list', 'product_list', 'product_list_with_variant', 'warehouse_list',
            'table_list', 'tax_list', 'currency', 'general_setting', 'pos_setting', 'user_role',
            'permissions', 'role_has_permissions', 'role_has_permissions_list',
        ] as $key) {
            cache()->forget($key);
        }

        return redirect()->route('maintenance.migrate')->with('maintenance_success', 'Application caches cleared.');
    }

    public function setDebug(Request $request, string $status): RedirectResponse
    {
        $this->authorizeMaintenance($request);
        abort_unless(in_array($status, ['true', 'false'], true), 400);
        abort_if(app()->environment('production') && $status === 'true', 403, 'Debug mode cannot be enabled from the web interface in production.');

        $envPath = base_path('.env');
        $content = File::get($envPath);
        $replacement = "APP_DEBUG={$status}";
        $updated = preg_match('/^APP_DEBUG=.*/m', $content)
            ? preg_replace('/^APP_DEBUG=.*/m', $replacement, $content)
            : $content.PHP_EOL.$replacement;
        File::put($envPath, $updated);
        $this->runArtisan('config:clear');

        return redirect()->route('maintenance.migrate')->with('maintenance_success', "Debug mode set to {$status}.");
    }

    protected function authorizeMaintenance(Request $request): void
    {
        $localRequest = app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true);
        if ($localRequest) {
            return;
        }

        if (!$request->user()) {
            throw new AuthenticationException;
        }

        abort_unless(
            (bool) $request->user()->is_active && in_array((int) $request->user()->role_id, [1, 2], true),
            403
        );
    }

    private function migrationStatus(): array
    {
        try {
            $migrator = app('migrator');
            $paths = array_values(array_unique(array_merge([database_path('migrations')], $migrator->paths())));
            $files = $migrator->getMigrationFiles($paths);
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];

            return [
                'pendingMigrations' => array_values(array_diff(array_keys($files), $ran)),
                'statusError' => null,
                'environment' => app()->environment(),
            ];
        } catch (Throwable $exception) {
            report($exception);

            return [
                'pendingMigrations' => [],
                'statusError' => str($exception->getMessage())->limit(1000)->toString(),
                'environment' => app()->environment(),
            ];
        }
    }

    private function runArtisan(string $command, array $parameters = []): void
    {
        $exitCode = Artisan::call($command, $parameters);
        if ($exitCode !== 0) {
            throw new \RuntimeException(trim(Artisan::output()) ?: "{$command} failed with exit code {$exitCode}.");
        }
    }
}
