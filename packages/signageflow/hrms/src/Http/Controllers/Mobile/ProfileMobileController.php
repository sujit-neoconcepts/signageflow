<?php

namespace SignageFlow\Hrms\Http\Controllers\Mobile;

use App\Support\IndianPhone;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Support\IndianStates;

class ProfileMobileController extends Controller
{
    public function show(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        return response()->json([
            'profile' => $this->formatProfile($employee),
            'options' => [
                'genders' => ['male', 'female', 'other'],
                'marital_statuses' => [
                    ['id' => 'single', 'label' => 'Single'],
                    ['id' => 'married', 'label' => 'Married'],
                    ['id' => 'not_reported', 'label' => 'Not Reported'],
                ],
                'blood_groups' => ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'Others'],
                'payment_modes' => [
                    ['id' => 'bank', 'label' => 'Bank Transfer'],
                    ['id' => 'cash', 'label' => 'Cash'],
                ],
                'account_types' => [
                    ['id' => 'savings', 'label' => 'Savings'],
                    ['id' => 'current', 'label' => 'Current'],
                ],
                'tax_regimes' => [
                    ['id' => 'new', 'label' => 'New Regime'],
                    ['id' => 'old', 'label' => 'Old Regime'],
                ],
                'pt_states' => array_map(fn (array $s) => [
                    'id' => $s['alpha_code'],
                    'label' => "{$s['name']} ({$s['alpha_code']})",
                ], IndianStates::LIST),
                'indian_states' => array_column(IndianStates::LIST, 'name'),
            ],
        ]);
    }

    public function aadhaarOcr(Request $request)
    {
        $employee = $this->resolveEmployee($request);
        if (in_array($employee->profile_status, ['submitted', 'approved'], true)) {
            return response()->json(['message' => 'Profile is locked while under HR review or already approved.'], 422);
        }

        $disk = config('hrms.storage_disk', 'local');
        $hasStoredFront = ! empty($employee->aadhaar_front_path) && Storage::disk($disk)->exists($employee->aadhaar_front_path);
        $hasStoredBack = ! empty($employee->aadhaar_back_path) && Storage::disk($disk)->exists($employee->aadhaar_back_path);

        $request->validate([
            'aadhaar_front' => ($hasStoredFront ? 'nullable' : 'required_without:aadhaar_back').'|image|max:8192',
            'aadhaar_back' => 'nullable|image|max:8192',
        ]);

        if (! class_exists(\App\Services\Vision\DocumentVisionService::class)) {
            return response()->json(['message' => 'Vision OCR service is not available.'], 422);
        }

        $frontInput = $request->file('aadhaar_front') ?: ($hasStoredFront ? Storage::disk($disk)->path($employee->aadhaar_front_path) : null);
        $backInput = $request->file('aadhaar_back') ?: ($hasStoredBack ? Storage::disk($disk)->path($employee->aadhaar_back_path) : null);
        $primaryInput = $frontInput ?: $backInput;
        $secondaryInput = $frontInput ? $backInput : null;

        try {
            $parsed = app(\App\Services\Vision\DocumentVisionService::class)->extractAadhaar(
                $primaryInput,
                $secondaryInput
            );

            return response()->json([
                'message' => ! empty($parsed['aadhaar_number'])
                    ? 'Aadhaar details extracted successfully.'
                    : 'Could not read 12-digit Aadhaar number clearly. Please retake a sharper photo.',
                'data' => $parsed,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Mobile Aadhaar OCR failed: '.$e->getMessage(), ['employee_id' => $employee->id]);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function panOcr(Request $request)
    {
        $employee = $this->resolveEmployee($request);
        if (in_array($employee->profile_status, ['submitted', 'approved'], true)) {
            return response()->json(['message' => 'Profile is locked while under HR review or already approved.'], 422);
        }

        $disk = config('hrms.storage_disk', 'local');
        $hasStoredPan = ! empty($employee->pan_card_path) && Storage::disk($disk)->exists($employee->pan_card_path);

        $request->validate([
            'pan_card' => ($hasStoredPan ? 'nullable' : 'required').'|image|max:8192',
        ]);

        if (! class_exists(\App\Services\Vision\DocumentVisionService::class)) {
            return response()->json(['message' => 'Vision OCR service is not available.'], 422);
        }

        $panInput = $request->file('pan_card') ?: ($hasStoredPan ? Storage::disk($disk)->path($employee->pan_card_path) : null);

        try {
            $parsed = app(\App\Services\Vision\DocumentVisionService::class)->extractPan($panInput);

            return response()->json([
                'message' => ! empty($parsed['pan_number'])
                    ? 'PAN details extracted successfully.'
                    : 'Could not read 10-character PAN number clearly. Please retake a sharper photo.',
                'data' => $parsed,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Mobile PAN OCR failed: '.$e->getMessage(), ['employee_id' => $employee->id]);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function update(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        if (in_array($employee->profile_status, ['submitted', 'approved'], true)) {
            return response()->json([
                'message' => 'Your profile is locked while pending HR review or after approval.',
            ], 422);
        }

        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';
        $isSubmit = $action === 'submit';

        // Decode JSON-encoded nested fields sent via multipart/form-data
        $input = $request->all();
        foreach (['present_address', 'permanent_address', 'family_details', 'children_details', 'aadhaar_ocr_raw'] as $jsonKey) {
            if (isset($input[$jsonKey]) && is_string($input[$jsonKey])) {
                $decoded = json_decode($input[$jsonKey], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $input[$jsonKey] = $decoded;
                }
            }
        }
        foreach (['phone', 'personal_phone', 'emergency_contact_phone'] as $phoneField) {
            if (array_key_exists($phoneField, $input) && $input[$phoneField] !== null && $input[$phoneField] !== '') {
                $input[$phoneField] = IndianPhone::normalize((string) $input[$phoneField]);
            }
        }
        if (isset($input['family_details']['spouse_phone']) && $input['family_details']['spouse_phone'] !== '') {
            $input['family_details']['spouse_phone'] = IndianPhone::normalize((string) $input['family_details']['spouse_phone']);
        }

        $adultCutoff = now()->subYears(18)->toDateString();

        $validator = Validator::make($input, [
            'first_name' => ($isSubmit ? 'required' : 'nullable').'|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'gender' => ($isSubmit ? 'required' : 'nullable').'|in:male,female,other',
            'marital_status' => 'nullable|in:single,married,not_reported',
            'dob' => ($isSubmit ? 'required' : 'nullable').'|date|before_or_equal:'.$adultCutoff,
            'official_email' => 'nullable|email|max:255',
            'phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
            'aadhaar_number' => ['nullable', 'digits:12'],
            'avatar' => 'nullable|image|max:4096',
            'aadhaar_front' => 'nullable|image|max:8192',
            'aadhaar_back' => 'nullable|image|max:8192',
            'aadhaar_ocr_raw' => 'nullable|array',
            'children_details' => 'nullable|array',
            'payment_mode' => 'nullable|in:bank,cash',
            'account_holder_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:120',
            'bank_account_no' => 'nullable|string|max:40',
            'bank_account_confirm' => 'nullable|string|max:40',
            'bank_ifsc' => 'nullable|string|max:20',
            'account_type' => 'nullable|in:savings,current',
            'bank_proof' => 'nullable|image|max:8192',
            'pan_number' => 'nullable|string|max:20',
            'uan_number' => 'nullable|string|max:30',
            'esic_number' => 'nullable|string|max:30',
            'pt_state_code' => 'nullable|string|max:10',
            'tax_regime' => 'nullable|in:new,old',
            'pan_linked_aadhaar' => 'nullable|boolean',
            'epf_enabled' => 'nullable|boolean',
            'esic_enabled' => 'nullable|boolean',
            'pt_enabled' => 'nullable|boolean',
            'lwf_enabled' => 'nullable|boolean',
            'pan_card' => 'nullable|image|max:8192',
            'personal_email' => 'nullable|email|max:255',
            'personal_phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
            'family_details.spouse_phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
            'blood_group' => 'nullable|in:O+,O-,A+,A-,B+,B-,AB+,AB-,Others',
            'nationality' => 'nullable|string|max:60',
            'present_address' => 'nullable|array',
            'permanent_address' => 'nullable|array',
            'family_details' => 'nullable|array',
            'emergency_contact_person' => ($isSubmit ? 'required' : 'nullable').'|string|max:120',
            'emergency_contact_relation' => 'nullable|string|max:60',
            'emergency_contact_phone' => [($isSubmit ? 'required' : 'nullable'), 'regex:/^[1-9]\d{9}$/'],
        ], [
            'dob.before_or_equal' => 'Employee must be at least 18 years old.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
            'personal_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
            'emergency_contact_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
            'family_details.spouse_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
        ]);

        $validator->after(function ($v) use ($input, $request, $employee, $isSubmit) {
            $normalizedPhone = (string) ($input['phone'] ?? '');
            if ($normalizedPhone !== '' && strlen($normalizedPhone) === 10) {
                if (IndianPhone::findDuplicateEmployeeId($normalizedPhone, $employee->id)) {
                    $v->errors()->add('phone', "Mobile number {$normalizedPhone} is already assigned to another employee.");
                }
                if (IndianPhone::findDuplicateUserId($normalizedPhone, $employee->user_id)) {
                    $v->errors()->add('phone', "Mobile number {$normalizedPhone} is already used by another user login.");
                }
            }
            if (! empty($input['bank_account_no']) && isset($input['bank_account_confirm'])
                && $input['bank_account_no'] !== $input['bank_account_confirm']) {
                $v->errors()->add('bank_account_confirm', 'Account numbers do not match.');
            }

            if ($isSubmit) {
                $hasAvatar = $request->hasFile('avatar') || ! empty($employee->avatar_path);
                if (! $hasAvatar) {
                    $v->errors()->add('avatar', 'Please upload your profile photo.');
                }

                $hasFront = $request->hasFile('aadhaar_front') || ! empty($employee->aadhaar_front_path);
                $hasBack = $request->hasFile('aadhaar_back') || ! empty($employee->aadhaar_back_path);
                if (! $hasFront || ! $hasBack) {
                    $v->errors()->add('aadhaar_front', 'Both Aadhaar front and back photos are required (no manual entry).');
                }

                if (! empty($input['bank_account_no']) && ($input['payment_mode'] ?? $employee->payment_mode ?? 'bank') === 'bank') {
                    $hasBankProof = $request->hasFile('bank_proof') || ! empty($employee->bank_proof_path);
                    if (! $hasBankProof) {
                        $v->errors()->add('bank_proof', 'Please upload a photo of cancelled cheque or passbook.');
                    }
                }

                if (! empty($input['pan_number'])) {
                    $hasPanCard = $request->hasFile('pan_card') || ! empty($employee->pan_card_path);
                    if (! $hasPanCard) {
                        $v->errors()->add('pan_card', 'Please upload a photo of your PAN card.');
                    }
                }
            }
        });

        $data = $validator->validate();

        $disk = config('hrms.storage_disk', 'local');
        if ($request->hasFile('avatar')) {
            if ($employee->avatar_path && Storage::disk($disk)->exists($employee->avatar_path)) {
                Storage::disk($disk)->delete($employee->avatar_path);
            }
            $data['avatar_path'] = $request->file('avatar')->store('hrms/avatars', $disk);
        }

        foreach (['aadhaar_front', 'aadhaar_back', 'pan_card', 'bank_proof'] as $docField) {
            if ($request->hasFile($docField)) {
                $col = $docField.'_path';
                if ($employee->{$col} && Storage::disk($disk)->exists($employee->{$col})) {
                    Storage::disk($disk)->delete($employee->{$col});
                }
                $data[$col] = $request->file($docField)->store('hrms/documents', $disk);
            }
        }

        unset($data['avatar'], $data['aadhaar_front'], $data['aadhaar_back'], $data['pan_card'], $data['bank_proof'], $data['bank_account_confirm']);

        if (isset($data['first_name'])) {
            $last = $data['last_name'] ?? $employee->last_name ?? '';
            $data['full_name'] = trim($data['first_name'].' '.$last);
        }

        if (! empty($data['aadhaar_number'])) {
            $digits = preg_replace('/\D/', '', (string) $data['aadhaar_number']);
            $data['aadhaar_number'] = $digits;
            $data['aadhaar_last4'] = substr($digits, -4);
        }

        if (! empty($data['emergency_contact_person']) || ! empty($data['emergency_contact_phone'])) {
            $person = $data['emergency_contact_person'] ?? $employee->emergency_contact_person ?? '';
            $phone = $data['emergency_contact_phone'] ?? $employee->emergency_contact_phone ?? '';
            $data['emergency_contact'] = substr(trim($person.' '.$phone), 0, 60);
        }

        foreach (['pan_linked_aadhaar', 'epf_enabled', 'esic_enabled', 'pt_enabled', 'lwf_enabled'] as $boolField) {
            if (array_key_exists($boolField, $input)) {
                $data[$boolField] = filter_var($input[$boolField], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if ($isSubmit) {
            $data['profile_status'] = 'submitted';
            $data['profile_submitted_at'] = now();
            $data['profile_rejection_reason'] = null;
        }

        DB::transaction(function () use ($employee, $data) {
            $employee->update($data);

            $user = $employee->user;
            if ($user) {
                $userUpdates = [];
                if (! empty($data['full_name'])) {
                    $userUpdates['name'] = $data['full_name'];
                }
                if (empty($user->email) && ! empty($data['official_email'])) {
                    $userClass = config('hrms.models.user');
                    $exists = $userClass::whereRaw('LOWER(email) = ?', [mb_strtolower($data['official_email'])])
                        ->where('id', '!=', $user->id)
                        ->exists();
                    if (! $exists) {
                        $userUpdates['email'] = $data['official_email'];
                    }
                }
                if (empty($user->phone) && ! empty($data['phone'])) {
                    $userUpdates['phone'] = $data['phone'];
                }
                if (! empty($userUpdates)) {
                    $user->update($userUpdates);
                }
            }
        });

        $employee->refresh();

        return response()->json([
            'message' => $isSubmit
                ? 'Profile submitted for HR approval.'
                : 'Profile draft saved.',
            'profile' => $this->formatProfile($employee),
        ]);
    }

    public function document(Request $request, string $type)
    {
        $employee = $this->resolveEmployee($request);
        $col = match ($type) {
            'avatar' => 'avatar_path',
            'aadhaar_front' => 'aadhaar_front_path',
            'aadhaar_back' => 'aadhaar_back_path',
            'pan_card' => 'pan_card_path',
            'bank_proof' => 'bank_proof_path',
            default => null,
        };

        $path = $col ? $employee->{$col} : null;
        $disk = config('hrms.storage_disk', 'local');
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            abort(404);
        }

        return Storage::disk($disk)->response($path);
    }

    protected function formatProfile(Employee $employee): array
    {
        $disk = config('hrms.storage_disk', 'local');
        $docUrl = function (string $type, ?string $path) use ($disk) {
            if (! $path || ! Storage::disk($disk)->exists($path)) {
                return null;
            }

            return route('mobile.hrms.profile.document', ['type' => $type]);
        };

        return [
            'id' => $employee->id,
            'emp_code' => $employee->emp_code,
            'first_name' => $employee->first_name,
            'last_name' => $employee->last_name,
            'full_name' => $employee->full_name,
            'date_of_joining' => $employee->date_of_joining?->format('Y-m-d'),
            'employment_status' => $employee->employment_status,
            'profile_status' => $employee->profile_status ?? 'approved',
            'profile_rejection_reason' => $employee->profile_rejection_reason,
            'is_locked' => in_array($employee->profile_status, ['submitted', 'approved'], true),
            'gender' => $employee->gender,
            'marital_status' => $employee->marital_status,
            'dob' => $employee->dob?->format('Y-m-d'),
            'official_email' => $employee->official_email,
            'phone' => $employee->phone,
            'aadhaar_number' => $employee->aadhaar_number,
            'aadhaar_last4' => $employee->aadhaar_last4,
            'avatar_url' => $docUrl('avatar', $employee->avatar_path),
            'aadhaar_front_url' => $docUrl('aadhaar_front', $employee->aadhaar_front_path),
            'aadhaar_back_url' => $docUrl('aadhaar_back', $employee->aadhaar_back_path),
            'aadhaar_ocr_raw' => $employee->aadhaar_ocr_raw,
            'children_details' => $employee->children_details ?? [],
            'payment_mode' => $employee->payment_mode ?? 'bank',
            'account_holder_name' => $employee->account_holder_name,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $employee->bank_account_no,
            'bank_ifsc' => $employee->bank_ifsc,
            'account_type' => $employee->account_type ?? 'savings',
            'bank_proof_url' => $docUrl('bank_proof', $employee->bank_proof_path),
            'pan_number' => $employee->pan_number,
            'uan_number' => $employee->uan_number,
            'esic_number' => $employee->esic_number,
            'pt_state_code' => $employee->pt_state_code,
            'tax_regime' => $employee->tax_regime ?? 'new',
            'pan_linked_aadhaar' => (bool) $employee->pan_linked_aadhaar,
            'epf_enabled' => (bool) $employee->epf_enabled,
            'esic_enabled' => (bool) $employee->esic_enabled,
            'pt_enabled' => (bool) $employee->pt_enabled,
            'lwf_enabled' => (bool) $employee->lwf_enabled,
            'pan_card_url' => $docUrl('pan_card', $employee->pan_card_path),
            'personal_email' => $employee->personal_email,
            'personal_phone' => $employee->personal_phone,
            'blood_group' => $employee->blood_group,
            'nationality' => $employee->nationality ?? 'Indian',
            'present_address' => $employee->present_address ?? ['address1' => '', 'address2' => '', 'city' => '', 'state' => '', 'postal_code' => '', 'country' => 'India'],
            'permanent_address' => $employee->permanent_address ?? ['address1' => '', 'address2' => '', 'city' => '', 'state' => '', 'postal_code' => '', 'country' => 'India'],
            'family_details' => $employee->family_details ?? [],
            'emergency_contact_person' => $employee->emergency_contact_person,
            'emergency_contact_relation' => $employee->emergency_contact_relation,
            'emergency_contact_phone' => $employee->emergency_contact_phone,
        ];
    }

    protected function resolveEmployee(Request $request): Employee
    {
        $employee = Employee::active()->where('user_id', $request->user()->id)->first();
        if (! $employee) {
            abort(403, 'No active HRMS employee profile linked to this user.');
        }

        return $employee;
    }
}
