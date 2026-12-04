<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveBalance;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\Office;
use App\Models\StarlaReference;
use App\Models\User;
use App\Services\BackupService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * AdminController
 *
 * Coordinates the System Administrator / HR Head Governance Level:
 * - Municipal Executive Overview & KPI Metrics.
 * - User Account Management & Role-Based Access Control (RBAC).
 * - "Starla" Reference Conversion Matrix Inspection (Tables II, III, & IV).
 * - Audit Trail Oversight.
 */
class AdminController extends Controller
{
    /**
     * Display the System Administrator Governance Control Center.
     */
    public function dashboard(Request $request): View
    {
        $currentYear = Carbon::now()->year;

        // 1. Executive Municipal KPIs
        $totalEmployees = Employee::count();
        $activeEmployees = Employee::active()->count();
        $totalOffices = Office::count();
        $totalUsers = User::count();

        // 2. Leave Application Pipeline Metrics
        $totalApplications = LeaveApplication::count();
        $pendingApplications = LeaveApplication::whereIn('status', ['Pending', 'Under Processing', 'In Transit'])->count();
        $approvedApplications = LeaveApplication::where('status', 'Approved')->count();
        $disapprovedApplications = LeaveApplication::where('status', 'Disapproved')->count();

        // 3. User Accounts by Role
        $usersByRole = [
            'admin' => User::where('role', 'admin')->count(),
            'hrmu_staff' => User::where('role', 'hrmu_staff')->count(),
            'routing_clerk' => User::where('role', 'routing_clerk')->count(),
            'employee' => User::where('role', 'employee')->count(),
        ];

        // 4. Municipal Certified Balances Overview
        $cumulativeVl = LeaveBalance::whereHas('leaveType', fn($q) => $q->where('code', 'VL'))
            ->where('year', $currentYear)
            ->sum('balance');
        $cumulativeSl = LeaveBalance::whereHas('leaveType', fn($q) => $q->where('code', 'SL'))
            ->where('year', $currentYear)
            ->sum('balance');

        // 5. System Users Directory
        $users = User::with(['employee.office'])
            ->orderBy('role')
            ->orderBy('username')
            ->get();

        // 6. Starla Tables Summary (Table II and Table IV per municipal policy)
        $starlaCountTable2 = StarlaReference::where('table_ref', 'Table II')->count();
        $starlaCountTable4 = StarlaReference::where('table_ref', 'Table IV')->count();
        $starlaTotal = StarlaReference::count();

        // Filterable Starla Reference sample
        $selectedTable = $request->query('table_ref', 'Table IV');
        $starlaRecords = StarlaReference::where('table_ref', $selectedTable)
            ->orderBy('starla_id', 'asc')
            ->paginate(15, ['*'], 'starla_page');

        // 7. Recent Audit Logs
        $recentAuditLogs = AuditLog::with('user.employee')
            ->orderBy('logged_at', 'desc')
            ->paginate(20, ['*'], 'audit_page');

        $offices = Office::orderBy('office_name')->get();

        // Distinct existing positions grouped by office_id for quick dropdown selection when adding users
        $positionsByOffice = Employee::whereNotNull('office_id')
            ->whereNotNull('position')
            ->where('position', '!=', '')
            ->select('office_id', 'position')
            ->distinct()
            ->orderBy('position')
            ->get()
            ->groupBy('office_id')
            ->map(fn($rows) => $rows->pluck('position')->unique()->values())
            ->toArray();

        // 8. Disaster Recovery & System Backups
        $backups = BackupService::listBackups();
        $totalBackupBytes = array_sum(array_column($backups, 'size_bytes'));
        $totalBackupSizeFormatted = BackupService::formatBytes($totalBackupBytes);
        $lastBackupDate = !empty($backups) ? $backups[0]['created_at'] : 'None Recorded';

        // 9. Working Days & Basud Local Holiday Calendar
        $workingWeekdays = \App\Services\WorkingDayService::getWorkingWeekdays();
        $customHolidays = \App\Services\WorkingDayService::getCustomHolidays();
        $allHolidaysMap = array_merge(
            \App\Services\WorkingDayService::getHolidays($currentYear),
            \App\Services\WorkingDayService::getHolidays($currentYear + 1)
        );

        return view('admin.dashboard', compact(
            'totalEmployees',
            'activeEmployees',
            'totalOffices',
            'totalUsers',
            'totalApplications',
            'pendingApplications',
            'approvedApplications',
            'disapprovedApplications',
            'usersByRole',
            'cumulativeVl',
            'cumulativeSl',
            'users',
            'starlaCountTable2',
            'starlaCountTable4',
            'starlaTotal',
            'selectedTable',
            'starlaRecords',
            'recentAuditLogs',
            'offices',
            'positionsByOffice',
            'currentYear',
            'backups',
            'totalBackupSizeFormatted',
            'lastBackupDate',
            'workingWeekdays',
            'customHolidays',
            'allHolidaysMap'
        ));
    }

    /**
     * Create an on-demand system backup (Database Dump or Full System Archive).
     */
    public function createBackup(Request $request): RedirectResponse
    {
        $type = $request->input('type', 'db');
        if (!in_array($type, ['db', 'full'], true)) {
            $type = 'db';
        }

        try {
            $backup = BackupService::createBackup($type);
            return redirect()->route('admin.dashboard', ['tab' => 'backups'])
                ->with('success', "{$backup['type']} created successfully: {$backup['filename']} ({$backup['size_formatted']})");
        } catch (\Throwable $e) {
            return redirect()->route('admin.dashboard', ['tab' => 'backups'])
                ->with('error', "Backup generation failed: " . $e->getMessage());
        }
    }

