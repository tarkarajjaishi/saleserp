<?php

namespace App\Console\Commands;

use App\Services\SupportDiagnosticService;
use Illuminate\Console\Command;

class SupportDiagnose extends Command
{
    protected $signature = 'support:diagnose {--area=all} {--limit=25} {--after=0} {--export= : New JSON filename in storage/app/support}';
    protected $description = 'Read-only bounded support diagnostics; no repair or external submission';

    public function handle(SupportDiagnosticService $diagnostics): int
    {
        $area = (string) $this->option('area');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        $after = filter_var($this->option('after'), FILTER_VALIDATE_INT);
        $name = $this->option('export');
        if (!in_array($area, ['all', 'inventory', 'sales', 'payments', 'accounting'], true)
            || $limit === false || $limit < 1 || $limit > 100 || $after === false || $after < 0
            || ($name !== null && !preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}\.json\z/', $name))) {
            $this->error('Invalid options: area all/inventory/sales/payments/accounting, limit 1..100, after >= 0, export a new simple .json filename.');
            return 2;
        }
        try {
            $report = $diagnostics->diagnose($area, $limit, $after);
            $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if ($name !== null) {
                $directory = storage_path('app/support');
                if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700, true))) {
                    throw new \RuntimeException('Export unavailable');
                }
                $file = @fopen($directory.'/'.$name, 'x');
                if (!$file) throw new \RuntimeException('Export unavailable');
                try {
                    if (fwrite($file, $json."\n") !== strlen($json) + 1) throw new \RuntimeException('Export incomplete');
                } finally { fclose($file); }
                @chmod($directory.'/'.$name, 0600);
            }
            $this->line($json);
            return $report['attention_required'] ? 1 : 0;
        } catch (\Throwable $e) {
            // Exception messages may contain SQL bindings, paths or credentials.
            $this->error('Support diagnostics could not complete or export. Inspect locally with an authorized engineer.');
            return 2;
        }
    }
}
