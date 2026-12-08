<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Explicit classification only; never decides whether a supply is exempt. */
class ZatcaTaxCategory
{
    // ZATCA XML standard v1.2 (19 May 2023), section 11.2.4.
    public const REASONS = [
        'VATEX-SA-29' => ['category' => 'E', 'label' => 'Financial services (Article 29)'],
        'VATEX-SA-29-7' => ['category' => 'E', 'label' => 'Life insurance'],
        'VATEX-SA-30' => ['category' => 'E', 'label' => 'Real estate (Article 30)'],
        'VATEX-SA-32' => ['category' => 'Z', 'label' => 'Goods exports'],
        'VATEX-SA-33' => ['category' => 'Z', 'label' => 'Services exports'],
        'VATEX-SA-34-1' => ['category' => 'Z', 'label' => 'International goods transport'],
        'VATEX-SA-34-2' => ['category' => 'Z', 'label' => 'International passenger transport'],
        'VATEX-SA-34-3' => ['category' => 'Z', 'label' => 'Related international passenger services'],
        'VATEX-SA-34-4' => ['category' => 'Z', 'label' => 'Qualifying transport supply'],
        'VATEX-SA-34-5' => ['category' => 'Z', 'label' => 'Related transport services (Article 25)'],
        'VATEX-SA-35' => ['category' => 'Z', 'label' => 'Medicines and medical equipment'],
        'VATEX-SA-36' => ['category' => 'Z', 'label' => 'Qualifying metals'],
        'VATEX-SA-EDU' => ['category' => 'Z', 'label' => 'Private education for citizens'],
        'VATEX-SA-HEA' => ['category' => 'Z', 'label' => 'Private healthcare for citizens'],
        'VATEX-SA-MLTRY' => ['category' => 'Z', 'label' => 'Qualifying military goods'],
        'VATEX-SA-OOS' => ['category' => 'O', 'label' => 'Outside VAT scope; explain the case'],
    ];

    public function normalize(array $input, mixed $rate): array
    {
        if (array_diff(array_keys($input), ['category', 'reason_code', 'reason_text']) !== []) {
            throw new InvalidArgumentException('Tax classification accepts category, reason code and explanation only.');
        }
        $category = $input['category'] ?? null;
        $rate = (new ZatcaInvoiceArithmetic)->decimal($rate);
        if (!in_array($category, ['S', 'Z', 'E', 'O'], true)) {
            throw new InvalidArgumentException('Explicitly choose Standard, Zero rated, Exempt or Outside scope. A zero rate is not a classification.');
        }
        $code = $input['reason_code'] ?? null;
        $text = $input['reason_text'] ?? null;
        foreach ([$code, $text] as $value) {
            if ($value !== null && (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
                || preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value))) {
                throw new InvalidArgumentException('Tax reason must be valid XML-safe text.');
            }
        }
        $code = $code === null ? '' : preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $code);
        $text = $text === null ? '' : preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $text);
        if ($category === 'S') {
            if (bccomp($rate, '0', 2) <= 0 || bccomp($rate, '100', 2) > 0 || $code !== '' || $text !== '') {
                throw new InvalidArgumentException('Standard VAT needs a positive rate and must not include an exemption reason.');
            }
            return ['category' => 'S', 'rate' => $rate, 'reason_code' => null, 'reason_text' => null];
        }
        if ($rate !== '0.00' || (self::REASONS[$code]['category'] ?? null) !== $category) {
            throw new InvalidArgumentException('Non-standard VAT needs a zero rate and a valid reason code for the selected category.');
        }
        if ($text === '' || mb_strlen($text) > 500) {
            throw new InvalidArgumentException('Enter a specific tax reason explanation, up to 500 characters. Do not infer it from the tax name.');
        }
        return ['category' => $category, 'rate' => '0.00', 'reason_code' => $code, 'reason_text' => $text];
    }

    public function requiresCitizenBuyer(array $classification): bool
    {
        return in_array($classification['reason_code'] ?? null, ['VATEX-SA-EDU', 'VATEX-SA-HEA'], true);
    }
}
