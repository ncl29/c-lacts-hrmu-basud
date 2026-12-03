<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Ensure two generic, non-personal Admin accounts exist:
     * 1. Primary: admin_hrmu (HRMU System Administrator)
     * 2. Backup:  admin_hrmu_2 (HRMU Backup Administrator)
     */
    public function up(): void
    {
        $now = Carbon::now();
        $hrmuOffice = DB::table('offices')->where('office_name', 'like', '%Human Resource%')->first();
        $hrmuOfficeId = $hrmuOffice->office_id ?? 1;

        // 1. Update primary admin_hrmu profile to generic administrative identity
        $primaryAdmin = DB::table('users')->where('username', 'admin_hrmu')->first();
        if ($primaryAdmin) {
            if ($primaryAdmin->employee_id) {
                DB::table('employees')
                    ->where('employee_id', $primaryAdmin->employee_id)
                    ->update([
                        'full_name' => 'HRMU System Administrator',
                        'first_name' => 'HRMU',
                        'middle_name' => 'System',
                        'last_name' => 'Administrator',
                        'position' => 'System Administrator — HRMU',
                        'updated_at' => $now,
                    ]);
            }

            if (empty($primaryAdmin->email)) {
                $emailTaken = DB::table('users')
                    ->where('email', 'hrmu.admin1@basud.gov.ph')
                    ->where('user_id', '!=', $primaryAdmin->user_id)
                    ->exists();

                if (!$emailTaken) {
                    DB::table('users')
                        ->where('user_id', $primaryAdmin->user_id)
                        ->update([
                            'email' => 'hrmu.admin1@basud.gov.ph',
                            'updated_at' => $now,
                        ]);
                }
            }
        }

        // 2. Create secondary generic backup Admin (admin_hrmu_2) if missing
        $backupAdmin = DB::table('users')->where('username', 'admin_hrmu_2')->first();
        if (!$backupAdmin) {
            $backupEmployee = DB::table('employees')->where('employee_no', 'HRMU-ADMIN-2')->first();

            if (!$backupEmployee) {
                $empId = DB::table('employees')->insertGetId([
                    'employee_no' => 'HRMU-ADMIN-2',
                    'full_name' => 'HRMU Backup Administrator',
                    'first_name' => 'HRMU',
                    'middle_name' => 'Backup',
                    'last_name' => 'Administrator',
                    'position' => 'Backup System Administrator / OIC — HRMU',
                    'employment_type' => 'Permanent',
                    'office_id' => $hrmuOfficeId,
                    'date_hired' => '2026-01-01',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $empId = $backupEmployee->employee_id ?? $backupEmployee->id;
            }

            $backupEmailTaken = DB::table('users')->where('email', 'hrmu.admin2@basud.gov.ph')->exists();

            DB::table('users')->insert([
                'employee_id' => $empId,
                'username' => 'admin_hrmu_2',
                'email' => $backupEmailTaken ? null : 'hrmu.admin2@basud.gov.ph',
                'password_hash' => Hash::make('password123'),
                'role' => 'admin',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $backupAdmin = DB::table('users')->where('username', 'admin_hrmu_2')->first();
        if ($backupAdmin) {
            DB::table('users')->where('user_id', $backupAdmin->user_id)->delete();
            if ($backupAdmin->employee_id) {
                DB::table('employees')->where('employee_id', $backupAdmin->employee_id)->delete();
            }
        }
    }
};
