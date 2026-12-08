<?php
namespace Modules\Woocommerce\Services\P0;

use App\Models\{User,GeneralSetting,Product,ProductVariant,Unit,Product_Warehouse};
use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Models\WoocommerceSetting;
use Modules\Woocommerce\Exceptions\WooP0Blocked;

final class WooP0Policy
{
    public function profile(WoocommerceSetting $setting, bool $enabled=true): object
    {
        $profile=DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->first();
        if (!$profile || ($enabled && (!$profile->enabled || !$setting->sync_enabled)) || $setting->webhook_revoked_at) throw new WooP0Blocked('connection_disabled');
        if (config('database.connections.saleprosaas_landlord')) throw new WooP0Blocked('tenant_contract_unsupported');
        if (WoocommerceSetting::where('sync_enabled',true)->where('id','!=',$setting->id)->exists()) throw new WooP0Blocked('multiple_connections_unsupported');
        return $profile;
    }
    public function actor(WoocommerceSetting $setting,object $profile): User
    {
        $actor=User::find($profile->actor_id);
        if (!$actor || !$actor->is_active || $actor->is_deleted || !$actor->can('price_edit_in_sale') || !$actor->can('sales-add')) throw new WooP0Blocked('actor_permissions_invalid');
        app(\App\Services\Commands\SaleCommandService::class)->authorize($actor,(int)$setting->warehouse_id);
        if (app(\App\Services\CollectionApprovalService::class)->approvalRequiredFor($actor)) throw new WooP0Blocked('field_collection_actor_unsupported');
        if ($profile->allow_customer_creation && !$actor->can('customers-add')) throw new WooP0Blocked('customer_creation_permission_required');
        if ((GeneralSetting::latest()->value('without_stock') ?? 'no')==='yes') throw new WooP0Blocked('negative_stock_policy_unsupported');
        return $actor;
    }
    public function local(object $map): array
    {
        $product=Product::find($map->product_id);$variant=null;
        if (!$map->enabled || !$product || !$product->is_active || $product->type!=='standard' || $product->is_imei || $product->is_batch || (isset($product->track_inventory) && !$product->track_inventory)) throw new WooP0Blocked('unsupported_local_identity');
        if ($map->product_variant_id) {
            $variant=ProductVariant::whereKey($map->product_variant_id)->where('product_id',$product->id)->where('variant_id',$map->variant_id)->first();
            if (!$variant || !$product->is_variant) throw new WooP0Blocked('variant_mapping_invalid');
        } elseif ($product->is_variant || $map->variant_id || $map->remote_variation_id) throw new WooP0Blocked('variant_mapping_invalid');
        $unit=Unit::whereKey($map->unit_id)->where('is_active',true)->first();
        if (!$unit || (int)$product->unit_id!==(int)$unit->id || (int)$product->sale_unit_id!==(int)$unit->id) throw new WooP0Blocked('base_unit_required');
        $rows=Product_Warehouse::where('product_id',$product->id)->where('warehouse_id',$map->warehouse_id)
            ->where(fn($q)=>$map->variant_id?$q->where('variant_id',$map->variant_id):$q->whereNull('variant_id')->orWhere('variant_id',0))->get();
        if ($rows->count()!==1 || $rows[0]->product_batch_id) throw new WooP0Blocked('warehouse_identity_ambiguous');
        return [$product,$variant,$unit,$rows[0]];
    }
    public function remote(object $map,array $remote): void
    {
        $id=$map->remote_variation_id?:$map->remote_product_id;
        if ((int)($remote['id']??0)!==(int)$id || ($remote['sku']??'')!==$map->remote_sku || ($remote['manage_stock']??false)!==true || ($remote['backorders']??'')!=='no'
            || !is_numeric($remote['stock_quantity']??null) || ($remote['status']??'publish')!=='publish') throw new WooP0Blocked('remote_stock_identity_unsupported');
        if (!$map->remote_variation_id && ($remote['type']??'')!=='simple') throw new WooP0Blocked('remote_product_type_unsupported');
    }
    public function resource(object $map): string
    {
        return 'products/'.$map->remote_product_id.($map->remote_variation_id?'/variations/'.$map->remote_variation_id:'');
    }
    public static function array(mixed $value): array { return json_decode(json_encode($value,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR); }
}
