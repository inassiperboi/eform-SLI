<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (!Schema::hasColumn('users', 'has_policy_access')) {
                $table->boolean('has_policy_access')->default(false)->after('has_hc_access');
            }
        });

        // Grant default policy management access (Manajemen Cuti Tahunan) to Admin, BOD, and HR Manager
        DB::table('users')
            ->whereIn('username', ['superadmin', 'admin', 'antonidavid', 'lieyin', 'wiwienindarto', 'imelda.i'])
            ->orWhereIn('employee_id', ['SLI-001', 'ADM-001', '101001', '101002', '101003', '301031'])
            ->update(['has_policy_access' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'has_policy_access')) {
                $table->dropColumn('has_policy_access');
            }
        });
    }
};
