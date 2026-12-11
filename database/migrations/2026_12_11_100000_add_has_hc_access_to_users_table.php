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
            if (!Schema::hasColumn('users', 'has_hc_access')) {
                $table->boolean('has_hc_access')->default(false)->after('is_active');
            }
        });

        // Grant default HC access to Super Administrator and actual HR/HC team accounts
        DB::table('users')
            ->whereIn('username', ['superadmin', 'rani.ap', 'imelda.i'])
            ->orWhereIn('employee_id', ['SLI-001', '201006', '301031'])
            ->update(['has_hc_access' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'has_hc_access')) {
                $table->dropColumn('has_hc_access');
            }
        });
    }
};
