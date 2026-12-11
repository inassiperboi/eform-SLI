<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_annual_leaves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('base_quota')->default(12);
            $table->integer('adjustment_days')->default(0);
            $table->smallInteger('quota')->default(12);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'year']);
            $table->index('year');
        });

        Schema::create('leave_adjustment_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('adjusted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('action_type', 32); // addition, deduction, mass_holiday, quota_reset
            $table->string('scope', 32)->default('individual'); // global, individual, department, mass_holiday
            $table->integer('days'); // delta days or assigned quota
            $table->integer('balance_before'); // remaining leave before
            $table->integer('balance_after');  // remaining leave after
            $table->integer('quota_before')->nullable();
            $table->integer('quota_after')->nullable();
            $table->text('reason');
            $table->timestamps();

            $table->index(['user_id', 'year']);
            $table->index(['year', 'action_type']);
        });

        // Register permission for leave management
        $permission = Permission::firstOrCreate(['name' => 'annual_leaves.manage', 'guard_name' => 'web']);
        $adminRoles = Role::whereIn('name', ['Super Administrator', 'Administrator'])->get();
        foreach ($adminRoles as $role) {
            $role->givePermissionTo($permission);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_adjustment_histories');
        Schema::dropIfExists('user_annual_leaves');
    }
};
