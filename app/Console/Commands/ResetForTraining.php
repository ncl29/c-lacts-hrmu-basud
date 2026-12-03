<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ResetForTraining extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'clacts:reset-for-training {--force : Skip confirmation prompt in production}';

    /**
     * The console command description.
     */
    protected $description = 'Wipe all transactional data and rebuild pure Earned-only leave records & balances from each employee\'s date_hired (zero leaves filed) for user training.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (!$this->option('force') && !$this->confirm('This will wipe all leave applications, routing logs, attendance deductions, transmittals, leave records, balances, attachments, and audit logs, then rebuild Earned-only credits from each employee\'s date_hired. Continue?')) {
            $this->info('Cancelled. No data was modified.');
            return self::SUCCESS;
        }

        $tablesToWipe = [
            'leave_attachments',
            'routing_logs',
            'transmittal_items',
            'transmittals',
            'attendance_deductions',
            'leave_ledger_entries',
            'leave_records',
            'leave_record_releases',
            'leave_applications',
            'leave_balances',
            'audit_logs',
        ];

        $driver = DB::getDriverName();

        try {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF');
            }

            foreach ($tablesToWipe as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                    $this->line(" • Cleared table: {$table}");
                }
            }
        } finally {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        }

        // Remove uploaded leave attachment files if present
        foreach (['leave_attachments', 'attachments', 'approved_letters'] as $dir) {
            if (Storage::disk('public')->exists($dir)) {
                Storage::disk('public')->deleteDirectory($dir);
            }
            if (Storage::disk('local')->exists($dir)) {
                Storage::disk('local')->deleteDirectory($dir);
            }
        }

        // Rebuild pure Earned-only leave records & balances from date_hired up to current month
        $now = Carbon::now();
        $currentYear = $now->year;
        $endMonth = $now->copy()->startOfMonth();

        $leaveTypes = LeaveType::whereIn('code', ['VL', 'SL', 'FL', 'SPL', 'WL'])->get()->keyBy('code');
        $employees = Employee::eligibleForLeave()->active()->get();
        $totalRecordsCreated = 0;

        DB::transaction(function () use ($employees, $leaveTypes, $now, $currentYear, $endMonth, &$totalRecordsCreated) {
            foreach ($employees as $employee) {
                $hireDate = $employee->date_hired ? Carbon::parse($employee->date_hired) : $now->copy();
                $startMonth = $hireDate->copy()->startOfMonth();
                if ($startMonth->gt($endMonth)) {
                    $startMonth = $endMonth->copy();
                }

                $firstMonthCalc = $employee->getStartingMonthTableIICredit();
                $firstMonthCredit = (float) ($firstMonthCalc['credit'] ?? 1.250);

                $cursor = $startMonth->copy();
                $rowOrder = 1;
                $runningVl = 0.0;
                $runningSl = 0.0;

                while ($cursor->lte($endMonth)) {
                    $isFirstMonth = $cursor->equalTo($startMonth);
                    $earned = $isFirstMonth ? $firstMonthCredit : 1.250;
                    $runningVl = round($runningVl + $earned, 3);
                    $runningSl = round($runningSl + $earned, 3);

                    $isProrated = $isFirstMonth && $hireDate->day > 1;
                    $particular = $isFirstMonth
                        ? "Earned (Table II: {$hireDate->format('M d, Y')})"
                        : 'Earned';
                    $actionDate = $isFirstMonth
                        ? $hireDate->format('n/j/Y')
                        : $cursor->format('n/1/Y');

                    LeaveRecord::create([
                        'employee_id' => $employee->employee_id,
                        'period' => $cursor->format('F Y'),
                        'particular' => $particular,
                        'accrual_month' => $cursor->format('Y-m'),
                        'is_prorated' => $isProrated,
                        'vl_earned' => number_format($earned, 3, '.', ''),
                        'vl_absence_with_pay' => null,
                        'vl_balance' => number_format($runningVl, 3, '.', ''),
                        'vl_absence_without_pay' => null,
                        'sl_earned' => number_format($earned, 3, '.', ''),
                        'sl_absence_with_pay' => null,
                        'sl_balance' => number_format($runningSl, 3, '.', ''),
                        'sl_absence_without_pay' => null,
                        'date_action_taken' => $actionDate,
                        'row_order' => $rowOrder++,
                        'encoded_by' => 1,
                    ]);

                    $totalRecordsCreated++;
                    $cursor->addMonth();
                }

                // Sync current-year leave_balances from accumulated Earned credits
                $balancesToSet = [
                    'VL' => $runningVl,
                    'SL' => $runningSl,
                    'FL' => $runningVl >= 10.0 ? 5.000 : 0.000,
                    'SPL' => 3.000,
                    'WL' => 5.000,
                ];

                foreach ($balancesToSet as $code => $balValue) {
                    $lt = $leaveTypes->get($code);
                    if (!$lt) {
                        continue;
                    }
                    LeaveBalance::create([
                        'employee_id' => $employee->employee_id,
                        'leave_type_id' => $lt->leave_type_id,
                        'year' => $currentYear,
                        'balance' => number_format($balValue, 3, '.', ''),
                        'last_posted_at' => $now,
                    ]);
                }
            }
        });

        $this->newLine();
        $this->info('✔ System wiped and rebuilt with Earned-only credits (zero leaves filed).');
        $this->line(" • Leave-eligible employees initialized: {$employees->count()}");
        $this->line(" • Monthly Earned rows generated: {$totalRecordsCreated}");
        $this->line(' • Preserved: users, employees, offices, leave_types, starla_reference, pay_periods.');

        return self::SUCCESS;
    }
}
