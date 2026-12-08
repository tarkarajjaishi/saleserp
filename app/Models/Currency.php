<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $fillable = ["name", "code", "symbol", "exchange_rate", "is_active", "minor_unit_digits", "minor_unit_singular", "minor_unit_plural"];
}
