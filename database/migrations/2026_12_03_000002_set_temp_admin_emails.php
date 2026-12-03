<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Temporarily assign mikyllanicolen@gmail.com (and +admin2 Gmail alias)
     * to the two generic Admin accounts.
     */
    public function up(): void
    {
        $now = Carbon::now();

        $primaryAdmin = DB::table('users')->where('username', 'admin_hrmu')->first();
        if ($primaryAdmin) {
            $primaryTaken = DB::table('users')
                ->where('email', 'mikyllanicolen@gmail.com')
                ->where('user_id', '!=', $primaryAdmin->user_id)
                ->exists();

            $targetEmail = $primaryTaken ? 'mikyllanicolen+admin1@gmail.com' : 'mikyllanicolen@gmail.com';
            $aliasTaken = DB::table('users')
                ->where('email', $targetEmail)
                ->where('user_id', '!=', $primaryAdmin->user_id)
                ->exists();

            if (!$aliasTaken) {
                DB::table('users')
                    ->where('user_id', $primaryAdmin->user_id)
                    ->update([
                        'email' => $targetEmail,
                        'updated_at' => $now,
                    ]);
            }
        }

        $backupAdmin = DB::table('users')->where('username', 'admin_hrmu_2')->first();
        if ($backupAdmin) {
            $backupTaken = DB::table('users')
                ->where('email', 'mikyllanicolen+admin2@gmail.com')
                ->where('user_id', '!=', $backupAdmin->user_id)
                ->exists();

            if (!$backupTaken) {
                DB::table('users')
                    ->where('user_id', $backupAdmin->user_id)
                    ->update([
                        'email' => 'mikyllanicolen+admin2@gmail.com',
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No destructive rollback needed for temporary email assignment
    }
};
