<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrms_employees', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_employees', 'profile_status')) {
                $table->string('profile_status', 30)->default('approved')->after('employment_status');
            }
            if (! Schema::hasColumn('hrms_employees', 'profile_submitted_at')) {
                $table->timestamp('profile_submitted_at')->nullable()->after('profile_status');
            }
            if (! Schema::hasColumn('hrms_employees', 'profile_reviewed_by')) {
                $table->foreignId('profile_reviewed_by')->nullable()->after('profile_submitted_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('hrms_employees', 'profile_reviewed_at')) {
                $table->timestamp('profile_reviewed_at')->nullable()->after('profile_reviewed_by');
            }
            if (! Schema::hasColumn('hrms_employees', 'profile_rejection_reason')) {
                $table->text('profile_rejection_reason')->nullable()->after('profile_reviewed_at');
            }
            if (! Schema::hasColumn('hrms_employees', 'aadhaar_front_path')) {
                $table->string('aadhaar_front_path')->nullable()->after('aadhaar_number');
            }
            if (! Schema::hasColumn('hrms_employees', 'aadhaar_back_path')) {
                $table->string('aadhaar_back_path')->nullable()->after('aadhaar_front_path');
            }
            if (! Schema::hasColumn('hrms_employees', 'aadhaar_ocr_raw')) {
                $table->json('aadhaar_ocr_raw')->nullable()->after('aadhaar_back_path');
            }
            if (! Schema::hasColumn('hrms_employees', 'pan_card_path')) {
                $table->string('pan_card_path')->nullable()->after('pan_number');
            }
            if (! Schema::hasColumn('hrms_employees', 'bank_proof_path')) {
                $table->string('bank_proof_path')->nullable()->after('bank_ifsc');
            }
        });

        Schema::table('hrms_attendance_allowance_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('hrms_attendance_allowance_entries', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('status');
            }
            if (! Schema::hasColumn('hrms_attendance_allowance_entries', 'acted_at')) {
                $table->timestamp('acted_at')->nullable()->after('approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hrms_attendance_allowance_entries', function (Blueprint $table) {
            foreach (['rejection_reason', 'acted_at'] as $col) {
                if (Schema::hasColumn('hrms_attendance_allowance_entries', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('hrms_employees', function (Blueprint $table) {
            if (Schema::hasColumn('hrms_employees', 'profile_reviewed_by')) {
                $table->dropConstrainedForeignId('profile_reviewed_by');
            }
            $cols = [
                'profile_status',
                'profile_submitted_at',
                'profile_reviewed_at',
                'profile_rejection_reason',
                'aadhaar_front_path',
                'aadhaar_back_path',
                'aadhaar_ocr_raw',
                'pan_card_path',
                'bank_proof_path',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('hrms_employees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
