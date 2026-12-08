<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\GeneralSetting;

class ZatcaModeService
{
    public const DISABLED = 'disabled';
    public const PHASE_1 = 'phase1';
    public const PHASE_2 = 'phase2';

    public function current(): string
    {
        // Read the current connection on every call. A long-running SaaS retry
        // process can switch tenants while keeping this singleton alive; do not
        // let a shared/general settings cache choose another tenant's mode.
        $settings = GeneralSetting::query()->latest()->first();

        $mode = $settings->zatca_mode ?? null;
        if (in_array($mode, [self::DISABLED, self::PHASE_1, self::PHASE_2], true)) {
            return $mode;
        }

        return ($settings->is_zatca ?? false) ? self::PHASE_1 : self::DISABLED;
    }

    public function isPhase2(): bool
    {
        return $this->current() === self::PHASE_2;
    }
}
