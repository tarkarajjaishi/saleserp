<?php

namespace Modules\ZatcaIntegrationKsa\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZatcaDocument extends Model
{
    protected $table = 'zatca_ksa_documents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'zatca_response' => 'array',
            'warnings' => 'array',
            'errors' => 'array',
            'submitted_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function egsUnit(): BelongsTo
    {
        return $this->belongsTo(ZatcaEgsUnit::class, 'egs_unit_id');
    }

    public function isAccepted(): bool
    {
        return in_array($this->status, ['reported', 'cleared', 'accepted_with_warnings'], true);
    }

    public function isReported(): bool
    {
        return $this->status === 'reported'
            || ($this->status === 'accepted_with_warnings' && $this->invoice_subtype === 'simplified');
    }

    public function isCleared(): bool
    {
        return $this->status === 'cleared'
            || ($this->status === 'accepted_with_warnings' && $this->invoice_subtype === 'standard');
    }

    public function displayStatus(): string
    {
        if ($this->status === 'accepted_with_warnings') {
            return $this->invoice_subtype === 'standard'
                ? 'Cleared with warnings'
                : 'Reported with warnings';
        }

        $status = str_replace('_', ' ', ucfirst($this->status));

        return ! empty($this->warnings) && in_array($this->status, ['reported', 'cleared'], true)
            ? $status.' with warnings'
            : $status;
    }
}
