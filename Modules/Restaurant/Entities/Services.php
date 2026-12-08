<?php

namespace Modules\Restaurant\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Services extends Model
{
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */  
    protected $table = 'services';  
    protected $fillable = ['name', 'description', 'fulfillment_type', 'requires_table', 'is_active', 'is_deleted'];

    protected $casts = [
        'requires_table' => 'boolean',
    ];
}
