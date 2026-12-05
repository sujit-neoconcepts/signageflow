<?php

namespace SignageFlow\Hrms\Tests\Unit;

use Illuminate\Http\Request;
use SignageFlow\Hrms\Http\Controllers\Web\Core\EmployeeController;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Models\PayGroup;
use SignageFlow\Hrms\Models\SalaryComponent;
use SignageFlow\Hrms\Models\SalaryStructure;
use SignageFlow\Hrms\Services\SalaryFormulaService;
use SignageFlow\Hrms\Tests\HrmsTestCase;

class EmployeeOnboardingTest extends HrmsTestCase
{
    public function test_minimal_employee_creation_still_works_without_new_fields(): void
    {
        $controller = new EmployeeController;
        $request = Request::create('/admin/hrms/employees', 'POST', [
            'emp_code' => 'EMP-MIN-01',
            'first_name' => 'Rohan',
            'date_of_joining' => '2026-11-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'geofence_mode' => 'inherit',
        ]);

        $response = $controller->store($request, new SalaryFormulaService);
        $this->assertEquals(302, $response->getStatusCode());

        $emp = Employee::where('emp_code', 'EMP-MIN-01')->first();
        $this->assertNotNull($emp);
        $this->assertEquals('Rohan', $emp->full_name);
        $this->assertNull($emp->activeSalaryStructure);
    }

    public function test_full_digisme_profile_and_optional_salary_structure_creation(): void
    {
        $payGroup = PayGroup::create([
            'code' => 'M-ONB',
            'name' => 'Monthly Onboarding',
            'pay_frequency' => 'monthly',
            'is_active' => true,
        ]);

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
            'emp_code' => 'EMP-FULL-01',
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
            'salary_pay_group_id' => $payGroup->id,
            'salary_monthly_gross' => 40000,
            'salary_basic_salary' => 20000,
        ]);

        $response = $controller->store($request, new SalaryFormulaService);
        $this->assertEquals(302, $response->getStatusCode());

        $emp = Employee::where('emp_code', 'EMP-FULL-01')->first();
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
        $this->assertEquals(40000.0, $structure->monthly_gross);
        $this->assertEquals(20000.0, $structure->basic_salary);
        $this->assertCount(2, $structure->items);
    }

    public function test_employee_update_redirects_back_to_edit_page(): void
    {
        $emp = Employee::create([
            'emp_code' => 'EMP-UPD-01',
            'first_name' => 'Asha',
            'full_name' => 'Asha',
            'date_of_joining' => '2026-11-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'geofence_mode' => 'inherit',
        ]);

        $controller = new EmployeeController;
        $request = Request::create("/admin/hrms/employees/{$emp->id}", 'PUT', [
            'emp_code' => 'EMP-UPD-01',
            'first_name' => 'Asha',
            'last_name' => 'Rao',
            'date_of_joining' => '2026-11-01',
            'employment_status' => 'active',
            'employment_type' => 'permanent',
            'geofence_mode' => 'inherit',
        ]);

        $response = $controller->update($request, $emp, new SalaryFormulaService);
        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals(route('hrms.employees.edit', $emp->id), $response->headers->get('Location'));
        $this->assertEquals('Asha Rao', $emp->fresh()->full_name);
    }
}
