<?php

namespace App\Http\Controllers;

use Mail;
use App\Models\Payment;
use App\Models\Customer;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\MailSetting;
use App\Mail\CustomerCreate;
use App\Mail\SupplierCreate;
use Illuminate\Http\Request;
use App\Models\CustomerGroup;
use App\Models\PurchaseProductReturn;
use App\Models\ReturnPurchase;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;
use App\Services\PaymentAccountService;
use App\Services\SupplierDuePaymentService;
use App\Services\SupplierOpeningBalanceService;
use Throwable;

class SupplierController extends Controller
{
    use \App\Traits\MailInfo;

    public function __construct(
        public \App\Services\AccountingService $accountingService,
        private SupplierDuePaymentService $supplierDuePayments,
        private PaymentAccountService $paymentAccounts,
        private SupplierOpeningBalanceService $openingBalances,
    ) {
    }

    public function index()
    {
        $role = Role::find(Auth::user()->role_id);
        if ($role->hasPermissionTo('suppliers-index')) {
            $permissions = Role::findByName($role->name)->permissions;
            foreach ($permissions as $permission)
                $all_permission[] = $permission->name;
            if (empty($all_permission))
                $all_permission[] = 'dummy text';
            $lims_supplier_all = Supplier::where('is_active', true)->get();
            $lims_supplier_all->each(function (Supplier $supplier) {
                $supplier->authorized_due = $this->supplierDuePayments->dueForSupplier($supplier->id);
            });
            $lims_account_list = $this->paymentAccounts->validSupplierPaymentSourceAccounts();
            $customPaymentMethods = app(\App\Services\PosPaymentMethodService::class)->customMethods();
            return view('backend.supplier.index', compact('lims_supplier_all', 'all_permission', 'lims_account_list', 'customPaymentMethods'));
        } else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function clearDue(Request $request)
    {
        $this->authorizeClearDue();

        try {
            $request->merge([
                'paid_by_id' => app(\App\Services\PosPaymentMethodService::class)
                    ->resolveSupplier($request->input('paid_by_id')),
            ]);
            $data = $request->validate([
                'supplier_id' => ['required', 'integer'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'account_id' => ['required', 'integer'],
                'paid_by_id' => ['required', 'string', 'max:191'],
                'cheque_no' => ['nullable', 'required_if:paid_by_id,Cheque', 'string', 'max:255'],
                'cheque_due_date' => ['nullable', 'date_format:Y-m-d'],
                'cash_register' => ['nullable', 'integer'],
                'note' => ['nullable', 'string', 'max:1000'],
            ]);

            $supplier = Supplier::whereKey($data['supplier_id'])
                ->where('is_active', true)
                ->firstOrFail();
            $this->supplierDuePayments->clear(
                $supplier,
                (float) $data['amount'],
                (int) $data['account_id'],
                $data['paid_by_id'],
                $data['note'] ?? null,
                $data['cheque_no'] ?? null,
                isset($data['cash_register']) ? (int) $data['cash_register'] : null,
                $data['cheque_due_date'] ?? null,
            );
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return redirect()->back()
                ->withInput()
                ->with('not_permitted', collect($exception->errors())->flatten()->first());
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->back()->with(
                'not_permitted',
                __('db.supplier_payment_failed_safe')
            );
        }

        return redirect()->back()->with('message', __('db.Due cleared successfully'));
    }

    public function create()
    {
        $role = Role::find(Auth::user()->role_id);
        if ($role->hasPermissionTo('suppliers-add')) {
            $lims_customer_group_all = CustomerGroup::where('is_active', true)->get();
            return view('backend.supplier.create', compact('lims_customer_group_all'));
        } else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'company_name' => [
                'max:255',
                Rule::unique('suppliers')->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
            'email' => [
                'max:255',
                Rule::unique('suppliers')->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
            'image' => 'image|mimes:jpg,jpeg,png,gif|max:100000',
            'opening_balance' => 'nullable|numeric|min:0',
        ]);

        //validation for customer if create both user and supplier
        if (isset($request->both)) {
            $this->validate($request, [
                'phone_number' => [
                    'max:255',
                    Rule::unique('customers')->where(function ($query) {
                        return $query->where('is_active', 1);
                    }),
                ],
            ]);
        }

        try {
        DB::beginTransaction();

        $lims_supplier_data = $request->except('image');
        $lims_supplier_data['is_active'] = true;
        $image = $request->image;
        if ($image) {
            $ext = pathinfo($image->getClientOriginalName(), PATHINFO_EXTENSION);
            $imageName = preg_replace('/[^a-zA-Z0-9]/', '', $request['company_name']);
            $imageName = $imageName . '.' . $ext;
            $image->move(public_path('images/supplier'), $imageName);
            $lims_supplier_data['image'] = $imageName;
        }
        $create_supplier = Supplier::create($lims_supplier_data);

        // create dummy purchase if supplier has opening balance (due)
        if (isset($lims_supplier_data['opening_balance']) && $lims_supplier_data['opening_balance'] > 0) {
            $lims_purchase_data = new Purchase();
            $lims_purchase_data->reference_no = 'sob-' . $create_supplier->id . '-' . date('YmdHis');
            $lims_purchase_data->supplier_id = $create_supplier->id;
            $lims_purchase_data->user_id = Auth::id();
            $lims_purchase_data->warehouse_id = $this->openingBalances->openingWarehouseId();
            $lims_purchase_data->currency_id = app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId();
            $lims_purchase_data->exchange_rate = 1;
            $lims_purchase_data->item = 0;
            $lims_purchase_data->total_qty = 0;
            $lims_purchase_data->total_discount = 0;
            $lims_purchase_data->total_tax = 0;
            $lims_purchase_data->total_cost = $lims_supplier_data['opening_balance'];
            $lims_purchase_data->grand_total = $lims_supplier_data['opening_balance'];
            $lims_purchase_data->status = 1; // completed
            $lims_purchase_data->payment_status = 1; // pending
            $lims_purchase_data->paid_amount = 0;
            $lims_purchase_data->purchase_type = 'Opening balance';
            $lims_purchase_data->save();

            if (!$this->accountingService->recordSupplierOpeningBalance($create_supplier)->isSuccess()) {
                throw new \RuntimeException('Supplier opening balance accounting posting failed.');
            }
        }

        $message = 'Supplier';
        if (isset($request->both)) {
            Customer::create($lims_supplier_data);
            $message .= ' and Customer';
        }

        if ($request->has('gstin') || $request->has('state_id') || $request->has('registration_type')) {
            \Modules\IndiaGST\Entities\IndiaGstSupplierProfile::updateOrCreate(
                ['supplier_id' => $create_supplier->id],
                [
                    'registration_type' => $request->input('registration_type', 'regular'),
                    'gstin' => $request->input('gstin', $request->input('vat_number')),
                    'state_id' => $request->input('state_id'),
                    'is_sez' => (bool)$request->input('is_sez', false),
                    'pan' => $request->input('pan'),
                ]
            );
        }

        DB::commit();

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Supplier creation failed: ' . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => $e->getMessage()], 500);
            }
            return redirect()->back()->with('not_permitted', 'Supplier creation failed: ' . $e->getMessage());
        }

        $mail_setting = MailSetting::latest()->first();
        if ($lims_supplier_data['email'] && $mail_setting) {
            $this->setMailInfo($mail_setting);
            try {
                Mail::to($lims_supplier_data['email'])->send(new SupplierCreate($lims_supplier_data));
                if (isset($request->both))
                    Mail::to($lims_supplier_data['email'])->send(new CustomerCreate($lims_supplier_data));
                $message .= ' created successfully!';
            } catch (\Exception $e) {
                $message .= ' created successfully. Please setup your <a href="setting/mail_setting">mail setting</a> to send mail.';
            }
        }

        // if ajax - from create purchase page
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'id'      => $create_supplier->id,
                'name'    => $create_supplier->name, 
                'company_name' => $create_supplier->company_name,
                'pay_term_no' => $create_supplier->pay_term_no, 
                'pay_term_period' => $create_supplier->pay_term_period,
                'type'    => 'supplier'
            ]);
        }

        return redirect('supplier')->with('message', $message);
    }

    public function show($id)
    {
        $partner = Supplier::findOrFail($id);
        return view('backend.supplier.view', array_merge(
            ['lims_supplier_data' => $partner],
            app(\App\Services\PartnerOverviewService::class)->forPartner('supplier', (int) $id)
        ));
    }

    public function ledger($id)
    {
        $page = new \App\Services\PartnerHistoryPage();
        $query = app(\App\Services\PartnerLedgerQuery::class)->query('supplier', (int) $id);
        return $page->response($page->get($query, 'date', ['reference', 'type'], 'id', \App\Services\PartnerLedgerQuery::order('supplier')));
    }

    public function printLedger(Request $request, $id)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'search' => ['nullable', 'string', 'max:150'],
        ]);
        $supplier = Supplier::findOrFail($id);
        $query = app(\App\Services\PartnerLedgerQuery::class)->query('supplier', (int) $id);
        (new \App\Services\PartnerHistoryPage())->applyFilters(
            $query, 'date', ['reference', 'type'],
            $filters['from'] ?? null, $filters['to'] ?? null, $filters['search'] ?? null
        );

        return view('backend.partners.ledger_print', [
            'partner' => $supplier,
            'ledgerTitle' => __('db.Supplier Ledger') === 'db.Supplier Ledger' ? 'Supplier Ledger' : __('db.Supplier Ledger'),
            'entries' => $query->get(),
            'filters' => $filters,
        ]);
    }

    public function edit($id)
    {
        $role = Role::find(Auth::user()->role_id);
        if ($role->hasPermissionTo('suppliers-edit')) {
            $lims_supplier_data = Supplier::where('id', $id)->first();
            return view('backend.supplier.edit', compact('lims_supplier_data'));
        } else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'company_name' => [
                'max:255',
                Rule::unique('suppliers')->ignore($id)->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],

            'email' => [
                'max:255',
                Rule::unique('suppliers')->ignore($id)->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
            'image' => 'image|mimes:jpg,jpeg,png,gif|max:100000',
            'opening_balance' => 'nullable|numeric|min:0',
        ]);

        try {
        DB::beginTransaction();

        $lims_supplier_data = Supplier::whereKey($id)->lockForUpdate()->firstOrFail();

        $input = $request->except('image', 'opening_balance');
        $image = $request->image;
        if ($image) {
            $this->fileDelete(public_path('images/supplier/'), $lims_supplier_data->image);

            $ext = pathinfo($image->getClientOriginalName(), PATHINFO_EXTENSION);
            $imageName = preg_replace('/[^a-zA-Z0-9]/', '', $request['company_name']);
            $imageName = $imageName . '.' . $ext;
            $image->move(public_path('images/supplier'), $imageName);
            $input['image'] = $imageName;
        }

        $lims_supplier_data->update($input);
        if ($request->exists('opening_balance')) {
            $this->openingBalances->change($lims_supplier_data, (float) ($request->input('opening_balance') ?: 0));
        }

        if ($request->has('gstin') || $request->has('state_id') || $request->has('registration_type')) {
            \Modules\IndiaGST\Entities\IndiaGstSupplierProfile::updateOrCreate(
                ['supplier_id' => $lims_supplier_data->id],
                [
                    'registration_type' => $request->input('registration_type', 'regular'),
                    'gstin' => $request->input('gstin', $request->input('vat_number')),
                    'state_id' => $request->input('state_id'),
                    'is_sez' => (bool)$request->input('is_sez', false),
                    'pan' => $request->input('pan'),
                ]
            );
        }

        DB::commit();
        return redirect('supplier')->with('message', __('db.Data updated successfully'));

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Supplier update failed: ' . $e->getMessage());
            return redirect()->back()->with('not_permitted', 'Supplier update failed: ' . $e->getMessage());
        }
    }

    public function deleteBySelection(Request $request)
    {
        $supplier_id = $request['supplierIdArray'];
        foreach ($supplier_id as $id) {
            $lims_supplier_data = Supplier::findOrFail($id);
            $lims_supplier_data->is_active = false;
            $lims_supplier_data->save();
            $this->fileDelete(public_path('images/supplier/'), $lims_supplier_data->image);
        }
        return 'Supplier deleted successfully!';
    }

    public function destroy($id)
    {
        try {
        DB::beginTransaction();

        $lims_supplier_data = Supplier::findOrFail($id);
        $lims_supplier_data->is_active = false;
        $lims_supplier_data->save();
        $this->fileDelete(public_path('images/supplier/'), $lims_supplier_data->image);

        DB::commit();
        return redirect('supplier')->with('not_permitted', __('db.Data deleted successfully'));

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Supplier deletion failed: ' . $e->getMessage());
            return redirect()->back()->with('not_permitted', 'Supplier deletion failed: ' . $e->getMessage());
        }
    }

    public function importSupplier(Request $request)
    {
        $upload = $request->file('file');
        $ext = pathinfo($upload->getClientOriginalName(), PATHINFO_EXTENSION);
        if ($ext != 'csv')
            return redirect()->back()->with('not_permitted', __('db.Please upload a CSV file'));
        $filename =  $upload->getClientOriginalName();
        $filePath = $upload->getRealPath();
        //open and read
        $file = fopen($filePath, 'r');
        $header = fgetcsv($file);
        $escapedHeader = [];
        //validate
        foreach ($header as $key => $value) {
            $lheader = strtolower($value);
            $escapedItem = preg_replace('/[^a-z]/', '', $lheader);
            array_push($escapedHeader, $escapedItem);
        }
        //looping through othe columns
        while ($columns = fgetcsv($file)) {
            if ($columns[0] == "")
                continue;
            foreach ($columns as $key => $value) {
                $value = preg_replace('/\D/', '', $value);
            }
            $data = array_combine($escapedHeader, $columns);

            $supplier = Supplier::firstOrNew(['company_name' => $data['companyname']]);
            $supplier->name = $data['name'];
            $supplier->image = $data['image'];
            $supplier->vat_number = $data['vatnumber'];
            $supplier->email = $data['email'];
            $supplier->phone_number = $data['phonenumber'];
            $supplier->address = $data['address'];
            $supplier->city = $data['city'];
            $supplier->state = $data['state'];
            $supplier->postal_code = $data['postalcode'];
            $supplier->country = $data['country'];
            $supplier->is_active = true;
            $supplier->save();
            $message = 'Supplier Imported Successfully';

            $mail_setting = MailSetting::latest()->first();


            if ($data['email'] && $mail_setting) {
                try {
                    Mail::to($data['email'])->send(new SupplierCreate($data));
                } catch (\Excetion $e) {
                    $message = 'Supplier imported successfully. Please setup your <a href="setting/mail_setting">mail setting</a> to send mail.';
                }
            }
        }
        return redirect('supplier')->with('message', $message);
    }

    public function suppliersAll()
    {
        $lims_supplier_list = DB::table('suppliers')->where('is_active', true)->get();

        $html = '';
        foreach ($lims_supplier_list as $supplier) {
            $html .= '<option value="' . $supplier->id . '">' . e(party_label($supplier)) . '</option>';
        }

        return response()->json($html);
    }

    public function supplierDue($id)
    {
        $this->authorizeClearDue();
        Supplier::whereKey($id)->where('is_active', true)->firstOrFail();

        return response()->json([$this->supplierDuePayments->dueForSupplier((int) $id)]);
    }

    private function authorizeClearDue(): void
    {
        $role = Role::find(Auth::user()?->role_id);
        abort_unless($role && $role->hasPermissionTo('suppliers-edit'), 403);
    }

    public function supplierPayments($supplier_id)
    {
        $page = new \App\Services\PartnerHistoryPage();
        $payments = DB::table('payments')
            ->join('purchases', 'payments.purchase_id', '=', 'purchases.id')
            ->where('purchases.supplier_id', $supplier_id)
            ->whereNull('payments.return_id')
            ->whereNull('payments.purchase_return_id')
            ->whereNull('purchases.deleted_at')
            ->select(
                'payments.id',
                'purchases.id as source_id',
                'purchases.reference_no as source_reference',
                'payments.created_at',
                'payments.payment_reference',
                'payments.amount',
                'payments.paying_method',
                'payments.payment_at',
                'payments.payment_note',
                'payments.pending_collection_id',
                'payments.accounting_status',
                'purchases.purchase_type'
            )
            ->latest('payments.created_at');
        app(\App\Services\WarehouseAccessService::class)->scope($payments, 'purchases.warehouse_id');
        $payments = $page->get($payments, 'payments.created_at', ['payments.payment_reference', 'purchases.reference_no', 'payments.paying_method'], 'payments.id')
            ->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'source_id' => $payment->source_id,
                    'source_reference' => $payment->source_reference,
                    'created_at' => $payment->created_at ? date('Y-m-d', strtotime($payment->created_at)) : '-',
                    'payment_reference' => $payment->payment_reference ?? '-',
                    'amount' => number_format($payment->amount, 2),
                    'paying_method' => ucfirst($payment->paying_method ?? '-'),
                    'payment_at' => $payment->payment_at ? date('Y-m-d H:i', strtotime($payment->payment_at)) : date('Y-m-d H:i', strtotime($payment->created_at)),
                    'payment_date' => date('Y-m-d', strtotime($payment->payment_at ?: $payment->created_at)),
                    'amount_raw' => (string) $payment->amount,
                    'payment_note' => $payment->payment_note ?? '',
                    'is_opening_balance' => strtolower((string) $payment->purchase_type) === 'opening balance',
                    'opening_correctable' => strtolower((string) $payment->purchase_type) === 'opening balance'
                        && in_array($payment->paying_method, ['Cash', 'Bank', 'Cheque'], true)
                        && !$payment->pending_collection_id
                        && !in_array($payment->accounting_status, ['reversed', 'voided'], true),
                ];
            });

        return $page->response($payments);
    }

    public function supplierReturns($id)
    {
        $page = new \App\Services\PartnerHistoryPage();
        $returns = ReturnPurchase::leftJoin('purchases', 'return_purchases.purchase_id', '=', 'purchases.id')
            ->leftJoin('warehouses', 'return_purchases.warehouse_id', '=', 'warehouses.id')
            ->leftJoin(DB::raw('(select purchase_return_id, sum(amount) as refunded_amount from payments where purchase_return_id is not null group by purchase_return_id) as purchase_return_refunds'), 'purchase_return_refunds.purchase_return_id', '=', 'return_purchases.id')
            ->where('return_purchases.supplier_id', $id)
            ->select(
                'return_purchases.id',
                'return_purchases.purchase_id as source_id',
                'return_purchases.created_at',
                'return_purchases.reference_no',
                'return_purchases.item',
                'return_purchases.total_qty',
                DB::raw('COALESCE(purchase_return_refunds.refunded_amount, return_purchases.grand_total) as grand_total'),
                'return_purchases.return_note',
                'return_purchases.staff_note',
                'purchases.reference_no as purchase_reference',
                'warehouses.name as warehouse_name'
            )
            ->latest('return_purchases.created_at');
        $returns = $page->get($returns, 'return_purchases.created_at', ['return_purchases.reference_no', 'purchases.reference_no', 'warehouses.name'], 'return_purchases.id')
            ->map(function ($return) {
                return [
                    'id' => $return->id,
                    'source_id' => $return->source_id,
                    'date_iso' => $return->created_at ? date('Y-m-d', strtotime($return->created_at)) : null,
                    'date' => $return->created_at ? date(config('date_format'), strtotime($return->created_at)) : '-',
                    'reference' => $return->reference_no ?? '-',
                    'purchase_reference' => $return->purchase_reference ?? '-',
                    'warehouse' => $return->warehouse_name ?? '-',
                    'item' => number_format($return->item ?? 0, 0),
                    'total_qty' => number_format($return->total_qty ?? 0, cache()->get('general_setting')->decimal),
                    'grand_total' => number_format($return->grand_total ?? 0, cache()->get('general_setting')->decimal),
                    'return_note' => $return->return_note ?: '-',
                    'staff_note' => $return->staff_note ?: '-',
                ];
            });

        return $page->response($returns);
    }

    private function actualPurchaseReturnTotalForPurchase(int $purchaseId): float
    {
        return (float) DB::table('return_purchases')
            ->leftJoin(DB::raw('(select purchase_return_id, sum(amount) as refunded_amount from payments where purchase_return_id is not null group by purchase_return_id) as purchase_return_refunds'), 'purchase_return_refunds.purchase_return_id', '=', 'return_purchases.id')
            ->where('return_purchases.purchase_id', $purchaseId)
            ->sum(DB::raw('COALESCE(purchase_return_refunds.refunded_amount, return_purchases.grand_total)'));
    }

    private function actualPurchaseReturnTotalForSupplier(int $supplierId): float
    {
        return (float) DB::table('return_purchases')
            ->leftJoin(DB::raw('(select purchase_return_id, sum(amount) as refunded_amount from payments where purchase_return_id is not null group by purchase_return_id) as purchase_return_refunds'), 'purchase_return_refunds.purchase_return_id', '=', 'return_purchases.id')
            ->where('return_purchases.supplier_id', $supplierId)
            ->sum(DB::raw('COALESCE(purchase_return_refunds.refunded_amount, return_purchases.grand_total)'));
    }
}
