<?php

namespace SignageFlow\Hrms\Tests\Unit;

use App\Models\User;
use App\Services\EmployeeCredentialNotificationService;
use App\Services\Vision\DocumentVisionService;
use App\Services\Vision\VisionServiceBase;
use App\Support\IndianPhone;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use SignageFlow\Hrms\Http\Controllers\Mobile\ProfileMobileController;
use SignageFlow\Hrms\Http\Controllers\Web\Attendance\AttendanceAdjustmentController;
use SignageFlow\Hrms\Http\Controllers\Web\Attendance\AttendanceDashboardController;
use SignageFlow\Hrms\Http\Controllers\Web\Core\EmployeeController;
use SignageFlow\Hrms\Http\Controllers\Web\Leave\LeaveDashboardController;
use SignageFlow\Hrms\Models\AttendanceDay;
use SignageFlow\Hrms\Models\AttendancePunch;
use SignageFlow\Hrms\Models\AttendanceRequest;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Department;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Models\LeaveRequest;
use SignageFlow\Hrms\Models\LeaveType;
use SignageFlow\Hrms\Models\PayGroup;
use SignageFlow\Hrms\Models\Shift;
use SignageFlow\Hrms\Models\WorkLocation;
use SignageFlow\Hrms\Services\AttendanceCalculationService;
use SignageFlow\Hrms\Services\HrmsNotificationService;
use SignageFlow\Hrms\Services\SalaryFormulaService;
use SignageFlow\Hrms\Tests\HrmsTestCase;

class HrmsOnboardingAndAttendanceUpdatesTest extends HrmsTestCase
{
    protected function makeOrgFixture(string $code = 'TI'): array
    {
        $company = Company::create([
            'code' => $code,
            'name' => 'Tiwari Industries',
            'legal_name' => 'Tiwari Industries Pvt Ltd',
            'company_type' => 'private_limited',
            'is_employer' => true,
            'state_code' => '19',
            'state_name' => 'West Bengal (19)',
            'is_active' => true,
        ]);

        $dept = Department::create([
            'company_id' => $company->id,
            'code' => $code.'-OPS',
            'name' => 'Operations',
            'is_active' => true,
        ]);

        $loc = WorkLocation::create([
            'company_id' => $company->id,
            'code' => $code.'-HQ',
            'name' => 'Head Office',
            'geofence_mode' => 'flag',
            'is_active' => true,
        ]);

        $pg = PayGroup::create([
            'company_id' => $company->id,
            'code' => $code.'-PG',
            'name' => 'Monthly Staff',
            'pay_frequency' => 'monthly',
            'is_active' => true,
        ]);

        $shift = Shift::create([
            'code' => $code.'-GS',
            'name' => 'General Shift',
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'grace_in_minutes' => 15,
            'grace_out_minutes' => 10,
            'break_minutes' => 60,
            'half_day_minutes' => 240,
            'full_day_minutes' => 480,
            'ot_eligible' => true,
            'ot_min_threshold_minutes' => 30,
            'ot_multiplier' => 1.5,
            'week_off_days' => [0],
            'is_active' => true,
        ]);

        return compact('company', 'dept', 'loc', 'pg', 'shift');
    }

    public function test_minimal_employee_creation_creates_nullable_email_user_and_dispatches_credentials(): void
    {
        $fx = $this->makeOrgFixture('TI');

        $mockNotifier = $this->createMock(EmployeeCredentialNotificationService::class);
        $mockNotifier->expects($this->once())
            ->method('sendCredentials')
            ->with(
                $this->callback(fn (User $u) => $u->email === null && $u->phone === '9876543210'),
                'TI-0001',
                $this->isString(),
                ['whatsapp']
            )
            ->willReturn(['email' => null, 'whatsapp' => 'sent']);

        $this->app->instance(EmployeeCredentialNotificationService::class, $mockNotifier);

        $controller = new EmployeeController;
        $request = Request::create('/admin/hrms/employees', 'POST', [
            'creation_mode' => 'minimal',
            'company_id' => $fx['company']->id,
            'emp_code' => 'TI-0001',
            'first_name' => 'Vikram',
            'last_name' => 'Das',
            'phone' => '9876543210',
            'date_of_joining' => '2026-12-01',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'default_shift_id' => $fx['shift']->id,
            'auto_create_user' => true,
            'credential_channels' => ['whatsapp'],
        ]);

        $response = $controller->store($request, new SalaryFormulaService);
        $this->assertEquals(302, $response->getStatusCode());

        $emp = Employee::where('emp_code', 'TI-0001')->firstOrFail();
        $this->assertSame('pending', $emp->profile_status);
        $this->assertSame('probation', $emp->employment_status);
        $this->assertNotNull($emp->user_id);

        $user = User::findOrFail($emp->user_id);
        $this->assertNull($user->email);
        $this->assertSame('9876543210', $user->phone);
    }

