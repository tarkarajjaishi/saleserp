<?php

namespace App\Services;

use App\Models\Currency;
use NumberToWords\NumberTransformer\NumberTransformer;

class InvoiceAmountWords
{
    public function convert(float|int|string $amount, Currency $currency, NumberTransformer $transformer, bool $isFiscal = false): string
    {
        $currencyCode = strtoupper($currency->code);
        $decimals = $isFiscal ? 2 : (int) ($currency->minor_unit_digits ?? ($currencyCode === 'OMR' ? 3 : 2));
        [$whole, $fraction] = array_pad(explode('.', number_format((float) $amount, $decimals, '.', ''), 2), 2, '');
        $words = $transformer->toWords((int) $whole);

        if ($isFiscal) {
            return $words.' and '.$fraction.'/100';
        }

        if ($fraction === '' || (int) $fraction === 0) {
            return $words;
        }

        $minorUnit = $currency->minor_unit_singular && $currency->minor_unit_plural
            ? ((int) $fraction === 1 ? $currency->minor_unit_singular : $currency->minor_unit_plural)
            : match ($currencyCode) {
                'AED' => (int) $fraction === 1 ? 'fil' : 'fils',
                'USD', 'EUR' => (int) $fraction === 1 ? 'cent' : 'cents',
                'OMR' => (int) $fraction === 1 ? 'baisa' : 'baisas',
                default => match ($decimals) {
                    1 => (int) $fraction === 1 ? 'tenth' : 'tenths',
                    3 => (int) $fraction === 1 ? 'thousandth' : 'thousandths',
                    4 => (int) $fraction === 1 ? 'ten-thousandth' : 'ten-thousandths',
                    5 => (int) $fraction === 1 ? 'hundred-thousandth' : 'hundred-thousandths',
                    6 => (int) $fraction === 1 ? 'millionth' : 'millionths',
                    default => (int) $fraction === 1 ? 'hundredth' : 'hundredths',
                },
            };

        return $words.' and '.$transformer->toWords((int) $fraction).' '.$minorUnit;
    }
}
