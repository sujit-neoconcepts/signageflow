<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrms_employees', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_employees', 'avatar_path')) {
                $table->string('avatar_path')->nullable()->after('full_name');
            }
            if (! Schema::hasColumn('hrms_employees', 'short_name')) {
                $table->string('short_name', 80)->nullable()->after('avatar_path');
            }
            if (! Schema::hasColumn('hrms_employees', 'marital_status')) {
                $table->string('marital_status', 30)->nullable()->after('gender');
            }
            if (! Schema::hasColumn('hrms_employees', 'blood_group')) {
                $table->string('blood_group', 10)->nullable()->after('marital_status');
            }
            if (! Schema::hasColumn('hrms_employees', 'nationality')) {
                $table->string('nationality', 60)->nullable()->after('blood_group');
            }
            if (! Schema::hasColumn('hrms_employees', 'biometric_id')) {
                $table->string('biometric_id', 60)->nullable()->after('qr_badge_token');
            }
            if (! Schema::hasColumn('hrms_employees', 'aadhaar_number')) {
                $table->string('aadhaar_number', 20)->nullable()->after('aadhaar_last4');
            }
            if (! Schema::hasColumn('hrms_employees', 'confirmation_date')) {
                $table->date('confirmation_date')->nullable()->after('date_of_joining');
            }
            if (! Schema::hasColumn('hrms_employees', 'probation_months')) {
                $table->unsignedSmallInteger('probation_months')->nullable()->after('confirmation_date');
            }
            if (! Schema::hasColumn('hrms_employees', 'resignation_date')) {
                $table->date('resignation_date')->nullable()->after('date_of_exit');
            }
            if (! Schema::hasColumn('hrms_employees', 'resignation_reason')) {
                $table->string('resignation_reason')->nullable()->after('resignation_date');
            }
            if (! Schema::hasColumn('hrms_employees', 'hours_per_day')) {
                $table->string('hours_per_day', 10)->nullable()->after('default_shift_id');
            }
            if (! Schema::hasColumn('hrms_employees', 'days_per_week')) {
                $table->decimal('days_per_week', 4, 1)->nullable()->after('hours_per_day');
            }
            if (! Schema::hasColumn('hrms_employees', 'rest_day')) {
                $table->string('rest_day', 20)->nullable()->after('days_per_week');
            }
            if (! Schema::hasColumn('hrms_employees', 'ot_type')) {
                $table->string('ot_type', 40)->nullable()->after('rest_day');
            }
            if (! Schema::hasColumn('hrms_employees', 'ot_rates_json')) {
                $table->json('ot_rates_json')->nullable()->after('ot_type');
            }
            if (! Schema::hasColumn('hrms_employees', 'currency')) {
                $table->string('currency', 10)->default('INR')->after('ot_rates_json');
            }
            if (! Schema::hasColumn('hrms_employees', 'personal_phone')) {
                $table->string('personal_phone', 30)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('hrms_employees', 'payment_mode')) {
                $table->string('payment_mode', 20)->default('bank')->after('bank_ifsc');
            }
            if (! Schema::hasColumn('hrms_employees', 'account_holder_name')) {
                $table->string('account_holder_name')->nullable()->after('payment_mode');
            }
            if (! Schema::hasColumn('hrms_employees', 'account_type')) {
                $table->string('account_type', 20)->nullable()->after('account_holder_name');
            }
            if (! Schema::hasColumn('hrms_employees', 'pan_linked_aadhaar')) {
                $table->boolean('pan_linked_aadhaar')->default(false)->after('pan_number');
            }
            if (! Schema::hasColumn('hrms_employees', 'present_address')) {
                $table->json('present_address')->nullable()->after('tax_regime');
            }
            if (! Schema::hasColumn('hrms_employees', 'permanent_address')) {
                $table->json('permanent_address')->nullable()->after('present_address');
            }
            if (! Schema::hasColumn('hrms_employees', 'family_details')) {
                $table->json('family_details')->nullable()->after('permanent_address');
            }
            if (! Schema::hasColumn('hrms_employees', 'children_details')) {
                $table->json('children_details')->nullable()->after('family_details');
            }
            if (! Schema::hasColumn('hrms_employees', 'education_details')) {
                $table->json('education_details')->nullable()->after('children_details');
            }
            if (! Schema::hasColumn('hrms_employees', 'emergency_contact_person')) {
                $table->string('emergency_contact_person', 120)->nullable()->after('emergency_contact');
            }
            if (! Schema::hasColumn('hrms_employees', 'emergency_contact_relation')) {
                $table->string('emergency_contact_relation', 60)->nullable()->after('emergency_contact_person');
            }
            if (! Schema::hasColumn('hrms_employees', 'emergency_contact_phone')) {
                $table->string('emergency_contact_phone', 30)->nullable()->after('emergency_contact_relation');
            }
            if (! Schema::hasColumn('hrms_employees', 'remarks')) {
                $table->text('remarks')->nullable()->after('education_details');
            }
        });
    }

    public function down(): void
    {
        $cols = [
            'avatar_path', 'short_name', 'marital_status', 'blood_group', 'nationality',
            'biometric_id', 'aadhaar_number', 'confirmation_date', 'probation_months', 'resignation_date',
            'resignation_reason', 'hours_per_day', 'days_per_week', 'rest_day', 'ot_type',
            'ot_rates_json', 'currency', 'personal_phone', 'payment_mode',
            'account_holder_name', 'account_type', 'pan_linked_aadhaar', 'present_address',
            'permanent_address', 'family_details', 'children_details', 'education_details',
            'emergency_contact_person', 'emergency_contact_relation', 'emergency_contact_phone',
            'remarks',
        ];

        Schema::table('hrms_employees', function (Blueprint $table) use ($cols) {
            foreach ($cols as $col) {
                if (Schema::hasColumn('hrms_employees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
