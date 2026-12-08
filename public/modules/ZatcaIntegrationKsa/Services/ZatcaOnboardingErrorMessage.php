<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Corecave\Zatca\Exceptions\ApiException;
use Throwable;

class ZatcaOnboardingErrorMessage
{
    public static function fromException(Throwable $exception, string $otp = ''): string
    {
        $messages = [];
        if ($exception instanceof ApiException) {
            foreach ($exception->getZatcaErrors() as $error) {
                if (! is_array($error)) {
                    continue;
                }

                $code = is_string($error['code'] ?? null) ? trim($error['code']) : '';
                $message = is_string($error['message'] ?? null) ? trim($error['message']) : '';
                if (strcasecmp($code, 'Invalid-OTP') === 0) {
                    $message = 'ZATCA rejected the OTP. Generate a fresh OTP in the portal matching this EGS environment and VAT account, and use it within one hour.';
                }

                $detail = trim(($code !== '' ? $code.': ' : '').$message);
                if ($detail !== '') {
                    $messages[] = $detail;
                }
            }
        }

        // Read only the validation code/message fields, never credentials or
        // the raw API response. An echoed OTP must not reach the saved error.
        $message = $messages !== []
            ? implode(' | ', array_slice(array_unique($messages), 0, 3))
            : $exception->getMessage();
        $message = strip_tags($message);

        if ($otp !== '') {
            $message = str_replace($otp, '[redacted]', $message);
        }

        return mb_substr($message, 0, 1500);
    }
}
