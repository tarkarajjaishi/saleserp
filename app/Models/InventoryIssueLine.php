<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryIssueLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['qty' => 'decimal:4', 'unit_cost' => 'decimal:4', 'total_cost' => 'decimal:4'];

    public function issue()
    {
        return $this->belongsTo(InventoryIssue::class, 'inventory_issue_id');
    }
}
