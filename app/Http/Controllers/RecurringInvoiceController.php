<?php

namespace App\Http\Controllers;

use App\Models\Biller;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Product;
use App\Models\RecurringInvoice;
use App\Models\Warehouse;
use App\Services\RecurringInvoiceService;
use App\Services\RecurringBusinessClock;
use App\Services\RecurringInstallmentService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecurringInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['status' => 'nullable|in:draft,active,paused,completed,cancelled', 'search' => 'nullable|string|max:191']);
        $access = app(WarehouseAccessService::class);
        $summary = RecurringInvoice::query();
        $access->scope($summary);
        $activeCount = (clone $summary)->where('status', 'active')->count();
        $today = app(RecurringBusinessClock::class)->today();
        $upcomingCount = (clone $summary)->where('status', 'active')->whereBetween('next_invoice_date', [$today->toDateString(), $today->addDays(30)->toDateString()])->count();
        $failedCount = \App\Models\RecurringInvoiceOccurrence::where('status', 'failed')->whereHas('recurringInvoice', function ($query) use ($access) {
            $access->scope($query);
        })->count();
        $customerAmounts = (clone $summary)->selectRaw('customer_id, currency_id, SUM(estimated_amount) AS amount')
            ->where('status', 'active')->groupBy('customer_id', 'currency_id')->orderByDesc('amount')->limit(10)->with(['customer', 'currency'])->get();
        $query = RecurringInvoice::with(['customer', 'occurrences' => fn ($q) => $q->where('status', 'generated')->latest('billing_date')->limit(1)]);
        $access->scope($query);
        $query->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->search, fn ($q, $search) => $q->where(function ($inner) use ($search) {
                $inner->where('reference_no', 'like', '%' . $search . '%')->orWhere('description', 'like', '%' . $search . '%')
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%' . $search . '%'));
            }));
        return view('backend.recurring.index', ['templates' => $query->latest('id')->paginate(20)->withQueryString(),
            'activeCount' => $activeCount, 'upcomingCount' => $upcomingCount, 'failedCount' => $failedCount,
            'customerAmounts' => $customerAmounts]);
    }

    public function create()
    {
        return view('backend.recurring.form', $this->formData());
    }

    public function store(Request $request, RecurringInvoiceService $service)
    {
        $data = $this->validated($request);
        $template = DB::transaction(function () use ($data, $service) {
            $template = RecurringInvoice::create($this->attributes($data) + [
                'reference_no' => 'RI-' . strtoupper(Str::random(12)),
                'created_by' => auth()->id(),
                'status' => 'draft',
                'next_invoice_date' => $data['first_invoice_date'] ?? $data['start_date'],
            ]);
            $this->replaceItems($template, $data['items']);
            $template->estimated_amount = $this->estimate($template);
            $template->save();
            $this->replaceInstallments($template, $data);
            if (($data['status'] ?? 'draft') === 'active') $this->activate($template, $service);
            return $template;
        });
        return redirect()->route('recurring.show', $template)->with('message', 'Recurring invoice saved.');
    }

    public function show(RecurringInvoice $recurring, RecurringInvoiceService $service)
    {
        $this->authorizeTemplate($recurring);
        $recurring->load(['customer', 'warehouse', 'biller', 'currency', 'items.product', 'installmentRules']);
        $next = $service->nextEligibleDate($recurring);
        $history = $recurring->occurrences()->with(['sale.installmentPlan.installments', 'generator'])->latest('billing_date')->paginate(20);
        $businessToday = app(RecurringBusinessClock::class)->today();
        $businessTimezone = app(RecurringBusinessClock::class)->timezone();
        return view('backend.recurring.show', compact('recurring', 'next', 'history', 'businessToday', 'businessTimezone'));
    }

    public function edit(RecurringInvoice $recurring)
    {
        $this->authorizeTemplate($recurring);
        abort_if(in_array($recurring->status, ['cancelled', 'completed'], true), 403);
        return view('backend.recurring.form', $this->formData($recurring));
    }

    public function update(Request $request, RecurringInvoice $recurring, RecurringInvoiceService $service)
    {
        $this->authorizeTemplate($recurring);
        abort_if(in_array($recurring->status, ['cancelled', 'completed'], true), 403);
        $data = $this->validated($request, $recurring);
        DB::transaction(function () use ($recurring, $data, $service) {
            $locked = RecurringInvoice::whereKey($recurring->id)->lockForUpdate()->firstOrFail();
            if ($locked->generated_count > 0 && ($locked->start_date->toDateString() !== $data['start_date']
                || $locked->frequency !== $data['frequency'] || (int) $locked->interval_count !== (int) $data['interval_count']
                || $locked->first_invoice_date?->toDateString() !== ($data['first_invoice_date'] ?? null))) {
                throw ValidationException::withMessages(['frequency' => 'After the first invoice, the billing cadence is fixed. Duplicate this template for a new cadence.']);
            }
            $locked->fill($this->attributes($data));
            if ($locked->generated_count === 0) $locked->next_invoice_date = $data['first_invoice_date'] ?? $data['start_date'];
            $locked->save();
            $this->replaceItems($locked, $data['items']);
            $locked->estimated_amount = $this->estimate($locked);
            $locked->save();
            $this->replaceInstallments($locked, $data);
            if ($locked->status === 'active' && !$service->nextEligibleDate($locked)) {
                $locked->update(['status' => 'completed', 'next_invoice_date' => null]);
            }
        });
        return redirect()->route('recurring.show', $recurring)->with('message', 'Future recurring settings updated.');
    }

    public function control(Request $request, RecurringInvoice $recurring, RecurringInvoiceService $service)
    {
        $this->authorizeTemplate($recurring);
        $data = $request->validate(['action' => 'required|in:activate,pause,resume,cancel']);
        DB::transaction(function () use ($recurring, $data, $service) {
            $locked = RecurringInvoice::whereKey($recurring->id)->lockForUpdate()->firstOrFail();
            $transitions = ['activate' => ['draft'], 'pause' => ['active'], 'resume' => ['paused'], 'cancel' => ['draft', 'active', 'paused']];
            if (!in_array($locked->status, $transitions[$data['action']], true)) {
                throw ValidationException::withMessages(['action' => 'This status change is unavailable.']);
            }
            if (in_array($data['action'], ['activate', 'resume'], true)) $this->activate($locked, $service);
            else $locked->update(['status' => $data['action'] === 'pause' ? 'paused' : 'cancelled']);
        });
        return back()->with('message', 'Recurring status updated.');
    }

    public function duplicate(RecurringInvoice $recurring)
    {
        $this->authorizeTemplate($recurring);
        $copy = DB::transaction(function () use ($recurring) {
            $copy = $recurring->replicate(['reference_no', 'status', 'generated_count', 'next_invoice_date']);
            $copy->reference_no = 'RI-' . strtoupper(Str::random(12));
            $copy->created_by = auth()->id();
            $copy->status = 'draft';
            $copy->generated_count = 0;
            $copy->next_invoice_date = $copy->first_invoice_date ?: $copy->start_date;
            $copy->save();
            foreach ($recurring->items as $item) $copy->items()->create($item->only('product_id', 'quantity', 'unit_price', 'discount'));
            foreach ($recurring->installmentRules as $rule) $copy->installmentRules()->create($rule->only('sequence', 'amount_type', 'amount_value', 'due_offset_months', 'due_offset_days'));
            return $copy;
        });
        return redirect()->route('recurring.edit', $copy)->with('message', 'Draft copy created.');
    }

    public function generateDue(RecurringInvoice $recurring, RecurringInvoiceService $service)
    {
        $this->authorizeTemplate($recurring);
        abort_unless(in_array($recurring->status, ['active', 'completed'], true) && !$recurring->automatic, 403);
        try {
            $occurrence = $service->generateDueForTemplate((int) $recurring->id, app(RecurringBusinessClock::class)->today(), auth()->user());
        } catch (\Throwable $e) {
            report($e);
            return back()->with('not_permitted', 'Invoice generation failed. Review the attempt in the schedule history.');
        }
        return back()->with('message', $occurrence ? 'Due invoice generated.' : 'No invoice is due for this schedule today.');
    }

    private function activate(RecurringInvoice $template, RecurringInvoiceService $service): void
    {
        if (!$service->nextEligibleDate($template)) {
            throw ValidationException::withMessages(['start_date' => 'This schedule has no eligible future occurrence.']);
        }
        $template->update(['status' => 'active', 'next_invoice_date' => $service->nextEligibleDate($template)->toDateString()]);
    }

    private function authorizeTemplate(RecurringInvoice $template): void
    {
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $template->warehouse_id);
    }

    private function validated(Request $request, ?RecurringInvoice $existing = null): array
    {
        $request->merge(['exchange_rate_mode' => $request->input('exchange_rate_mode', 'fixed')]);
        if ((int) auth()->user()->role_id !== 1 && !auth()->user()->can('price_edit_in_sale')) {
            throw ValidationException::withMessages(['items' => 'Recurring price configuration requires the existing sale price edit permission.']);
        }
        $data = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'warehouse_id' => 'required|integer|exists:warehouses,id',
            'biller_id' => 'required|integer|exists:billers,id',
            'currency_id' => 'required|integer|exists:currencies,id',
            'exchange_rate_mode' => 'required|in:fixed,current',
            'exchange_rate' => ['required_if:exchange_rate_mode,fixed', 'nullable', 'regex:/^\d{1,12}(\.\d{1,8})?$/', 'gt:0'],
            'description' => 'required|string|max:191',
            'notes' => 'nullable|string|max:5000',
            'frequency' => 'required|in:daily,weekly,monthly,quarterly,semiannual,yearly,custom',
            'interval_count' => 'required|integer|min:1|max:120',
            'start_date' => 'required|date_format:Y-m-d',
            'first_invoice_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'max_occurrences' => 'nullable|integer|min:1|max:10000',
            'due_days' => 'required|integer|min:0|max:3650',
            'automatic' => 'nullable|boolean',
            'status' => 'nullable|in:draft,active',
            'installment_enabled' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:20',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/', 'gt:0'],
            'items.*.unit_price' => ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            'items.*.discount' => ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
        ]);
        if ($request->boolean('installment_enabled')) {
            $schedule = validator($request->all(), [
                'installments' => 'required|array|min:2|max:24',
                'installments.*.amount_type' => 'required|in:amount,percent',
                'installments.*.amount_value' => ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/', 'gt:0'],
                'installments.*.due_date' => 'required|date_format:Y-m-d',
            ])->validate();
            $data['installments'] = $schedule['installments'];
        } else {
            $data['installments'] = [];
        }
        if (empty($data['exchange_rate'])) {
            $data['exchange_rate'] = Currency::findOrFail($data['currency_id'])->exchange_rate ?: '1';
        }
        $baseId = (int) (\App\Models\GeneralSetting::latest('id')->value('currency') ?: 1);
        if ((int) $data['currency_id'] === $baseId) {
            $data['exchange_rate'] = '1';
            $data['exchange_rate_mode'] = 'fixed';
        }
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $data['warehouse_id']);
        if ($existing && (int) $existing->warehouse_id !== (int) $data['warehouse_id']) {
            app(WarehouseAccessService::class)->authorizeWarehouse((int) $existing->warehouse_id);
        }
        foreach ([Customer::class => 'customer_id', Warehouse::class => 'warehouse_id', Biller::class => 'biller_id', Currency::class => 'currency_id'] as $model => $field) {
            if (!$model::whereKey($data[$field])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([$field => 'An active record is required.']);
            }
        }
        foreach ($data['items'] as $index => $item) {
            $product = Product::find($item['product_id']);
            if (!$product || !$product->is_active || $product->type !== 'service' || $product->is_variant || $product->is_batch || $product->is_imei) {
                throw ValidationException::withMessages(["items.$index.product_id" => 'Automatic recurring invoices support active non-stock service products only.']);
            }
            if ((float) $item['discount'] >= (float) $item['quantity'] * (float) $item['unit_price']) {
                throw ValidationException::withMessages(["items.$index.discount" => 'Discount must be less than the line amount.']);
            }
        }
        return $data;
    }

    private function attributes(array $data): array
    {
        return collect($data)->only(['customer_id', 'warehouse_id', 'biller_id', 'currency_id', 'exchange_rate', 'exchange_rate_mode', 'description', 'notes', 'frequency', 'interval_count', 'start_date', 'first_invoice_date', 'end_date', 'max_occurrences', 'due_days'])->all()
            + ['automatic' => (bool) ($data['automatic'] ?? false)];
    }

    private function replaceInstallments(RecurringInvoice $template, array $data): void
    {
        if ($data['installments'] && strtolower(trim((string) Customer::find($template->customer_id)?->type)) === \App\Enums\CustomerTypeEnum::WALKIN->value) {
            throw ValidationException::withMessages(['customer_id' => 'Installment sale is not permitted for a Walk-in Customer.']);
        }
        app(RecurringInstallmentService::class)->replaceRules(
            $template, $data['installments'],
            \Carbon\CarbonImmutable::parse(($data['first_invoice_date'] ?? null) ?: $data['start_date'])->startOfDay(),
            (string) $template->estimated_amount
        );
    }

    private function replaceItems(RecurringInvoice $template, array $items): void
    {
        $template->items()->delete();
        foreach ($items as $item) $template->items()->create($item);
    }

    private function estimate(RecurringInvoice $template): string
    {
        $total = 0;
        foreach ($template->items()->with('product.tax')->get() as $item) {
            $rate = $item->product->tax?->is_active ? (float) $item->product->tax->rate : 0;
            $total += app(\App\Services\Domain\TaxCalculationService::class)->calculateLineTax((float) $item->unit_price, (float) $item->quantity, $rate, (int) ($item->product->tax_method ?: 1), 4, (float) $item->discount)['total'];
        }
        return number_format($total, 4, '.', '');
    }

    private function formData(?RecurringInvoice $recurring = null): array
    {
        $warehouses = Warehouse::where('is_active', true)->get();
        $warehouses = $warehouses->filter(fn ($warehouse) => !app(WarehouseAccessService::class)->isRestricted() || (int) auth()->user()->warehouse_id === (int) $warehouse->id);
        return [
            'recurring' => $recurring?->load(['items', 'installmentRules']),
            'businessToday' => app(RecurringBusinessClock::class)->today(),
            'businessTimezone' => app(RecurringBusinessClock::class)->timezone(),
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(),
            'warehouses' => $warehouses,
            'billers' => Biller::where('is_active', true)->orderBy('name')->get(),
            'currencies' => Currency::where('is_active', true)->get(),
            'products' => Product::where('is_active', true)->where('type', 'service')->where('is_variant', false)->where('is_batch', false)->where('is_imei', false)->orderBy('name')->get(),
        ];
    }
}
