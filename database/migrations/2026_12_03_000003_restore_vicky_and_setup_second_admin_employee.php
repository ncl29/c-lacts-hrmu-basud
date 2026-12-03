<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Restore admin_hrmu to Vicky C. Alvaro and configure admin_hrmu_2 (Juan Dela Cruz)
     * as a second Admin with its own separate Employee profile and Leave Balances.
     */
    public function up(): void
    {
        $now = Carbon::now();

        // 1. Restore Vicky C. Alvaro on admin_hrmu
        $primaryAdmin = DB::table('users')->where('username', 'admin_hrmu')->first();
        if ($primaryAdmin && $primaryAdmin->employee_id) {
            DB::table('employees')
                ->where('employee_id', $primaryAdmin->employee_id)
                ->update([
                    'full_name' => 'Vicky C. Alvaro',
                    'first_name' => 'Vicky',
                    'middle_name' => 'C.',
                    'last_name' => 'Alvaro',
                    'position' => 'Administrative Officer IV - HRMU II',
                    'updated_at' => $now,
                ]);
        }

        // 2. Update admin_hrmu_2 to Juan Dela Cruz with separate 2026 leave balances
        $backupAdmin = DB::table('users')->where('username', 'admin_hrmu_2')->first();
        if ($backupAdmin && $backupAdmin->employee_id) {
            $empId = $backupAdmin->employee_id;

            DB::table('employees')
                ->where('employee_id', $empId)
                ->update([
                    'full_name' => 'Juan Dela Cruz',
                    'first_name' => 'Juan',
                    'middle_name' => null,
                    'last_name' => 'Dela Cruz',
                    'position' => 'Administrative Officer II (OIC - Admin)',
                    'date_hired' => '2022-06-01',
                    'updated_at' => $now,
                ]);

            $leaveTypes = DB::table('leave_types')->pluck('leave_type_id', 'code');
            $seedBalances = [
                'VL' => 15.000,
                'SL' => 12.500,
                'FL' => 5.000,
                'SPL' => 3.000,
                'WL' => 5.000,
            ];

            foreach ($seedBalances as $code => $balance) {
                $typeId = $leaveTypes[$code] ?? null;
                if (!$typeId) {
                    continue;
                }

                $exists = DB::table('leave_balances')
                    ->where('employee_id', $empId)
                    ->where('leave_type_id', $typeId)
                    ->where('year', 2026)
                    ->exists();

                if (!$exists) {
                    DB::table('leave_balances')->insert([
                        'employee_id' => $empId,
                        'leave_type_id' => $typeId,
                        'year' => 2026,
                        'balance' => $balance,
                        'last_posted_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No destructive rollback needed
    }
};
