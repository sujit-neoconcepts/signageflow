<?php

namespace SignageFlow\Hrms\Models;

use Illuminate\Database\Eloquent\Model;

class BankAccount extends Model
{
    protected $table = 'hrms_bank_accounts';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function defaultBankTemplate()
    {
        return $this->belongsTo(BankTemplate::class, 'default_bank_template_id');
    }

    public function companies()
    {
        return $this->hasMany(Company::class, 'salary_bank_account_id');
    }
}
