<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add optional manager_id standby column to users for documents requiring Manager approval.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'manager_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreignId('manager_id')
                    ->nullable()
                    ->after('approver_level2_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'manager_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropForeign(['manager_id']);
                $table->dropColumn('manager_id');
            });
        }
    }
};
