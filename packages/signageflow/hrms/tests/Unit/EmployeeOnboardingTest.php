<?php

namespace SignageFlow\Hrms\Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use SignageFlow\Hrms\Http\Controllers\Web\Core\EmployeeController;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Department;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Models\PayGroup;
use SignageFlow\Hrms\Models\PayRun;
use SignageFlow\Hrms\Models\PayRunItem;
use SignageFlow\Hrms\Models\SalaryComponent;
use SignageFlow\Hrms\Models\SalaryStructure;
use SignageFlow\Hrms\Models\WorkLocation;
use SignageFlow\Hrms\Services\SalaryFormulaService;
use SignageFlow\Hrms\Tests\HrmsTestCase;

class EmployeeOnboardingTest extends HrmsTestCase
{
    protected function makeEmployerFixture(string $code = 'JT', string $name = 'JT Steel Tube Pvt Ltd'): array
    {
        $company = Company::create([
            'code' => $code,
            'name' => $name,
            'legal_name' => $name,
            'company_type' => 'private_limited',
            'is_employer' => true,
            'state_code' => '19',
            'state_name' => 'West Bengal (19)',
            'is_active' => true,
        ]);

        $dept = Department::create([
            'company_id' => $company->id,
            'code' => $code.'-PROD',
            'name' => 'Production',
            'is_active' => true,
        ]);

        $loc = WorkLocation::create([
            'company_id' => $company->id,
            'code' => $code.'-14N',
            'name' => 'Factory, 14 No.',
            'geofence_mode' => 'flag',
            'is_active' => true,
        ]);

        $pg = PayGroup::create([
            'company_id' => $company->id,
            'code' => $code.'-PF',
            'name' => 'Staff with PF and ESI',
            'pay_frequency' => 'monthly',
            'is_active' => true,
        ]);

        return compact('company', 'dept', 'loc', 'pg');
    }

    public function test_company_first_minimal_employee_creation_works_and_sets_pt_state(): void
    {
        $fx = $this->makeEmployerFixture('JT', 'JT Steel Tube Pvt Ltd');

        $controller = new EmployeeController;
        $request = Request::create('/admin/hrms/employees', 'POST', [
            'company_id' => $fx['company']->id,
            'emp_code' => 'JT-0001',
            'first_name' => 'Ramesh',
            'date_of_joining' => '2026-12-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'pay_group_id' => $fx['pg']->id,
            'geofence_mode' => 'inherit',
        ]);

        $response = $controller->store($request, new SalaryFormulaService);
        $this->assertEquals(302, $response->getStatusCode());

        $emp = Employee::where('emp_code', 'JT-0001')->first();
        $this->assertNotNull($emp);
        $this->assertEquals('Ramesh', $emp->full_name);
        $this->assertEquals($fx['company']->id, $emp->company_id);
        $this->assertEquals($fx['pg']->id, $emp->pay_group_id);
        $this->assertEquals('WB', $emp->pt_state_code);
        $this->assertNull($emp->activeSalaryStructure);
    }

