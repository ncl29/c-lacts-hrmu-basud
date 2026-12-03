<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    /**
     * Correct Starla Table IV 3-minute equivalent from 0.0006 (stored as 0.001) to 0.006.
     */
    public function up(): void
    {
        DB::table('starla_reference')
            ->where('table_ref', 'Table IV')
            ->where('input_value', '3 mins')
            ->update([
                'day_equivalent' => 0.006,
                'updated_at' => Carbon::now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentionally left as a no-op to preserve corrected CSC Table IV value.
    }
};