    /**
     * Securely download a system backup file.
     */
    public function downloadBackup(Request $request, ?string $filename = null)
    {
        if (empty($filename) && $request->filled('token')) {
            $decoded = base64_decode((string) $request->query('token'), true);
            $filename = $decoded !== false ? $decoded : '';
        } elseif (empty($filename) && $request->filled('file')) {
            $filename = (string) $request->query('file');
        }

        $filename = (string) $filename;
        if ($filename === '' || str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\')) {
            abort(400, "Invalid backup filename pattern.");
        }

        $filePath = BackupService::getBackupDirectory() . DIRECTORY_SEPARATOR . $filename;
        if (!file_exists($filePath)) {
            abort(404, "Backup archive not found on server.");
        }

        return response()->download($filePath, $filename);
    }

    /**
     * Delete an existing backup file.
     */
    public function destroyBackup(Request $request, ?string $filename = null): RedirectResponse
    {
        $filename = (string) ($filename ?: $request->input('filename', ''));
        try {
            $deleted = BackupService::deleteBackup($filename);
            if ($deleted) {
                return redirect()->route('admin.dashboard', ['tab' => 'backups'])
                    ->with('success', "Backup archive [{$filename}] has been permanently removed.");
            }
            return redirect()->route('admin.dashboard', ['tab' => 'backups'])
                ->with('error', "Backup file not found or could not be removed.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.dashboard', ['tab' => 'backups'])
                ->with('error', "Deletion failed: " . $e->getMessage());
        }
    }

    /**
     * Update an existing user's RBAC role, account active state, and employee master record details.
     */
    public function updateUser(Request $request, $id): RedirectResponse
    {
        $targetUser = User::with('employee')->findOrFail($id);
        $employee = $targetUser->employee;

        $validated = $request->validate([
            'role' => ['required', 'string', 'in:admin,hrmu_staff,routing_clerk,employee'],
            'is_active' => ['nullable', 'boolean'],
            'username' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_.-]+$/', 'unique:users,username,' . $targetUser->user_id . ',user_id'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email,' . $targetUser->user_id . ',user_id'],
            'full_name' => ['nullable', 'string', 'max:255'],
            'employee_no' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                $employee ? 'unique:employees,employee_no,' . $employee->employee_id . ',employee_id' : 'unique:employees,employee_no'
            ],
            'position' => ['nullable', 'string', 'max:150'],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'employment_type' => ['nullable', 'string', 'in:Permanent,Casual,Elected,Co-Terminous,Job Order'],
            'office_id' => ['nullable', 'integer', 'exists:offices,office_id'],
            'employee_status' => ['nullable', 'string', 'in:active,inactive,retired,transferred'],
            'date_hired' => ['nullable', 'date'],
        ], [
            'username.unique' => 'This username is already taken by another account.',
            'employee_no.unique' => 'This Employee ID is already assigned to another personnel.',
            'employee_no.regex' => 'The Employee ID may contain letters, numbers, and hyphens (e.g. HRMU-0001).',
        ]);

        $oldRole = $targetUser->role;
        $newRole = $validated['role'];
        $isActive = $request->boolean('is_active', true);

        $effectiveEmploymentType = $validated['employment_type'] ?? $employee?->employment_type ?? '';
        if (strtolower(trim((string) $effectiveEmploymentType)) === 'job order' && $newRole === 'routing_clerk') {
            return back()->with('error', 'Restriction: Job Order (JO) employees are not allowed to receive documents or applications.');
        }

        // Require Email OTP verification when changing a user's email address
        $oldEmail = $targetUser->email ? strtolower(trim($targetUser->email)) : null;
        $newEmail = !empty($validated['email']) ? strtolower(trim($validated['email'])) : null;
        if ($newEmail !== $oldEmail) {
            $otp = trim((string) $request->input('email_otp', ''));
            $sessionOtp = (string) session('admin_email_otp', '');
            $sessionTarget = (string) session('admin_email_otp_target', '');
            $sessionExpires = (int) session('admin_email_otp_expires', 0);

            if ($otp === '' || $sessionOtp === '' || $otp !== $sessionOtp || $sessionTarget !== $newEmail || Carbon::now()->timestamp > $sessionExpires) {
                return back()->with('error', 'Email verification failed: Please click "Send Code" and enter the valid 6-digit verification code sent to the new email address.');
            }
        }

        // Security Guard: Prevent self-demotion or self-deactivation of the active superadmin
        if ($targetUser->user_id === Auth::id()) {
            if ($newRole !== 'admin') {
                return back()->with('error', 'Security Guard: You cannot demote your own active Administrator account.');
            }
            if (!$isActive) {
                return back()->with('error', 'Security Guard: You cannot deactivate your own active Administrator account.');
            }
        }

        DB::transaction(function () use ($targetUser, $employee, $validated, $newRole, $isActive, $request) {
            // 1. Update User Login Account
            $targetUser->update([
                'username' => strtolower(trim($validated['username'])),
                'email' => !empty($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'role' => $newRole,
                'is_active' => $isActive,
            ]);

            // 2. Update Employee Master Profile if associated
            if ($employee) {
                $oldDateHired = $employee->date_hired
                    ? Carbon::parse($employee->date_hired)->format('Y-m-d')
                    : null;
                $oldIsJobOrder = $employee->isJobOrder();

                $employeeData = [];
                if (!empty($validated['full_name'])) {
                    $fullName = trim($validated['full_name']);
                    $employeeData['full_name'] = $fullName;
                    if (str_contains($fullName, ',')) {
                        [$last, $rest] = array_map('trim', explode(',', $fullName, 2));
                        $parts = preg_split('/\s+/', $rest) ?: [];
                        $employeeData['last_name'] = $last;
                        $employeeData['first_name'] = $parts[0] ?? $last;
                        $employeeData['middle_name'] = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : null;
                    } else {
                        $parts = preg_split('/\s+/', $fullName) ?: [];
                        $employeeData['first_name'] = $parts[0] ?? $fullName;
                        $employeeData['last_name'] = count($parts) > 1 ? end($parts) : $fullName;
                        $employeeData['middle_name'] = count($parts) > 2 ? implode(' ', array_slice($parts, 1, -1)) : null;
                    }
                }
                if (!empty($validated['employee_no'])) {
                    $normalizedNo = strtoupper(trim($validated['employee_no']));
                    // Secondary guard: check if taken by another employee record
                    $existsAnother = Employee::where('employee_no', $normalizedNo)
                        ->where('employee_id', '!=', $employee->employee_id)
                        ->exists();
                    if ($existsAnother) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'employee_no' => 'This Employee ID is already assigned to another personnel.'
                        ]);
                    }
                    $employeeData['employee_no'] = $normalizedNo;
                }
                if (!empty($validated['position'])) {
                    $employeeData['position'] = trim($validated['position']);
                }
                if ($request->has('salary')) {
                    $employeeData['salary'] = ($validated['salary'] !== null && $validated['salary'] !== '')
                        ? round((float) $validated['salary'], 2)
                        : null;
                }
                if (!empty($validated['employment_type'])) {
                    $employeeData['employment_type'] = $validated['employment_type'];
                }
                if (!empty($validated['office_id'])) {
                    $employeeData['office_id'] = (int) $validated['office_id'];
                }
                if (!empty($validated['employee_status'])) {
                    $employeeData['status'] = $validated['employee_status'];
                }
                if ($request->has('date_hired')) {
                    $employeeData['date_hired'] = !empty($validated['date_hired']) ? $validated['date_hired'] : null;
                }

                if (!empty($employeeData)) {
                    $employee->update($employeeData);
                    $employee->refresh();

                    $newDateHired = $employee->date_hired
                        ? Carbon::parse($employee->date_hired)->format('Y-m-d')
                        : null;
                    $newIsJobOrder = $employee->isJobOrder();

                    if (!$newIsJobOrder && ($oldDateHired !== $newDateHired || $oldIsJobOrder || $newDateHired !== null)) {
                        app(\App\Services\LeaveRecordService::class)
                            ->syncLeaveRecordsForHireDateChange($employee, $oldDateHired, Auth::id());
                    }
                }
            }

            // 3. Log Audit Trail
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'UPDATE_USER_AND_PROFILE',
                'table_name' => 'users',
                'record_id' => $targetUser->user_id,
                'details' => json_encode([
                    'target_username' => $targetUser->username,
                    'target_employee' => $employee?->full_name,
                    'role' => $newRole,
                    'is_active' => $isActive,
                    'employee_no' => $employee?->employee_no,
                    'position' => $employee?->position,
                    'office_id' => $employee?->office_id,
                    'updated_by' => Auth::user()?->username ?? 'admin',
                ]),
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'logged_at' => Carbon::now(),
            ]);
        });

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Account @{$targetUser->username} (" . ($targetUser->employee?->full_name ?? 'Personnel') . ") and profile details successfully updated!"
        );
    }

    /**
     * Send a 6-digit verification OTP to verify an email address before saving a new user or updating email.
     */
    public function sendEmailVerificationOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'exclude_user_id' => ['nullable', 'integer'],
        ], [
            'email.required' => 'Please enter an email address first.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $targetEmail = strtolower(trim($validated['email']));
        $excludeUserId = $validated['exclude_user_id'] ?? null;

        $exists = User::whereRaw('LOWER(email) = ?', [$targetEmail])
            ->when($excludeUserId, fn($q) => $q->where('user_id', '!=', (int) $excludeUserId))
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'This email address is already registered to another user account.',
            ], 422);
        }

        $otp = sprintf('%06d', mt_rand(100000, 999999));
        $expiresAt = Carbon::now()->addMinutes(10);

        session([
            'admin_email_otp' => $otp,
            'admin_email_otp_target' => $targetEmail,
            'admin_email_otp_expires' => $expiresAt->timestamp,
        ]);

        try {
            \App\Services\LeaveNotificationService::deliverEmail(
                $targetEmail,
                'Municipal Personnel',
                'C-LACTS Email Verification Code',
                "HRMU - Municipality of Basud (C-LACTS)\n\n" .
                "Your 6-digit email verification code is: {$otp}\n\n" .
                "Please provide this code to the HRMU System Administrator to verify your email address. This code expires in 10 minutes.\n\n" .
                "HRMU Basud (Automated Notice — Do Not Reply)\n"
            );
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send verification code to this email: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => "6-digit verification code sent to {$targetEmail}. Ask the employee for the code to verify.",
        ]);
    }

    /**
     * Backward-compatible alias for legacy role updates.
     */
    public function updateUserRole(Request $request, $id): RedirectResponse
    {
        return $this->updateUser($request, $id);
    }

    /**
     * Register a new municipal personnel and associated system user account.
     */
    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'employee_no' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]+$/', 'max:50', 'unique:employees,employee_no'],
            'position' => ['required', 'string', 'max:150'],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'employment_type' => ['required', 'string', 'in:Permanent,Casual,Elected,Co-Terminous,Job Order'],
            'office_id' => ['required', 'integer', 'exists:offices,office_id'],
            'date_hired' => ['nullable', 'date'],
            'username' => ['required', 'string', 'max:60', 'unique:users,username', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'max:100'],
            'role' => ['required', 'string', 'in:admin,hrmu_staff,routing_clerk,employee'],
            'is_active' => ['nullable', 'boolean'],
            'vl_balance' => ['nullable', 'numeric', 'min:0', 'max:999.999'],
            'sl_balance' => ['nullable', 'numeric', 'min:0', 'max:999.999'],
            'fl_balance' => ['nullable', 'numeric', 'min:0', 'max:5.000'],
            'spl_balance' => ['nullable', 'numeric', 'min:0', 'max:3.000'],
            'wl_balance' => ['nullable', 'numeric', 'min:0', 'max:5.000'],
            'email_otp' => ['required', 'string', 'size:6'],
        ], [
            'employee_no.regex' => 'The employee control number may contain letters, numbers, and hyphens (e.g. HRMU-0001).',
            'email_otp.required' => 'Please send and enter the 6-digit verification code sent to the employee email address.',
            'email_otp.size' => 'The email verification code must be exactly 6 digits.',
        ]);

        if (strtolower(trim((string) $validated['employment_type'])) === 'job order' && $validated['role'] === 'routing_clerk') {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['role' => 'Job Order (JO) employees are not allowed to receive documents or applications.'])
                ->with('error', 'Restriction: Job Order (JO) employees are not allowed to receive documents or applications.');
        }

        $targetEmail = strtolower(trim($validated['email']));
        $sessionOtp = (string) session('admin_email_otp', '');
        $sessionTarget = (string) session('admin_email_otp_target', '');
        $sessionExpires = (int) session('admin_email_otp_expires', 0);

        if ($validated['email_otp'] !== $sessionOtp || $sessionTarget !== $targetEmail || Carbon::now()->timestamp > $sessionExpires) {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['email_otp' => 'Invalid or expired email verification code. Click "Send Code" to send a new 6-digit code to this email.'])
                ->with('error', 'Email verification failed: Invalid or expired 6-digit verification code.');
        }

        $currentYear = Carbon::now()->year;

        $created = DB::transaction(function () use ($validated, $request, $currentYear) {
            $normalizedNo = strtoupper(trim($validated['employee_no']));
            if (Employee::where('employee_no', $normalizedNo)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'employee_no' => 'This Employee ID is already assigned to another personnel.'
                ]);
            }

            // 1. Create Employee Record
            $employee = Employee::create([
                'employee_no' => $normalizedNo,
                'full_name' => trim($validated['full_name']),
                'position' => trim($validated['position']),
                'salary' => isset($validated['salary']) && $validated['salary'] !== '' ? round((float) $validated['salary'], 2) : null,
                'employment_type' => $validated['employment_type'],
                'office_id' => (int) $validated['office_id'],
                'date_hired' => !empty($validated['date_hired']) ? $validated['date_hired'] : null,
                'status' => 'active',
            ]);

            // 2. Create User Login Account
            $user = User::create([
                'employee_id' => $employee->employee_id,
                'username' => strtolower(trim($validated['username'])),
                'email' => !empty($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'password_hash' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'is_active' => $request->boolean('is_active', true),
            ]);

            // 3. Seed Certified Baseline Leave Balances
            $leaveTypes = LeaveType::whereIn('code', ['VL', 'SL', 'FL', 'SPL', 'WL'])->get()->keyBy('code');

            // CSC Omnibus Rules: If Job Order personnel, leave credits do not accrue (0.000)
            $isJobOrder = strtolower(trim((string) $employee->employment_type)) === 'job order';

            $vlBalance = (float) ($validated['vl_balance'] ?? 0.000);
            $slBalance = (float) ($validated['sl_balance'] ?? 0.000);

            // CSC First-Month Service Accrual Formula:
            // If opening balance was left at 0 or empty, and date_hired is specified,
            // automatically calculate the exact fractional Table II credits earned from the first month of service.
            if (!$isJobOrder && $employee->date_hired && $vlBalance == 0.000 && $slBalance == 0.000) {
                $table2Calc = $employee->getStartingMonthTableIICredit();
                if ($table2Calc && isset($table2Calc['credit'])) {
                    $vlBalance = (float) $table2Calc['credit'];
                    $slBalance = (float) $table2Calc['credit'];
                }
            } elseif ($isJobOrder) {
                $vlBalance = 0.000;
                $slBalance = 0.000;
            }

            $flBalance = $isJobOrder ? 0.000 : (float) ($validated['fl_balance'] ?? 5.000);
            $splBalance = $isJobOrder ? 0.000 : (float) ($validated['spl_balance'] ?? 3.000);
            $wlBalance = $isJobOrder ? 0.000 : (float) ($validated['wl_balance'] ?? 5.000);

            $baselineMap = [
                'VL' => $vlBalance,
                'SL' => $slBalance,
                'FL' => $flBalance,
                'SPL' => $splBalance,
                'WL' => $wlBalance,
            ];

            foreach ($baselineMap as $code => $balance) {
                if (isset($leaveTypes[$code])) {
                    LeaveBalance::create([
                        'employee_id' => $employee->employee_id,
                        'leave_type_id' => $leaveTypes[$code]->leave_type_id,
                        'year' => $currentYear,
                        'balance' => $balance,
                        'last_posted_at' => Carbon::now(),
                    ]);
                }
            }

            // Post initial Leave Record (CS Form 41 ledger row) for the first month if eligible
            if (!$isJobOrder && ($vlBalance > 0 || $slBalance > 0)) {
                $hireDate = $employee->date_hired ? Carbon::parse($employee->date_hired) : Carbon::now();
                $periodFormatted = $hireDate->format('F Y');
                $accrualMonth = $hireDate->format('Y-m');
                $particular = $employee->date_hired 
                    ? "Earned (Table II: {$hireDate->format('M d, Y')})"
                    : "Certified Baseline Opening Balance";

                LeaveRecord::create([
                    'employee_id' => $employee->employee_id,
                    'period' => $periodFormatted,
                    'particular' => $particular,
                    'accrual_month' => $accrualMonth,
                    'is_prorated' => (bool) ($employee->date_hired && $hireDate->day > 1),
                    'vl_earned' => number_format($vlBalance, 3, '.', ''),
                    'vl_absence_with_pay' => null,
                    'vl_balance' => number_format($vlBalance, 3, '.', ''),
                    'vl_absence_without_pay' => null,
                    'sl_earned' => number_format($slBalance, 3, '.', ''),
                    'sl_absence_with_pay' => null,
                    'sl_balance' => number_format($slBalance, 3, '.', ''),
                    'sl_absence_without_pay' => null,
                    'date_action_taken' => $hireDate->format('n/j/Y'),
                    'row_order' => 1,
                    'encoded_by' => Auth::id() ?? 1,
                ]);
            }

            // 4. Log to Audit Trail
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'CREATE_USER_AND_EMPLOYEE',
                'table_name' => 'users',
                'record_id' => $user->user_id,
                'details' => json_encode([
                    'employee_no' => $employee->employee_no,
                    'full_name' => $employee->full_name,
                    'position' => $employee->position,
                    'employment_type' => $employee->employment_type,
                    'office_id' => $employee->office_id,
                    'username' => $user->username,
                    'role' => $user->role,
                    'opening_balances' => $baselineMap,
                    'created_by' => Auth::user()?->username ?? 'admin',
                ]),
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'logged_at' => Carbon::now(),
            ]);

            return [$employee, $user];
        });

        [$employee, $user] = $created;

        return redirect()->route('admin.dashboard')
            ->with(
                'success',
                "Personnel record for {$employee->full_name} ({$employee->employee_no}) and system user account @{$user->username} successfully registered!"
            );
    }

    /**
     * Download a ready-to-fill CSV template for bulk employee import.
     */
    public function downloadEmployeeImportTemplate()
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="clacts_employee_import_template.csv"',
        ];

        $columns = [
            'employee_no',
            'full_name',
            'position',
            'office_name',
            'employment_type',
            'date_hired',
            'salary',
            'email',
            'username',
            'role',
            'vl_balance',
            'sl_balance',
        ];

        $callback = function () use ($columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);
            fputcsv($out, [
                'MPDO-004',
                'Mendoza, Juanita R.',
                'Planning Officer II',
                'Municipal Planning and Development Office (MPDO)',
                'Permanent',
                '2025-01-15',
                '28500.00',
                'jmendoza@basud.gov.ph',
                'jmendoza',
                'employee',
                '15.000',
                '15.000',
            ]);
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Bulk import employees and user accounts from CSV or XLSX.
     * Automatically populates all system dropdowns, leave balances, and initial leave records.
     */
    public function importUsers(Request $request): RedirectResponse
    {
        $request->validate([
            'import_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ], [
            'import_file.required' => 'Please select a CSV or Excel (.xlsx) file to import.',
            'import_file.mimes' => 'Only .csv or .xlsx files are supported.',
        ]);

        $file = $request->file('import_file');
        $ext = strtolower($file->getClientOriginalExtension());

        try {
            $rows = $ext === 'xlsx'
                ? $this->parseXlsxRows($file->getRealPath())
                : $this->parseCsvRows($file->getRealPath());
        } catch (\Throwable $e) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'Failed to read import file: ' . $e->getMessage());
        }

        if (count($rows) < 2) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'The uploaded file has no data rows. Please include a header row and at least one employee.');
        }

        $headerRow = array_map(fn($h) => strtolower(trim((string) $h)), $rows[0]);
        $dataRows = array_slice($rows, 1);

        $offices = Office::all();
        $leaveTypes = LeaveType::whereIn('code', ['VL', 'SL', 'FL', 'SPL', 'WL'])->get()->keyBy('code');
        $leaveRecordService = app(\App\Services\LeaveRecordService::class);
        $currentYear = Carbon::now()->year;
        $defaultPassword = Hash::make('password123');

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $headerRow,
            $dataRows,
            $offices,
            $leaveTypes,
            $leaveRecordService,
            $currentYear,
            $defaultPassword,
            &$created,
            &$updated,
            &$skipped
        ) {
            foreach ($dataRows as $rawRow) {
                if (count(array_filter($rawRow, fn($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $assoc = [];
                foreach ($headerRow as $idx => $colName) {
                    if ($colName !== '') {
                        $assoc[$colName] = trim((string) ($rawRow[$idx] ?? ''));
                    }
                }

                $employeeNo = strtoupper($assoc['employee_no'] ?? $assoc['employee_id'] ?? $assoc['emp_id'] ?? $assoc['emp id'] ?? '');
                $fullName = $assoc['full_name'] ?? $assoc['name'] ?? '';
                $position = $assoc['position'] ?? $assoc['position_title'] ?? 'Administrative Aide';

                if ($employeeNo === '' || $fullName === '') {
                    $skipped++;
                    continue;
                }

                $officeInput = strtolower($assoc['office_name'] ?? $assoc['office'] ?? $assoc['department'] ?? '');
                $matchedOffice = $offices->first(function ($off) use ($officeInput) {
                    if ($officeInput === '') {
                        return false;
                    }
                    $name = strtolower($off->office_name);
                    return $name === $officeInput || str_contains($name, $officeInput) || str_contains($officeInput, $name);
                }) ?? $offices->first();

                $employmentTypeRaw = $assoc['employment_type'] ?? $assoc['classification'] ?? 'Permanent';
                $validTypes = ['Permanent', 'Casual', 'Elected', 'Co-Terminous', 'Job Order'];
                $employmentType = collect($validTypes)->first(fn($t) => strcasecmp($t, $employmentTypeRaw) === 0) ?? 'Permanent';
                $isJobOrder = strtolower($employmentType) === 'job order';

                $dateHiredRaw = $assoc['date_hired'] ?? $assoc['employment_date'] ?? $assoc['employment date'] ?? $assoc['hire_date'] ?? $assoc['start_date'] ?? '';
                $dateHired = null;
                if ($dateHiredRaw !== '') {
                    try {
                        $dateHired = Carbon::parse($dateHiredRaw)->format('Y-m-d');
                    } catch (\Throwable $e) {
                        $dateHired = null;
                    }
                }

                $salaryRaw = str_replace([',', '₱', ' '], '', $assoc['salary'] ?? $assoc['monthly_salary'] ?? '');
                $salary = ($salaryRaw !== '' && is_numeric($salaryRaw)) ? round((float) $salaryRaw, 2) : null;

                $emailRaw = strtolower($assoc['email'] ?? '');
                $email = filter_var($emailRaw, FILTER_VALIDATE_EMAIL) ? $emailRaw : null;

                $roleRaw = strtolower($assoc['role'] ?? 'employee');
                $role = in_array($roleRaw, ['admin', 'hrmu_staff', 'routing_clerk', 'employee'], true) ? $roleRaw : 'employee';
                if ($isJobOrder && $role === 'routing_clerk') {
                    $role = 'employee';
                }

                $parsedName = Employee::parsePhilippineName($fullName);
                $existingEmployee = Employee::where('employee_no', $employeeNo)->first();

                if ($existingEmployee) {
                    $existingEmployee->update([
                        'full_name' => $fullName,
                        'last_name' => $parsedName['last_name'],
                        'first_name' => $parsedName['first_name'],
                        'middle_name' => $parsedName['middle_name'],
                        'position' => $position,
                        'salary' => $salary ?? $existingEmployee->salary,
                        'employment_type' => $employmentType,
                        'office_id' => $matchedOffice?->office_id ?? $existingEmployee->office_id,
                        'date_hired' => $dateHired ?? $existingEmployee->date_hired,
                    ]);
                    $employee = $existingEmployee;
                    $updated++;
                } else {
                    $employee = Employee::create([
                        'employee_no' => $employeeNo,
                        'full_name' => $fullName,
                        'last_name' => $parsedName['last_name'],
                        'first_name' => $parsedName['first_name'],
                        'middle_name' => $parsedName['middle_name'],
                        'position' => $position,
                        'salary' => $salary,
                        'employment_type' => $employmentType,
                        'office_id' => $matchedOffice?->office_id ?? 1,
                        'date_hired' => $dateHired,
                        'status' => 'active',
                    ]);

                    $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_.-]/', '', $assoc['username'] ?? '') ?: '');
                    if ($baseUsername === '') {
                        $firstInitial = substr(preg_replace('/[^a-zA-Z0-9]/', '', $parsedName['first_name']), 0, 1);
                        $lastClean = preg_replace('/[^a-zA-Z0-9]/', '', $parsedName['last_name']);
                        $baseUsername = strtolower($firstInitial . $lastClean) ?: strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $employeeNo));
                    }

                    $username = $baseUsername;
                    $suffix = 1;
                    while (User::where('username', $username)->exists()) {
                        $username = $baseUsername . $suffix;
                        $suffix++;
                    }

                    $safeEmail = ($email && !User::where('email', $email)->exists()) ? $email : null;

                    User::create([
                        'employee_id' => $employee->employee_id,
                        'username' => $username,
                        'email' => $safeEmail,
                        'password_hash' => $defaultPassword,
                        'role' => $role,
                        'is_active' => true,
                    ]);

                    $vlBal = $isJobOrder ? 0.000 : (is_numeric($assoc['vl_balance'] ?? '') ? (float) $assoc['vl_balance'] : 0.000);
                    $slBal = $isJobOrder ? 0.000 : (is_numeric($assoc['sl_balance'] ?? '') ? (float) $assoc['sl_balance'] : 0.000);

                    if (!$isJobOrder && $employee->date_hired && $vlBal == 0.000 && $slBal == 0.000) {
                        $table2Calc = $employee->getStartingMonthTableIICredit();
                        if ($table2Calc && isset($table2Calc['credit'])) {
                            $vlBal = (float) $table2Calc['credit'];
                            $slBal = (float) $table2Calc['credit'];
                        }
                    }

                    $balanceMap = [
                        'VL' => $vlBal,
                        'SL' => $slBal,
                        'FL' => $isJobOrder ? 0.000 : 5.000,
                        'SPL' => $isJobOrder ? 0.000 : 3.000,
                        'WL' => $isJobOrder ? 0.000 : 5.000,
                    ];

                    foreach ($balanceMap as $code => $bal) {
                        if (isset($leaveTypes[$code])) {
                            LeaveBalance::create([
                                'employee_id' => $employee->employee_id,
                                'leave_type_id' => $leaveTypes[$code]->leave_type_id,
                                'year' => $currentYear,
                                'balance' => $bal,
                                'last_posted_at' => Carbon::now(),
                            ]);
                        }
                    }

                    if (!$isJobOrder) {
                        $leaveRecordService->ensureInitialRecordForEmployee($employee, Auth::id() ?? 1);
                    }

                    $created++;
                }
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'IMPORT_EMPLOYEES_BULK',
                'table_name' => 'employees',
                'record_id' => null,
                'details' => json_encode([
                    'created' => $created,
                    'updated' => $updated,
                    'skipped' => $skipped,
                    'imported_by' => Auth::user()?->username ?? 'admin',
                ]),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'logged_at' => Carbon::now(),
            ]);
        });

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Employee import complete: {$created} created, {$updated} updated" . ($skipped > 0 ? ", {$skipped} skipped (missing Employee ID or Full Name)." : '.')
        );
    }

    private function parseCsvRows(string $path): array
    {
        $rows = [];
        if (($handle = fopen($path, 'r')) !== false) {
            while (($data = fgetcsv($handle, 0, ',')) !== false) {
                $rows[] = $data;
            }
            fclose($handle);
        }
        return $rows;
    }

    private function parseXlsxRows(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('PHP ZipArchive extension is required for .xlsx files. Please save as .csv instead.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Unable to open .xlsx file.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = simplexml_load_string($sharedXml);
            if ($sx && isset($sx->si)) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string) ($r->t ?? '');
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new \RuntimeException('Worksheet 1 not found inside .xlsx file.');
        }

        $xml = simplexml_load_string($sheetXml);
        $rows = [];

        if ($xml && isset($xml->sheetData->row)) {
            foreach ($xml->sheetData->row as $row) {
                $rowArr = [];
                foreach ($row->c as $cell) {
                    $ref = (string) $cell['r'];
                    $colLetters = preg_replace('/[0-9]+/', '', $ref);
                    $colIdx = 0;
                    for ($i = 0; $i < strlen($colLetters); $i++) {
                        $colIdx = $colIdx * 26 + (ord($colLetters[$i]) - ord('A') + 1);
                    }
                    $colIdx = max(0, $colIdx - 1);

                    while (count($rowArr) < $colIdx) {
                        $rowArr[] = '';
                    }

                    $type = (string) $cell['t'];
                    $val = isset($cell->v) ? (string) $cell->v : '';
                    if ($type === 's' && $val !== '') {
                        $val = $sharedStrings[(int) $val] ?? '';
                    } elseif ($type === 'inlineStr' && isset($cell->is->t)) {
                        $val = (string) $cell->is->t;
                    }
                    $rowArr[$colIdx] = $val;
                }
                $rows[] = $rowArr;
            }
        }

        return $rows;
    }

    /**
     * Administrator reset password for any user account.
     */
    public function resetUserPassword(Request $request, int $id): RedirectResponse
    {
        $user = User::with('employee')->findOrFail($id);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:6', 'max:100', 'confirmed'],
        ], [
            'password.required' => 'Please provide a new password.',
            'password.min' => 'Password must be at least 6 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        $user->update([
            'password_hash' => Hash::make($validated['password']),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'ADMIN_RESET_PASSWORD',
            'table_name' => 'users',
            'record_id' => $user->user_id,
            'details' => json_encode([
                'target_user_id' => $user->user_id,
                'target_username' => $user->username,
                'target_employee' => $user->employee?->full_name,
                'reset_by' => Auth::user()?->username ?? 'admin',
            ]),
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'logged_at' => Carbon::now(),
        ]);

        return redirect()->route('admin.dashboard')
            ->with('success', "Password for @{$user->username} ({$user->employee?->full_name}) has been reset successfully!");
    }

    /**
     * Remotely terminate all active sessions for a specific user (e.g., lost or stolen device).
     */
    public function forceLogoutUser(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::with('employee')->findOrFail($id);

        if ($targetUser->user_id === Auth::id()) {
            return back()->with('error', 'Security Guard: You cannot remotely force-logout your own current Administrator session.');
        }

        $targetUser->force_logout_at = Carbon::now();
        $targetUser->remember_token = null;
        $targetUser->save();

        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $targetUser->user_id)->delete();
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'REMOTE_FORCE_LOGOUT',
            'table_name' => 'users',
            'record_id' => $targetUser->user_id,
            'details' => json_encode([
                'target_user_id' => $targetUser->user_id,
                'target_username' => $targetUser->username,
                'target_employee' => $targetUser->employee?->full_name,
                'terminated_by' => Auth::user()?->username ?? 'admin',
                'reason' => 'Remote session termination (lost/stolen device or admin request)',
            ]),
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'logged_at' => Carbon::now(),
        ]);

        return redirect()->route('admin.dashboard')
            ->with('success', "All active sessions for @{$targetUser->username} ({$targetUser->employee?->full_name}) have been remotely logged out.");
    }

    /**
     * Delete a municipal user account with strict governance and safety checks.
     */
    public function destroyUser(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::with('employee')->findOrFail($id);

        // Security Guard 1: Administrator cannot delete their own active account
        if ($targetUser->user_id === Auth::id()) {
            return back()->with('error', 'Security Guard: You cannot delete your own active Administrator account.');
        }

        // Security Guard 2: Prevent deleting the primary municipal system admin
        if ($targetUser->username === 'admin_hrmu') {
            return back()->with('error', 'Security Guard: The root system administrator account (@admin_hrmu) is protected from deletion.');
        }

        $username = $targetUser->username;
        $employeeName = $targetUser->employee?->full_name ?? 'Unassigned';
        $roleName = ucfirst(str_replace('_', ' ', $targetUser->role));

        DB::transaction(function () use ($targetUser, $username, $employeeName, $roleName, $request) {
            // Nullify or dissociate foreign key references where appropriate to protect historical records
            DB::table('audit_logs')->where('user_id', $targetUser->user_id)->update(['user_id' => null]);
            DB::table('routing_logs')->where('scanned_by', $targetUser->user_id)->update(['scanned_by' => null]);
            DB::table('transmittals')->where('prepared_by', $targetUser->user_id)->update(['prepared_by' => null]);
            DB::table('attendance_deductions')->where('encoded_by', $targetUser->user_id)->update(['encoded_by' => null]);
            DB::table('leave_records')->where('encoded_by', $targetUser->user_id)->update(['encoded_by' => null]);
            DB::table('leave_record_releases')->where('released_by', $targetUser->user_id)->update(['released_by' => null]);
            DB::table('starla_reference')->where('validated_by', $targetUser->user_id)->update(['validated_by' => null]);

            if (Schema::hasTable('leave_applications')) {
                DB::table('leave_applications')->where('certified_by_user_id', $targetUser->user_id)->update(['certified_by_user_id' => null]);
            }
            if (Schema::hasTable('leave_attachments')) {
                DB::table('leave_attachments')->where('verified_by_user_id', $targetUser->user_id)->update(['verified_by_user_id' => null]);
            }

            // Record audit log entry before deleting user
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'DELETE_USER_ACCOUNT',
                'table_name' => 'users',
                'record_id' => $targetUser->user_id,
                'details' => json_encode([
                    'deleted_username' => $username,
                    'deleted_employee' => $employeeName,
                    'deleted_role' => $roleName,
                    'deleted_by' => Auth::user()?->username ?? 'admin',
                    'timestamp' => Carbon::now()->toDateTimeString(),
                ]),
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'logged_at' => Carbon::now(),
            ]);

            // Delete user login record
            $targetUser->delete();
        });

        return redirect()->route('admin.dashboard')
            ->with('success', "User account @{$username} ({$employeeName}) has been permanently deleted from the system.");
    }

    /**
     * Update which days of the week are considered working days (ISO 1=Mon .. 7=Sun).
     */
    public function updateWorkingWeekdays(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'working_weekdays' => ['required', 'array', 'min:1'],
            'working_weekdays.*' => ['integer', 'between:1,7'],
        ], [
            'working_weekdays.required' => 'Please select at least one working day.',
        ]);

        $settings = \App\Services\WorkingDayService::getCalendarSettings();
        $settings['working_weekdays'] = array_values(array_unique(array_map('intval', $validated['working_weekdays'])));
        sort($settings['working_weekdays']);
        \App\Services\WorkingDayService::saveCalendarSettings($settings);

        return redirect()->route('admin.dashboard')->with('success', 'Municipal working days configuration updated successfully.');
    }

    /**
     * Add or update a Basud local holiday on the Admin calendar.
     */
    public function saveCustomHoliday(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'holiday_name' => ['required', 'string', 'min:3', 'max:120'],
        ], [
            'holiday_date.required' => 'Please select a holiday date from the calendar.',
            'holiday_name.required' => 'Please enter the name of the holiday.',
        ]);

        $settings = \App\Services\WorkingDayService::getCalendarSettings();
        $settings['custom_holidays'][$validated['holiday_date']] = trim($validated['holiday_name']);
        ksort($settings['custom_holidays']);
        \App\Services\WorkingDayService::saveCalendarSettings($settings);

        return redirect()->route('admin.dashboard')
            ->with('success', "Holiday '{$validated['holiday_name']}' ({$validated['holiday_date']}) added to the municipal calendar.");
    }

    /**
     * Remove a custom Basud holiday from the Admin calendar.
     */
    public function deleteCustomHoliday(string $date): RedirectResponse
    {
        $settings = \App\Services\WorkingDayService::getCalendarSettings();
        if (isset($settings['custom_holidays'][$date])) {
            unset($settings['custom_holidays'][$date]);
            \App\Services\WorkingDayService::saveCalendarSettings($settings);
        }

        return redirect()->route('admin.dashboard')
            ->with('success', "Custom holiday for {$date} removed from the municipal calendar.");
    }
}
