<?php

namespace SignageFlow\Hrms\Models;

use Illuminate\Database\Eloquent\Model;

class CompOff extends Model
{
    protected $table = 'hrms_comp_offs';

    protected $guarded = ['id'];

    protected $casts = [
        'worked_date' => 'date:Y-m-d',
        'expires_at' => 'date:Y-m-d',
        'days_earned' => 'float',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
