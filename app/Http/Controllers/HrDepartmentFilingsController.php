<?php

namespace App\Http\Controllers;

use App\Models\LeaveApplication;
use App\Models\Office;
use App\Models\RoutingLog;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * HrDepartmentFilingsController
 *
 * Allows HRMU Staff and System Administrators to inspect all employees
 * within a specific municipal department who have filed leave applications.
 */
class HrDepartmentFilingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $isHrOrAdmin = $user && in_array($user->role, ['hrmu_staff', 'admin'], true);
        $isMayor = $user && $user->isMayor();
        $isDeptHead = $user && $user->isDepartmentHead();

        if (!$isHrOrAdmin && !$isMayor && !$isDeptHead) {
            abort(403, 'Unauthorized: Department Filings is restricted to HRMU Staff, Administrators, the Municipal Mayor, and Department Heads.');
        }

        $isScopedDeptHead = !$isHrOrAdmin && !$isMayor && $isDeptHead;
        $userOfficeId = $user->employee?->office_id;

        $offices = $isScopedDeptHead && $userOfficeId
            ? Office::where('office_id', $userOfficeId)->orderBy('office_name')->get()
            : Office::orderBy('office_name')->get();

        $selectedOfficeId = $isScopedDeptHead && $userOfficeId
            ? (string) $userOfficeId
            : $request->query('office_id');
        $selectedStatus = $request->query('status', 'all');
        $selectedMonth = (string) $request->query('month', '');
        $selectedYear = (string) $request->query('year', '');
        $search = trim((string) $request->query('search', ''));

        $availableYears = LeaveApplication::whereNotNull('date_of_filing')
            ->pluck('date_of_filing')
            ->map(fn($d) => Carbon::parse($d)->year)
            ->push(Carbon::now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $baseQuery = LeaveApplication::with(['employee.office', 'leaveType', 'currentLocation'])
            ->when($isScopedDeptHead, function ($query) use ($userOfficeId) {
                if ($userOfficeId) {
                    $query->whereHas('employee', fn($q) => $q->where('office_id', (int) $userOfficeId));
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->when(!$isScopedDeptHead && $selectedOfficeId, function ($query) use ($selectedOfficeId) {
                $query->whereHas('employee', fn($q) => $q->where('office_id', (int) $selectedOfficeId));
            })
            ->when($selectedYear !== '', function ($query) use ($selectedYear) {
                $query->whereYear('date_of_filing', (int) $selectedYear);
            })
            ->when($selectedMonth !== '', function ($query) use ($selectedMonth) {
                $query->whereMonth('date_of_filing', (int) $selectedMonth);
            });

        // Summary metrics for the selected department (before status/search filter)
        $statsQuery = clone $baseQuery;
        $totalApplications = (clone $statsQuery)->count();
        $uniqueEmployeesCount = (clone $statsQuery)->distinct('employee_id')->count('employee_id');
        $inTransitCount = (clone $statsQuery)->whereIn('status', ['Pending', 'Under Processing', 'In Transit'])->count();
        $approvedCount = (clone $statsQuery)->where('status', 'Approved')->count();

        // Apply status & search filters for the table
        $applications = (clone $baseQuery)
            ->when($selectedStatus !== 'all', function ($query) use ($selectedStatus) {
                if ($selectedStatus === 'active_pipeline') {
                    $query->whereIn('status', ['Pending', 'Under Processing', 'In Transit']);
                } else {
                    $query->where('status', $selectedStatus);
                }
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('reference_code', 'like', "%{$search}%")
                        ->orWhereHas('employee', function ($eq) use ($search) {
                            $eq->where('full_name', 'like', "%{$search}%")
                               ->orWhere('employee_no', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('date_of_filing')
            ->orderByDesc('application_id')
            ->paginate(15)
            ->withQueryString();

        $selectedOffice = $selectedOfficeId
            ? $offices->firstWhere('office_id', (int) $selectedOfficeId)
            : null;

        return view('hr.department_filings', compact(
            'offices',
            'selectedOffice',
            'selectedOfficeId',
            'selectedStatus',
            'selectedMonth',
            'selectedYear',
            'availableYears',
            'search',
            'applications',
            'totalApplications',
            'uniqueEmployeesCount',
            'inTransitCount',
            'approvedCount',
            'isHrOrAdmin',
            'isMayor',
            'isDeptHead',
            'isScopedDeptHead'
        ));
    }

    /**
     * Allow HR Staff / Admin to add remarks or notes on a leave application (without cancelling).
     */
    public function addRemark(Request $request, int $id): RedirectResponse
    {
        $application = LeaveApplication::with('employee')->findOrFail($id);

        $validated = $request->validate([
            'remarks' => ['required', 'string', 'max:1000'],
        ], [
            'remarks.required' => 'Please enter a remark or note before saving.',
        ]);

        $user = Auth::user();
        $hrmuOffice = Office::where('office_name', 'like', '%HRMU%')
            ->orWhere('office_name', 'like', '%Human Resource%')
            ->first();

        RoutingLog::create([
            'application_id' => $application->application_id,
            'office_id' => $hrmuOffice?->office_id ?? $application->current_location_office_id ?? $application->employee?->office_id ?? 1,
            'scanned_by' => $user?->user_id ?? 1,
            'action' => 'HR_REMARK',
            'method' => 'SYSTEM',
            'scanned_at' => Carbon::now(),
            'remarks' => trim($validated['remarks']),
        ]);

        return back()->with('success', "Remark added to {$application->reference_code}.");
    }
}
