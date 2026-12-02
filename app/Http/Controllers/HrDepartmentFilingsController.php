<?php

namespace App\Http\Controllers;

use App\Models\LeaveApplication;
use App\Models\Office;
use Illuminate\Http\Request;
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
        $offices = Office::orderBy('office_name')->get();
        $selectedOfficeId = $request->query('office_id');
        $selectedStatus = $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $baseQuery = LeaveApplication::with(['employee.office', 'leaveType', 'currentLocation'])
            ->when($selectedOfficeId, function ($query) use ($selectedOfficeId) {
                $query->whereHas('employee', fn($q) => $q->where('office_id', (int) $selectedOfficeId));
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
            'search',
            'applications',
            'totalApplications',
            'uniqueEmployeesCount',
            'inTransitCount',
            'approvedCount'
        ));
    }
}
