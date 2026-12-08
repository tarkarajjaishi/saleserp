<?php
namespace Modules\Woocommerce\Models;
use Illuminate\Database\Eloquent\Model;
class WooP0Order extends Model
{
    protected $table='woo_p0_orders';protected $guarded=[];
    protected $hidden=['snapshot','economic_hash','business_hash','payment_hash','payment_intent','latest_snapshot'];
    protected $casts=['snapshot'=>'encrypted:array','latest_snapshot'=>'encrypted:array','payment_intent'=>'encrypted:array','result'=>'array','payment_result'=>'array','lease_until'=>'immutable_datetime','source_modified_at'=>'immutable_datetime','next_attempt_at'=>'immutable_datetime'];

    // Woo's *_gmt watermark is UTC even when the merchant's application timezone is not.
    public function getSourceModifiedAtAttribute($value): ?\Carbon\CarbonImmutable
    {
        return $value?\Carbon\CarbonImmutable::parse($value,'UTC'):null;
    }

    public function setSourceModifiedAtAttribute($value): void
    {
        $this->attributes['source_modified_at']=$value?\Carbon\CarbonImmutable::parse($value,'UTC')->utc()->format('Y-m-d H:i:s'):null;
    }
}
