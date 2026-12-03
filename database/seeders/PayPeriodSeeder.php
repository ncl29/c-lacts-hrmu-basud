<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PayPeriodSeeder extends Seeder
{
    /**
     * Run the database seeds for 2026 semi-monthly pay periods.
     */
    public function run(): void
    {
        $now = Carbon::now();
        $year = 2026;
        $periods = [];

        for ($month = 1; $month <= 12; $month++) {
            $monthStr = str_pad($month, 2, '0', STR_PAD_LEFT);
            $lastDay = Carbon::create($year, $month, 1)->endOfMonth()->day;

            // Full-month period: Day 01 to Last Day of Month (half = 0)
            $periods[] = [
                'month' => $month,
                'half' => 0,
                'start_date' => "{$year}-{$monthStr}-01",
                'end_date' => "{$year}-{$monthStr}-{$lastDay}",
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($periods as $period) {
            DB::table('pay_periods')->updateOrInsert(
                [
                    'month' => $period['month'],
                    'half' => $period['half'],
                    'start_date' => $period['start_date'],
                ],
                [
                    'end_date' => $period['end_date'],
                    'updated_at' => $period['updated_at'],
                    'created_at' => $now,
                ]
            );
        }

        $this->command->info('✔ Seeded ' . count($periods) . ' semi-monthly pay periods for year ' . $year . '.');
    }
}
