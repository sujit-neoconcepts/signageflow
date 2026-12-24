<?php

namespace SignageFlow\Hrms\Http\Controllers\Web\Core;

use App\Support\IndianPhone;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ProtoneMedia\LaravelQueryBuilderInertiaJs\InertiaTable;
use SignageFlow\Hrms\Models\Category;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Department;
use SignageFlow\Hrms\Models\Designation;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Models\ExtraClassification;
use SignageFlow\Hrms\Models\PayGroup;
use SignageFlow\Hrms\Models\PayRunItem;
use SignageFlow\Hrms\Models\SalaryComponent;
use SignageFlow\Hrms\Models\SalaryStructure;
use SignageFlow\Hrms\Models\SalaryStructureItem;
use SignageFlow\Hrms\Models\Section;
use SignageFlow\Hrms\Models\Shift;
use SignageFlow\Hrms\Models\StatutoryConfig;
use SignageFlow\Hrms\Models\WorkLocation;
use SignageFlow\Hrms\Services\HrmsNotificationService;
use SignageFlow\Hrms\Services\SalaryFormulaService;
use SignageFlow\Hrms\Support\IndianStates;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class EmployeeController extends Controller
{
    protected array $resourceNeo = [
        'resourceName' => 'hrms.employees',
        'resourceTitle' => 'Employees',
        'iconPath' => 'M4,6H2V20A2,2 0 0,0 4,22H18V20H4V6M20,2A2,2 0 0,1 22,4V16A2,2 0 0,1 20,18H8A2,2 0 0,1 6,16V4A2,2 0 0,1 8,2H20M17,7A3,3 0 0,0 14,4A3,3 0 0,0 11,7A3,3 0 0,0 14,10A3,3 0 0,0 17,7M8,15V16H20V15C20,13 16,11.9 14,11.9C12,11.9 8,13 8,15Z',
        'actions' => ['c', 'r', 'u', 'd'],
    ];

    public function __construct()
    {
        $this->middleware('can:hrmsEmployee_list')->only(['index', 'validation', 'avatar', 'document', 'approvals']);
        $this->middleware('can:hrmsEmployee_create')->only(['create', 'store', 'nextCode', 'aadhaarOcr']);
        $this->middleware('can:hrmsEmployee_edit')->only(['edit', 'update', 'aadhaarOcr']);
        $this->middleware('can:hrmsEmployee_approve')->only(['approveProfile', 'rejectProfile']);
        $this->middleware('can:hrmsEmployee_delete')->only(['destroy']);
        $this->middleware('can:hrmsEmployee_bulkUpdate')->only(['bulkUpdate']);
        $this->middleware('can:hrmsEmployee_import')->only(['importView', 'import']);
        $this->middleware('can:hrmsEmployee_export')->only(['export']);
    }

    public function index(Request $request)
    {
        $query = Employee::query()
            ->leftJoin('hrms_companies', 'hrms_employees.company_id', '=', 'hrms_companies.id')
            ->leftJoin('hrms_departments', 'hrms_employees.department_id', '=', 'hrms_departments.id')
            ->leftJoin('hrms_designations', 'hrms_employees.designation_id', '=', 'hrms_designations.id')
            ->leftJoin('hrms_shifts', 'hrms_employees.default_shift_id', '=', 'hrms_shifts.id')
            ->leftJoin('hrms_work_locations', 'hrms_employees.work_location_id', '=', 'hrms_work_locations.id')
            ->leftJoin('users', 'hrms_employees.user_id', '=', 'users.id')
            ->select([
                'hrms_employees.*',
                'hrms_companies.name as company_name',
                'hrms_departments.name as department_name',
                'hrms_designations.name as designation_name',
                'hrms_shifts.code as shift_code',
                'hrms_work_locations.name as location_name',
                'users.email as user_email',
                'users.phone as user_phone',
            ]);

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                Collection::wrap($value)->each(function ($value) use ($query) {
                    $query->orWhere('hrms_employees.emp_code', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.full_name', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.phone', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.personal_phone', 'LIKE', "%{$value}%")
                        ->orWhere('users.phone', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.official_email', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.personal_email', 'LIKE', "%{$value}%")
                        ->orWhere('users.email', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.aadhaar_number', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.aadhaar_last4', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.uan_number', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_employees.pan_number', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_companies.name', 'LIKE', "%{$value}%")
                        ->orWhere('hrms_departments.name', 'LIKE', "%{$value}%");
                });
            });
        });

        $perPage = (int) ($request->query('perPage') ?? 10);

        $employees = QueryBuilder::for($query)
            ->defaultSort('hrms_employees.emp_code')
            ->allowedSorts([
                'emp_code',
                'full_name',
                'phone',
                'employment_status',
                AllowedSort::field('company_name', 'hrms_companies.name'),
                AllowedSort::field('department_name', 'hrms_departments.name'),
                AllowedSort::field('designation_name', 'hrms_designations.name'),
                AllowedSort::field('shift_code', 'hrms_shifts.code'),
                AllowedSort::field('location_name', 'hrms_work_locations.name'),
            ])
            ->allowedFilters([
                'emp_code',
                'full_name',
                AllowedFilter::callback('email', function ($query, $value) {
                    $query->where(function ($q) use ($value) {
                        $q->where('hrms_employees.official_email', 'LIKE', "%{$value}%")
                            ->orWhere('hrms_employees.personal_email', 'LIKE', "%{$value}%")
                            ->orWhere('users.email', 'LIKE', "%{$value}%");
                    });
                }),
                AllowedFilter::callback('phone', function ($query, $value) {
                    $query->where(function ($q) use ($value) {
                        $q->where('hrms_employees.phone', 'LIKE', "%{$value}%")
                            ->orWhere('hrms_employees.personal_phone', 'LIKE', "%{$value}%")
                            ->orWhere('users.phone', 'LIKE', "%{$value}%");
                    });
                }),
                AllowedFilter::callback('aadhaar', function ($query, $value) {
                    $query->where(function ($q) use ($value) {
                        $q->where('hrms_employees.aadhaar_number', 'LIKE', "%{$value}%")
                            ->orWhere('hrms_employees.aadhaar_last4', 'LIKE', "%{$value}%");
                    });
                }),
                AllowedFilter::partial('uan_number', 'hrms_employees.uan_number'),
                AllowedFilter::partial('pan_number', 'hrms_employees.pan_number'),
                AllowedFilter::exact('company_id', 'hrms_employees.company_id'),
                AllowedFilter::exact('department_id', 'hrms_employees.department_id'),
                AllowedFilter::exact('designation_id', 'hrms_employees.designation_id'),
                AllowedFilter::exact('default_shift_id', 'hrms_employees.default_shift_id'),
                AllowedFilter::exact('work_location_id', 'hrms_employees.work_location_id'),
                AllowedFilter::exact('employment_status', 'hrms_employees.employment_status'),
                AllowedFilter::exact('profile_status', 'hrms_employees.profile_status'),
                $globalSearch,
            ])
            ->paginate($perPage)
            ->withQueryString();

        if (Auth::user()->can('hrmsEmployee_export')) {
            $this->resourceNeo['bulkActions']['csvExport'] = [];
        }

        $companies = Company::where('is_active', true)->orderBy('name')->pluck('name', 'id')->toArray();
        $departments = Department::where('is_active', true)->orderBy('name')->pluck('name', 'id')->toArray();
        $designations = Designation::where('is_active', true)->orderBy('name')->pluck('name', 'id')->toArray();
        $shifts = Shift::where('is_active', true)->orderBy('name')->pluck('name', 'id')->toArray();
        $locations = WorkLocation::where('is_active', true)->orderBy('name')->pluck('name', 'id')->toArray();
        $statuses = [
            'active' => 'Active',
            'probation' => 'Probation',
            'notice' => 'Notice',
            'resigned' => 'Resigned',
            'terminated' => 'Terminated',
        ];
        $profileStatuses = [
            'pending' => 'Pending Completion',
            'submitted' => 'Submitted (Needs Review)',
            'approved' => 'Approved',
            'rejected' => 'Changes Requested',
        ];
        $pendingApprovalsCount = Employee::where('profile_status', 'submitted')->count();

        return Inertia::render('Hrms/Core/EmployeesIndex', [
            'employees' => $employees,
            'resourceNeo' => $this->resourceNeo,
            'orgOptions' => $this->orgOptions(),
            'pendingApprovalsCount' => $pendingApprovalsCount,
        ])->table(function (InertiaTable $table) use ($companies, $departments, $designations, $shifts, $locations, $statuses, $profileStatuses) {
            $table->withGlobalSearch()
                ->column('emp_code', 'Emp Code', searchable: true, sortable: true)
                ->column('full_name', 'Name', searchable: true, sortable: true)
                ->searchInput(key: 'email', label: 'Email')
                ->searchInput(key: 'phone', label: 'Phone')
                ->searchInput(key: 'aadhaar', label: 'Aadhaar')
                ->searchInput(key: 'uan_number', label: 'UAN')
                ->searchInput(key: 'pan_number', label: 'PAN')
                ->column('company_name', 'Company', searchable: false, sortable: true)
                ->column('department_name', 'Department', searchable: false, sortable: true)
                ->column('designation_name', 'Designation', searchable: false, sortable: true)
                ->column('shift_code', 'Shift', searchable: false, sortable: true)
                ->column('location_name', 'Location', searchable: false, sortable: true)
                ->column('user_email', 'User Login', searchable: false, sortable: false)
                ->column('employment_status', 'Status', searchable: false, sortable: true)
                ->column('profile_status', 'Profile', searchable: false, sortable: false)
                ->column(label: 'Actions')
                ->selectFilter(key: 'company_id', label: 'Company', options: $companies, noFilterOptionLabel: 'All')
                ->selectFilter(key: 'department_id', label: 'Department', options: $departments, noFilterOptionLabel: 'All')
                ->selectFilter(key: 'designation_id', label: 'Designation', options: $designations, noFilterOptionLabel: 'All')
                ->selectFilter(key: 'default_shift_id', label: 'Shift', options: $shifts, noFilterOptionLabel: 'All')
                ->selectFilter(key: 'work_location_id', label: 'Location', options: $locations, noFilterOptionLabel: 'All')
                ->selectFilter(key: 'employment_status', label: 'Status', options: $statuses, noFilterOptionLabel: 'All')
                ->selectFilter(key: 'profile_status', label: 'Profile Status', options: $profileStatuses, noFilterOptionLabel: 'All')
                ->perPageOptions([10, 15, 30, 50, 100]);
        });
    }

    public function nextCode(Request $request)
    {
        $companyId = $request->integer('company_id');
        if (! $companyId) {
            return response()->json(['next_emp_code' => 'EMP-0001']);
        }
        $company = Company::findOrFail($companyId);

        return response()->json(['next_emp_code' => $this->suggestNextEmpCode($company)]);
    }

    public function create()
    {
        return Inertia::render('Hrms/Core/EmployeeForm', [
            'employee' => null,
            'activeSalaryStructure' => null,
            'avatarUrl' => null,
            'documentUrls' => [],
            'isCompanyLocked' => false,
            'orgOptions' => $this->orgOptions(),
            'hostUsers' => $this->availableHostUsers(),
            'statutoryRates' => $this->activeStatutoryRates(),
        ]);
    }

    public function store(Request $request, SalaryFormulaService $formula)
    {
        $isMinimal = $request->input('creation_mode') === 'minimal';
        $data = $this->validateEmployee($request, null, $isMinimal);
        $empData = $this->prepareEmployeeData($data, $request);
        $empData['qr_badge_token'] = Str::random(32);

        if ($isMinimal) {
            $empData['profile_status'] = 'pending';
            $empData['employment_status'] = $empData['employment_status'] ?? 'probation';
            $empData['employment_type'] = $empData['employment_type'] ?? 'permanent';
            $empData['geofence_mode'] = $empData['geofence_mode'] ?? 'inherit';
        } elseif (empty($empData['profile_status'])) {
            $empData['profile_status'] = 'approved';
        }

        $autoCreateUser = $request->boolean('auto_create_user', $isMinimal && ! $request->filled('user_id'));
        $plainPassword = null;
        $createdUser = null;

        [$employee, $createdUser, $plainPassword] = DB::transaction(function () use ($empData, $request, $formula, $autoCreateUser) {
            $user = null;
            $password = null;

            if ($autoCreateUser && empty($empData['user_id'])) {
                $userClass = config('hrms.models.user');
                $email = trim((string) ($empData['official_email'] ?? '')) ?: null;
                $phone = trim((string) ($empData['phone'] ?? '')) ?: null;
                $password = trim((string) $request->input('initial_password', '')) ?: $this->generateReadablePassword();

                $user = $userClass::create([
                    'name' => $empData['full_name'],
                    'email' => $email,
                    'phone' => $phone,
                    'password' => $password,
                    'twofa' => 0,
                ]);

                if (method_exists($user, 'assignRole')
                    && class_exists(\Spatie\Permission\Models\Role::class)
                    && Schema::hasTable(config('permission.table_names.roles', 'roles'))) {
                    $execRole = \Spatie\Permission\Models\Role::where('name', 'executive')->where('guard_name', 'web')->first();
                    if ($execRole) {
                        $user->assignRole($execRole);
                    }
                }

                $empData['user_id'] = $user->id;
            }

            $emp = Employee::create($empData);
            if ($request->filled('assigned_location_ids')) {
                $emp->assignedWorkLocations()->sync($request->input('assigned_location_ids', []));
            }
            $this->syncSalaryStructure($emp, $request, $formula);

            return [$emp, $user, $password];
        });

        $flashMsg = 'Employee created successfully.';
        if ($createdUser && $plainPassword) {
            $channels = $request->input('credential_channels', ['email', 'whatsapp']);
            if (! is_array($channels)) {
                $channels = ['email', 'whatsapp'];
            }
            $dispatchResult = ['email' => null, 'whatsapp' => null];
            if (class_exists(\App\Services\EmployeeCredentialNotificationService::class)) {
                $dispatchResult = app(\App\Services\EmployeeCredentialNotificationService::class)
                    ->sendCredentials($createdUser, $employee->emp_code, $plainPassword, $channels);
            }
            $loginHint = $createdUser->phone ?: ($createdUser->email ?: $employee->emp_code);
            $flashMsg = "Employee {$employee->emp_code} created. Login: {$loginHint} | Temp Password: {$plainPassword} "
                .'(Email: '.($dispatchResult['email'] ?? 'n/a').', WhatsApp: '.($dispatchResult['whatsapp'] ?? 'n/a').').';
        }

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'added', 'module' => 'hrms_employee', 'data_key' => $employee->emp_code]);
        }

        return redirect()->route('hrms.employees.index')->with(['message' => $flashMsg, 'msg_type' => 'success']);
    }

    public function edit(Employee $employee)
    {
        $employee->load('assignedWorkLocations:id,name');
        $activeStructure = $employee->activeSalaryStructure()->first(['id', 'pay_group_id', 'monthly_gross', 'basic_salary', 'monthly_ctc', 'effective_from']);

        if (! $employee->pay_group_id && $activeStructure?->pay_group_id) {
            $employee->setAttribute('pay_group_id', $activeStructure->pay_group_id);
        }

        $disk = config('hrms.storage_disk', 'local');
        $avatarUrl = $employee->avatar_path && Storage::disk($disk)->exists($employee->avatar_path)
            ? route('hrms.employees.avatar', $employee->id)
            : null;

        $isCompanyLocked = PayRunItem::where('employee_id', $employee->id)->exists();

        return Inertia::render('Hrms/Core/EmployeeForm', [
            'employee' => $employee,
            'activeSalaryStructure' => $activeStructure,
            'avatarUrl' => $avatarUrl,
            'documentUrls' => $this->documentUrls($employee),
            'isCompanyLocked' => $isCompanyLocked,
            'orgOptions' => $this->orgOptions($employee),
            'hostUsers' => $this->availableHostUsers($employee->user_id),
            'statutoryRates' => $this->activeStatutoryRates(),
        ]);
    }

    public function update(Request $request, Employee $employee, SalaryFormulaService $formula)
    {
        $data = $this->validateEmployee($request, $employee);
        $empData = $this->prepareEmployeeData($data, $request, $employee);

        DB::transaction(function () use ($employee, $empData, $request, $formula) {
            $employee->update($empData);
            if ($employee->user && array_key_exists('phone', $empData) && ! empty($empData['phone'])) {
                if (! IndianPhone::findDuplicateUserId($empData['phone'], $employee->user_id)) {
                    $employee->user->update(['phone' => $empData['phone']]);
                }
            }
            if ($request->has('assigned_location_ids')) {
                $employee->assignedWorkLocations()->sync($request->input('assigned_location_ids', []));
            }
            $this->syncSalaryStructure($employee, $request, $formula);
        });

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'updated', 'module' => 'hrms_employee', 'data_key' => $employee->emp_code]);
        }

        return redirect()->route('hrms.employees.edit', $employee->id)->with(['message' => 'Employee updated successfully.', 'msg_type' => 'success']);
    }

    public function approvals()
    {
        $employees = Employee::with(['company:id,name', 'department:id,name', 'workLocation:id,name'])
            ->whereIn('profile_status', ['submitted', 'rejected', 'pending'])
            ->orderByRaw("CASE profile_status WHEN 'submitted' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END")
            ->latest('profile_submitted_at')
            ->get()
            ->map(fn (Employee $emp) => [
                'id' => $emp->id,
                'emp_code' => $emp->emp_code,
                'full_name' => $emp->full_name,
                'phone' => $emp->phone,
                'official_email' => $emp->official_email,
                'company' => $emp->company?->name,
                'department' => $emp->department?->name,
                'work_location' => $emp->workLocation?->name,
                'profile_status' => $emp->profile_status,
                'profile_submitted_at' => $emp->profile_submitted_at?->format('d-m-Y H:i'),
                'profile_rejection_reason' => $emp->profile_rejection_reason,
                'has_avatar' => (bool) $emp->avatar_path,
                'has_aadhaar_front' => (bool) $emp->aadhaar_front_path,
                'has_aadhaar_back' => (bool) $emp->aadhaar_back_path,
                'has_pan_card' => (bool) $emp->pan_card_path,
                'has_bank_proof' => (bool) $emp->bank_proof_path,
            ]);

        return Inertia::render('Hrms/Core/EmployeeApprovals', [
            'employees' => $employees,
        ]);
    }

    public function approveProfile(Request $request, Employee $employee, HrmsNotificationService $notifier)
    {
        $input = $request->all();
        if (! empty($input['emergency_contact_phone'])) {
            $input['emergency_contact_phone'] = IndianPhone::normalize((string) $input['emergency_contact_phone']);
        }

        $data = Validator::make($input, [
            'pay_group_id' => 'nullable|integer|exists:hrms_pay_groups,id',
            'employment_status' => 'nullable|in:active,probation,notice',
            'employment_type' => 'nullable|in:permanent,contract,intern,daily_wage',
            'emergency_contact_person' => 'nullable|string|max:120',
            'emergency_contact_phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
        ], [
            'emergency_contact_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
        ])->validate();

        $payGroupId = $data['pay_group_id'] ?? $employee->pay_group_id;
        if (! $payGroupId) {
            throw ValidationException::withMessages([
                'pay_group_id' => 'Please assign a Pay Group before approving the employee profile.',
            ]);
        }

        $emergencyPerson = $data['emergency_contact_person'] ?? $employee->emergency_contact_person;
        $emergencyPhone = $data['emergency_contact_phone'] ?? $employee->emergency_contact_phone;
        if (! $emergencyPerson || ! $emergencyPhone) {
            throw ValidationException::withMessages([
                'emergency_contact_person' => 'Emergency Contact Person and Phone are mandatory before approval.',
            ]);
        }

        $employee->update([
            'pay_group_id' => $payGroupId,
            'employment_status' => $data['employment_status'] ?? ($employee->employment_status === 'probation' ? 'active' : $employee->employment_status),
            'employment_type' => $data['employment_type'] ?? $employee->employment_type,
            'emergency_contact_person' => $emergencyPerson,
            'emergency_contact_phone' => $emergencyPhone,
            'emergency_contact' => substr(trim($emergencyPerson.' '.$emergencyPhone), 0, 60),
            'profile_status' => 'approved',
            'profile_reviewed_by' => Auth::id(),
            'profile_reviewed_at' => now(),
            'profile_rejection_reason' => null,
        ]);

        $notifier->dispatch('profile_approved', $employee, [
            'employee_name' => $employee->full_name,
            'emp_code' => $employee->emp_code,
        ]);

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'approved', 'module' => 'hrms_employee_profile', 'data_key' => $employee->emp_code]);
        }

        return back()->with(['message' => "Employee {$employee->emp_code} profile approved.", 'msg_type' => 'success']);
    }

    public function rejectProfile(Request $request, Employee $employee, HrmsNotificationService $notifier)
    {
        $data = $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        $employee->update([
            'profile_status' => 'rejected',
            'profile_reviewed_by' => Auth::id(),
            'profile_reviewed_at' => now(),
            'profile_rejection_reason' => $data['rejection_reason'],
        ]);

        $notifier->dispatch('profile_rejected', $employee, [
            'employee_name' => $employee->full_name,
            'emp_code' => $employee->emp_code,
            'reason' => $data['rejection_reason'],
        ]);

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'rejected', 'module' => 'hrms_employee_profile', 'data_key' => $employee->emp_code]);
        }

        return back()->with(['message' => "Profile returned to {$employee->emp_code} for updates.", 'msg_type' => 'warning']);
    }

    public function document(Employee $employee, string $type)
    {
        $col = match ($type) {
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

    public function aadhaarOcr(Request $request)
    {
        $request->validate([
            'aadhaar_front' => 'required|image|max:8192',
            'aadhaar_back' => 'nullable|image|max:8192',
        ]);

        if (! class_exists(\App\Services\Vision\DocumentVisionService::class)) {
            return response()->json(['message' => 'Vision OCR service is not available.'], 422);
        }

        try {
            $parsed = app(\App\Services\Vision\DocumentVisionService::class)->extractAadhaar(
                $request->file('aadhaar_front'),
                $request->file('aadhaar_back')
            );

            return response()->json(['data' => $parsed]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function avatar(Employee $employee)
    {
        $disk = config('hrms.storage_disk', 'local');
        if (! $employee->avatar_path || ! Storage::disk($disk)->exists($employee->avatar_path)) {
            abort(404);
        }

        return Storage::disk($disk)->response($employee->avatar_path);
    }

    public function destroy(Request $request, Employee $employee)
    {
        $code = $employee->emp_code;
        $deleteUser = $request->boolean('delete_user');
        $linkedUser = $employee->user;

        $userDeleted = false;
        $userSkipReason = null;

        DB::transaction(function () use ($employee, $deleteUser, $linkedUser, &$userDeleted, &$userSkipReason) {
            $employee->delete();

            if (! $deleteUser || ! $linkedUser) {
                return;
            }

            if (! Auth::user()->can('user_delete')) {
                $userSkipReason = 'missing user_delete permission';

                return;
            }

            $linkedUser->append(['role_name', 'is_super_admin']);
            if ($linkedUser->is_super_admin) {
                $userSkipReason = 'cannot delete Super Admin';

                return;
            }

            if ((int) Auth::id() === (int) $linkedUser->id) {
                $userSkipReason = 'cannot delete your own login';

                return;
            }

            $uname = $linkedUser->name.'-'.$linkedUser->role_name;
            $linkedUser->delete();
            $userDeleted = true;

            if (class_exists(\ActivityLog::class) && Auth::check()) {
                \ActivityLog::add(['action' => 'deleted', 'module' => 'user', 'data_key' => $uname]);
            }
        });

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'deleted', 'module' => 'hrms_employee', 'data_key' => $code]);
        }

        if ($userDeleted) {
            return back()->with(['message' => "Employee {$code} and linked user login removed.", 'msg_type' => 'success']);
        }
        if ($userSkipReason) {
            return back()->with(['message' => "Employee {$code} removed, but linked user login was kept ({$userSkipReason}).", 'msg_type' => 'warning']);
        }

        return back()->with(['message' => 'Employee removed.', 'msg_type' => 'success']);
    }

    public function bulkUpdate(Request $request)
    {
        $validated = $request->validate([
            'employee_ids' => 'required|array|min:1',
            'employee_ids.*' => 'integer|exists:hrms_employees,id',
            'department_id' => 'nullable|exists:hrms_departments,id',
            'default_shift_id' => 'nullable|exists:hrms_shifts,id',
            'work_location_id' => 'nullable|exists:hrms_work_locations,id',
            'l1_approver_id' => 'nullable|exists:hrms_employees,id',
            'employment_status' => 'nullable|in:active,probation,notice,resigned,terminated',
        ]);

        $updates = collect($validated)->except('employee_ids')->filter(fn ($v) => $v !== null)->all();
        if (! empty($updates)) {
            Employee::whereIn('id', $validated['employee_ids'])->update($updates);
        }

        return back()->with(['message' => 'Bulk update applied to '.count($validated['employee_ids']).' employees.', 'msg_type' => 'success']);
    }

    public function validation()
    {
        $issues = Employee::active()->get()->map(function (Employee $emp) {
            $warnings = [];
            if (! $emp->company_id) {
                $warnings[] = 'Missing Employer Company';
            }
            if (! $emp->department_id) {
                $warnings[] = 'Missing Department';
            }
            if (! $emp->default_shift_id) {
                $warnings[] = 'Missing Default Shift';
            }
            if (! $emp->work_location_id) {
                $warnings[] = 'Missing Work Location';
            }
            if (! $emp->pay_group_id) {
                $warnings[] = 'Missing Pay Group';
            }
            if (! $emp->l1_approver_id) {
                $warnings[] = 'Missing L1 Approver';
            }
            if (! $emp->bank_account_no || ! $emp->bank_ifsc) {
                $warnings[] = 'Incomplete Bank Details';
            }
            if ($emp->epf_enabled && ! $emp->uan_number) {
                $warnings[] = 'Missing UAN for EPF';
            }

            return [
                'id' => $emp->id,
                'emp_code' => $emp->emp_code,
                'full_name' => $emp->full_name,
                'warnings' => $warnings,
            ];
        })->filter(fn ($row) => count($row['warnings']) > 0)->values();

        return Inertia::render('Hrms/Core/EmployeeValidation', ['issues' => $issues]);
    }

    public function importView()
    {
        return Inertia::render('Hrms/Core/EmployeeImport');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv']);
        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, true);

        $created = 0;
        $updated = 0;
        $errors = [];

        DB::transaction(function () use ($rows, &$created, &$updated, &$errors) {
            foreach ($rows as $index => $row) {
                if ($index === 1 || empty(trim((string) ($row['A'] ?? '')))) {
                    continue;
                }
                $empCode = trim((string) $row['A']);
                $firstName = trim((string) ($row['B'] ?? ''));
                if (! $firstName) {
                    $errors[] = "Row {$index}: Missing first name for {$empCode}";

                    continue;
                }

                $deptId = ! empty($row['E']) ? Department::where('code', trim((string) $row['E']))->value('id') : null;
                $desigId = ! empty($row['F']) ? Designation::where('code', trim((string) $row['F']))->value('id') : null;
                $shiftId = ! empty($row['G']) ? Shift::where('code', trim((string) $row['G']))->value('id') : null;
                $companyId = ! empty($row['K']) ? Company::where('code', strtoupper(trim((string) $row['K'])))->value('id') : null;
                if (! $companyId && $deptId) {
                    $companyId = Department::where('id', $deptId)->value('company_id');
                }

                $rawImportPhone = trim((string) ($row['I'] ?? ''));
                $importPhone = $rawImportPhone !== '' ? IndianPhone::normalize($rawImportPhone) : null;
                $existing = Employee::where('emp_code', $empCode)->first();

                if ($importPhone !== null && ! IndianPhone::isValid10Digit($importPhone)) {
                    $errors[] = "Row {$index}: Invalid 10-digit Indian mobile number for {$empCode}";

                    continue;
                }
                if ($importPhone !== null && IndianPhone::findDuplicateEmployeeId($importPhone, $existing?->id)) {
                    $errors[] = "Row {$index}: Duplicate 10-digit mobile number ({$importPhone}) for {$empCode}";

                    continue;
                }

                $payload = [
                    'first_name' => $firstName,
                    'last_name' => trim((string) ($row['C'] ?? '')) ?: null,
                    'full_name' => trim($firstName.' '.trim((string) ($row['C'] ?? ''))),
                    'date_of_joining' => ! empty($row['D']) ? date('Y-m-d', strtotime((string) $row['D'])) : now()->toDateString(),
                    'company_id' => $companyId,
                    'department_id' => $deptId,
                    'designation_id' => $desigId,
                    'default_shift_id' => $shiftId,
                    'official_email' => trim((string) ($row['H'] ?? '')) ?: null,
                    'phone' => $importPhone,
                    'gender' => in_array(strtolower(trim((string) ($row['J'] ?? ''))), ['male', 'female', 'other'], true) ? strtolower(trim((string) $row['J'])) : null,
                ];
                if ($existing) {
                    if ($existing->payRunItems()->exists()) {
                        unset($payload['company_id']);
                    }
                    $existing->update($payload);
                    $updated++;
                } else {
                    Employee::create(array_merge($payload, [
                        'emp_code' => $empCode,
                        'qr_badge_token' => Str::random(32),
                    ]));
                    $created++;
                }
            }
        });

        return back()->with([
            'message' => "Import completed: {$created} created, {$updated} updated.".($errors ? ' Errors: '.implode('; ', $errors) : ''),
            'msg_type' => $errors ? 'warning' : 'success',
        ]);
    }

    public function export(Request $request)
    {
        $employees = Employee::with(['company', 'department', 'designation', 'defaultShift', 'workLocation', 'payGroup'])
            ->filterByOrg($request->all())
            ->orderBy('emp_code')
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Emp Code', 'Full Name', 'Company', 'Status', 'Department', 'Designation', 'Shift', 'Work Location', 'Pay Group', 'Email', 'Phone', 'DOJ'], null, 'A1');

        $rowNum = 2;
        foreach ($employees as $emp) {
            $sheet->fromArray([
                $emp->emp_code,
                $emp->full_name,
                $emp->company?->name,
                $emp->employment_status,
                $emp->department?->name,
                $emp->designation?->name,
                $emp->defaultShift?->name,
                $emp->workLocation?->name,
                $emp->payGroup?->name,
                $emp->official_email,
                $emp->phone,
                $emp->date_of_joining?->format('Y-m-d'),
            ], null, 'A'.$rowNum++);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'hrms-employees-'.now()->format('Ymd').'.xlsx');
    }

    protected function suggestNextEmpCode(Company $company): string
    {
        $prefix = strtoupper(trim($company->code)).'-';
        $existingCodes = Employee::where('emp_code', 'LIKE', $prefix.'%')->pluck('emp_code');

        $max = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/i';
        foreach ($existingCodes as $code) {
            if (preg_match($pattern, (string) $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return $prefix.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    protected function orgOptions(?Employee $editingEmployee = null): array
    {
        $employerCompanies = Company::where('is_active', true)
            ->where('is_employer', true)
            ->orderBy('name')
            ->get();

        if ($editingEmployee?->company_id && ! $employerCompanies->contains('id', $editingEmployee->company_id)) {
            $currentCompany = Company::find($editingEmployee->company_id);
            if ($currentCompany) {
                $employerCompanies->push($currentCompany);
            }
        }

        $companiesPayload = $employerCompanies->map(fn (Company $c) => [
            'id' => $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'legal_name' => $c->legal_name,
            'state_code' => $c->state_code,
            'pt_state_code' => IndianStates::gstCodeToPtCode($c->state_code),
            'is_employer' => (bool) $c->is_employer,
            'next_emp_code' => $this->suggestNextEmpCode($c),
        ])->values();

        return [
            'companies' => $companiesPayload,
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name', 'company_id']),
            'sections' => Section::where('is_active', true)->orderBy('name')->get(['id', 'name', 'department_id']),
            'designations' => Designation::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'extraClassifications' => ExtraClassification::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'shifts' => Shift::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'workLocations' => WorkLocation::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'company_id']),
            'approvers' => Employee::active()->orderBy('full_name')->get(['id', 'emp_code', 'full_name', 'company_id']),
            'payGroups' => PayGroup::where('is_active', true)->orderBy('name')->get(['id', 'name', 'pay_frequency', 'company_id']),
            'ptStates' => array_map(fn (array $s) => [
                'id' => $s['alpha_code'],
                'label' => "{$s['name']} ({$s['alpha_code']})",
            ], IndianStates::LIST),
            'indianStates' => array_map(fn (array $s) => [
                'id' => $s['name'],
                'label' => $s['name'],
            ], IndianStates::LIST),
        ];
    }

    protected function activeStatutoryRates(): array
    {
        $cfg = StatutoryConfig::where('is_active', true)->latest('id')->first();

        return [
            'epf_employer_rate' => (float) ($cfg?->epf_employer_rate ?? 12.0),
            'epf_wage_ceiling' => (float) ($cfg?->epf_wage_ceiling ?? 15000.0),
            'esic_employer_rate' => (float) ($cfg?->esic_employer_rate ?? 3.25),
            'esic_wage_ceiling' => (float) ($cfg?->esic_wage_ceiling ?? 21000.0),
        ];
    }

    protected function documentUrls(Employee $employee): array
    {
        $disk = config('hrms.storage_disk', 'local');
        $urls = [];
        foreach (['aadhaar_front', 'aadhaar_back', 'pan_card', 'bank_proof'] as $type) {
            $col = $type.'_path';
            $path = $employee->{$col};
            $urls[$type] = ($path && Storage::disk($disk)->exists($path))
                ? route('hrms.employees.document', [$employee->id, $type])
                : null;
        }

        return $urls;
    }

    protected function generateReadablePassword(): string
    {
        return Str::upper(Str::random(3)).random_int(100, 999).Str::lower(Str::random(2));
    }

    protected function availableHostUsers(?int $currentUserId = null)
    {
        $userClass = config('hrms.models.user');
        $linkedIds = Employee::whereNotNull('user_id')
            ->when($currentUserId, fn ($q) => $q->where('user_id', '!=', $currentUserId))
            ->pluck('user_id');

        return $userClass::whereNotIn('id', $linkedIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);
    }

    protected function validateEmployee(Request $request, ?Employee $existing = null, bool $isMinimal = false): array
    {
        $ignoreId = $existing?->id;
        $adultCutoff = now()->subYears(18)->toDateString();

        $rules = [
            'company_id' => 'required|integer|exists:hrms_companies,id',
            'emp_code' => 'required|string|max:40|unique:hrms_employees,emp_code'.($ignoreId ? ','.$ignoreId : ''),
            'user_id' => 'nullable|integer|exists:users,id|unique:hrms_employees,user_id'.($ignoreId ? ','.$ignoreId : ''),
            'first_name' => 'required|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'gender' => 'nullable|in:male,female,other',
            'dob' => 'nullable|date|before_or_equal:'.$adultCutoff,
            'date_of_joining' => 'required|date',
            'date_of_exit' => 'nullable|date',
            'employment_status' => ($isMinimal ? 'nullable' : 'required').'|in:active,probation,notice,resigned,terminated',
            'employment_type' => ($isMinimal ? 'nullable' : 'required').'|in:permanent,contract,intern,daily_wage',
            'department_id' => 'required|integer|exists:hrms_departments,id',
            'section_id' => 'nullable|exists:hrms_sections,id',
            'designation_id' => 'nullable|exists:hrms_designations,id',
            'category_id' => 'nullable|exists:hrms_categories,id',
            'extra_classification_id' => 'nullable|exists:hrms_extra_classifications,id',
            'l1_approver_id' => 'nullable|exists:hrms_employees,id',
            'l2_approver_id' => 'nullable|exists:hrms_employees,id',
            'backup_approver_id' => 'nullable|exists:hrms_employees,id',
            'default_shift_id' => 'nullable|exists:hrms_shifts,id',
            'work_location_id' => 'required|integer|exists:hrms_work_locations,id',
            'pay_group_id' => ($isMinimal ? 'nullable' : 'required').'|integer|exists:hrms_pay_groups,id',
            'geofence_mode' => ($isMinimal ? 'nullable' : 'required').'|in:inherit,strict,flag,bypass',
            'selfie_required' => 'nullable|boolean',
            'mobile_attendance_enabled' => 'boolean',
            'official_email' => 'nullable|email|max:255',
            'personal_email' => 'nullable|email|max:255',
            'phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
            'emergency_contact' => 'nullable|string|max:60',
            'pan_number' => 'nullable|string|max:20',
            'aadhaar_number' => ['nullable', 'digits:12'],
            'aadhaar_last4' => 'nullable|string|max:4',
            'uan_number' => 'nullable|string|max:30',
            'esic_number' => 'nullable|string|max:30',
            'bank_name' => 'nullable|string|max:120',
            'bank_account_no' => 'nullable|string|max:40',
            'bank_ifsc' => 'nullable|string|max:20',
            'pt_state_code' => 'nullable|string|max:10',
            'epf_enabled' => 'boolean',
            'esic_enabled' => 'boolean',
            'pt_enabled' => 'boolean',
            'lwf_enabled' => 'boolean',
            'tax_regime' => 'in:new,old',
            // Extended DigiSME-style fields
            'avatar' => 'nullable|image|max:4096',
            'aadhaar_front' => 'nullable|image|max:8192',
            'aadhaar_back' => 'nullable|image|max:8192',
            'pan_card' => 'nullable|image|max:8192',
            'bank_proof' => 'nullable|image|max:8192',
            'short_name' => 'nullable|string|max:80',
            'marital_status' => 'nullable|in:single,married,not_reported',
            'blood_group' => 'nullable|in:O+,O-,A+,A-,B+,B-,AB+,AB-,Others',
            'nationality' => 'nullable|string|max:60',
            'biometric_id' => 'nullable|string|max:60',
            'confirmation_date' => 'nullable|date',
            'probation_months' => 'nullable|integer|min:0|max:60',
            'resignation_date' => 'nullable|date',
            'resignation_reason' => 'nullable|string|max:255',
            'hours_per_day' => 'nullable|string|max:10',
            'days_per_week' => 'nullable|numeric|min:1|max:7',
            'rest_day' => 'nullable|string|max:20',
            'ot_type' => 'nullable|string|max:40',
            'ot_rates_json' => 'nullable|array',
            'currency' => 'nullable|string|max:10',
            'personal_phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
            'family_details.spouse_phone' => ['nullable', 'regex:/^[1-9]\d{9}$/'],
            'payment_mode' => 'nullable|in:bank,cash',
            'account_holder_name' => 'nullable|string|max:255',
            'account_type' => 'nullable|in:savings,current',
            'pan_linked_aadhaar' => 'boolean',
            'present_address' => 'nullable|array',
            'permanent_address' => 'nullable|array',
            'family_details' => 'nullable|array',
            'children_details' => 'nullable|array',
            'education_details' => 'nullable|array',
            'emergency_contact_person' => ($request->boolean('require_emergency_contact') ? 'required' : 'nullable').'|string|max:120',
            'emergency_contact_relation' => 'nullable|string|max:60',
            'emergency_contact_phone' => [($request->boolean('require_emergency_contact') ? 'required' : 'nullable'), 'regex:/^[1-9]\d{9}$/'],
            'remarks' => 'nullable|string|max:2000',
            // Optional Salary Structure assignment during onboarding
            'salary_pay_group_id' => 'nullable|exists:hrms_pay_groups,id',
            'salary_monthly_gross' => 'nullable|numeric|min:0',
            'salary_basic_salary' => 'nullable|numeric|min:0',
            'salary_monthly_ctc' => 'nullable|numeric|min:0',
            'salary_effective_from' => 'nullable|date',
        ];

        $input = $request->all();
        foreach (['phone', 'personal_phone', 'emergency_contact_phone'] as $phoneField) {
            if (array_key_exists($phoneField, $input) && $input[$phoneField] !== null && $input[$phoneField] !== '') {
                $input[$phoneField] = IndianPhone::normalize((string) $input[$phoneField]);
            }
        }
        if (isset($input['family_details']['spouse_phone']) && $input['family_details']['spouse_phone'] !== '') {
            $input['family_details']['spouse_phone'] = IndianPhone::normalize((string) $input['family_details']['spouse_phone']);
        }

        $validator = Validator::make($input, $rules, [
            'dob.before_or_equal' => 'Employee must be at least 18 years old.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
            'personal_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
            'emergency_contact_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
            'family_details.spouse_phone.regex' => 'Enter a valid 10-digit Indian mobile number (without 0 or +91).',
        ]);

        $validator->after(function ($v) use ($input, $request, $existing, $isMinimal) {
            $normalizedPhone = (string) ($input['phone'] ?? '');
            if ($normalizedPhone !== '' && strlen($normalizedPhone) === 10) {
                if (IndianPhone::findDuplicateEmployeeId($normalizedPhone, $existing?->id)) {
                    $v->errors()->add('phone', "Mobile number {$normalizedPhone} is already assigned to another employee.");
                }
                $targetUserId = array_key_exists('user_id', $input)
                    ? (is_numeric($input['user_id']) ? (int) $input['user_id'] : null)
                    : ($existing?->user_id ? (int) $existing->user_id : null);
                $willCreateUser = ! $existing && $request->boolean('auto_create_user', $isMinimal) && ! $targetUserId;
                if (($willCreateUser || $targetUserId) && IndianPhone::findDuplicateUserId($normalizedPhone, $targetUserId)) {
                    $v->errors()->add('phone', "Mobile number {$normalizedPhone} is already used by another user login.");
                }
            }

            if ($isMinimal && $request->boolean('auto_create_user', true) && ! $request->filled('user_id')) {
                $email = trim((string) ($input['official_email'] ?? ''));
                $phone = trim($normalizedPhone);
                if ($email === '' && $phone === '') {
                    $v->errors()->add('phone', 'Enter Official Mobile or Official Email to send employee login credentials.');
                }
                $userClass = config('hrms.models.user');
                if ($email !== '' && $userClass::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                    $v->errors()->add('official_email', 'A user login with this email already exists. Link the existing login or use another email.');
                }
            }

            $companyId = $request->integer('company_id');
            if (! $companyId) {
                return;
            }

            if ($existing && $existing->company_id && (int) $existing->company_id !== $companyId) {
                if (PayRunItem::where('employee_id', $existing->id)->exists()) {
                    $v->errors()->add('company_id', 'Employer company cannot be changed once this employee has been included in a PayRun. Create an exit and new joining instead.');

                    return;
                }
            }

            $company = Company::find($companyId);
            $sameExistingCompany = $existing && (int) $existing->company_id === $companyId;
            if ($company && ! $sameExistingCompany && (! $company->is_active || ! $company->is_employer)) {
                $v->errors()->add('company_id', 'Selected company is not marked as an active legal employer.');
            }

            if ($deptId = $request->integer('department_id')) {
                $dept = Department::find($deptId);
                if ($dept && $dept->company_id !== null && (int) $dept->company_id !== $companyId) {
                    $v->errors()->add('department_id', 'Selected department belongs to another company.');
                }
            }

            if ($secId = $request->integer('section_id')) {
                $sec = Section::find($secId);
                $deptId = $request->integer('department_id');
                if ($sec && $sec->department_id !== null && (int) $sec->department_id !== $deptId) {
                    $v->errors()->add('section_id', 'Selected section does not belong to the chosen department.');
                }
            }

            if ($locId = $request->integer('work_location_id')) {
                $loc = WorkLocation::find($locId);
                if ($loc && $loc->company_id !== null && (int) $loc->company_id !== $companyId) {
                    $v->errors()->add('work_location_id', 'Selected work location belongs to another company.');
                }
            }

            if ($pgId = $request->integer('pay_group_id')) {
                $pg = PayGroup::find($pgId);
                if ($pg && $pg->company_id !== null && (int) $pg->company_id !== $companyId) {
                    $v->errors()->add('pay_group_id', 'Selected pay group belongs to another company.');
                }
            }

            foreach (['l1_approver_id', 'l2_approver_id', 'backup_approver_id'] as $approverField) {
                if ($appId = $request->integer($approverField)) {
                    $app = Employee::find($appId);
                    if ($app && $app->company_id !== null && (int) $app->company_id !== $companyId) {
                        $v->errors()->add($approverField, 'Selected approver belongs to another company.');
                    }
                }
            }
        });

        return $validator->validate();
    }

    protected function prepareEmployeeData(array $data, Request $request, ?Employee $existing = null): array
    {
        $data['full_name'] = trim($data['first_name'].' '.($data['last_name'] ?? ''));

        if (empty($data['pt_state_code']) && ! empty($data['company_id'])) {
            $company = Company::find($data['company_id']);
            $derivedPt = IndianStates::gstCodeToPtCode($company?->state_code);
            if ($derivedPt) {
                $data['pt_state_code'] = $derivedPt;
            }
        }

        if ($request->filled('kiosk_pin')) {
            $data['kiosk_pin_hash'] = Hash::make($request->input('kiosk_pin'));
        }

        if ($request->hasFile('avatar')) {
            $disk = config('hrms.storage_disk', 'local');
            if ($existing?->avatar_path && Storage::disk($disk)->exists($existing->avatar_path)) {
                Storage::disk($disk)->delete($existing->avatar_path);
            }
            $data['avatar_path'] = $request->file('avatar')->store('hrms/avatars', $disk);
        }

        $disk = config('hrms.storage_disk', 'local');
        foreach (['aadhaar_front', 'aadhaar_back', 'pan_card', 'bank_proof'] as $docField) {
            if ($request->hasFile($docField)) {
                $pathCol = $docField.'_path';
                if ($existing?->{$pathCol} && Storage::disk($disk)->exists($existing->{$pathCol})) {
                    Storage::disk($disk)->delete($existing->{$pathCol});
                }
                $data[$pathCol] = $request->file($docField)->store('hrms/documents', $disk);
            }
        }

        // Sync confirmation_date <-> probation_months from date_of_joining
        $doj = ! empty($data['date_of_joining']) ? Carbon::parse($data['date_of_joining']) : null;
        if ($doj) {
            $probMonths = isset($data['probation_months']) ? (int) $data['probation_months'] : null;
            if (! empty($probMonths) && $probMonths > 0 && empty($data['confirmation_date'])) {
                $data['confirmation_date'] = $doj->copy()->addMonths($probMonths)->toDateString();
            } elseif (! empty($data['confirmation_date']) && ($probMonths === null || $probMonths === 0)) {
                $confDate = Carbon::parse($data['confirmation_date']);
                if ($confDate->greaterThanOrEqualTo($doj)) {
                    $data['probation_months'] = max(0, (int) round($doj->floatDiffInMonths($confDate)));
                }
            }
        }

        if (empty($data['emergency_contact']) && (! empty($data['emergency_contact_person']) || ! empty($data['emergency_contact_phone']))) {
            $data['emergency_contact'] = substr(trim(($data['emergency_contact_person'] ?? '').' '.($data['emergency_contact_phone'] ?? '')), 0, 60);
        }

        if (! empty($data['aadhaar_number'])) {
            $digits = preg_replace('/\D/', '', (string) $data['aadhaar_number']);
            $data['aadhaar_number'] = $digits;
            if (strlen($digits) >= 4) {
                $data['aadhaar_last4'] = substr($digits, -4);
            }
        }

        unset(
            $data['avatar'],
            $data['aadhaar_front'],
            $data['aadhaar_back'],
            $data['pan_card'],
            $data['bank_proof'],
            $data['kiosk_pin'],
            $data['assigned_location_ids'],
            $data['salary_pay_group_id'],
            $data['salary_monthly_gross'],
            $data['salary_basic_salary'],
            $data['salary_monthly_ctc'],
            $data['salary_effective_from']
        );

        return $data;
    }

    protected function syncSalaryStructure(Employee $employee, Request $request, SalaryFormulaService $formula): void
    {
        $payGroupId = $request->input('salary_pay_group_id') ?: $employee->pay_group_id;
        $monthlyGross = (float) ($request->input('salary_monthly_gross') ?? 0);

        $current = $employee->activeSalaryStructure()->first();

        if (! $payGroupId || $monthlyGross <= 0) {
            if ($current && $employee->pay_group_id && (int) $current->pay_group_id !== (int) $employee->pay_group_id) {
                $current->update(['pay_group_id' => $employee->pay_group_id]);
            }

            return;
        }

        $basicSalary = (float) ($request->input('salary_basic_salary') ?? round($monthlyGross * 0.5, 2));
        $monthlyCtc = (float) ($request->input('salary_monthly_ctc') ?? $monthlyGross);
        $effectiveFrom = $request->input('salary_effective_from') ?: ($employee->date_of_joining?->format('Y-m-d') ?? now()->toDateString());

        if ($current
            && (int) $current->pay_group_id === (int) $payGroupId
            && (float) $current->monthly_gross === $monthlyGross
            && (float) $current->basic_salary === $basicSalary
            && (float) $current->monthly_ctc === $monthlyCtc) {
            return;
        }

        SalaryStructure::where('employee_id', $employee->id)->where('is_active', true)->update(['is_active' => false]);

        $structure = SalaryStructure::create([
            'employee_id' => $employee->id,
            'pay_group_id' => $payGroupId,
            'effective_from' => $effectiveFrom,
            'monthly_ctc' => $monthlyCtc,
            'monthly_gross' => $monthlyGross,
            'basic_salary' => $basicSalary,
            'is_active' => true,
        ]);

        $vars = [
            'BASIC' => $basicSalary,
            'GROSS' => $monthlyGross,
            'CTC' => $monthlyCtc,
        ];

        $components = SalaryComponent::where('is_active', true)->where('type', 'earning')->orderBy('sort_order')->get();
        $allocated = 0.0;
        $specComp = null;

        foreach ($components as $comp) {
            if ($comp->code === 'BASIC') {
                $amt = $basicSalary;
            } elseif ($comp->code === 'SPEC') {
                $specComp = $comp;

                continue;
            } else {
                $amt = match ($comp->calc_type) {
                    'percent_of_basic' => round($basicSalary * ((float) $comp->formula_or_value / 100), 2),
                    'percent_of_gross' => round($monthlyGross * ((float) $comp->formula_or_value / 100), 2),
                    'formula' => $formula->evaluate($comp->formula_or_value, $vars),
                    default => (float) $comp->formula_or_value,
                };
            }
            $allocated += $amt;
            SalaryStructureItem::create([
                'salary_structure_id' => $structure->id,
                'salary_component_id' => $comp->id,
                'amount' => $amt,
            ]);
        }

        if ($specComp) {
            SalaryStructureItem::create([
                'salary_structure_id' => $structure->id,
                'salary_component_id' => $specComp->id,
                'amount' => max(0, round($monthlyGross - $allocated, 2)),
            ]);
        }
    }
}
