<?php

namespace Modules\Asset\Entities;

use App\Models\User;
use App\Traits\WarehouseScoped;
use Illuminate\Database\Eloquent\Model;

class AssetRevocation extends Model
{
    use WarehouseScoped;

    protected $fillable = [
        'asset_id', 'allocation_id', 'warehouse_id', 'code', 'quantity',
        'revoked_at', 'reason', 'revoked_by', 'request_key',
    ];

    protected $casts = ['revoked_at' => 'date'];

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function allocation()
    {
        return $this->belongsTo(AssetAllocation::class);
    }

    public function revokedBy()
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
