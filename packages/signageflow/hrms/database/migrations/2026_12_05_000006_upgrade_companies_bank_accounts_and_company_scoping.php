<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hrms_bank_accounts')) {
            Schema::create('hrms_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('account_name');
                $table->string('bank_name');
                $table->string('account_number', 40);
                $table->string('ifsc_code', 20);
                $table->string('branch_name')->nullable();
                $table->foreignId('default_bank_template_id')->nullable()->constrained('hrms_bank_templates')->nullOnDelete();
                $table->string('tally_ledger_name', 120)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('hrms_companies', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_companies', 'company_type')) {
                $table->string('company_type', 30)->default('private_limited')->after('legal_name');
            }
            if (! Schema::hasColumn('hrms_companies', 'parent_company_id')) {
                $table->foreignId('parent_company_id')->nullable()->after('company_type')->constrained('hrms_companies')->nullOnDelete();
            }
            if (! Schema::hasColumn('hrms_companies', 'is_employer')) {
                $table->boolean('is_employer')->default(true)->after('parent_company_id');
            }
            if (! Schema::hasColumn('hrms_companies', 'logo_path')) {
                $table->string('logo_path')->nullable()->after('is_employer');
            }
            if (! Schema::hasColumn('hrms_companies', 'city')) {
                $table->string('city', 120)->nullable()->after('address');
            }
            if (! Schema::hasColumn('hrms_companies', 'state_code')) {
                $table->string('state_code', 10)->nullable()->after('city');
            }
            if (! Schema::hasColumn('hrms_companies', 'state_name')) {
                $table->string('state_name', 80)->nullable()->after('state_code');
            }
            if (! Schema::hasColumn('hrms_companies', 'pin_code')) {
                $table->string('pin_code', 10)->nullable()->after('state_name');
            }
            if (! Schema::hasColumn('hrms_companies', 'phone_email')) {
                $table->string('phone_email', 180)->nullable()->after('pin_code');
            }
            if (! Schema::hasColumn('hrms_companies', 'cin')) {
                $table->string('cin', 30)->nullable()->after('tan');
            }
            if (! Schema::hasColumn('hrms_companies', 'pf_establishment_code')) {
                $table->string('pf_establishment_code', 60)->nullable()->after('cin');
            }
            if (! Schema::hasColumn('hrms_companies', 'esi_employer_code')) {
                $table->string('esi_employer_code', 60)->nullable()->after('pf_establishment_code');
            }
            if (! Schema::hasColumn('hrms_companies', 'pt_reg_no')) {
                $table->string('pt_reg_no', 60)->nullable()->after('esi_employer_code');
            }
            if (! Schema::hasColumn('hrms_companies', 'lwf_no')) {
                $table->string('lwf_no', 60)->nullable()->after('pt_reg_no');
            }
            if (! Schema::hasColumn('hrms_companies', 'authorised_signatory_name')) {
                $table->string('authorised_signatory_name', 120)->nullable()->after('lwf_no');
            }
            if (! Schema::hasColumn('hrms_companies', 'signatory_designation')) {
                $table->string('signatory_designation', 80)->nullable()->after('authorised_signatory_name');
            }
            if (! Schema::hasColumn('hrms_companies', 'signature_path')) {
                $table->string('signature_path')->nullable()->after('signatory_designation');
            }
            if (! Schema::hasColumn('hrms_companies', 'salary_bank_account_id')) {
                $table->foreignId('salary_bank_account_id')->nullable()->after('signature_path')->constrained('hrms_bank_accounts')->nullOnDelete();
            }
        });

        Schema::table('hrms_work_locations', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_work_locations', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained('hrms_companies')->nullOnDelete();
            }
        });

        Schema::table('hrms_pay_groups', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_pay_groups', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained('hrms_companies')->nullOnDelete();
            }
            if (! Schema::hasColumn('hrms_pay_groups', 'bank_account_id')) {
                $table->foreignId('bank_account_id')->nullable()->after('default_bank_template_id')->constrained('hrms_bank_accounts')->nullOnDelete();
            }
        });

        Schema::table('hrms_employees', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_employees', 'pay_group_id')) {
                $table->foreignId('pay_group_id')->nullable()->after('work_location_id')->constrained('hrms_pay_groups')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('hrms_employees', function (Blueprint $table) {
            if (Schema::hasColumn('hrms_employees', 'pay_group_id')) {
                $table->dropConstrainedForeignId('pay_group_id');
            }
        });

        Schema::table('hrms_pay_groups', function (Blueprint $table) {
            if (Schema::hasColumn('hrms_pay_groups', 'bank_account_id')) {
                $table->dropConstrainedForeignId('bank_account_id');
            }
            if (Schema::hasColumn('hrms_pay_groups', 'company_id')) {
                $table->dropConstrainedForeignId('company_id');
            }
        });

        Schema::table('hrms_work_locations', function (Blueprint $table) {
            if (Schema::hasColumn('hrms_work_locations', 'company_id')) {
                $table->dropConstrainedForeignId('company_id');
            }
        });

        Schema::table('hrms_companies', function (Blueprint $table) {
            if (Schema::hasColumn('hrms_companies', 'salary_bank_account_id')) {
                $table->dropConstrainedForeignId('salary_bank_account_id');
            }
            if (Schema::hasColumn('hrms_companies', 'parent_company_id')) {
                $table->dropConstrainedForeignId('parent_company_id');
            }
            $dropCols = array_values(array_filter([
                'company_type', 'is_employer', 'logo_path', 'city', 'state_code', 'state_name',
                'pin_code', 'phone_email', 'cin', 'pf_establishment_code', 'esi_employer_code',
                'pt_reg_no', 'lwf_no', 'authorised_signatory_name', 'signatory_designation', 'signature_path',
            ], fn ($col) => Schema::hasColumn('hrms_companies', $col)));
            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });

        Schema::dropIfExists('hrms_bank_accounts');
    }
};
