<?php

namespace SignageFlow\Hrms\Http\Controllers\Web\Attendance;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use SignageFlow\Hrms\Models\AttendanceDay;
use SignageFlow\Hrms\Models\AttendancePunch;
use SignageFlow\Hrms\Models\AttendanceRequest;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Department;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Models\WorkLocation;
use SignageFlow\Hrms\Services\AttendanceCalculationService;

class AttendanceReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:hrmsAttendanceReport_list')->only(['index']);
        $this->middleware('can:hrmsAttendanceReport_export')->only(['export']);
    }

    public function index(Request $request)
    {
        $reportType = $request->input('report', 'daily_attendance');
        $month = $request->integer('month', now()->month);
        $year = $request->integer('year', now()->year);

        if (in_array($reportType, ['monthly_attendance', 'consolidated_monthly', 'monthly_ot'], true) && $request->filled('month')) {
            $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
            $from = $monthStart->toDateString();
            $to = $monthStart->copy()->endOfMonth()->toDateString();
        } else {
            $from = Carbon::parse($request->input('from_date', now()->startOfMonth()->toDateString()))->toDateString();
            $to = Carbon::parse($request->input('to_date', now()->toDateString()))->toDateString();
        }

        $orgFilters = $request->only(['company_id', 'department_id', 'section_id', 'designation_id', 'category_id', 'extra_classification_id']);

        $data = $this->buildReportData($reportType, $from, $to, $orgFilters, $request->input('employee_id'), false);

        return Inertia::render('Hrms/Attendance/Reports', [
            'reportType' => $reportType,
            'fromDate' => $from,
            'toDate' => $to,
            'month' => $month,
            'year' => $year,
            'filters' => $orgFilters,
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'companies' => Company::where('is_active', true)->where('is_employer', true)->orderBy('name')->get(['id', 'name']),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name', 'company_id']),
            'employees' => Employee::active()->orderBy('full_name')->get(['id', 'emp_code', 'full_name']),
        ]);
    }

    public function export(Request $request)
    {
        $reportType = $request->input('report', 'daily_attendance');
        $month = $request->integer('month', now()->month);
        $year = $request->integer('year', now()->year);

        if (in_array($reportType, ['monthly_attendance', 'consolidated_monthly', 'monthly_ot'], true) && $request->filled('month')) {
            $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
            $from = $monthStart->toDateString();
            $to = $monthStart->copy()->endOfMonth()->toDateString();
        } else {
            $from = Carbon::parse($request->input('from_date', now()->startOfMonth()->toDateString()))->toDateString();
            $to = Carbon::parse($request->input('to_date', now()->toDateString()))->toDateString();
        }

        $orgFilters = $request->only(['company_id', 'department_id', 'section_id', 'designation_id', 'category_id', 'extra_classification_id']);

        $data = $this->buildReportData($reportType, $from, $to, $orgFilters, $request->input('employee_id'), true);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($data['columns'], null, 'A1');

        $mapColIdx = array_search('Map', $data['columns'], true);
        $mapColLetter = $mapColIdx !== false ? Coordinate::stringFromColumnIndex($mapColIdx + 1) : null;

        $rowNum = 2;
        foreach ($data['rows'] as $row) {
            $values = array_values($row);
            $sheet->fromArray($values, null, 'A'.$rowNum);
            if ($mapColLetter !== null && isset($values[$mapColIdx]) && is_string($values[$mapColIdx]) && str_starts_with($values[$mapColIdx], 'http')) {
                $url = $values[$mapColIdx];
                $sheet->setCellValue($mapColLetter.$rowNum, 'Open Google Map');
                $sheet->getCell($mapColLetter.$rowNum)->getHyperlink()->setUrl($url);
            }
            $rowNum++;
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, "hrms-{$reportType}-{$from}-to-{$to}.xlsx");
    }

    protected function buildReportData(string $reportType, string $from, string $to, array $orgFilters, $employeeId = null, bool $forExport = false): array
    {
        $empIds = Employee::active()
            ->filterByOrg($orgFilters)
            ->when($employeeId, fn ($q) => $q->where('id', $employeeId))
            ->pluck('id');

        if ($reportType === 'clocking_data' || $reportType === 'mobile_daily' || $reportType === 'mobile_reports') {
            $punches = AttendancePunch::with(['employee:id,emp_code,full_name,department_id', 'workLocation:id,name'])
                ->whereIn('employee_id', $empIds)
                ->whereBetween('punch_date', [$from, $to])
                ->when(in_array($reportType, ['mobile_daily', 'mobile_reports'], true), fn ($q) => $q->where('channel', 'mobile'))
                ->latest('punched_at')
                ->take(500)
                ->get();

            return [
                'columns' => ['Date', 'Time', 'Emp Code', 'Employee', 'Channel', 'Direction', 'Location', 'Lat, Lng', 'Map', 'Distance', 'Geofence Status', 'Selfie'],
                'rows' => $punches->map(function ($p) use ($forExport) {
                    return array_merge([
                        $p->punch_date->format('Y-m-d'),
                        $p->punched_at->format('H:i:s'),
                        $p->employee?->emp_code,
                        $p->employee?->full_name,
                        $p->channel,
                        $p->direction,
                        $p->workLocation?->name ?? '-',
                    ], $this->formatGeoSelfieCells($p, $p, $forExport));
                })->all(),
            ];
        }

        if ($reportType === 'regularization') {
            $reqs = AttendanceRequest::with(['employee:id,emp_code,full_name'])
                ->whereIn('employee_id', $empIds)
                ->whereBetween('attendance_date', [$from, $to])
                ->latest()
                ->get();

            return [
                'columns' => ['Date', 'Emp Code', 'Employee', 'Type', 'Reason', 'Status'],
                'rows' => $reqs->map(fn ($r) => [
                    $r->attendance_date->format('Y-m-d'),
                    $r->employee?->emp_code,
                    $r->employee?->full_name,
                    $r->request_type,
                    $r->reason,
                    $r->approval_status,
                ])->all(),
            ];
        }

        if ($reportType === 'work_location' || $reportType === 'assigned_work_location') {
            $locs = WorkLocation::withCount('employees')->get();

            return [
                'columns' => ['Code', 'Name', 'Geofence Mode', 'Radius (m)', 'Assigned Staff'],
                'rows' => $locs->map(fn ($l) => [$l->code, $l->name, $l->geofence_mode, $l->radius_meters, $l->employees_count])->all(),
            ];
        }

        if (in_array($reportType, ['monthly_attendance', 'consolidated_monthly', 'department_attendance', 'working_hours_summary', 'monthly_ot'], true)) {
            $days = AttendanceDay::with(['employee.company', 'employee.department'])
                ->whereIn('employee_id', $empIds)
                ->whereBetween('attendance_date', [$from, $to])
                ->get()
                ->groupBy('employee_id');

            return [
                'columns' => ['Emp Code', 'Employee', 'Company', 'Department', 'Present', 'Absent', 'Half Day', 'Leave', 'Late Days', 'Worked (HH:MM)', 'Computed OT (HH:MM)', 'Approved OT (HH:MM)'],
                'rows' => $days->map(function ($group) {
                    $emp = $group->first()->employee;

                    return [
                        $emp?->emp_code,
                        $emp?->full_name,
                        $emp?->company?->name ?? '-',
                        $emp?->department?->name ?? '-',
                        $group->whereIn('status', ['present', 'fwa'])->count(),
                        $group->where('status', 'absent')->count(),
                        $group->where('status', 'half_day')->count(),
                        $group->where('status', 'on_leave')->count(),
                        $group->where('is_late', true)->count(),
                        AttendanceCalculationService::formatMinutes((int) $group->sum('worked_minutes')),
                        AttendanceCalculationService::formatMinutes((int) $group->sum('overtime_minutes')),
                        AttendanceCalculationService::formatMinutes((int) $group->sum('approved_overtime_minutes')),
                    ];
                })->values()->all(),
            ];
        }

        // Default: daily_attendance, muster, individual, day_wise_ot, break_reports, attendance_problem
        $days = AttendanceDay::with(['employee.company', 'employee.department', 'shift'])
            ->whereIn('employee_id', $empIds)
            ->whereBetween('attendance_date', [$from, $to])
            ->when($reportType === 'day_wise_ot', fn ($q) => $q->where('overtime_minutes', '>', 0))
            ->when($reportType === 'attendance_problem', fn ($q) => $q->where(fn ($sub) => $sub->where('is_late', true)->orWhere('is_early_out', true)->orWhere('is_geofence_flagged', true)->orWhere('status', 'absent')))
            ->orderByDesc('attendance_date')
            ->take(500)
            ->get();

        $punchesByEmpDate = AttendancePunch::with(['employee:id,emp_code,full_name', 'workLocation:id,name'])
            ->whereIn('employee_id', $days->pluck('employee_id')->unique())
            ->whereBetween('punch_date', [$from, $to])
            ->where('status', '!=', 'rejected')
            ->orderBy('punched_at')
            ->get()
            ->groupBy(fn (AttendancePunch $p) => $p->employee_id.'|'.$p->punch_date?->toDateString());

        return [
            'columns' => ['Date', 'Emp Code', 'Employee', 'Company', 'Department', 'Shift', 'Status', 'In', 'Out', 'Worked (HH:MM)', 'Break (HH:MM)', 'Late (HH:MM)', 'Early (HH:MM)', 'OT (HH:MM)', 'Lat, Lng', 'Map', 'Distance', 'Geofence Status', 'Selfie'],
            'rows' => $days->map(function ($d) use ($punchesByEmpDate, $forExport) {
                $empPunches = $punchesByEmpDate->get($d->employee_id.'|'.$d->attendance_date?->toDateString(), collect());
                $geoPunch = $empPunches->last(fn (AttendancePunch $p) => $p->latitude !== null && $p->longitude !== null)
                    ?? $empPunches->last();
                $selfiePunch = $empPunches->last(fn (AttendancePunch $p) => ! empty($p->selfie_path));

                return array_merge([
                    $d->attendance_date->format('Y-m-d'),
                    $d->employee?->emp_code,
                    $d->employee?->full_name,
                    $d->employee?->company?->name ?? '-',
                    $d->employee?->department?->name ?? '-',
                    $d->shift?->code ?? '-',
                    $d->status,
                    $d->first_in_at?->format('H:i') ?? '-',
                    $d->last_out_at?->format('H:i') ?? '-',
                    AttendanceCalculationService::formatMinutes($d->worked_minutes),
                    AttendanceCalculationService::formatMinutes($d->break_minutes),
                    AttendanceCalculationService::formatMinutes($d->late_minutes),
                    AttendanceCalculationService::formatMinutes($d->early_out_minutes),
                    AttendanceCalculationService::formatMinutes($d->overtime_minutes),
                ], $this->formatGeoSelfieCells($geoPunch, $selfiePunch, $forExport));
            })->all(),
        ];
    }

    protected function formatGeoSelfieCells(?AttendancePunch $geoPunch, ?AttendancePunch $selfiePunch, bool $forExport): array
    {
        $hasCoords = $geoPunch && $geoPunch->latitude !== null && $geoPunch->longitude !== null;
        $lat = $hasCoords ? (string) $geoPunch->latitude : null;
        $lng = $hasCoords ? (string) $geoPunch->longitude : null;
        $latLng = $hasCoords ? "{$lat}, {$lng}" : '-';
        $mapsUrl = $hasCoords ? "https://maps.google.com/?q={$lat},{$lng}" : null;
        $distance = ($geoPunch && $geoPunch->distance_meters !== null) ? "{$geoPunch->distance_meters}m" : '-';
        $geoStatus = ! $hasCoords
            ? 'No GPS'
            : ($geoPunch->is_out_of_geofence ? 'Outside Geofence' : 'Inside Geofence');
        $selfieUrl = ($selfiePunch && $selfiePunch->selfie_path)
            ? route('hrms.attendance.punches.selfie', $selfiePunch->id)
            : null;

        if ($forExport) {
            return [
                $latLng,
                $mapsUrl ?? '-',
                $distance,
                $geoStatus,
                $selfieUrl ? 'Yes' : '-',
            ];
        }

        return [
            $latLng,
            $mapsUrl ? ['type' => 'link', 'url' => $mapsUrl, 'label' => 'Open Google Map'] : '-',
            $distance,
            [
                'type' => 'badge',
                'label' => $geoStatus,
                'variant' => $geoStatus === 'Inside Geofence'
                    ? 'success'
                    : ($geoStatus === 'Outside Geofence' ? 'danger' : 'neutral'),
            ],
            [
                'type' => 'selfie',
                'url' => $selfieUrl,
                'title' => $selfiePunch
                    ? trim(($selfiePunch->employee?->full_name ?? '').' ('.($selfiePunch->employee?->emp_code ?? '').') - '.strtoupper((string) $selfiePunch->direction).' @ '.$selfiePunch->punched_at?->format('H:i:s'))
                    : 'Attendance Selfie',
                'meta' => $selfiePunch
                    ? (($selfiePunch->workLocation?->name ?? '-').' • '.$geoStatus)
                    : '',
            ],
        ];
    }
}
