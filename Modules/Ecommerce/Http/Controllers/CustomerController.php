<?php

namespace Modules\Ecommerce\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Modules\Ecommerce\Services\CustomerEmailConflict;
use App\Models\Customer;
use App\Models\User;
use App\Models\Sale;
use App\Models\Payment;
use App\Models\PaymentWithCreditCard;
use App\Models\PaymentWithGiftCard;
use App\Models\PaymentWithPaypal;
use App\Models\Product_Sale;
use App\Models\Product;
use Session;
use DB;
use Modules\Ecommerce\Services\StorefrontOrderService;
use Modules\Ecommerce\Services\StorefrontAvailabilityService;
use Modules\Ecommerce\Services\CustomerAccessService;

class CustomerController extends Controller
{
    public function index()
    {
        $customer = $this->checkoutCustomer();
        return view('ecommerce::frontend.dashboard', compact('customer'));
    }

	public function orders()
    {
        $customer = $this->checkoutCustomer();

        if($customer){
            $sales = Sale::select('id','reference_no','grand_total','shipping_cost','coupon_discount','sale_status','sale_type','created_at','currency_id','exchange_rate')->where('customer_id',$customer->id)->orderBy('created_at','DESC')->get();

            return view('ecommerce::frontend.orders', compact('customer', 'sales'));
        }

        return view('ecommerce::frontend.orders');
    }

    public function orderDetails($id)
    {
        $customer = $this->checkoutCustomer();
        $sale = Sale::select('id','reference_no','grand_total','shipping_cost','coupon_discount','sale_status','sale_type','created_at')->where('id',$id)->where('customer_id',$customer->id)->firstOrFail();
        $products = Product_Sale::select('products.name', 'product_sales.qty', 'product_sales.net_unit_price')->join('products','products.id','=','product_sales.product_id')->where('product_sales.sale_id', $sale->id)->get();
        return view('ecommerce::frontend.order-details', compact('products', 'sale'));
    }

    public function orderCancel($id, StorefrontOrderService $orders)
    {
        $customer = $this->checkoutCustomer();
        $orders->cancelForCustomer((int) $id, (int) $customer->id);

        return redirect()->back()->with('message', 'You have canceled your order.');
    }

    public function wishlist()
    {
        $customer = $this->checkoutCustomer();
        if(isset($customer->wishlist)){
            $products = Product::whereIn('id', explode(',', $customer->wishlist))->get();
            app(StorefrontAvailabilityService::class)->decorateMany($products);
            return view('ecommerce::frontend.wishlist', compact('products'));
        }
        return view('ecommerce::frontend.wishlist');
    }

    public function addToWishlist($product_id)
    {
        $customer = $this->checkoutCustomer();
        if(isset($customer->wishlist)){
            if(in_array($product_id,explode(',',$customer->wishlist))){
                return response()->json('fail');
            }
            $customer->wishlist = $customer->wishlist.$product_id.',';
        } else {
            $customer->wishlist = $product_id.',';
        }
        $customer->save();

        return response()->json('success');
    }

    public function deleteFromWishlist($product_id)
    {
        $customer = $this->checkoutCustomer();
        $customer->wishlist = str_replace($product_id.',', '', $customer->wishlist);
        $customer->save();

        return response()->json('success');
    }

    public function address()
    {
        $customer = $this->checkoutCustomer();
        $addresses = DB::table('customer_addresses')->where('customer_id',$customer->id)->get();
        return view('ecommerce::frontend.addresses', compact('customer','addresses'));
    }

    public function addressCreate(Request $request)
    {
        $customer = $this->checkoutCustomer();
        $data = $this->validatedAddress($request);
        $data['customer_id'] = $customer->id;

        DB::table('customer_addresses')->insert($data);

        Session::flash('message', 'Address inserted');
        Session::flash('type', 'success');

        return redirect()->back();

    }

    public function addressDefault($id)
    {
        $customer = $this->checkoutCustomer();
        $default = $this->ownedAddress($customer, (int) $id);

        DB::transaction(function () use ($customer, $default) {
            DB::table('customer_addresses')->where('customer_id', $customer->id)->update(['default' => 0]);
            DB::table('customer_addresses')->where('id', $default->id)->where('customer_id', $customer->id)->update(['default' => 1]);
            $customer->address = $default->address;
            $customer->city = $default->city;
            $customer->state = $default->state;
            $customer->country = $default->country;
            $customer->postal_code = $default->zip;
            $customer->save();
        });

        return redirect()->back();
    }

    public function addressEdit($id)
    {
        return response()->json($this->ownedAddress($this->checkoutCustomer(), (int) $id));
    }

    public function addressUpdate(Request $request)
    {
        $request->validate(['id' => ['required', 'integer', 'min:1']]);
        $customer = $this->checkoutCustomer();
        $address = $this->ownedAddress($customer, $request->integer('id'));
        $data = $this->validatedAddress($request);
        DB::table('customer_addresses')->where('id', $address->id)->where('customer_id', $customer->id)->update($data);
        $default = DB::table('customer_addresses')->where('id', $address->id)->where('customer_id', $customer->id)->where('default',1)->first();
        if(isset($default)){
            $customer->address = $default->address;
            $customer->city = $default->city;
            $customer->state = $default->state;
            $customer->country = $default->country;
            $customer->postal_code = $default->zip;
            $customer->save();
        }

        Session::flash('message', 'Address updated');
        Session::flash('type', 'success');
        return redirect()->back();
    }

    public function addressDelete($id)
    {
        $customer = $this->checkoutCustomer();
        $address = $this->ownedAddress($customer, (int) $id);
        DB::table('customer_addresses')->where('id', $address->id)->where('customer_id', $customer->id)->delete();

        Session::flash('message', 'Address deleted');
        Session::flash('type', 'success');
        return redirect()->back();
    }

    private function checkoutCustomer(): Customer
    {
        return app(CustomerAccessService::class)->current();
    }

    private function ownedAddress(Customer $customer, int $id): object
    {
        $address = DB::table('customer_addresses')
            ->where('id', $id)
            ->where('customer_id', $customer->id)
            ->first();
        abort_unless($address, 404);

        return $address;
    }

    private function validatedAddress(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'state' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'country' => ['required', 'string', 'max:255'],
            'zip' => ['nullable', 'string', 'max:50'],
        ]);

        return array_map(
            static fn ($value) => is_string($value) ? trim($value) : $value,
            $data
        );
    }

    public function accountDetails()
    {
        $customer = $this->checkoutCustomer();
        return view('ecommerce::frontend.account-details', compact('customer'));
    }

    public function updateAccountDetails(Request $request)
    {
        $customer = $this->checkoutCustomer();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($customer->user_id)->where(fn ($query) => $query->whereRaw('COALESCE(is_deleted, 0) = 0'))],
            'phone' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($customer, $validated): void {
                $user = User::findOrFail($customer->user_id);
                $user->name = trim(htmlspecialchars($validated['name']));
                $user->email = trim(htmlspecialchars($validated['email']));
                $user->phone = trim(htmlspecialchars($validated['phone'] ?? ''));
                $user->save();

                $customer->name = $user->name;
                $customer->email = $user->email;
                $customer->phone_number = $user->phone;
                $customer->save();
            });
        } catch (UniqueConstraintViolationException $exception) {
            CustomerEmailConflict::rethrow($exception, 'email');
        }

        Session::flash('message', 'Details updated');
        Session::flash('type', 'success');

        return redirect()->back();
    }
}
