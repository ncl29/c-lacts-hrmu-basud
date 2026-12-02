<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Convert existing 4-digit department-prefixed employee numbers (e.g. HRMU-0001)
     * to 3-digit format (e.g. HRMU-001).
     */
    public function up(): void
    {
        $employees = DB::table('employees')->get(['employee_id', 'employee_no']);

        foreach ($employees as $emp) {
            if (!$emp->employee_no) {
                continue;
            }

            if (preg_match('/^([A-Z]+)-0(\d{3})$/', $emp->employee_no, $m)) {
                $newNo = $m[1] . '-' . $m[2];
                $exists = DB::table('employees')
                    ->where('employee_no', $newNo)
                    ->where('employee_id', '!=', $emp->employee_id)
                    ->exists();

                if (!$exists) {
                    DB::table('employees')
                        ->where('employee_id', $emp->employee_id)
                        ->update(['employee_no' => $newNo]);
                }
            }
        }
    }

    public function down(): void
    {
        $employees = DB::table('employees')->get(['employee_id', 'employee_no']);

        foreach ($employees as $emp) {
            if (!$emp->employee_no) {
                continue;
            }

            if (preg_match('/^([A-Z]+)-(\d{3})$/', $emp->employee_no, $m)) {
                $oldNo = $m[1] . '-0' . $m[2];
                $exists = DB::table('employees')
                    ->where('employee_no', $oldNo)
                    ->where('employee_id', '!=', $emp->employee_id)
                    ->exists();

                if (!$exists) {
                    DB::table('employees')
                        ->where('employee_id', $emp->employee_id)
                        ->update(['employee_no' => $oldNo]);
                }
            }
        }
    }
};
