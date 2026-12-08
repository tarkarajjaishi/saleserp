<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualJournal extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['entry_date' => 'date', 'reversed_at' => 'datetime'];

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function reversal()
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }
}
