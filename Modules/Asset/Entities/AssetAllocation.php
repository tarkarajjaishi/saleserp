<?php

namespace Modules\Asset\Entities;

use App\Models\User;
use App\Traits\WarehouseScoped;
use Illuminate\Database\Eloquent\Model;

class AssetAllocation extends Model
{
    use WarehouseScoped;

    protected $fillable = [
        'asset_id', 'warehouse_id', 'code', 'user_id', 'quantity', 'allocated_from',
        'allocated_until', 'reason', 'allocated_by', 'request_key',
    ];

    protected $casts = ['allocated_from' => 'date', 'allocated_until' => 'date'];

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function allocatedBy()
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function revocations()
    {
        return $this->hasMany(AssetRevocation::class, 'allocation_id');
    }

    public function maintenances()
    {
        return $this->hasMany(AssetMaintenance::class, 'allocation_id');
    }

    public function remainingQuantity(): int
    {
        return (int) $this->quantity - (int) $this->revocations()->sum('quantity');
    }
}