    public function test_full_digisme_profile_and_optional_salary_structure_creation(): void
    {
        $fx = $this->makeEmployerFixture('TI', 'Tiwari Industries');

        SalaryComponent::create([
            'code' => 'BASIC',
            'name' => 'Basic',
            'type' => 'earning',
            'calc_type' => 'fixed',
            'formula_or_value' => '0',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        SalaryComponent::create([
            'code' => 'SPEC',
            'name' => 'Special Allowance',
            'type' => 'earning',
            'calc_type' => 'fixed',
            'formula_or_value' => '0',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $controller = new EmployeeController;
        $request = Request::create('/admin/hrms/employees', 'POST', [
            'company_id' => $fx['company']->id,
            'emp_code' => 'TI-0001',
            'first_name' => 'Meera',
            'last_name' => 'Nair',
            'short_name' => 'Meera',
            'gender' => 'female',
            'marital_status' => 'married',
            'blood_group' => 'O+',
            'nationality' => 'Indian',
            'dob' => '1994-05-12',
            'date_of_joining' => '2026-11-15',
            'confirmation_date' => '2027-05-15',
            'probation_months' => 6,
            'employment_status' => 'probation',
            'employment_type' => 'permanent',
            'department_id' => $fx['dept']->id,
            'work_location_id' => $fx['loc']->id,
            'pay_group_id' => $fx['pg']->id,
            'geofence_mode' => 'flag',
            'hours_per_day' => '08:30',
            'days_per_week' => 6,
            'rest_day' => 'SUN',
            'ot_type' => 'normal_rate',
            'ot_rates_json' => ['ot_1_5' => 150, 'ot_2_0' => 200],
            'payment_mode' => 'bank',
            'account_holder_name' => 'Meera Nair',
            'bank_name' => 'ICICI Bank',
            'bank_account_no' => '001122334455',
            'account_type' => 'savings',
            'bank_ifsc' => 'ICIC0000011',
            'pan_number' => 'ABCDE1234F',
            'aadhaar_number' => '123456789012',
            'pan_linked_aadhaar' => true,
            'present_address' => ['address1' => '12 MG Road', 'city' => 'Mumbai', 'postal_code' => '400001'],
            'permanent_address' => ['address1' => '12 MG Road', 'city' => 'Mumbai', 'postal_code' => '400001'],
            'family_details' => ['spouse_name' => 'Arjun Nair', 'father_name' => 'Suresh Nair'],
            'children_details' => [['name' => 'Aarav', 'dob' => '2022-03-10', 'gender' => 'male']],
            'education_details' => [['institution' => 'Mumbai University', 'level' => "Bachelor's Degree", 'gpa' => '8.5']],
            'emergency_contact_person' => 'Arjun Nair',
            'emergency_contact_relation' => 'Spouse',
            'emergency_contact_phone' => '9876543210',
            'remarks' => 'Joined via DigiSME-style onboarding',
            'salary_pay_group_id' => $fx['pg']->id,
            'salary_monthly_gross' => 40000,
            'salary_basic_salary' => 20000,
        ]);

        $response = $controller->store($request, new SalaryFormulaService);
        $this->assertEquals(302, $response->getStatusCode());

        $emp = Employee::where('emp_code', 'TI-0001')->first();
        $this->assertNotNull($emp);
        $this->assertEquals('Meera Nair', $emp->full_name);
        $this->assertEquals('married', $emp->marital_status);
        $this->assertEquals('O+', $emp->blood_group);
        $this->assertEquals('Mumbai', $emp->present_address['city']);
        $this->assertCount(1, $emp->children_details);
        $this->assertCount(1, $emp->education_details);
        $this->assertTrue($emp->pan_linked_aadhaar);
        $this->assertEquals('123456789012', $emp->aadhaar_number);
        $this->assertEquals('9012', $emp->aadhaar_last4);

        $structure = SalaryStructure::where('employee_id', $emp->id)->where('is_active', true)->first();
        $this->assertNotNull($structure);
        $this->assertEquals($fx['pg']->id, $structure->pay_group_id);
        $this->assertEquals(40000.0, $structure->monthly_gross);
        $this->assertEquals(20000.0, $structure->basic_salary);
        $this->assertCount(2, $structure->items);
    }

    public function test_next_employee_code_suggests_incremental_series_per_company(): void
    {
        $jt = $this->makeEmployerFixture('JT', 'JT Steel Tube Pvt Ltd');
        $ti = $this->makeEmployerFixture('TI', 'Tiwari Industries');

        Employee::create([
            'company_id' => $jt['company']->id,
            'emp_code' => 'JT-0001',
            'first_name' => 'One',
            'full_name' => 'One',
            'date_of_joining' => '2026-12-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'geofence_mode' => 'inherit',
        ]);

        $controller = new EmployeeController;
        $jtRes = $controller->nextCode(Request::create('/admin/hrms/employees/next-code', 'GET', ['company_id' => $jt['company']->id]));
        $tiRes = $controller->nextCode(Request::create('/admin/hrms/employees/next-code', 'GET', ['company_id' => $ti['company']->id]));

        $this->assertEquals('JT-0002', $jtRes->getData(true)['next_emp_code']);
        $this->assertEquals('TI-0001', $tiRes->getData(true)['next_emp_code']);
    }

    public function test_rejects_non_employer_company_and_cross_company_department_mismatch(): void
    {
        $jt = $this->makeEmployerFixture('JT', 'JT Steel Tube Pvt Ltd');
        $ti = $this->makeEmployerFixture('TI', 'Tiwari Industries');
        $cashUnit = Company::create([
            'code' => 'JT-CASH',
            'name' => 'JT-Cash',
            'legal_name' => 'JT-Cash',
            'company_type' => 'group_holding',
            'is_employer' => false,
            'is_active' => true,
        ]);

        $controller = new EmployeeController;

        // 1) Non-employer company rejected
        try {
            $controller->store(Request::create('/admin/hrms/employees', 'POST', [
                'company_id' => $cashUnit->id,
                'emp_code' => 'JTC-0001',
                'first_name' => 'Cash Staff',
                'date_of_joining' => '2026-12-01',
                'employment_status' => 'active',
                'employment_type' => 'permanent',
                'department_id' => $jt['dept']->id,
                'work_location_id' => $jt['loc']->id,
                'pay_group_id' => $jt['pg']->id,
                'geofence_mode' => 'inherit',
            ]), new SalaryFormulaService);
            $this->fail('Expected ValidationException for non-employer company');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('company_id', $e->errors());
        }

        // 2) Cross-company Department / Location / PayGroup rejected
        try {
            $controller->store(Request::create('/admin/hrms/employees', 'POST', [
                'company_id' => $jt['company']->id,
                'emp_code' => 'JT-0009',
                'first_name' => 'Cross Staff',
                'date_of_joining' => '2026-12-01',
                'employment_status' => 'active',
                'employment_type' => 'permanent',
                'department_id' => $ti['dept']->id,
                'work_location_id' => $ti['loc']->id,
                'pay_group_id' => $ti['pg']->id,
                'geofence_mode' => 'inherit',
            ]), new SalaryFormulaService);
            $this->fail('Expected ValidationException for cross-company mismatch');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('department_id', $e->errors());
            $this->assertArrayHasKey('work_location_id', $e->errors());
            $this->assertArrayHasKey('pay_group_id', $e->errors());
        }
    }

    public function test_company_is_locked_once_employee_appears_in_a_payrun(): void
    {
        $jt = $this->makeEmployerFixture('JT', 'JT Steel Tube Pvt Ltd');
        $ti = $this->makeEmployerFixture('TI', 'Tiwari Industries');

        $emp = Employee::create([
            'company_id' => $jt['company']->id,
            'department_id' => $jt['dept']->id,
            'work_location_id' => $jt['loc']->id,
            'pay_group_id' => $jt['pg']->id,
            'emp_code' => 'JT-0010',
            'first_name' => 'Asha',
            'last_name' => 'Rao',
            'full_name' => 'Asha Rao',
            'date_of_joining' => '2026-11-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'geofence_mode' => 'inherit',
        ]);

        $controller = new EmployeeController;

        // First, normal update on same company works & redirects back to edit
        $okResponse = $controller->update(Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', [
            'company_id' => $jt['company']->id,
            'emp_code' => 'JT-0010',
            'first_name' => 'Asha',
            'last_name' => 'Verma',
            'date_of_joining' => '2026-11-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'department_id' => $jt['dept']->id,
            'work_location_id' => $jt['loc']->id,
            'pay_group_id' => $jt['pg']->id,
            'geofence_mode' => 'inherit',
        ]), $emp, new SalaryFormulaService);

        $this->assertEquals(302, $okResponse->getStatusCode());
        $this->assertEquals(route('hrms.employees.edit', $emp->id), $okResponse->headers->get('Location'));
        $this->assertEquals('Asha Verma', $emp->fresh()->full_name);

        // Now attach a PayRunItem -> changing company_id must be rejected!
        $payRun = PayRun::create([
            'run_code' => 'PR-JT-202611-0001',
            'pay_group_id' => $jt['pg']->id,
            'pay_frequency' => 'monthly',
            'financial_year' => '2026-2027',
            'period_year' => 2026,
            'period_month' => 11,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'stage' => 'initialized',
        ]);

        PayRunItem::create([
            'pay_run_id' => $payRun->id,
            'employee_id' => $emp->id,
            'run_type' => 'regular',
            'is_initialized' => true,
        ]);

        $this->expectException(ValidationException::class);
        $controller->update(Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', [
            'company_id' => $ti['company']->id,
            'emp_code' => 'JT-0010',
            'first_name' => 'Asha',
            'last_name' => 'Verma',
            'date_of_joining' => '2026-11-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'department_id' => $ti['dept']->id,
            'work_location_id' => $ti['loc']->id,
            'pay_group_id' => $ti['pg']->id,
            'geofence_mode' => 'inherit',
        ]), $emp, new SalaryFormulaService);
    }
}
