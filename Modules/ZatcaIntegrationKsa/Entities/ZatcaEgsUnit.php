<?php

namespace Modules\ZatcaIntegrationKsa\Entities;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ZatcaEgsUnit extends Model
{
    protected $guarded = ['id'];

    protected $hidden = [
        'csr',
        'private_key',
        'public_key',
        'compliance_certificate',
        'compliance_secret',
        'production_certificate',
        'production_secret',
    ];

    protected function casts(): array
    {
        return [
            'activation_at' => 'datetime',
            'certificate_issued_at' => 'datetime',
            'certificate_expires_at' => 'datetime',
            'last_onboarded_at' => 'datetime',
            'compliance_checks' => 'array',
            'compliance_passed_at' => 'datetime',
            'is_active' => 'boolean',
            'retired_at' => 'datetime',
            'csr' => 'encrypted',
            'private_key' => 'encrypted',
            'public_key' => 'encrypted',
            'compliance_certificate' => 'encrypted',
            'compliance_secret' => 'encrypted',
            'production_certificate' => 'encrypted',
            'production_secret' => 'encrypted',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ZatcaDocument::class, 'egs_unit_id');
    }

    public function isProductionReady(): bool
    {
        return $this->status === 'production_ready'
            && filled($this->production_certificate)
            && filled($this->production_secret)
            && filled($this->private_key)
            && ($this->certificate_expires_at === null || $this->certificate_expires_at->isFuture());
    }

    public function displayStatus(): string
    {
        // The stored lifecycle name predates separate environment onboarding.
        // Credentials alone are not a software production-readiness assessment.
        if ($this->status === 'production_ready') {
            return ucfirst((string) $this->environment).' credentials ready';
        }

        return ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function isOperational(): bool
    {
        return $this->is_active
            && $this->isProductionReady()
            && $this->activation_at !== null
            && $this->activation_at->isPast();
    }
}
