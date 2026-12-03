<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Update all employees' date_hired (including admins) to start in year 2025.
     */
    public function up(): void
    {
        $employees = DB::table('employees')->select('employee_id', 'date_hired')->get();
        $now = Carbon::now();

        foreach ($employees as $emp) {
            if (!empty($emp->date_hired)) {
                $parsed = Carbon::parse($emp->date_hired);
                $month = $parsed->month;
                $day = ($month === 2 && $parsed->day === 29) ? 28 : $parsed->day;
                $newDate = sprintf('2025-%02d-%02d', $month, $day);
            } else {
                $newDate = '2025-01-01';
            }

            DB::table('employees')
                ->where('employee_id', $emp->employee_id)
                ->update([
                    'date_hired' => $newDate,
                    'updated_at' => $now,
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentionally left as a no-op to avoid restoring arbitrary prior dates.
    }
};
