<?php

namespace Modules\Asset\Entities;

use Illuminate\Database\Eloquent\Model;

class AssetWarranty extends Model
{
    protected $fillable = ['asset_id', 'starts_on', 'months', 'additional_cost', 'notes'];

    protected $casts = ['starts_on' => 'date', 'additional_cost' => 'decimal:4'];

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function getExpiresOnAttribute()
    {
        return $this->starts_on->copy()->addMonthsNoOverflow($this->months)->subDay();
    }
}
