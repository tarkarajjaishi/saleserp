<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PreflightDuplicateEmails extends Command
{
    protected $signature = 'salepro:preflight-duplicate-emails';

    protected $description = 'List nondeleted accounts sharing an email before the 6.3 migration (read only)';

    public function handle(): int
    {
        $duplicates = DB::table('users')
            ->whereRaw('COALESCE(is_deleted, 0) = 0')
            ->whereNotNull('email')
            ->selectRaw('email, MIN(id) AS first_id')
            ->groupBy('email')
            ->havingRaw('COUNT(*) > 1');

        $rows = DB::table('users AS u')
            ->joinSub($duplicates, 'duplicates', fn ($join) => $join->on('u.email', '=', 'duplicates.email'))
            ->whereRaw('COALESCE(u.is_deleted, 0) = 0')
            ->select('duplicates.first_id', 'u.id')
            ->orderBy('duplicates.first_id')
            ->orderBy('u.id')
            ->get()
            ->groupBy('first_id')
            ->map(fn ($group) => [$group->first()->first_id, $group->pluck('id')->implode(', ')])
            ->values();

        if ($rows->isEmpty()) {
            $this->info('No duplicate live email identities found. No records were changed.');
            return self::SUCCESS;
        }

        $this->table(['First account ID', 'Conflicting account IDs'], $rows->all());
        $this->error('Resolve these identities with their account owners before running migrate. No records were changed.');
        return self::FAILURE;
    }
}
