<?php

namespace Modules\Asset\Entities;

use App\Models\Warehouse;
use App\Traits\WarehouseScoped;
use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    use WarehouseScoped;

    protected $fillable = [
        'warehouse_id', 'category_id', 'code', 'name', 'quantity', 'model', 'serial_no',
        'purchase_date', 'ownership_type', 'unit_cost', 'image', 'is_allocatable',
        'description', 'created_by', 'request_key',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'is_allocatable' => 'boolean',
        'unit_cost' => 'decimal:4',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function category()
    {
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    public function warranties()
    {
        return $this->hasMany(AssetWarranty::class);
    }

    public function allocations()
    {
        return $this->hasMany(AssetAllocation::class);
    }

    public function revocations()
    {
        return $this->hasMany(AssetRevocation::class);
    }

    public function maintenances()
    {
        return $this->hasMany(AssetMaintenance::class);
    }

    public function events()
    {
        return $this->hasMany(AssetEvent::class)->latest();
    }

    public function availableQuantity(): int
    {
        $allocated = (int) $this->allocations()->sum('quantity') - (int) $this->revocations()->sum('quantity');
        $maintenance = (int) $this->maintenances()->whereNull('allocation_id')
            ->whereIn('status', ['new', 'in_progress'])->sum('quantity');

        return (int) $this->quantity - $allocated - $maintenance;
    }
}
