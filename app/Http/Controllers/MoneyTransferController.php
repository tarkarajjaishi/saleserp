<?php

namespace App\Http\Controllers;

use App\Models\MoneyTransfer;
use App\Models\Account;
use App\Models\Currency;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Auth;
use App\Services\AccountingModeService;
use App\Services\PaymentAccountService;
use Illuminate\Support\Facades\DB;

class MoneyTransferController extends Controller
{
    public function __construct(private PaymentAccountService $paymentAccounts, private AccountingModeService $accountingMode) {}

    public function index()
    {
        $role = Role::find(Auth::user()->role_id);
        if($role->hasPermissionTo('money-transfer')){
            $lims_money_transfer_all = MoneyTransfer::with(['fromAccount', 'toAccount', 'currency'])->get();
            $lims_account_list = $this->paymentAccounts->validOperationalAccounts();
            if ($this->accountingMode->isDoubleEntryAuthoritative()) $this->paymentAccounts->decorate($lims_account_list);
            $currency_list = Currency::where('is_active', true)->get();
            $currency = $currency_list->firstWhere('exchange_rate', 1) ?? $currency_list->first();
            return view('backend.money_transfer.index', compact('lims_money_transfer_all', 'lims_account_list', 'currency_list', 'currency'));
        }
        else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        $this->authorizeMutation($request);

        DB::transaction(function () use ($request): void {
            $data = $this->validatedData($request);
            $data['reference_no'] = app(\App\Services\InvoiceService::class)->generateInvoiceName('mtr-', false, true);
            $transfer = MoneyTransfer::create($data);

            $result = app(\App\Services\AccountingService::class)
                ->recordMoneyTransfer($transfer, 'money_transfer_created');
            if (!$result->isSuccess()) {
                throw new \RuntimeException($result->getMessage() ?: 'Money transfer accounting posting failed.');
            }
        });

        return redirect()->back()->with('message', __('db.Money transfered successfully'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeMutation($request);

        DB::transaction(function () use ($request, $id): void {
            $data = $this->validatedData($request, $id);
            $transfer = MoneyTransfer::lockForUpdate()->findOrFail($id);
            $accountingService = app(\App\Services\AccountingService::class);
            $reversal = $accountingService->reverseTransaction(get_class($transfer), $transfer->id, '_reversed');
            if (!$reversal->isSuccess()) {
                throw new \RuntimeException($reversal->getMessage() ?: 'Money transfer accounting reversal failed.');
            }

            $transfer->update($data);
            $result = $accountingService->recordMoneyTransfer($transfer, 'money_transfer_updated');
            if (!$result->isSuccess()) {
                throw new \RuntimeException($result->getMessage() ?: 'Money transfer accounting posting failed.');
            }
        });

        return redirect()->back()->with('message', __('db.Money transfer updated successfully'));
    }

    private function validatedData(Request $request, $id = null): array
    {
        $data = $request->validate([
            'from_account_id' => ['required', 'integer', 'exists:accounts,id', 'different:to_account_id'],
            'to_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'created_at' => [$id ? 'nullable' : 'sometimes', 'string', 'max:50'],
        ]);

        if (!$id) {
            unset($data['created_at']);
        }

        if ($this->accountingMode->isDoubleEntryAuthoritative()) {
            $this->paymentAccounts->assertValidId((int) $data['from_account_id']);
            $this->paymentAccounts->assertValidId((int) $data['to_account_id']);
        }

        return $data;
    }

    public function destroy($id)
    {
        $this->authorizeMutation(request());

        DB::transaction(function () use ($id): void {
            $transfer = MoneyTransfer::lockForUpdate()->findOrFail($id);
            $reversal = app(\App\Services\AccountingService::class)
                ->reverseTransaction(get_class($transfer), $transfer->id, '_deleted');
            if (!$reversal->isSuccess()) {
                throw new \RuntimeException($reversal->getMessage() ?: 'Money transfer accounting reversal failed.');
            }
            $transfer->delete();
        });

        return redirect()->back()->with('not_permitted', __('db.Data deleted successfully'));
    }

    private function authorizeMutation(Request $request): void
    {
        abort_unless($request->user()?->can('money-transfer'), 403);
    }
}
