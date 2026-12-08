<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryIssue extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['issue_date' => 'date', 'total_cost' => 'decimal:4', 'reversed_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(InventoryIssueLine::class, 'inventory_issue_id');
    }

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
