<?php

namespace SignageFlow\Hrms\Http\Controllers\Web\Core;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use SignageFlow\Hrms\Http\Controllers\Web\Attendance\AttendanceDashboardController;
use SignageFlow\Hrms\Http\Controllers\Web\Leave\LeaveDashboardController;
use SignageFlow\Hrms\Models\Claim;
use SignageFlow\Hrms\Models\Company;
use SignageFlow\Hrms\Models\Loan;
use SignageFlow\Hrms\Models\PayGroup;
use SignageFlow\Hrms\Models\PayRun;

class HrmsDashboardController extends Controller
{
    public function index(
        Request $request,
        AttendanceDashboardController $attendanceDashboard,
        LeaveDashboardController $leaveDashboard
    ) {
        $user = $request->user();

        $allowedTabs = [];
        if ($user?->can('hrmsDashboard_view')) {
            $allowedTabs[] = 'attendance';
        }
        if ($user?->can('hrmsLeave_list')) {
            $allowedTabs[] = 'leave';
        }
        if ($user?->can('hrmsPayroll_list')) {
            $allowedTabs[] = 'payroll';
        }

        abort_if(empty($allowedTabs), 403);

        $requestedTab = (string) $request->input('tab', $allowedTabs[0]);
        $activeTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : $allowedTabs[0];

        $payload = [
            'activeTab' => $activeTab,
            'allowedTabs' => $allowedTabs,
            'attendanceData' => null,
            'leaveData' => null,
            'payrollData' => null,
        ];

        if ($activeTab === 'attendance') {
            $payload['attendanceData'] = $attendanceDashboard->buildDashboardData($request);
        } elseif ($activeTab === 'leave') {
            $payload['leaveData'] = $leaveDashboard->buildDashboardData($request);
        } elseif ($activeTab === 'payroll') {
            $payload['payrollData'] = $this->buildPayrollDashboardData($request);
        }

        return Inertia::render('Hrms/Core/Dashboard', $payload);
    }

    private function buildPayrollDashboardData(Request $request): array
    {
        $year = (int) $request->input('year', now()->year);
        $companyId = $request->input('company_id');
        $payGroupId = $request->input('pay_group_id');

        $payGroupQuery = PayGroup::query()->where('is_active', true)->orderBy('name');
        if ($companyId) {
            $payGroupQuery->where('company_id', $companyId);
        }
        $payGroups = $payGroupQuery->get(['id', 'name', 'company_id', 'pay_frequency']);

        $runQuery = PayRun::query()
            ->with('payGroup:id,name,company_id')
            ->where('period_year', $year);

        if ($payGroupId) {
            $runQuery->where('pay_group_id', $payGroupId);
        } elseif ($companyId) {
            $runQuery->whereHas('payGroup', fn ($q) => $q->where('company_id', $companyId));
        }

        $runs = $runQuery->orderByDesc('period_start')->orderByDesc('id')->get();

        $totalGross = round((float) $runs->sum('total_gross'), 2);
        $totalDeductions = round((float) $runs->sum('total_deductions'), 2);
        $totalNet = round((float) $runs->sum('total_net'), 2);

        $pendingPayRuns = $runs->whereIn('stage', ['pending_l1', 'pending_l2'])->count();
        $publishedPayRuns = $runs->where('stage', 'published')->count();

        $stageBreakdown = [
            'initialized' => $runs->where('stage', 'initialized')->count(),
            'pending' => $pendingPayRuns,
            'approved' => $runs->where('stage', 'approved')->count(),
            'published' => $publishedPayRuns,
        ];

        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
            7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];

        $monthlySeries = collect(range(1, 12))->map(function (int $m) use ($runs, $monthNames) {
            $monthRuns = $runs->where('period_month', $m);

            return [
                'month' => $m,
                'label' => $monthNames[$m],
                'gross' => round((float) $monthRuns->sum('total_gross'), 2),
                'deductions' => round((float) $monthRuns->sum('total_deductions'), 2),
                'net' => round((float) $monthRuns->sum('total_net'), 2),
            ];
        })->values();

        $recentPayRuns = $runs->take(12)->map(fn (PayRun $pr) => [
            'id' => $pr->id,
            'run_code' => $pr->run_code,
            'pay_group_name' => $pr->payGroup?->name ?? '-',
            'pay_frequency' => $pr->pay_frequency,
            'period_start' => $pr->period_start?->format('Y-m-d'),
            'period_end' => $pr->period_end?->format('Y-m-d'),
            'total_gross' => round((float) $pr->total_gross, 2),
            'total_deductions' => round((float) $pr->total_deductions, 2),
            'total_net' => round((float) $pr->total_net, 2),
            'stage' => $pr->stage,
        ])->values();

        $activeLoansQuery = Loan::query()->where('status', 'active');
        $pendingClaimsQuery = Claim::query()->whereIn('approval_status', ['pending_l1', 'pending_l2']);

        if ($companyId) {
            $activeLoansQuery->whereHas('employee', fn ($q) => $q->where('company_id', $companyId));
            $pendingClaimsQuery->whereHas('employee', fn ($q) => $q->where('company_id', $companyId));
        }

        return [
            'year' => $year,
            'filters' => [
                'company_id' => $companyId ?? '',
                'pay_group_id' => $payGroupId ?? '',
            ],
            'kpis' => [
                'total_runs' => $runs->count(),
                'published_runs' => $publishedPayRuns,
                'pending_runs' => $pendingPayRuns,
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_net' => $totalNet,
                'active_loans_count' => (clone $activeLoansQuery)->count(),
                'active_loans_outstanding' => round((float) (clone $activeLoansQuery)->sum('outstanding_amount'), 2),
                'pending_claims_count' => (clone $pendingClaimsQuery)->count(),
                'pending_claims_amount' => round((float) (clone $pendingClaimsQuery)->sum('amount'), 2),
            ],
            'monthlySeries' => $monthlySeries,
            'stageBreakdown' => $stageBreakdown,
            'recentPayRuns' => $recentPayRuns,
            'orgOptions' => [
                'companies' => Company::where('is_active', true)->where('is_employer', true)->orderBy('name')->get(['id', 'name']),
                'payGroups' => $payGroups,
            ],
        ];
    }
}
