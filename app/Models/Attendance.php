<?php

namespace App\Models;

use App\Traits\EmployeeWarehouseScoped;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use EmployeeWarehouseScoped;

    protected $fillable =[
        "date", "employee_id", "user_id",
        "checkin", "checkout", "status", "note"
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopePresent(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        // Compare as text to avoid MySQL coercing malformed legacy values to 1.
        return $query->whereRaw("LOWER(TRIM(CAST(status AS CHAR))) IN ('1', 'present')");
    }
}
