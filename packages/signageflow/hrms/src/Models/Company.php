<?php

namespace SignageFlow\Hrms\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $table = 'hrms_companies';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_employer' => 'boolean',
    ];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_company_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_company_id');
    }

    public function salaryBankAccount()
    {
        return $this->belongsTo(BankAccount::class, 'salary_bank_account_id');
    }

    public function departments()
    {
        return $this->hasMany(Department::class, 'company_id');
    }

    public function workLocations()
    {
        return $this->hasMany(WorkLocation::class, 'company_id');
    }

    public function payGroups()
    {
        return $this->hasMany(PayGroup::class, 'company_id');
    }

    public function employees()
    {
        return $this->hasMany(Employee::class, 'company_id');
    }

    /**
     * Fields required before any PayRun can execute for this legal entity.
     */
    public function missingPayrollFields(): array
    {
        $missing = [];
        if (blank($this->pan)) {
            $missing[] = 'PAN';
        }
        if (blank($this->tan)) {
            $missing[] = 'TAN';
        }
        if (blank($this->authorised_signatory_name)) {
            $missing[] = 'Authorised signatory';
        }
        if (blank($this->signatory_designation)) {
            $missing[] = 'Signatory designation';
        }

        return $missing;
    }

    public function isPayrollReady(): bool
    {
        return count($this->missingPayrollFields()) === 0;
    }
}
