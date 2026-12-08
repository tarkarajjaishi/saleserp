<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Required onboarding samples follow the functionality map signed into the CSR. */
final class ZatcaComplianceRequirements
{
    public static function samples(string $invoiceTypes): array
    {
        if (! in_array($invoiceTypes, ['1000', '0100', '1100'], true)) {
            throw new InvalidArgumentException('Unsupported EGS invoice functionality map.');
        }

        $samples = [
            ['standard_invoice', 'invoice', false],
            ['simplified_invoice', 'invoice', true],
            ['standard_credit_note', 'credit', false],
            ['simplified_credit_note', 'credit', true],
            ['standard_debit_note', 'debit', false],
            ['simplified_debit_note', 'debit', true],
        ];

        return array_values(array_filter($samples, static fn (array $sample): bool =>
            $invoiceTypes === '1100' || $sample[2] === ($invoiceTypes === '0100')
        ));
    }

    public static function passed(string $invoiceTypes, ?array $checks): bool
    {
        foreach (self::samples($invoiceTypes) as [$name]) {
            $check = $checks[$name] ?? null;
            if (! is_array($check) || ($check['passed'] ?? null) !== true
                || ! in_array($check['status'] ?? null, ['PASS', 'WARNING', 'OPERATIONAL_CONFIRMED'], true)
                || ($check['errors'] ?? null) !== []) {
                return false;
            }
            if ($check['status'] === 'OPERATIONAL_CONFIRMED'
                && (($check['verified_by'] ?? null) !== 'operational_csid_issuance'
                    || ! self::duplicate($name, $check['previous_result'] ?? null))) {
                return false;
            }
        }

        return true;
    }

    /** Only an exact completion response may proceed to ZATCA's CSID eligibility check. */
    public static function canReconcile(string $invoiceTypes, ?array $checks): bool
    {
        $hasDuplicate = false;
        foreach (self::samples($invoiceTypes) as [$name]) {
            $check = $checks[$name] ?? null;
            if (self::duplicate($name, $check)) {
                $hasDuplicate = true;
                continue;
            }
            if (! is_array($check) || ($check['passed'] ?? null) !== true
                || ! in_array($check['status'] ?? null, ['PASS', 'WARNING'], true)
                || ($check['errors'] ?? null) !== []) {
                return false;
            }
        }

        return $hasDuplicate;
    }

    /** Call only AFTER ZATCA issued and the engine parsed the operational certificate. */
    public static function confirmedByOperationalCsid(string $invoiceTypes, array $checks): array
    {
        if (! self::canReconcile($invoiceTypes, $checks)) {
            throw new InvalidArgumentException('No verified prior-completion responses to reconcile.');
        }
        foreach (self::samples($invoiceTypes) as [$name]) {
            if (self::duplicate($name, $checks[$name])) {
                $previous = $checks[$name];
                $checks[$name] = [
                    'passed' => true,
                    'status' => 'OPERATIONAL_CONFIRMED',
                    'verified_by' => 'operational_csid_issuance',
                    'warnings' => $previous['warnings'] ?? [],
                    'errors' => [],
                    'previous_result' => $previous,
                ];
            }
        }

        return $checks;
    }

    private static function duplicate(string $name, mixed $check): bool
    {
        if (! is_array($check) || ($check['passed'] ?? null) !== false
            || ! in_array($check['status'] ?? null, ['ERROR', 'HTTP_406'], true)
            || ! is_array($check['errors'] ?? null) || count($check['errors']) !== 1) {
            return false;
        }
        $document = match ($name) {
            'standard_invoice' => 'STANDARD',
            'simplified_invoice' => 'SIMPLIFIED',
            default => strtoupper($name),
        };
        $error = array_values($check['errors'])[0];

        return is_array($error) && ($error['code'] ?? null) === 'Submitted before'
            && is_string($error['message'] ?? null)
            && preg_match('/^Compliance check already completed for '.preg_quote($document, '/').'\.{1,2}$/D', $error['message']) === 1;
    }
}
