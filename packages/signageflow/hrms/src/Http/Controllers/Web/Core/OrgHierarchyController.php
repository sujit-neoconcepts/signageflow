<?php

namespace SignageFlow\Hrms\Http\Controllers\Web\Core;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use ProtoneMedia\LaravelQueryBuilderInertiaJs\InertiaTable;
use SignageFlow\Hrms\Models\BankAccount;
use SignageFlow\Hrms\Models\Category;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Department;
use SignageFlow\Hrms\Models\Designation;
use SignageFlow\Hrms\Models\ExtraClassification;
use SignageFlow\Hrms\Models\Section;
use SignageFlow\Hrms\Support\IndianStates;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class OrgHierarchyController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:hrmsOrg_list')->only(['index', 'companyMedia']);
        $this->middleware('can:hrmsOrg_create')->only(['store']);
        $this->middleware('can:hrmsOrg_edit')->only(['update']);
        $this->middleware('can:hrmsOrg_delete')->only(['destroy']);
    }

    public function index(Request $request)
    {
        $tab = $request->input('tab', 'department');
        $modelClass = $this->resolveModel($tab);
        $tableName = (new $modelClass)->getTable();
        $perPage = (int) ($request->query('perPage') ?? 10);

        $query = $modelClass::query()->select(["{$tableName}.*"]);

        if ($tab === 'company') {
            $query->leftJoin('hrms_companies as parent_co', 'hrms_companies.parent_company_id', '=', 'parent_co.id')
                ->leftJoin('hrms_bank_accounts as bank_acc', 'hrms_companies.salary_bank_account_id', '=', 'bank_acc.id')
                ->addSelect([
                    'parent_co.name as parent_name',
                    'bank_acc.account_name as bank_account_name',
                    'bank_acc.bank_name as bank_name',
                ]);
        } elseif ($tab === 'department') {
            $query->leftJoin('hrms_companies', 'hrms_departments.company_id', '=', 'hrms_companies.id')
                ->addSelect('hrms_companies.name as parent_name');
        } elseif ($tab === 'section') {
            $query->leftJoin('hrms_departments', 'hrms_sections.department_id', '=', 'hrms_departments.id')
                ->addSelect('hrms_departments.name as parent_name');
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) use ($tableName) {
            $query->where(function ($query) use ($value, $tableName) {
                Collection::wrap($value)->each(function ($value) use ($query, $tableName) {
                    $query->orWhere("{$tableName}.code", 'LIKE', "%{$value}%")
                        ->orWhere("{$tableName}.name", 'LIKE', "%{$value}%");
                });
            });
        });

        $allowedSorts = ['code', 'name', 'is_active'];
        if ($tab === 'designation') {
            $allowedSorts[] = 'level';
        } elseif ($tab === 'company') {
            $allowedSorts[] = AllowedSort::field('parent_name', 'parent_co.name');
            $allowedSorts[] = 'company_type';
            $allowedSorts[] = 'state_name';
        } elseif ($tab === 'department') {
            $allowedSorts[] = AllowedSort::field('parent_name', 'hrms_companies.name');
        } elseif ($tab === 'section') {
            $allowedSorts[] = AllowedSort::field('parent_name', 'hrms_departments.name');
        }

        $records = QueryBuilder::for($query)
            ->defaultSort("{$tableName}.name")
            ->allowedSorts($allowedSorts)
            ->allowedFilters(['code', 'name', $globalSearch])
            ->paginate($perPage)
            ->withQueryString();

        if ($tab === 'company') {
            $disk = config('hrms.storage_disk', 'local');
            $records->getCollection()->transform(function (Company $company) use ($disk) {
                $company->setAttribute('logo_url', ($company->logo_path && Storage::disk($disk)->exists($company->logo_path))
                    ? route('hrms.org.company.media', ['company' => $company->id, 'type' => 'logo'])
                    : null);
                $company->setAttribute('signature_url', ($company->signature_path && Storage::disk($disk)->exists($company->signature_path))
                    ? route('hrms.org.company.media', ['company' => $company->id, 'type' => 'signature'])
                    : null);
                $company->setAttribute('missing_payroll_fields', $company->missingPayrollFields());

                return $company;
            });
        }

        return Inertia::render('Hrms/Core/OrgHierarchy', [
            'tab' => $tab,
            'records' => $records,
            'companies' => Company::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'is_employer', 'company_type']),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'bankAccounts' => BankAccount::where('is_active', true)->orderBy('account_name')->get(['id', 'code', 'account_name', 'bank_name', 'account_number']),
            'indianStates' => IndianStates::options(),
            'resourceNeo' => [
                'resourceName' => 'hrms.org',
                'resourceTitle' => 'Organization Hierarchy',
                'actions' => ['c', 'r', 'u', 'd'],
            ],
        ])->table(function (InertiaTable $table) use ($tab) {
            $table->withGlobalSearch()
                ->column('code', 'Code', searchable: true, sortable: true)
                ->column('name', 'Name', searchable: true, sortable: true);

            if ($tab === 'company') {
                $table->column('company_type', 'Type', searchable: false, sortable: true)
                    ->column('parent_name', 'Parent', searchable: false, sortable: true)
                    ->column('state_name', 'State', searchable: false, sortable: true)
                    ->column('gstin', 'GSTIN', searchable: false, sortable: false)
                    ->column('missing_payroll_fields', 'Payroll Ready', searchable: false, sortable: false);
            } elseif ($tab === 'department') {
                $table->column('parent_name', 'Company', searchable: false, sortable: true);
            } elseif ($tab === 'section') {
                $table->column('parent_name', 'Department', searchable: false, sortable: true);
            } elseif ($tab === 'designation') {
                $table->column('level', 'Level', searchable: false, sortable: true);
            }

            $table->column('is_active', 'Status', searchable: false, sortable: true)
                ->column(label: 'Actions')
                ->perPageOptions([10, 15, 30, 50, 100]);
        });
    }

    public function store(Request $request, string $type)
    {
        $modelClass = $this->resolveModel($type);
        $data = $this->validatePayload($request, $type);
        if ($type === 'company') {
            $data = $this->handleCompanyFiles($request, $data);
        }
        $record = $modelClass::create($data);

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'added', 'module' => 'hrms_org_'.$type, 'data_key' => $record->name]);
        }

        return back()->with(['message' => ucfirst(str_replace('_', ' ', $type)).' created successfully.', 'msg_type' => 'success']);
    }

    public function update(Request $request, string $type, int $id)
    {
        $modelClass = $this->resolveModel($type);
        $record = $modelClass::findOrFail($id);
        $data = $this->validatePayload($request, $type, $id);
        if ($type === 'company') {
            $data = $this->handleCompanyFiles($request, $data, $record);
        }
        $record->update($data);

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'updated', 'module' => 'hrms_org_'.$type, 'data_key' => $record->name]);
        }

        return back()->with(['message' => ucfirst(str_replace('_', ' ', $type)).' updated successfully.', 'msg_type' => 'success']);
    }

    public function destroy(string $type, int $id)
    {
        $modelClass = $this->resolveModel($type);
        $record = $modelClass::findOrFail($id);
        $name = $record->name;
        if ($type === 'company') {
            $disk = config('hrms.storage_disk', 'local');
            foreach (['logo_path', 'signature_path'] as $col) {
                if ($record->{$col} && Storage::disk($disk)->exists($record->{$col})) {
                    Storage::disk($disk)->delete($record->{$col});
                }
            }
        }
        $record->delete();

        if (class_exists(\ActivityLog::class) && Auth::check()) {
            \ActivityLog::add(['action' => 'deleted', 'module' => 'hrms_org_'.$type, 'data_key' => $name]);
        }

        return back()->with(['message' => ucfirst(str_replace('_', ' ', $type)).' deleted.', 'msg_type' => 'success']);
    }

    public function companyMedia(Company $company, string $type)
    {
        $disk = config('hrms.storage_disk', 'local');
        $path = $type === 'logo' ? $company->logo_path : $company->signature_path;
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            abort(404);
        }

        return Storage::disk($disk)->response($path);
    }

    protected function resolveModel(string $type): string
    {
        return match ($type) {
            'company' => Company::class,
            'department' => Department::class,
            'section' => Section::class,
            'designation' => Designation::class,
            'category' => Category::class,
            'extra_classification' => ExtraClassification::class,
            default => abort(404, 'Unknown organization entity type.'),
        };
    }

    protected function validatePayload(Request $request, string $type, ?int $ignoreId = null): array
    {
        $table = (new ($this->resolveModel($type)))->getTable();

        if ($type === 'company') {
            $request->merge([
                'code' => strtoupper(trim((string) $request->input('code'))),
                'gstin' => $request->filled('gstin') ? strtoupper(trim((string) $request->input('gstin'))) : null,
                'pan' => $request->filled('pan') ? strtoupper(trim((string) $request->input('pan'))) : null,
                'tan' => $request->filled('tan') ? strtoupper(trim((string) $request->input('tan'))) : null,
                'cin' => $request->filled('cin') ? strtoupper(trim((string) $request->input('cin'))) : null,
            ]);
        }

        $uniqueRule = 'required|string|max:30|unique:'.$table.',code'.($ignoreId ? ','.$ignoreId : '');

        $rules = [
            'code' => $uniqueRule,
            'name' => 'required|string|max:255',
            'is_active' => 'boolean',
        ];

        if ($type === 'company') {
            $gstCodes = IndianStates::gstCodes();
            $rules += [
                'legal_name' => 'required|string|max:255',
                'company_type' => 'required|in:group_holding,private_limited,proprietorship,partnership_llp',
                'parent_company_id' => array_filter([
                    'nullable',
                    'integer',
                    'exists:hrms_companies,id',
                    $ignoreId ? Rule::notIn([$ignoreId]) : null,
                ]),
                'is_employer' => 'boolean',
                'logo' => 'nullable|image|max:2048',
                'address' => 'required|string|max:1000',
                'city' => 'required|string|max:120',
                'state_code' => ['required', 'string', Rule::in($gstCodes)],
                'pin_code' => ['required', 'digits:6'],
                'phone_email' => 'nullable|string|max:180',
                'gstin' => [
                    'nullable',
                    'string',
                    'size:15',
                    'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',
                    function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                        if ($value && $request->filled('state_code')) {
                            $stateGst = str_pad((string) $request->input('state_code'), 2, '0', STR_PAD_LEFT);
                            if (substr((string) $value, 0, 2) !== $stateGst) {
                                $fail("GSTIN state prefix must match selected State ({$stateGst}).");
                            }
                        }
                    },
                ],
                'pan' => ['nullable', 'string', 'size:10', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
                'tan' => ['nullable', 'string', 'size:10', 'regex:/^[A-Z]{4}[0-9]{5}[A-Z]$/'],
                'cin' => 'nullable|string|max:21',
                'pf_establishment_code' => 'nullable|string|max:60',
                'esi_employer_code' => 'nullable|string|max:60',
                'pt_reg_no' => 'nullable|string|max:60',
                'lwf_no' => 'nullable|string|max:60',
                'authorised_signatory_name' => 'nullable|string|max:120',
                'signatory_designation' => 'nullable|string|max:80',
                'signature' => 'nullable|image|max:2048',
                'salary_bank_account_id' => 'nullable|integer|exists:hrms_bank_accounts,id',
            ];
        } elseif ($type === 'department') {
            $rules['company_id'] = 'nullable|exists:hrms_companies,id';
        } elseif ($type === 'section') {
            $rules['department_id'] = 'nullable|exists:hrms_departments,id';
        } elseif ($type === 'designation') {
            $rules['level'] = 'nullable|integer|min:1|max:50';
        }

        $validated = $request->validate($rules);

        if ($type === 'company') {
            $stateMeta = IndianStates::findByGstCode($validated['state_code'] ?? null);
            $validated['state_name'] = $stateMeta ? "{$stateMeta['name']} ({$stateMeta['gst_code']})" : null;
        }

        return $validated;
    }

    protected function handleCompanyFiles(Request $request, array $data, ?Company $existing = null): array
    {
        $disk = config('hrms.storage_disk', 'local');

        if ($request->hasFile('logo')) {
            if ($existing?->logo_path && Storage::disk($disk)->exists($existing->logo_path)) {
                Storage::disk($disk)->delete($existing->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('hrms/company-logos', $disk);
        }

        if ($request->hasFile('signature')) {
            if ($existing?->signature_path && Storage::disk($disk)->exists($existing->signature_path)) {
                Storage::disk($disk)->delete($existing->signature_path);
            }
            $data['signature_path'] = $request->file('signature')->store('hrms/company-signatures', $disk);
        }

        unset($data['logo'], $data['signature']);

        return $data;
    }
}
