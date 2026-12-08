<?php

namespace App\Services;

use App\Models\AccountingConfig;

class AccountingModeService
{
    /** UI preference only; never alters the authoritative ledger or posting mode. */
    public function displayMode(): string
    {
        return session('accounting.display_mode', 'advanced') === 'simple' ? 'simple' : 'advanced';
    }

    public function setDisplayMode(string $mode): void
    {
        if (!in_array($mode, ['simple', 'advanced'], true)) {
            throw new \InvalidArgumentException('Unknown accounting display mode.');
        }
        session(['accounting.display_mode' => $mode]);
    }

    public function isDoubleEntryAuthoritative(): bool
    {
        $config = AccountingConfig::find(1);
        return (bool) ($config?->enabled && $config?->status === 'active');
    }

    public function isLegacy(): bool
    {
        return !$this->isDoubleEntryAuthoritative();
    }

    public function state(): string
    {
        $config = AccountingConfig::find(1);
        if ($this->isDoubleEntryAuthoritative()) return 'active';
        if (!$config) return 'inactive';
        return ($config->enabled || $config->status === 'active') ? 'needs_attention' : 'inactive';
    }
}
