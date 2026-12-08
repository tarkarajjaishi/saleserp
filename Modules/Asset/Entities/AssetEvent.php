<?php

namespace Modules\Asset\Entities;

use App\Models\User;
use App\Traits\WarehouseScoped;
use Illuminate\Database\Eloquent\Model;

class AssetEvent extends Model
{
    use WarehouseScoped;

    protected $fillable = [
        'asset_id', 'warehouse_id', 'event_type', 'quantity', 'actor_id',
        'reference_type', 'reference_id', 'details',
    ];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
