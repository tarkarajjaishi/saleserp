<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use RuntimeException;

/** Fail closed when a stored QR differs from the immutable fiscal XML. */
class ZatcaQrIntegrity
{
    public function assertMatches(string $xml, ?string $storedQr): void
    {
        if ($storedQr === null || trim($storedQr) === '') {
            throw new RuntimeException('The fiscal document has no QR code.');
        }

        try {
            $embedded = (new SaleProUblGenerator)->extractQrCode($xml);
        } catch (\Throwable $exception) {
            throw new RuntimeException('The fiscal XML QR code could not be read.', 0, $exception);
        }

        if (!is_string($embedded) || trim($embedded) === ''
            || !hash_equals(trim($embedded), trim($storedQr))) {
            throw new RuntimeException('The stored QR code differs from the fiscal XML.');
        }
    }
}
