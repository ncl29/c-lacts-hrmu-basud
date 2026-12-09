<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDeduction;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\Office;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MayorAnalyticsController extends Controller
{
    /**
     * Ensure only the Municipal Mayor can access analytics.
     */
    private function authorizeAccess(): void
    {
        $user = Auth::user();
        if (!$user || !$user->isMayor()) {
            abort(403, 'Unauthorized. Only the Municipal Mayor can access Employee Analytics.');
        }
    }

    /**
     * Build the analytics & report dataset (strictly excludes confidential leave balances & salaries).
     */
    private function buildReportData(Request $request): array
    {
        $currentYear = Carbon::now()->year;
        $selectedYear = $request->query('year', (string) $currentYear);
        $selectedMonth = (string) $request->query('month', '');
        $selectedOfficeId = (string) $request->query('office_id', '');
        $search = trim((string) $request->query('search', ''));

        $offices = Office::orderBy('office_name', 'asc')->get();
        $leaveTypes = LeaveType::orderBy('type_name', 'asc')->get();

        // Available years from applications
        $yearExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', date_of_filing) AS INTEGER)"
            : 'YEAR(date_of_filing)';
        $availableYears = LeaveApplication::selectRaw("{$yearExpr} as yr")
            ->whereNotNull('date_of_filing')
            ->distinct()
            ->orderByDesc('yr')
            ->pluck('yr')
            ->filter()
            ->values();

        if ($availableYears->isEmpty()) {
            $availableYears = collect([$currentYear]);
        }

        // 1. Employees in scope (no balance relations loaded)
        $empQuery = Employee::with('office')->eligibleForLeave()->orderBy('full_name', 'asc');
        if ($selectedOfficeId !== '') {
            $empQuery->where('office_id', (int) $selectedOfficeId);
        }
        if ($search !== '') {
            $term = '%' . $search . '%';
            $empQuery->where(function ($q) use ($term) {
                $q->where('full_name', 'like', $term)
                  ->orWhere('employee_no', 'like', $term)
                  ->orWhere('position', 'like', $term);
            });
        }
        $employees = $empQuery->get();
        $employeeIds = $employees->pluck('employee_id')->all();

        // 2. Leave Applications in scope
        $appQuery = LeaveApplication::with(['leaveType', 'employee.office'])
            ->whereIn('employee_id', $employeeIds ?: [0]);

        if ($selectedYear !== '' && $selectedYear !== 'all') {
            $appQuery->whereYear('date_from', (int) $selectedYear);
        }
        if ($selectedMonth !== '') {
            $appQuery->whereMonth('date_from', (int) $selectedMonth);
        }
        $applications = $appQuery->get();

        // 3. Attendance Deductions (Tardiness / Undertime / Absences) in scope
        $dedQuery = AttendanceDeduction::with('payPeriod')
            ->whereIn('employee_id', $employeeIds ?: [0]);

        if ($selectedYear !== '' && $selectedYear !== 'all') {
            $dedQuery->whereHas('payPeriod', function ($q) use ($selectedYear) {
                $q->whereYear('start_date', (int) $selectedYear);
            });
        }
        if ($selectedMonth !== '') {
            $dedQuery->whereHas('payPeriod', function ($q) use ($selectedMonth) {
                $q->where('month', (int) $selectedMonth);
            });
        }
        $deductions = $dedQuery->get();

        // 4. LWOP Days from Leave Records (strictly absence_without_pay columns, no balances)
        $lwopQuery = LeaveRecord::select(['employee_id', 'vl_absence_without_pay', 'sl_absence_without_pay', 'accrual_month', 'created_at'])
            ->whereIn('employee_id', $employeeIds ?: [0])
            ->where(function ($q) {
                $q->where('vl_absence_without_pay', '>', 0)
                  ->orWhere('sl_absence_without_pay', '>', 0);
            });

        if ($selectedYear !== '' && $selectedYear !== 'all') {
            $yrPrefix = $selectedYear . '-';
            $lwopQuery->where(function ($q) use ($yrPrefix, $selectedYear) {
                $q->where('accrual_month', 'like', $yrPrefix . '%')
                  ->orWhere(function ($sub) use ($selectedYear) {
                      $sub->whereNull('accrual_month')
                          ->whereYear('created_at', (int) $selectedYear);
                  });
            });
        }
        if ($selectedMonth !== '') {
            $mPadded = str_pad($selectedMonth, 2, '0', STR_PAD_LEFT);
            $lwopQuery->where(function ($q) use ($mPadded, $selectedMonth) {
                $q->where('accrual_month', 'like', '%-' . $mPadded)
                  ->orWhere(function ($sub) use ($selectedMonth) {
                      $sub->whereNull('accrual_month')
                          ->whereMonth('created_at', (int) $selectedMonth);
                  });
            });
        }
        $lwopRecords = $lwopQuery->get();

        // Pending at Mayor's Office (current active pipeline)
        $mayorOfficeIds = Office::whereRaw('LOWER(office_name) LIKE ?', ['%mayor%'])->pluck('office_id')->all();
        $pendingMayorCount = LeaveApplication::whereIn('current_location_office_id', $mayorOfficeIds ?: [2])
            ->whereNotIn('status', ['Approved', 'Disapproved', 'Cancelled', 'Recalled'])
            ->count();

        // Aggregate per employee (no confidential balances)
        $appsByEmp = $applications->groupBy('employee_id');
        $dedByEmp = $deductions->groupBy('employee_id');
        $lwopByEmp = $lwopRecords->groupBy('employee_id');

        $employeeRows = $employees->map(function ($emp) use ($appsByEmp, $dedByEmp, $lwopByEmp) {
            $empApps = $appsByEmp->get($emp->employee_id, collect());
            $empDeds = $dedByEmp->get($emp->employee_id, collect());
            $empLwop = $lwopByEmp->get($emp->employee_id, collect());

            $approvedApps = $empApps->where('status', 'Approved');
            $pendingApps = $empApps->filter(fn ($a) => !in_array($a->status, ['Approved', 'Disapproved', 'Cancelled', 'Recalled'], true));

            $approvedDays = (float) $approvedApps->sum('days_requested');
            $tardinessDays = (float) $empDeds->sum('days_deducted');
            $lwopDays = (float) $empLwop->sum(fn ($r) => (float) $r->vl_absence_without_pay + (float) $r->sl_absence_without_pay);

            return [
                'employee_id' => $emp->employee_id,
                'employee_no' => $emp->employee_no,
                'full_name' => $emp->full_name,
                'position' => $emp->position ?? 'Municipal Personnel',
                'office_id' => $emp->office_id,
                'office_name' => $emp->office->office_name ?? 'Municipal Office',
                'total_filings' => $empApps->count(),
                'approved_count' => $approvedApps->count(),
                'pending_count' => $pendingApps->count(),
                'approved_days' => round($approvedDays, 3),
                'tardiness_days' => round($tardinessDays, 3),
                'lwop_days' => round($lwopDays, 3),
            ];
        })->values();

        // Aggregate by Office
        $officeBreakdown = $employeeRows->groupBy('office_name')->map(function ($rows, $officeName) {
            return [
                'office_name' => $officeName,
                'headcount' => $rows->count(),
                'filings' => $rows->sum('total_filings'),
                'approved_days' => round((float) $rows->sum('approved_days'), 3),
                'tardiness_days' => round((float) $rows->sum('tardiness_days'), 3),
                'lwop_days' => round((float) $rows->sum('lwop_days'), 3),
            ];
        })->sortByDesc('approved_days')->values();

        // Aggregate by Leave Type
        $approvedAppsAll = $applications->where('status', 'Approved');
        $totalApprovedDays = max(0.001, (float) $approvedAppsAll->sum('days_requested'));

        $leaveTypeBreakdown = $applications->groupBy('leave_type_id')->map(function ($group) use ($totalApprovedDays) {
            $first = $group->first();
            $approved = $group->where('status', 'Approved');
            $days = round((float) $approved->sum('days_requested'), 3);
            return [
                'type_name' => $first->leaveType->type_name ?? 'Other Leave',
                'code' => $first->leaveType->code ?? 'LEAVE',
                'total_count' => $group->count(),
                'approved_count' => $approved->count(),
                'approved_days' => $days,
                'share_pct' => $days > 0 ? min(100, round(($days / $totalApprovedDays) * 100, 1)) : 0,
            ];
        })->sortByDesc('approved_days')->values();

        $summary = [
            'total_employees' => $employees->count(),
            'total_applications' => $applications->count(),
            'approved_leave_days' => round((float) $employeeRows->sum('approved_days'), 3),
            'tardiness_days' => round((float) $employeeRows->sum('tardiness_days'), 3),
            'lwop_days' => round((float) $employeeRows->sum('lwop_days'), 3),
            'pending_mayor' => $pendingMayorCount,
        ];

        return compact(
            'offices',
            'leaveTypes',
            'availableYears',
            'selectedYear',
            'selectedMonth',
            'selectedOfficeId',
            'search',
            'summary',
            'officeBreakdown',
            'leaveTypeBreakdown',
            'employeeRows'
        );
    }

    /**
     * Display the Mayor's Employee Analytics & Report page.
     */
    public function index(Request $request)
    {
        $this->authorizeAccess();
        $data = $this->buildReportData($request);

        return view('mayor.analytics', $data);
    }

    /**
     * Export the Employee Summary Report as CSV (excludes confidential leave balances).
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorizeAccess();
        $data = $this->buildReportData($request);
        $yearLabel = $data['selectedYear'] === 'all' ? 'AllYears' : $data['selectedYear'];
        $filename = "employee-analytics-report-{$yearLabel}.csv";

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Employee ID',
                'Employee Name',
                'Position',
                'Office / Department',
                'Total Applications',
                'Approved Applications',
                'Pending Applications',
                'Approved Leave Days',
                'Tardiness / Undertime Days',
                'LWOP Days',
            ]);

            foreach ($data['employeeRows'] as $row) {
                fputcsv($handle, [
                    $row['employee_no'],
                    $row['full_name'],
                    $row['position'],
                    $row['office_name'],
                    $row['total_filings'],
                    $row['approved_count'],
                    $row['pending_count'],
                    number_format($row['approved_days'], 3, '.', ''),
                    number_format($row['tardiness_days'], 3, '.', ''),
                    number_format($row['lwop_days'], 3, '.', ''),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
