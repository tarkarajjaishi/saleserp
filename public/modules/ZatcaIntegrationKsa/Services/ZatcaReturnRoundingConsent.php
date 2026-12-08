<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Sale;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/** Short-lived acknowledgement of the exact recomputed credit and rounding delta. */
class ZatcaReturnRoundingConsent
{
    public function verifySubmission(Sale $sale, array $plan, array $data): void
    {
        if (empty($plan['rounding_adjustments'])) { return; }
        if (($data['zatca_rounding_consent'] ?? null) !== '1') {
            throw new InvalidArgumentException('Accept the displayed rounding adjustment before saving this return.');
        }
        $this->verify($sale, $plan, $data['zatca_rounding_token'] ?? null);
    }

    public function issue(Sale $sale, array $plan): array
    {
        $this->requireAdjustment($plan);
        $expires = now()->addMinutes(10)->timestamp;
        return ['token' => Crypt::encryptString(json_encode([
            'digest' => $this->digest($sale, $plan), 'expires' => $expires,
        ], JSON_THROW_ON_ERROR)), 'expires_at' => $expires];
    }

    public function verify(Sale $sale, array $plan, mixed $token): void
    {
        $this->requireAdjustment($plan);
        try {
            if (!is_string($token) || $token === '' || strlen($token) > 4096) {
                throw new InvalidArgumentException;
            }
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
            if (!is_int($payload['expires'] ?? null) || $payload['expires'] <= now()->timestamp
                || $payload['expires'] > now()->addMinutes(10)->timestamp
                || !is_string($payload['digest'] ?? null)
                || !hash_equals($payload['digest'], $this->digest($sale, $plan))) {
                throw new InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw new InvalidArgumentException('Review and accept the current rounding adjustment before saving this return.');
        }
    }

    private function requireAdjustment(array $plan): void
    {
        if (!is_array($plan['rounding_adjustments'] ?? null) || $plan['rounding_adjustments'] === []) {
            throw new InvalidArgumentException('No rounding adjustment exists to acknowledge.');
        }
    }

    private function digest(Sale $sale, array $plan): string
    {
        $connection = $sale->getConnection();
        $context = [$connection->getName(), $connection->getDatabaseName(),
            $connection->getConfig('host'), $connection->getConfig('port'),
            $connection->getConfig('unix_socket'), (string) auth()->id(), (string) $sale->getKey()];
        $canonical = (new ZatcaCategorizedPricingPlan)->canonical($plan);
        return hash('sha256', json_encode([$context, $canonical], JSON_THROW_ON_ERROR));
    }
}
