<?php

namespace SignageFlow\Hrms\Http\Controllers\Web\Attendance;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use SignageFlow\Hrms\Models\AttendanceDay;
use SignageFlow\Hrms\Models\AttendancePunch;
use SignageFlow\Hrms\Models\AttendanceRequest;
use SignageFlow\Hrms\Models\Category;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Department;
use SignageFlow\Hrms\Models\Designation;
use SignageFlow\Hrms\Models\Employee;
use SignageFlow\Hrms\Models\ExtraClassification;
use SignageFlow\Hrms\Models\Section;
use SignageFlow\Hrms\Models\Shift;
use SignageFlow\Hrms\Services\AttendanceCalculationService;

class AttendanceDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:hrmsDashboard_view')->except(['selfie']);
    }

    public function index(Request $request)
    {
        return Inertia::render('Hrms/Attendance/Dashboard', $this->buildDashboardData($request));
    }

    public function buildDashboardData(Request $request): array
    {
        $date = Carbon::parse($request->input('date', now()->toDateString()))->toDateString();
        $orgFilters = $request->only(['company_id', 'department_id', 'section_id', 'designation_id', 'category_id', 'extra_classification_id']);

        $activeEmployees = Employee::active()->filterByOrg($orgFilters)->with(['department:id,name', 'designation:id,name', 'defaultShift:id,code,name,start_time,end_time'])->get();
        $empIds = $activeEmployees->pluck('id');
        $headcount = $activeEmployees->count();

        $days = AttendanceDay::whereIn('employee_id', $empIds)->whereDate('attendance_date', $date)->get()->keyBy('employee_id');

        $presentCount = $days->whereIn('status', ['present', 'half_day', 'fwa'])->count();
        $absentCount = max(0, $headcount - $presentCount - $days->whereIn('status', ['on_leave', 'holiday', 'week_off'])->count());
        $onLeaveCount = $days->where('status', 'on_leave')->count();
        $lateCount = $days->where('is_late', true)->count();
        $earlyOutCount = $days->where('is_early_out', true)->count();
        $onTimeCount = max(0, $presentCount - $lateCount);
        $pendingApprovals = AttendanceRequest::whereIn('employee_id', $empIds)->whereIn('approval_status', ['pending_l1', 'pending_l2'])->count();

        // Absent today roster
        $absentRoster = $activeEmployees->filter(function (Employee $emp) use ($days) {
            $d = $days->get($emp->id);

            return ! $d || $d->status === 'absent';
        })->map(fn (Employee $emp) => [
            'id' => $emp->id,
            'emp_code' => $emp->emp_code,
            'full_name' => $emp->full_name,
            'department' => $emp->department?->name,
            'designation' => $emp->designation?->name,
        ])->values();

        // Daily Shifts Stacked Bar Chart
        $shifts = Shift::where('is_active', true)->orderBy('code')->get();
        $shiftChart = $shifts->map(function (Shift $shift) use ($activeEmployees, $days) {
            $shiftEmpIds = $activeEmployees->where('default_shift_id', $shift->id)->pluck('id');
            $shiftDays = $days->only($shiftEmpIds->all());

            return [
                'shift_id' => $shift->id,
                'shift_code' => $shift->code,
                'label' => $shift->code.': '.substr($shift->start_time, 0, 5).'-'.substr($shift->end_time, 0, 5),
                'present' => $shiftDays->whereIn('status', ['present', 'half_day', 'fwa'])->count(),
                'absent' => max(0, $shiftEmpIds->count() - $shiftDays->whereIn('status', ['present', 'half_day', 'fwa', 'on_leave', 'holiday', 'week_off'])->count()),
                'late' => $shiftDays->where('is_late', true)->count(),
                'early_out' => $shiftDays->where('is_early_out', true)->count(),
            ];
        })->values();

        // Rolling 30-day Late Comers with trend arrows
        $now30Start = Carbon::parse($date)->subDays(29)->toDateString();
        $prev30Start = Carbon::parse($date)->subDays(59)->toDateString();
        $prev30End = Carbon::parse($date)->subDays(30)->toDateString();

        $lateRecent = AttendanceDay::whereIn('employee_id', $empIds)
            ->whereBetween('attendance_date', [$now30Start, $date])
            ->where('is_late', true)
            ->selectRaw('employee_id, COUNT(*) as late_count')
            ->groupBy('employee_id')
            ->orderByDesc('late_count')
            ->take(10)
            ->get();

        $latePrevMap = AttendanceDay::whereIn('employee_id', $lateRecent->pluck('employee_id'))
            ->whereBetween('attendance_date', [$prev30Start, $prev30End])
            ->where('is_late', true)
            ->selectRaw('employee_id, COUNT(*) as late_count')
            ->groupBy('employee_id')
            ->pluck('late_count', 'employee_id');

        $empMap = $activeEmployees->keyBy('id');
        $lateComers = $lateRecent->map(function ($row) use ($empMap, $latePrevMap) {
            $prev = (int) ($latePrevMap[$row->employee_id] ?? 0);
            $emp = $empMap->get($row->employee_id);

            return [
                'emp_code' => $emp?->emp_code,
                'full_name' => $emp?->full_name,
                'department' => $emp?->department?->name,
                'count_30d' => (int) $row->late_count,
                'prev_30d' => $prev,
                'trend' => $row->late_count > $prev ? 'up' : ($row->late_count < $prev ? 'down' : 'flat'),
            ];
        })->values();

        $genderBreakdown = [
            'male' => $activeEmployees->where('gender', 'male')->count(),
            'female' => $activeEmployees->where('gender', 'female')->count(),
            'other' => $activeEmployees->whereNotIn('gender', ['male', 'female'])->count(),
        ];

        $formatRosterRow = function (Employee $emp) use ($days) {
            $d = $days->get($emp->id);
            $status = $d?->status ?? 'absent';
            $isLate = (bool) ($d?->is_late ?? false);
            $isEarlyOut = (bool) ($d?->is_early_out ?? false);

            $displayStatus = match (true) {
                $status === 'absent' => 'Absent',
                $status === 'on_leave' => $d?->leave_code ?: 'On Leave',
                $status === 'holiday' => 'Holiday',
                $status === 'week_off' => 'Week Off',
                $isLate => 'Late',
                $isEarlyOut => 'Early Out',
                $status === 'half_day' => 'Half Day',
                $status === 'fwa' => 'FWA',
                default => 'On Time',
            };

            return [
                'id' => $emp->id,
                'emp_code' => $emp->emp_code,
                'full_name' => $emp->full_name,
                'department' => $emp->department?->name,
                'designation' => $emp->designation?->name,
                'shift_code' => $emp->defaultShift?->code,
                'shift_label' => $emp->defaultShift
                    ? $emp->defaultShift->code.': '.substr($emp->defaultShift->start_time, 0, 5).'-'.substr($emp->defaultShift->end_time, 0, 5)
                    : null,
                'status' => $status,
                'display_status' => $displayStatus,
                'is_late' => $isLate,
                'is_early_out' => $isEarlyOut,
                'in_time' => $d?->first_in_at?->format('H:i'),
                'out_time' => $d?->last_out_at?->format('H:i'),
                'worked_hm' => AttendanceCalculationService::formatMinutes($d?->worked_minutes),
                'leave_code' => $d?->leave_code,
            ];
        };

        $allRoster = $activeEmployees->map($formatRosterRow)->values();

        $statusRosters = [
            'all' => $allRoster,
            'present' => $allRoster->filter(fn (array $row) => in_array($row['status'], ['present', 'half_day', 'fwa'], true))->values(),
            'absent' => $allRoster->filter(fn (array $row) => $row['status'] === 'absent')->values(),
            'on_leave' => $allRoster->filter(fn (array $row) => $row['status'] === 'on_leave')->values(),
        ];

        $geoPunches = AttendancePunch::with(['employee:id,emp_code,full_name,department_id', 'employee.department:id,name', 'workLocation:id,name'])
            ->whereIn('employee_id', $empIds)
            ->whereDate('punch_date', $date)
            ->where('status', '!=', 'rejected')
            ->latest('punched_at')
            ->get()
            ->map(function (AttendancePunch $p) {
                $hasCoords = $p->latitude !== null && $p->longitude !== null;
                $lat = $hasCoords ? (string) $p->latitude : null;
                $lng = $hasCoords ? (string) $p->longitude : null;
                $geoStatus = ! $hasCoords
                    ? 'No GPS'
                    : ($p->is_out_of_geofence ? 'Outside Geofence' : 'Inside Geofence');

                return [
                    'id' => $p->id,
                    'employee_id' => $p->employee_id,
                    'emp_code' => $p->employee?->emp_code,
                    'full_name' => $p->employee?->full_name,
                    'department' => $p->employee?->department?->name,
                    'work_location' => $p->workLocation?->name ?? '-',
                    'channel' => $p->channel,
                    'direction' => $p->direction,
                    'punched_at' => $p->punched_at?->format('H:i:s'),
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'google_maps_url' => $hasCoords ? "https://maps.google.com/?q={$lat},{$lng}" : null,
                    'distance_meters' => $p->distance_meters,
                    'geofence_status' => $geoStatus,
                    'is_out_of_geofence' => (bool) $p->is_out_of_geofence,
                    'selfie_url' => $p->selfie_path ? route('hrms.attendance.punches.selfie', $p->id) : null,
                ];
            })->values();

        return [
            'date' => $date,
            'filters' => $orgFilters,
            'kpis' => [
                'headcount' => $headcount,
                'present' => $presentCount,
                'attendance_rate' => $headcount > 0 ? round(($presentCount / $headcount) * 100, 1) : 0,
                'on_time' => $onTimeCount,
                'absent' => $absentCount,
                'on_leave' => $onLeaveCount,
                'late' => $lateCount,
                'early_out' => $earlyOutCount,
                'pending_approvals' => $pendingApprovals,
            ],
            'absentRoster' => $absentRoster,
            'statusRosters' => $statusRosters,
            'geoPunches' => $geoPunches,
            'shiftChart' => $shiftChart,
            'lateComers' => $lateComers,
            'genderBreakdown' => $genderBreakdown,
            'orgOptions' => [
                'companies' => Company::where('is_active', true)->where('is_employer', true)->orderBy('name')->get(['id', 'name']),
                'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name', 'company_id']),
                'sections' => Section::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'designations' => Designation::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'extraClassifications' => ExtraClassification::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            ],
        ];
    }

    public function exportDaily(Request $request)
    {
        $date = Carbon::parse($request->input('date', now()->toDateString()))->toDateString();
        $orgFilters = $request->only(['company_id', 'department_id', 'section_id', 'designation_id', 'category_id', 'extra_classification_id']);

        $employees = Employee::active()->filterByOrg($orgFilters)->with(['company', 'department', 'designation'])->orderBy('emp_code')->get();
        $empIds = $employees->pluck('id');
        $days = AttendanceDay::whereIn('employee_id', $empIds)->whereDate('attendance_date', $date)->get()->keyBy('employee_id');
        $punchesByEmp = AttendancePunch::whereIn('employee_id', $empIds)
            ->whereDate('punch_date', $date)
            ->where('status', '!=', 'rejected')
            ->orderBy('punched_at')
            ->get()
            ->groupBy('employee_id');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            'Date', 'Emp Code', 'Name', 'Company', 'Department', 'Status',
            'In', 'Out', 'Worked (HH:MM)', 'Late (HH:MM)', 'Early Out (HH:MM)', 'OT (HH:MM)',
            'Latitude', 'Longitude', 'Google Maps Link', 'Geofence Status',
        ], null, 'A1');

        $row = 2;
        foreach ($employees as $emp) {
            $d = $days->get($emp->id);
            $empPunches = $punchesByEmp->get($emp->id, collect());
            $geoPunch = $empPunches->first(fn ($p) => $p->latitude !== null && $p->longitude !== null) ?? $empPunches->first();
            $hasCoords = $geoPunch && $geoPunch->latitude !== null && $geoPunch->longitude !== null;
            $lat = $hasCoords ? (string) $geoPunch->latitude : '';
            $lng = $hasCoords ? (string) $geoPunch->longitude : '';
            $mapsUrl = $hasCoords ? "https://maps.google.com/?q={$lat},{$lng}" : '';
            $geoStatus = ! $hasCoords
                ? 'No GPS'
                : ($empPunches->contains('is_out_of_geofence', true) ? 'Outside Geofence' : 'Inside Geofence');

            $sheet->fromArray([
                $date,
                $emp->emp_code,
                $emp->full_name,
                $emp->company?->name,
                $emp->department?->name,
                $d?->status ?? 'absent',
                $d?->first_in_at?->format('H:i'),
                $d?->last_out_at?->format('H:i'),
                AttendanceCalculationService::formatMinutes($d?->worked_minutes ?? 0),
                AttendanceCalculationService::formatMinutes($d?->late_minutes ?? 0),
                AttendanceCalculationService::formatMinutes($d?->early_out_minutes ?? 0),
                AttendanceCalculationService::formatMinutes($d?->overtime_minutes ?? 0),
                $lat,
                $lng,
                $mapsUrl,
                $geoStatus,
            ], null, 'A'.$row);

            if ($mapsUrl !== '') {
                $sheet->getCell('O'.$row)->getHyperlink()->setUrl($mapsUrl);
            }
            $row++;
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, "attendance-kpi-{$date}.xlsx");
    }

    public function selfie(AttendancePunch $punch)
    {
        abort_unless(
            auth()->user()?->can('hrmsDashboard_view') || auth()->user()?->can('hrmsAttendanceReport_list'),
            403
        );

        $disk = config('hrms.storage_disk', 'local');
        if (! $punch->selfie_path || ! Storage::disk($disk)->exists($punch->selfie_path)) {
            abort(404);
        }

        return Storage::disk($disk)->response($punch->selfie_path);
    }
}
