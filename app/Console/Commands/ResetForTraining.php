<?php

namespace App\Console\Commands;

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
    protected $description = 'Wipe all transactional leave/routing/audit/deduction data while keeping users, employees, leave balances, and reference tables intact for user training.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (!$this->option('force') && !$this->confirm('This will permanently wipe all leave applications, routing logs, attendance deductions, transmittals, leave records, attachments, and audit logs (keeping users, employees, balances, and reference tables). Continue?')) {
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

        $this->newLine();
        $this->info('✔ System wiped and ready for user training.');
        $this->line('  Preserved: users, employees, leave_balances, offices, leave_types, starla_reference, pay_periods.');

        return self::SUCCESS;
    }
}
