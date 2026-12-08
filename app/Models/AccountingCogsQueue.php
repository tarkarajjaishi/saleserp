<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A per-sale COGS journal that could not be posted (status `failed`), and its
 * later outcome: `posted` after a retry, or `reversed` when the source's
 * revenue journal was reversed before the retry.
 */
class AccountingCogsQueue extends Model
{
    protected $table = 'accounting_cogs_queue';

    protected $fillable = [
        'source_type',
        'source_id',
        'status',
        'attempts',
        'last_error',
        'last_attempt_at',
        'journal_entry_id',
        'resolved_at',
    ];

    protected $casts = [
        'last_attempt_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];
}
