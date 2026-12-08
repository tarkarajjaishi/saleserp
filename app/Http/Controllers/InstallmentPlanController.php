<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\GiftCard;
use App\Models\PosSetting;
use Illuminate\Http\Request;
use App\Models\InstallmentPlan;
use App\Models\RewardPointSetting;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstallmentPlanController extends Controller
{
    public function store(array $data): InstallmentPlan {
        validator($data, [
            'reference_type' => ['required', 'in:sale'],
            'reference_id' => ['required', 'integer', 'exists:sales,id'],
            'name' => ['required', 'string', 'max:191'],
            'price' => ['required', 'numeric', 'min:0'],
            'additional_amount' => ['nullable', 'numeric', 'min:0'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'down_payment' => ['required', 'numeric', 'min:0'],
            'months' => ['required', 'integer', 'min:1', 'max:600'],
        ])->validate();

        return DB::transaction(function () use ($data) {
            $sale = Sale::with('customer')->whereKey((int) $data['reference_id'])->lockForUpdate()->firstOrFail();
            if ($sale->voided_at || $sale->trashed()) {
                throw ValidationException::withMessages(['reference_id' => 'An installment plan cannot be attached to a voided or deleted sale.']);
            }
            if (strtolower(trim((string) $sale->customer?->type)) === \App\Enums\CustomerTypeEnum::WALKIN->value) {
                throw ValidationException::withMessages(['reference_id' => 'Installment sale is not permitted for a Walk-in Customer.']);
            }
            if (InstallmentPlan::where('reference_type', 'sale')->where('reference_id', $sale->id)->exists()) {
                throw ValidationException::withMessages(['reference_id' => 'This sale already has an installment plan.']);
            }

            // Use the sale currency's minor units (OMR/KWD/BHD have 3).
            $dp = (int) (\Illuminate\Support\Facades\DB::table('currencies')->where('id', $sale->currency_id)->value('minor_unit_digits')
                ?? (data_get(cache()->get('general_setting'), 'decimal', 2) ?: 2));
            $tolerance = 0.5 / (10 ** $dp);
            $price = round((float) $data['price'], $dp);
            $additional = round((float) ($data['additional_amount'] ?? 0), $dp);
            $total = round((float) $data['total_amount'], $dp);
            $downPayment = round((float) $data['down_payment'], $dp);
            if (abs(($price + $additional) - $total) > $tolerance
                || abs(round((float) $sale->grand_total, $dp) - $total) > $tolerance) {
                throw ValidationException::withMessages(['total_amount' => 'Installment total must equal the linked sale total and the plan price plus additional amount.']);
            }
            if (abs(round((float) $sale->paid_amount, $dp) - $downPayment) > $tolerance) {
                throw ValidationException::withMessages(['down_payment' => 'Installment down payment must equal the sale receipts recorded at plan creation.']);
            }
            if ($downPayment >= $total) {
                throw ValidationException::withMessages(['down_payment' => 'An installment plan requires a positive financed balance.']);
            }

            $plan = InstallmentPlan::create($data);

            $months = (int) $data['months'];
            $scale = 10 ** $dp;
            $financedMinor = (int) round(((float) $plan->total_amount - (float) $plan->down_payment) * $scale);
            $baseMinor = intdiv($financedMinor, $months);
            $remainderMinor = $financedMinor % $months;
            $startDate = now();

            for ($i = 1; $i <= $months; $i++) {
                // No overflow: a plan started on 31 Jan is due 28/29 Feb, not 3 Mar.
                $paymentDate = $startDate->copy()->addMonthsNoOverflow($i);
                $amount = ($baseMinor + ($i <= $remainderMinor ? 1 : 0)) / $scale;

                $plan->installments()->create([
                    'status' => 'pending',
                    'payment_date' => $paymentDate,
                    'amount' => $amount,
                ]);
            }

            app(\App\Services\InstallmentScheduleService::class)->reconcileSale($sale->fresh());

            return $plan;
        });
    }

    public function show($id)
    {
        $plan = InstallmentPlan::with('installments')->findOrFail($id);

        // Check if the parent sale is already fully paid so we can disable the Add Payment button
        abort_unless(strtolower((string) $plan->reference_type) === 'sale', 404);
        $parentSale = Sale::findOrFail($plan->reference_id);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $parentSale->warehouse_id);
        $saleFullyPaid = $parentSale && $parentSale->payment_status == 4;

        $lims_gift_card_list = GiftCard::where("is_active", true)->get();
        $lims_pos_setting_data = PosSetting::latest()->first();
        $lims_reward_point_setting_data = RewardPointSetting::latest()->first();
        $lims_account_list = app(\App\Services\PaymentAccountService::class)->validOperationalAccounts();

        if($lims_pos_setting_data)
            $options = explode(',', $lims_pos_setting_data->payment_options);
        else
            $options = [];
        return view('backend.installment_plans.show', compact('plan', 'saleFullyPaid', 'lims_pos_setting_data', 'options', 'lims_reward_point_setting_data', 'lims_account_list', 'lims_gift_card_list'));
    }

    public function index()
    {
        $saleIds = app(\App\Services\WarehouseAccessService::class)
            ->scope(Sale::query())
            ->pluck('id');
        $plans = InstallmentPlan::with('installments')
            ->where('reference_type', 'sale')
            ->whereIn('reference_id', $saleIds)
            ->latest()
            ->get();
        return view('backend.installment_plans.index', compact('plans'));
    }

    public function report(Request $request)
    {
        $status = $request->status;
        $starting_date = $request->starting_date ?? date('Y-m-d', strtotime('-1 month'));
        $ending_date = $request->ending_date ?? date('Y-m-d');

        $saleIds = app(\App\Services\WarehouseAccessService::class)
            ->scope(Sale::query())
            ->pluck('id');
        $query = InstallmentPlan::with(['installments', 'reference'])
            ->where('reference_type', 'sale')
            ->whereIn('reference_id', $saleIds);

        if ($status == 'pending') {
            $query->whereHas('installments', function($q) {
                $q->where('status', 'pending');
            });
        } elseif ($status == 'overdue') {
            $query->whereHas('installments', function($q) {
                $q->where('status', 'pending')->whereDate('payment_date', '<', now());
            });
        }

        $plans = $query->latest()->get();
        
        return view('backend.report.installment_report', compact('plans', 'status', 'starting_date', 'ending_date'));
    }
}
