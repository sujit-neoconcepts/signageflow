<?php

namespace SignageFlow\Hrms\Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use SignageFlow\Hrms\Http\Controllers\Web\Core\OrgHierarchyController;
use SignageFlow\Hrms\Models\BankAccount;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Tests\HrmsTestCase;

class CompanyOnboardingTest extends HrmsTestCase
{
    public function test_company_can_be_saved_with_only_required_fields(): void
    {
        $controller = new OrgHierarchyController;
        $request = Request::create('/admin/hrms/org-hierarchy/company', 'POST', [
            'code' => 'jt',
            'name' => 'JT Steel Tube',
            'legal_name' => 'JT Steel Tube Pvt Ltd',
            'company_type' => 'private_limited',
            'is_employer' => true,
            'address' => '14 No. Industrial Estate',
            'city' => 'Howrah',
            'state_code' => '19',
            'pin_code' => '711101',
            'is_active' => true,
        ]);

        $response = $controller->store($request, 'company');
        $this->assertEquals(302, $response->getStatusCode());

        $company = Company::where('code', 'JT')->first();
        $this->assertNotNull($company);
        $this->assertEquals('West Bengal (19)', $company->state_name);
        $this->assertFalse($company->isPayrollReady());
        $this->assertEquals(['PAN', 'TAN', 'Authorised signatory', 'Signatory designation'], $company->missingPayrollFields());
    }

    public function test_gstin_state_prefix_mismatch_is_rejected(): void
    {
        $controller = new OrgHierarchyController;
        $request = Request::create('/admin/hrms/org-hierarchy/company', 'POST', [
            'code' => 'TI',
            'name' => 'Tiwari Industries',
            'legal_name' => 'Tiwari Industries',
            'company_type' => 'proprietorship',
            'is_employer' => true,
            'address' => '7 No. Road',
            'city' => 'Howrah',
            'state_code' => '19', // West Bengal = 19
            'pin_code' => '711101',
            'gstin' => '27ABSPT8759Q1ZY', // 27 = Maharashtra (mismatch!)
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);
        $controller->store($request, 'company');
    }

    public function test_invalid_pan_and_tan_formats_are_rejected(): void
    {
        $controller = new OrgHierarchyController;
        $request = Request::create('/admin/hrms/org-hierarchy/company', 'POST', [
            'code' => 'TI',
            'name' => 'Tiwari Industries',
            'legal_name' => 'Tiwari Industries',
            'company_type' => 'proprietorship',
            'is_employer' => true,
            'address' => '7 No. Road',
            'city' => 'Howrah',
            'state_code' => '19',
            'pin_code' => '711101',
            'pan' => 'INVALIDPAN',
            'tan' => '12345',
            'is_active' => true,
        ]);

        try {
            $controller->store($request, 'company');
            $this->fail('Expected ValidationException for invalid PAN/TAN');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertArrayHasKey('pan', $errors);
            $this->assertArrayHasKey('tan', $errors);
        }
    }

    public function test_full_24_field_company_with_files_and_bank_account_saves_cleanly(): void
    {
        Storage::fake(config('hrms.storage_disk', 'local'));

        $parent = Company::create([
            'code' => 'GRP',
            'name' => 'JT Group Holdings',
            'legal_name' => 'JT Group Holdings Pvt Ltd',
            'company_type' => 'group_holding',
            'is_employer' => false,
            'is_active' => true,
        ]);

        $bankAccount = BankAccount::create([
            'code' => 'TI_HDFC',
            'account_name' => 'Tiwari HDFC Salary A/C',
            'bank_name' => 'HDFC Bank',
            'account_number' => '50200011223344',
            'ifsc_code' => 'HDFC0000123',
            'tally_ledger_name' => 'HDFC Bank - TI',
            'is_active' => true,
        ]);

        $controller = new OrgHierarchyController;
        $request = Request::create('/admin/hrms/org-hierarchy/company', 'POST', [
            'code' => 'TI',
            'name' => 'Tiwari Industries',
            'legal_name' => 'Tiwari Industries',
            'company_type' => 'proprietorship',
            'parent_company_id' => $parent->id,
            'is_employer' => true,
            'address' => '7 No. Howrah Industrial Estate',
            'city' => 'Howrah',
            'state_code' => '19',
            'pin_code' => '711101',
            'phone_email' => 'hr@tiwariindustries.in',
            'gstin' => '19ABSPT8759Q1ZY',
            'pan' => 'ABSPT8759Q',
            'tan' => 'CALT12345A',
            'pf_establishment_code' => 'WBCAL0012345000',
            'esi_employer_code' => '41000123450001001',
            'pt_reg_no' => 'PTWB998877',
            'authorised_signatory_name' => 'Suresh Tiwari',
            'signatory_designation' => 'Proprietor',
            'salary_bank_account_id' => $bankAccount->id,
            'is_active' => true,
        ], [], [
            'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
            'signature' => UploadedFile::fake()->image('sig.png', 120, 40),
        ]);

        $response = $controller->store($request, 'company');
        $this->assertEquals(302, $response->getStatusCode());

        $company = Company::where('code', 'TI')->first();
        $this->assertNotNull($company);
        $this->assertTrue($company->isPayrollReady());
        $this->assertEquals($parent->id, $company->parent_company_id);
        $this->assertEquals($bankAccount->id, $company->salary_bank_account_id);
        Storage::disk(config('hrms.storage_disk', 'local'))->assertExists($company->logo_path);
        Storage::disk(config('hrms.storage_disk', 'local'))->assertExists($company->signature_path);
    }
}
