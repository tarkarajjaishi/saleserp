<?php

namespace App\Services\Demo\Vertical;

use Illuminate\Support\Facades\App;
use RuntimeException;

/**
 * Same safety model as the Golden Demo builder: never in production, only with
 * ALLOW_DEMO_BUILD=true, and only into the one database allowed for the
 * vertical (salepro_demo_{vertical} unless DEMO_VERTICAL_DB_{VERTICAL} is set).
 */
final class VerticalDemoSafety
{
    public static function assertCanTarget(string $vertical, string $database): void
    {
        if (App::environment('production')) {
            throw new RuntimeException('SAFETY VIOLATION: vertical demo builds cannot run with APP_ENV=production.');
        }

        $allow = env('ALLOW_DEMO_BUILD', false);
        if ($allow !== true && $allow !== 'true' && $allow !== '1') {
            throw new RuntimeException('SAFETY VIOLATION: set ALLOW_DEMO_BUILD=true in .env to build vertical demos.');
        }

        $allowed = VerticalDemoDefinitions::allowedDatabase($vertical);
        if ($database === '' || strtolower($database) !== strtolower($allowed)) {
            throw new RuntimeException(sprintf(
                "SAFETY VIOLATION: target database '%s' is not the allowed demo database '%s' for vertical '%s'.",
                $database,
                $allowed,
                $vertical
            ));
        }

        if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            throw new RuntimeException("SAFETY VIOLATION: database name '{$database}' contains unsupported characters.");
        }

        // The application's own configured database is never a demo target.
        $configured = (string) config('database.connections.'.config('database.default').'.database');
        $original = (string) env('DB_DATABASE', $configured);
        if ($original !== '' && strtolower($original) === strtolower($database) && !str_starts_with(strtolower($database), 'salepro_demo_')) {
            throw new RuntimeException("SAFETY VIOLATION: '{$database}' is this install's main database.");
        }
    }
}
