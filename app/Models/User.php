<?php

namespace App\Models;

use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements \Illuminate\Contracts\Translation\HasLocalePreference
{
    use HasApiTokens, Notifiable;
    use HasRoles;

    protected $fillable = [
        'name', 'email', 'password',"phone","company_name", "role_id", "biller_id", "warehouse_id", "account_id", "kitchen_id", "service_staff", "is_active", "is_deleted"
    ];

    protected $hidden = [
        'password', 'remember_token', 'active_email',
    ];

    public function preferredLocale(): string
    {
        $store = app(\App\Localization\LocalizationStore::class);
        $locale = $store->userLocale($this->id ? (int) $this->id : null);
        return $locale && $store->installed($locale) ? $locale : $store->defaultLocale();
    }

    public function isActive()
    {
        return $this->is_active;
    }

    public function holiday() {
        return $this->hasMany('App\Models\Holiday');
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
