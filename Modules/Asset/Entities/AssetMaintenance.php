<?php

namespace Modules\Asset\Entities;

use App\Models\User;
use App\Traits\WarehouseScoped;
use Illuminate\Database\Eloquent\Model;

class AssetMaintenance extends Model
{
    use WarehouseScoped;

    protected $fillable = [
        'asset_id', 'allocation_id', 'warehouse_id', 'code', 'quantity', 'status',
        'priority', 'details', 'resolution', 'assigned_to', 'requested_by',
        'attachment', 'completed_at', 'request_key',
    ];

    protected $casts = ['completed_at' => 'datetime'];

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function allocation()
    {
        return $this->belongsTo(AssetAllocation::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
