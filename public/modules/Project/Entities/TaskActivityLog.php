<?php

namespace Modules\Project\Entities;

use Illuminate\Database\Eloquent\Model;

class TaskActivityLog extends Model
{
    protected $fillable = [
        'task_id',
        'user_id',
        'type',
        'note',
        'task_progress',
        'task_status',
        'task_hour',
    ];

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