    public function test_employee_validations_sync_probation_reject_underage_and_support_new_enum_values(): void
    {
        $fx = $this->makeOrgFixture('JV');
        $controller = new EmployeeController;

        // 1. Under-18 DOB must fail validation
        try {
            $controller->store(Request::create('/admin/hrms/employees', 'POST', [
                'company_id' => $fx['company']->id,
                'emp_code' => 'JV-0001',
                'first_name' => 'Young',
                'dob' => now()->subYears(17)->toDateString(),
                'date_of_joining' => '2026-12-01',
                'employment_status' => 'active',
                'employment_type' => 'permanent',
                'department_id' => $fx['dept']->id,
                'work_location_id' => $fx['loc']->id,
                'pay_group_id' => $fx['pg']->id,
                'geofence_mode' => 'inherit',
            ]), new SalaryFormulaService);
            $this->fail('Expected ValidationException for underage DOB.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dob', $e->errors());
        }

        // 2. Valid adult DOB + probation_months auto-calculates confirmation_date,
        // and supports 'not_reported' marital status & 'Others' blood group.
        $controller->store(Request::create('/admin/hrms/employees', 'POST', [
            'company_id' => $fx['company']->id,
            'emp_code' => 'JV-0002',
            'first_name' => 'Ananya',
            'last_name' => 'Sen',
            'dob' => '1995-05-15',
            'date_of_joining' => '2026-01-01',
            'probation_months' => 6,
            'marital_status' => 'not_reported',
            'blood_group' => 'Others',
            'employment_status' => 'probation',
            'employment_type' => 'permanent',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'pay_group_id' => $fx['pg']->id,
            'geofence_mode' => 'inherit',
            'emergency_contact_person' => 'S Sen',
            'emergency_contact_phone' => '9876500000',
            'require_emergency_contact' => true,
        ]), new SalaryFormulaService);

        $emp = Employee::where('emp_code', 'JV-0002')->firstOrFail();
        $this->assertSame('2026-07-01', $emp->confirmation_date->toDateString());
        $this->assertSame('not_reported', $emp->marital_status);
        $this->assertSame('Others', $emp->blood_group);

        // 3. Updating confirmation_date with null probation_months syncs back to probation_months
        $controller->update(Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', [
            'company_id' => $fx['company']->id,
            'emp_code' => 'JV-0002',
            'first_name' => 'Ananya',
            'last_name' => 'Sen',
            'date_of_joining' => '2026-01-01',
            'confirmation_date' => '2026-04-01',
            'probation_months' => null,
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'pay_group_id' => $fx['pg']->id,
            'geofence_mode' => 'inherit',
        ]), $emp, new SalaryFormulaService);

        $this->assertSame(3, $emp->fresh()->probation_months);
    }

    public function test_mobile_self_profile_draft_submit_lock_and_hr_reject_approve_workflow(): void
    {
        Storage::fake('local');
        config(['hrms.storage_disk' => 'local']);

        $fx = $this->makeOrgFixture('MB');
        $user = User::create([
            'name' => 'Kiran Roy',
            'email' => null,
            'phone' => '9000011111',
            'password' => 'Secret123',
        ]);
        $emp = Employee::create([
            'company_id' => $fx['company']->id,
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'user_id' => $user->id,
            'emp_code' => 'MB-0001',
            'first_name' => 'Kiran',
            'last_name' => 'Roy',
            'full_name' => 'Kiran Roy',
            'date_of_joining' => '2026-10-01',
            'employment_status' => 'probation',
            'profile_status' => 'pending',
        ]);

        $mobileCtrl = new ProfileMobileController;

        // 1. Draft save keeps status pending
        $draftReq = Request::create('/api/mobile/hrms/profile', 'POST', [
            'action' => 'draft',
            'first_name' => 'Kiran',
            'last_name' => 'Roy',
            'marital_status' => 'not_reported',
        ]);
        $draftReq->setUserResolver(fn () => $user);

        $draftRes = $mobileCtrl->update($draftReq);
        $this->assertSame(200, $draftRes->getStatusCode());
        $this->assertSame('pending', $emp->fresh()->profile_status);

        // 2. Submit without Aadhaar images fails validation (422)
        $badSubmitReq = Request::create('/api/mobile/hrms/profile', 'POST', [
            'action' => 'submit',
            'first_name' => 'Kiran',
            'gender' => 'male',
            'dob' => '1994-03-10',
            'aadhaar_number' => '234123412346',
            'emergency_contact_person' => 'R Roy',
            'emergency_contact_phone' => '9888877777',
        ]);
        $badSubmitReq->setUserResolver(fn () => $user);
        try {
            $mobileCtrl->update($badSubmitReq);
            $this->fail('Expected ValidationException when photos missing.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('avatar', $e->errors());
            $this->assertArrayHasKey('aadhaar_front', $e->errors());
        }

        // 3. Submit with profile photo + Aadhaar front & back images succeeds and locks profile
        $submitReq = Request::create('/api/mobile/hrms/profile', 'POST', [
            'action' => 'submit',
            'first_name' => 'Kiran',
            'last_name' => 'Roy',
            'gender' => 'male',
            'dob' => '1994-03-10',
            'aadhaar_number' => '234123412346',
            'emergency_contact_person' => 'R Roy',
            'emergency_contact_phone' => '9888877777',
        ], [], [
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
            'aadhaar_front' => UploadedFile::fake()->image('front.jpg'),
            'aadhaar_back' => UploadedFile::fake()->image('back.jpg'),
        ]);
        $submitReq->setUserResolver(fn () => $user);

        $submitRes = $mobileCtrl->update($submitReq);
        $this->assertSame(200, $submitRes->getStatusCode());

        $emp->refresh();
        $this->assertSame('submitted', $emp->profile_status);
        $this->assertNotNull($emp->avatar_path);
        $this->assertNotNull($emp->aadhaar_front_path);
        $this->assertNotNull($emp->aadhaar_back_path);
        Storage::disk('local')->assertExists($emp->avatar_path);
        Storage::disk('local')->assertExists($emp->aadhaar_front_path);
        Storage::disk('local')->assertExists($emp->aadhaar_back_path);

        // 4. Subsequent mobile update while 'submitted' returns 422 locked
        $lockedReq = Request::create('/api/mobile/hrms/profile', 'POST', ['action' => 'draft', 'first_name' => 'Other']);
        $lockedReq->setUserResolver(fn () => $user);
        $this->assertSame(422, $mobileCtrl->update($lockedReq)->getStatusCode());

        // 5. HR Reject unlocks profile with rejection reason
        $webCtrl = new EmployeeController;
        $notifier = $this->createMock(HrmsNotificationService::class);
        $webCtrl->rejectProfile(Request::create('/reject', 'POST', [
            'rejection_reason' => 'Aadhaar back image is cropped.',
        ]), $emp, $notifier);

        $emp->refresh();
        $this->assertSame('rejected', $emp->profile_status);
        $this->assertSame('Aadhaar back image is cropped.', $emp->profile_rejection_reason);

        // 6. HR Approve finalizes profile & assigns Pay Group
        $webCtrl->approveProfile(Request::create('/approve', 'POST', [
            'pay_group_id' => $fx['pg']->id,
            'employment_status' => 'active',
        ]), $emp, $notifier);

        $emp->refresh();
        $this->assertSame('approved', $emp->profile_status);
        $this->assertSame('active', $emp->employment_status);
        $this->assertSame($fx['pg']->id, $emp->pay_group_id);
        $this->assertNull($emp->profile_rejection_reason);

        // 7. Submit with Aadhaar front+back photos succeeds even when aadhaar_number OCR was unreadable
        $empNoOcr = Employee::create([
            'company_id' => $fx['company']->id,
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'user_id' => User::create([
                'name' => 'No Ocr Emp',
                'phone' => '9111122222',
                'password' => 'Secret123',
            ])->id,
            'emp_code' => 'MB-0002',
            'first_name' => 'NoOcr',
            'full_name' => 'NoOcr Emp',
            'date_of_joining' => '2026-10-01',
            'employment_status' => 'probation',
            'profile_status' => 'pending',
        ]);
        $noOcrReq = Request::create('/api/mobile/hrms/profile', 'POST', [
            'action' => 'submit',
            'first_name' => 'NoOcr',
            'gender' => 'male',
            'dob' => '1995-05-15',
            'emergency_contact_person' => 'Guardian',
            'emergency_contact_phone' => '9222233333',
        ], [], [
            'avatar' => UploadedFile::fake()->image('avatar2.jpg'),
            'aadhaar_front' => UploadedFile::fake()->image('front2.jpg'),
            'aadhaar_back' => UploadedFile::fake()->image('back2.jpg'),
        ]);
        $noOcrReq->setUserResolver(fn () => $empNoOcr->user);

        $noOcrRes = $mobileCtrl->update($noOcrReq);
        $this->assertSame(200, $noOcrRes->getStatusCode());
        $this->assertSame('submitted', $empNoOcr->fresh()->profile_status);
    }

    public function test_verhoeff_validation_on_aadhaar_numbers(): void
    {
        $this->assertTrue(VisionServiceBase::isValidVerhoeff('234123412346'));
        $this->assertFalse(VisionServiceBase::isValidVerhoeff('234123412345'));
        $this->assertFalse(VisionServiceBase::isValidVerhoeff('123456789012')); // starts with 1
        $this->assertFalse(VisionServiceBase::isValidVerhoeff('23412341234'));  // 11 digits
    }

    public function test_mobile_pan_ocr_endpoint_extracts_normalized_pan(): void
    {
        $fx = $this->makeOrgFixture('PN');
        $user = User::create([
            'name' => 'Pan User',
            'phone' => '9333344444',
            'password' => 'Secret123',
        ]);
        Employee::create([
            'company_id' => $fx['company']->id,
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'user_id' => $user->id,
            'emp_code' => 'PN-0001',
            'first_name' => 'Pan',
            'full_name' => 'Pan User',
            'date_of_joining' => '2026-10-01',
            'employment_status' => 'probation',
            'profile_status' => 'pending',
        ]);

        $mockVision = $this->createMock(DocumentVisionService::class);
        $mockVision->expects($this->once())
            ->method('extractPan')
            ->willReturn([
                'pan_number' => 'ABCDE1234F',
                'full_name' => 'Pan User',
                'dob' => '1994-08-12',
                'confidence' => 'high',
                'source' => 'vision_llm',
            ]);
        $this->app->instance(DocumentVisionService::class, $mockVision);

        $req = Request::create('/api/mobile/hrms/profile/pan-ocr', 'POST', [], [], [
            'pan_card' => UploadedFile::fake()->image('pan.jpg'),
        ]);
        $req->setUserResolver(fn () => $user);

        $res = (new ProfileMobileController)->panOcr($req);
        $this->assertSame(200, $res->getStatusCode());
        $payload = json_decode($res->getContent(), true);
        $this->assertSame('ABCDE1234F', $payload['data']['pan_number']);
    }

    public function test_attendance_hhmm_formatting_and_shiftless_ot_fallback_and_vip_exclusion(): void
    {
        $this->assertSame('01:30', AttendanceCalculationService::formatMinutes(90));
        $this->assertSame(510, AttendanceCalculationService::parseHoursMinutesToMinutes('08:30'));

        $empStandard = Employee::create([
            'emp_code' => 'OT-001',
            'first_name' => 'Amit',
            'full_name' => 'Amit Paul',
            'date_of_joining' => '2026-04-01',
            'hours_per_day' => '08:00',
            'ot_type' => 'regular',
        ]);

        // Tuesday 2026-06-02: 09:00 -> 19:00 = 600m worked; fallback 480m => 120m OT
        AttendancePunch::create([
            'employee_id' => $empStandard->id,
            'punched_at' => '2026-06-02 09:00:00',
            'punch_date' => '2026-06-02',
            'direction' => 'in',
            'channel' => 'mobile',
        ]);
        AttendancePunch::create([
            'employee_id' => $empStandard->id,
            'punched_at' => '2026-06-02 19:00:00',
            'punch_date' => '2026-06-02',
            'direction' => 'out',
            'channel' => 'mobile',
        ]);

        $day1 = (new AttendanceCalculationService)->recalculateDay($empStandard, '2026-06-02');
        $this->assertSame(600, $day1->worked_minutes);
        $this->assertSame(120, $day1->overtime_minutes);

        // VIP employee gets 0 OT for identical hours
        $empVip = Employee::create([
            'emp_code' => 'OT-VIP',
            'first_name' => 'Neha',
            'full_name' => 'Neha Roy',
            'date_of_joining' => '2026-04-01',
            'hours_per_day' => '08:00',
            'ot_type' => 'vip',
        ]);
        AttendancePunch::create([
            'employee_id' => $empVip->id,
            'punched_at' => '2026-06-02 09:00:00',
            'punch_date' => '2026-06-02',
            'direction' => 'in',
            'channel' => 'mobile',
        ]);
        AttendancePunch::create([
            'employee_id' => $empVip->id,
            'punched_at' => '2026-06-02 19:00:00',
            'punch_date' => '2026-06-02',
            'direction' => 'out',
            'channel' => 'mobile',
        ]);

        $day2 = (new AttendanceCalculationService)->recalculateDay($empVip, '2026-06-02');
        $this->assertSame(0, $day2->overtime_minutes);
    }

    public function test_attendance_geo_export_and_regularization_modify_and_leave_dashboard_filters(): void
    {
        $fx = $this->makeOrgFixture('DT');
        $otherCompany = Company::create([
            'code' => 'OT',
            'name' => 'Other Co',
            'legal_name' => 'Other Co Pvt Ltd',
            'company_type' => 'private_limited',
            'is_employer' => true,
            'is_active' => true,
        ]);

        $emp1 = Employee::create([
            'company_id' => $fx['company']->id,
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'default_shift_id' => $fx['shift']->id,
            'emp_code' => 'DT-0001',
            'first_name' => 'Ravi',
            'full_name' => 'Ravi Kumar',
            'date_of_joining' => '2026-01-01',
            'employment_status' => 'active',
        ]);
        $emp2 = Employee::create([
            'company_id' => $otherCompany->id,
            'emp_code' => 'OT-0001',
            'first_name' => 'Sita',
            'full_name' => 'Sita Devi',
            'date_of_joining' => '2026-01-01',
            'employment_status' => 'active',
        ]);

        AttendancePunch::create([
            'employee_id' => $emp1->id,
            'punched_at' => '2026-06-05 09:05:00',
            'punch_date' => '2026-06-05',
            'direction' => 'in',
            'channel' => 'mobile',
            'latitude' => 22.5726000,
            'longitude' => 88.3639000,
            'is_out_of_geofence' => true,
        ]);
        AttendancePunch::create([
            'employee_id' => $emp1->id,
            'punched_at' => '2026-06-05 18:10:00',
            'punch_date' => '2026-06-05',
            'direction' => 'out',
            'channel' => 'mobile',
        ]);
        (new AttendanceCalculationService)->recalculateDay($emp1, '2026-06-05');

        // 1. Export KPI includes GEO coordinates, Maps link, and HH:MM columns
        $dashCtrl = new AttendanceDashboardController;
        $exportRes = $dashCtrl->exportDaily(Request::create('/export', 'GET', [
            'date' => '2026-06-05',
            'company_id' => $fx['company']->id,
        ]));

        ob_start();
        $exportRes->sendContent();
        $xlsxBinary = ob_get_clean();

        $tmpPath = tempnam(sys_get_temp_dir(), 'kpi_');
        file_put_contents($tmpPath, $xlsxBinary);
        $sheet = IOFactory::load($tmpPath)->getActiveSheet();
        @unlink($tmpPath);

        $this->assertSame('Worked (HH:MM)', $sheet->getCell('I1')->getValue());
        $this->assertSame('Google Maps Link', $sheet->getCell('O1')->getValue());
        $this->assertSame('DT-0001', $sheet->getCell('B2')->getValue());
        $this->assertSame('Outside Geofence', $sheet->getCell('P2')->getValue());
        $this->assertStringContainsString('https://maps.google.com/?q=22.5726', (string) $sheet->getCell('O2')->getValue());

        // 2. Modify already-rejected AttendanceRequest to approved + verify punch created
        $attReq = AttendanceRequest::create([
            'employee_id' => $emp1->id,
            'request_type' => 'time_correction',
            'attendance_date' => '2026-06-06',
            'requested_in_at' => '2026-06-06 09:00:00',
            'requested_out_at' => '2026-06-06 18:00:00',
            'reason' => 'Network issue',
            'approval_status' => 'rejected',
            'rejection_reason' => 'Verify shift log',
        ]);

        $adjCtrl = new AttendanceAdjustmentController;
        $notifier = $this->createMock(HrmsNotificationService::class);
        $adjCtrl->modifyRequest(Request::create('/modify', 'POST', [
            'approval_status' => 'approved',
        ]), $attReq, new AttendanceCalculationService, $notifier);

        $this->assertSame('approved', $attReq->fresh()->approval_status);
        $this->assertSame('present', AttendanceDay::where('employee_id', $emp1->id)->whereDate('attendance_date', '2026-06-06')->value('status'));

        // 3. LeaveDashboardController company filter + daily employees roster
        $lt = LeaveType::create([
            'code' => 'CL',
            'name' => 'Casual Leave',
            'is_paid' => true,
            'is_active' => true,
        ]);
        LeaveRequest::create([
            'employee_id' => $emp1->id,
            'leave_type_id' => $lt->id,
            'financial_year' => '2026-2027',
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-10',
            'day_mode' => 'full',
            'total_days' => 1,
            'approval_status' => 'approved',
            'reason' => 'Personal',
        ]);
        LeaveRequest::create([
            'employee_id' => $emp2->id,
            'leave_type_id' => $lt->id,
            'financial_year' => '2026-2027',
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-10',
            'day_mode' => 'full',
            'total_days' => 1,
            'approval_status' => 'approved',
            'reason' => 'Other co leave',
        ]);

        $leaveReq = Request::create('/leave/dashboard', 'GET', [
            'month' => 6,
            'year' => 2026,
            'company_id' => $fx['company']->id,
        ]);
        $leaveReq->headers->set('X-Inertia', 'true');
        $leaveRes = (new LeaveDashboardController)->index($leaveReq)->toResponse($leaveReq);
        $payload = json_decode($leaveRes->getContent(), true);

        $day10 = collect($payload['props']['dailyDistribution'])->firstWhere('day', '10');
        $this->assertSame(1, $day10['count']);
        $this->assertSame('Ravi Kumar', $day10['employees'][0]['full_name']);
    }

    public function test_indian_phone_normalization_and_10_digit_duplicate_check(): void
    {
        $this->assertSame('9876543210', IndianPhone::normalize('09876543210'));
        $this->assertSame('9876543210', IndianPhone::normalize('+91 98765-43210'));
        $this->assertSame('9876543210', IndianPhone::normalize('00919876543210'));
        $this->assertSame('919876543210', IndianPhone::toWhatsAppE164('09876543210'));
        $this->assertFalse(IndianPhone::isValid10Digit('98765'));

        $fx = $this->makeOrgFixture('PH');
        $mockNotifier = $this->createMock(EmployeeCredentialNotificationService::class);
        $mockNotifier->method('sendCredentials')->willReturn(['email' => null, 'whatsapp' => 'sent']);
        $this->app->instance(EmployeeCredentialNotificationService::class, $mockNotifier);

        $controller = new EmployeeController;
        // Stores normalized 10-digit phone even if supplied with +91 prefix
        $controller->store(Request::create('/admin/hrms/employees', 'POST', [
            'creation_mode' => 'minimal',
            'company_id' => $fx['company']->id,
            'emp_code' => 'PH-0001',
            'first_name' => 'Rohan',
            'phone' => '+91 98765 12345',
            'date_of_joining' => '2026-12-01',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'auto_create_user' => true,
            'credential_channels' => ['whatsapp'],
        ]), new SalaryFormulaService);

        $emp = Employee::where('emp_code', 'PH-0001')->firstOrFail();
        $this->assertSame('9876512345', $emp->phone);
        $this->assertSame('9876512345', User::findOrFail($emp->user_id)->phone);

        // Creating another employee with leading 0 prefix on the same 10-digit number must fail duplicate check
        try {
            $controller->store(Request::create('/admin/hrms/employees', 'POST', [
                'creation_mode' => 'minimal',
                'company_id' => $fx['company']->id,
                'emp_code' => 'PH-0002',
                'first_name' => 'Duplicate',
                'phone' => '09876512345',
                'date_of_joining' => '2026-12-01',
                'department_id' => $fx['dept']->id,
                'work_location_id' => $fx['loc']->id,
                'auto_create_user' => true,
                'credential_channels' => ['whatsapp'],
            ]), new SalaryFormulaService);
            $this->fail('Expected duplicate 10-digit phone ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
    }

    public function test_whatsapp_credentials_dispatched_via_approved_template_payload(): void
    {
        config([
            'services.whatsapp.phone_number_id' => '1234567890',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.use_credentials_template' => true,
            'services.whatsapp.templates.employee_credentials' => 'employee_onboarding_info',
            'services.whatsapp.templates.employee_credentials_lang' => 'en',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.test123']],
            ], 200),
        ]);

        $user = new User([
            'name' => 'Vikram Das',
            'phone' => '9876543210',
        ]);

        $result = (new EmployeeCredentialNotificationService)->sendCredentials(
            $user,
            'TIWARI-0001',
            'Sign@1234',
            ['whatsapp']
        );

        $this->assertSame('sent', $result['whatsapp']);
        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['to'] ?? null) === '919876543210'
                && ($body['type'] ?? null) === 'template'
                && ($body['template']['name'] ?? null) === 'employee_onboarding_info'
                && ($body['template']['components'][0]['parameters'][0]['text'] ?? null) === 'Vikram Das'
                && str_contains((string) ($body['template']['components'][0]['parameters'][1]['text'] ?? ''), 'Emp Code: TIWARI-0001')
                && str_contains((string) ($body['template']['components'][0]['parameters'][1]['text'] ?? ''), 'Key: Sign@1234');
        });
    }

    public function test_employee_update_validates_phone_against_submitted_user_id(): void
    {
        $fx = $this->makeOrgFixture('UL');

        $wrongUser = User::create([
            'name' => 'Wrong User',
            'email' => 'wrong@example.com',
            'phone' => '9111111111',
            'password' => 'secret',
        ]);

        $actualUser = User::create([
            'name' => 'Actual User',
            'email' => null,
            'phone' => '9883832295',
            'password' => 'secret',
        ]);

        $emp = Employee::create([
            'company_id' => $fx['company']->id,
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'pay_group_id' => $fx['pg']->id,
            'user_id' => $wrongUser->id,
            'emp_code' => 'UL-0001',
            'first_name' => 'Nitya',
            'full_name' => 'Nitya',
            'phone' => '9883832295',
            'date_of_joining' => '2026-12-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'geofence_mode' => 'inherit',
        ]);

        $controller = new EmployeeController;
        $basePayload = [
            'company_id' => $fx['company']->id,
            'emp_code' => 'UL-0001',
            'first_name' => 'Nitya',
            'phone' => '9883832295',
            'date_of_joining' => '2026-12-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'pay_group_id' => $fx['pg']->id,
            'geofence_mode' => 'inherit',
        ];

        // Keeping the wrong user_id must still reject because Actual User owns the phone
        try {
            $controller->update(
                Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', array_merge($basePayload, [
                    'user_id' => $wrongUser->id,
                ])),
                $emp,
                new SalaryFormulaService
            );
            $this->fail('Expected ValidationException when keeping mismatched user_id.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

        // Relinking to Actual User (who owns 9883832295) must now succeed
        $res = $controller->update(
            Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', array_merge($basePayload, [
                'user_id' => $actualUser->id,
            ])),
            $emp->fresh(),
            new SalaryFormulaService
        );
        $this->assertSame(302, $res->getStatusCode());
        $this->assertSame($actualUser->id, $emp->fresh()->user_id);

        // Switching to Wrong User from an unlinked employee must fail
        $emp->update(['user_id' => null]);
        try {
            $controller->update(
                Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', array_merge($basePayload, [
                    'user_id' => $wrongUser->id,
                ])),
                $emp->fresh(),
                new SalaryFormulaService
            );
            $this->fail('Expected ValidationException when linking an unlinked employee to another user while phone belongs to Actual User.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

        // Unlinking an employee with mismatched user_id must succeed
        $emp->update(['user_id' => $wrongUser->id]);
        $unlinkRes = $controller->update(
            Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', array_merge($basePayload, [
                'user_id' => null,
            ])),
            $emp->fresh(),
            new SalaryFormulaService
        );
        $this->assertSame(302, $unlinkRes->getStatusCode());
        $this->assertNull($emp->fresh()->user_id);
    }
}
