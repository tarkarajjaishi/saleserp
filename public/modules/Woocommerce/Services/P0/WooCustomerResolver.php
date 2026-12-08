<?php
namespace Modules\Woocommerce\Services\P0;

use App\Models\Customer;
use Illuminate\Support\Facades\{DB,Validator};
use Modules\Woocommerce\Exceptions\WooP0Blocked;
use Modules\Woocommerce\Models\WoocommerceSetting;

/** Called under the connection lock, in the same transaction as the shared sale command. */
final class WooCustomerResolver
{
    public function resolve(WoocommerceSetting $setting,object $profile,array $order,bool $creditRequired=true): Customer
    {
        $billing=$order['billing']??[];
        $email=strtolower(trim((string)($billing['email']??'')));
        $phone=trim((string)($billing['phone']??''));
        // Do not guess country codes or match ambiguous local phone numbers.
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/',$phone) || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new WooP0Blocked('customer_contact_requires_review');
        $identity=(int)($order['customer_id']??0)>0?'customer:'.$order['customer_id']:'guest-order:'.$order['id'];
        $hash=hash('sha256',$email.'|'.$phone);
        $map=DB::table('woo_p0_customer_maps')->where('setting_id',$setting->id)->where('remote_identity',$identity)->first();
        $byEmail=Customer::whereRaw('LOWER(TRIM(email)) = ?',[$email])->pluck('id');
        $byPhone=Customer::where('phone_number',$phone)->pluck('id');
        if ($byEmail->count()>1 || $byPhone->count()>1 || ($byEmail->count() && $byPhone->count() && $byEmail[0]!==$byPhone[0])) throw new WooP0Blocked('customer_identity_mismatch','conflict');
        $matched=$byEmail->first()??$byPhone->first();
        if ($map && (!hash_equals($map->contact_hash,$hash) || ($matched && (int)$matched!==(int)$map->customer_id))) throw new WooP0Blocked('customer_identity_mismatch','conflict');
        $customer=($map||$matched)?Customer::find($map?->customer_id??$matched):null;
        if ($map && !$customer) throw new WooP0Blocked('customer_result_missing','conflict');
        if ($customer && (strtolower(trim((string)$customer->email))!==$email || trim((string)$customer->phone_number)!==$phone)) throw new WooP0Blocked('customer_identity_mismatch','conflict');
        if (!$customer) {
            if (!$profile->allow_customer_creation || ($creditRequired && (float)$profile->cod_credit_limit<=0)) throw new WooP0Blocked('customer_creation_requires_approval');
            $name=trim(($billing['first_name']??'').' '.($billing['last_name']??''));
            if (Validator::make(['name'=>$name],['name'=>'required|string|max:191'])->fails()) throw new WooP0Blocked('customer_name_required');
            if (!DB::table('customer_groups')->where('id',$setting->customer_group_id)->where('is_active',true)->exists()) throw new WooP0Blocked('customer_group_invalid');
            $customer=Customer::create(['customer_group_id'=>$setting->customer_group_id,'name'=>$name,'email'=>$email,'phone_number'=>$phone,'type'=>'regular',
                'credit_limit'=>$creditRequired?$profile->cod_credit_limit:0,'is_active'=>true,'address'=>substr((string)($billing['address_1']??''),0,191),'city'=>substr((string)($billing['city']??''),0,191),'country'=>substr((string)($billing['country']??''),0,191)]);
        }
        if (!$customer->is_active || in_array(strtolower((string)$customer->type),['walkin','walk-in','walk-in customer'],true)) throw new WooP0Blocked('customer_not_regular');
        if (!$map) DB::table('woo_p0_customer_maps')->insert(['setting_id'=>$setting->id,'remote_identity'=>$identity,'customer_id'=>$customer->id,'contact_hash'=>$hash,'created_at'=>now(),'updated_at'=>now()]);
        return $customer;
    }
}
