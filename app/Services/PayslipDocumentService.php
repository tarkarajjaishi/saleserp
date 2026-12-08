<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\Payroll;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PayslipDocumentService
{
    public function documents(Collection $payrolls): array
    {
        $setting = gen_setting();
        $currency = Currency::find($setting->currency ?? null);
        $journalEvidence = $this->activeDisbursementPayrollIds($payrolls);
        $logo = $this->companyLogo((string) ($setting->site_logo ?? ''));

        return $payrolls->map(fn (Payroll $payroll): array => $this->document(
            $payroll,
            $setting,
            $currency?->symbol ?: ($currency?->code ?: (string) config('currency')),
            isset($journalEvidence[$payroll->id]),
            $logo
        ))->all();
    }

    private function document(
        Payroll $payroll,
        object $setting,
        string $currency,
        bool $hasJournalEvidence,
        array $logo
    ): array
    {
        $snapshot = json_decode((string) $payroll->amount_array, true);
        $snapshot = is_array($snapshot) ? $snapshot : [];
        $earnings = [];
        $deductions = [];

        $this->appendComponent($earnings, __('Basic salary'), $snapshot['salary'] ?? $snapshot['basic_salary'] ?? null);
        $this->appendComponent($earnings, __('Allowance'), $snapshot['allowances'] ?? $snapshot['allowance'] ?? null);
        $this->appendComponent($earnings, __('Commission'), $snapshot['commission'] ?? null);
        $this->appendComponent($earnings, __('Overtime'), $snapshot['overtime'] ?? null);
        $this->appendComponent($earnings, __('Other earnings'), $snapshot['other_earnings'] ?? null);

        $advance = $snapshot['advance_recovery'] ?? $snapshot['previous'] ?? $snapshot['expense'] ?? null;
        $this->appendComponent($deductions, __('Employee advance recovery'), $advance);
        $this->appendComponent($deductions, __('Loan recovery'), $snapshot['loan_recovery'] ?? null);
        $this->appendComponent($deductions, __('Statutory deductions'), $snapshot['statutory_deductions'] ?? $snapshot['statutory_deduction'] ?? null);
        $this->appendComponent($deductions, __('Other deductions'), $snapshot['other_deductions'] ?? $snapshot['deduction'] ?? null);

        $net = round((float) ($snapshot['total'] ?? $payroll->amount), 2);
        $deductionTotal = round(array_sum(array_column($deductions, 'amount')), 2);
        $listedEarnings = round(array_sum(array_column($earnings, 'amount')), 2);
        $gross = isset($snapshot['gross_earnings']) && is_numeric($snapshot['gross_earnings'])
            ? round((float) $snapshot['gross_earnings'], 2)
            : round($net + $deductionTotal, 2);
        $componentsComplete = abs(($listedEarnings - $deductionTotal) - $net) < 0.01;

        $processingStatus = trim((string) ($payroll->status ?: 'draft'));
        $dateFormat = (string) ($setting->date_format ?: 'd-m-Y');
        $payment = $this->paymentState($payroll, $snapshot, $net, $hasJournalEvidence, $dateFormat);
        $warehouse = $payroll->employee?->warehouse;
        $companyName = trim((string) ($setting->company_name ?? '')) ?: (string) ($setting->site_title ?? '');

        return [
            'payroll' => $payroll,
            'employee' => $payroll->employee,
            'company' => [
                'name' => $companyName,
                'display_name' => (string) ($setting->site_title ?? ''),
                'phone' => (string) ($warehouse?->phone ?? ''),
                'email' => (string) ($warehouse?->email ?? ''),
                'address' => (string) ($warehouse?->address ?? ''),
                'address_direction' => $this->textDirection((string) ($warehouse?->address ?? '')),
                'logo' => $logo['data_uri'],
                'pdf_logo' => $logo['pdf_data_uri'],
                'direction' => $this->textDirection($companyName),
            ],
            'period' => $this->period($payroll->month),
            'record_date' => $payroll->created_at?->format($setting->date_format ?: 'd-m-Y'),
            'processing_status' => $processingStatus,
            'payment_status' => $payment['label'],
            'payment_status_key' => $payment['key'],
            'payment_date' => $payment['date'],
            'payment_evidence' => $payment['evidence'],
            'earnings' => $earnings,
            'deductions' => $deductions,
            'gross' => $gross,
            'deduction_total' => $deductionTotal,
            'net' => $net,
            'paid' => $payment['paid'],
            'outstanding' => $payment['outstanding'],
            'components_complete' => $componentsComplete,
            'currency' => $currency,
            'currency_position' => $setting->currency_position ?? 'prefix',
            'decimal' => (int) ($setting->decimal ?? 2),
            'rtl' => (bool) ($setting->is_rtl ?? false),
            'employee_name_direction' => $this->textDirection((string) ($payroll->employee?->name ?? '')),
        ];
    }

    private function paymentState(
        Payroll $payroll,
        array $snapshot,
        float $net,
        bool $hasJournalEvidence,
        string $dateFormat
    ): array
    {
        $persistedPaidAmount = $payroll->getAttribute('paid_amount');
        $snapshotPaidAmount = $snapshot['paid_amount'] ?? null;
        $hasPersistedAmount = is_numeric($persistedPaidAmount);
        $hasSnapshotAmount = !$hasPersistedAmount && is_numeric($snapshotPaidAmount);

        if ($hasPersistedAmount || $hasSnapshotAmount) {
            $paid = round(max(0, min($net, (float) ($hasPersistedAmount ? $persistedPaidAmount : $snapshotPaidAmount))), 2);
            $key = $paid <= 0 ? 'unpaid' : ($paid + 0.00001 < $net ? 'partially_paid' : 'paid');

            return [
                'key' => $key,
                'label' => match ($key) {
                    'paid' => __('Paid'),
                    'partially_paid' => __('Partially Paid'),
                    default => __('Unpaid'),
                },
                'paid' => $paid,
                'outstanding' => round(max(0, $net - $paid), 2),
                'date' => $payroll->paid_at?->format($dateFormat),
                'evidence' => $hasPersistedAmount ? 'payroll_payment_metadata' : 'legacy_payment_snapshot',
            ];
        }

        if ($hasJournalEvidence) {
            return [
                'key' => 'paid',
                'label' => __('Paid'),
                'paid' => $net,
                'outstanding' => 0.0,
                'date' => null,
                'evidence' => 'active_cash_disbursement_journal',
            ];
        }

        return [
            'key' => 'not_recorded',
            'label' => __('Payment not recorded'),
            'paid' => null,
            'outstanding' => null,
            'date' => null,
            'evidence' => null,
        ];
    }

    private function activeDisbursementPayrollIds(Collection $payrolls): array
    {
        $ids = $payrolls->pluck('id')->filter()->map(fn ($id): int => (int) $id)->all();
        if ($ids === [] || !Schema::hasTable('journal_entries')) {
            return [];
        }

        return JournalEntry::query()
            ->whereIn('source_type', [Payroll::class, class_basename(Payroll::class), '\\'.Payroll::class])
            ->whereIn('source_id', $ids)
            ->where(function ($query): void {
                $query->where('event_type', 'payroll_paid')
                    ->orWhere('event_type', 'like', 'payroll_updated%')
                    ->orWhere('event_type', 'employee_advance_recovered')
                    ->orWhere('event_type', 'like', 'employee_advance_recovery_updated%');
            })
            ->where('event_type', 'not like', '%reversal%')
            ->where('event_type', 'not like', '%reversed%')
            ->whereNotIn('id', JournalEntry::query()->whereNotNull('related_journal_entry_id')->select('related_journal_entry_id'))
            ->pluck('source_id')
            ->mapWithKeys(fn ($id): array => [(int) $id => true])
            ->all();
    }

    private function textDirection(string $value): string
    {
        return preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FEFC}]/u', $value) === 1 ? 'rtl' : 'ltr';
    }

    private function appendComponent(array &$components, string $label, mixed $value): void
    {
        if (is_numeric($value)) {
            if (abs((float) $value) > 0.00001) {
                $components[] = ['label' => $label, 'amount' => round((float) $value, 2)];
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $key => $component) {
            if (is_array($component)) {
                $amount = $component['amount'] ?? $component['value'] ?? null;
                $componentLabel = $component['name'] ?? $component['label'] ?? (is_string($key) ? $key : $label);
            } else {
                $amount = $component;
                $componentLabel = is_string($key) ? $key : $label;
            }
            if (is_numeric($amount) && abs((float) $amount) > 0.00001) {
                $components[] = ['label' => (string) $componentLabel, 'amount' => round((float) $amount, 2)];
            }
        }
    }

    private function period(?string $month): string
    {
        if (!$month) {
            return __('Not recorded');
        }
        try {
            return Carbon::createFromFormat('Y-m', $month)->translatedFormat('F Y');
        } catch (\Throwable) {
            return $month;
        }
    }

    private function companyLogo(string $logo): array
    {
        if ($logo === '' || basename($logo) !== $logo) {
            return ['data_uri' => null, 'pdf_data_uri' => null];
        }
        $path = public_path('logo/'.$logo);
        if (!is_file($path) || filesize($path) > 2 * 1024 * 1024) {
            return ['data_uri' => null, 'pdf_data_uri' => null];
        }
        $mime = mime_content_type($path);
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
            return ['data_uri' => null, 'pdf_data_uri' => null];
        }

        $bytes = (string) file_get_contents($path);
        $dataUri = 'data:'.$mime.';base64,'.base64_encode($bytes);
        if (in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return ['data_uri' => $dataUri, 'pdf_data_uri' => $dataUri];
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return ['data_uri' => $dataUri, 'pdf_data_uri' => null];
        }
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        return [
            'data_uri' => $dataUri,
            'pdf_data_uri' => is_string($png) ? 'data:image/png;base64,'.base64_encode($png) : null,
        ];
    }
}
