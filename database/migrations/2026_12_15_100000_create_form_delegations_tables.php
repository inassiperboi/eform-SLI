<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('form_menus')) {
            Schema::create('form_menus', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 60)->unique();
                $table->string('name');
                $table->string('category', 100)->default('Umum');
                $table->foreignId('form_type_id')->nullable()->constrained('form_types')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(100);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('form_delegations')) {
            Schema::create('form_delegations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delegator_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('represented_employee_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('form_menu_id')->constrained('form_menus')->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(
                    ['delegator_user_id', 'represented_employee_id', 'form_menu_id'],
                    'form_delegations_unique_grant'
                );
                $table->index(['delegator_user_id', 'form_menu_id', 'is_active'], 'form_delegations_lookup_idx');
            });
        }

        Schema::table('form_submissions', function (Blueprint $table): void {
            if (!Schema::hasColumn('form_submissions', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('form_submissions', 'represented_employee_id')) {
                $table->foreignId('represented_employee_id')->nullable()->after('created_by_user_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('form_submissions', 'delegation_id')) {
                $table->foreignId('delegation_id')->nullable()->after('represented_employee_id')->constrained('form_delegations')->nullOnDelete();
            }
            if (!Schema::hasColumn('form_submissions', 'updated_by_user_id')) {
                $table->foreignId('updated_by_user_id')->nullable()->after('delegation_id')->constrained('users')->nullOnDelete();
            }
        });

        DB::table('form_submissions')
            ->whereNull('created_by_user_id')
            ->update([
                'created_by_user_id' => DB::raw('COALESCE(submitted_by, user_id)'),
                'represented_employee_id' => DB::raw('user_id'),
                'updated_by_user_id' => DB::raw('COALESCE(submitted_by, user_id)'),
            ]);

        if (Schema::hasTable('hpp_documents')) {
            Schema::table('hpp_documents', function (Blueprint $table): void {
                if (!Schema::hasColumn('hpp_documents', 'created_by_user_id')) {
                    $table->foreignId('created_by_user_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('hpp_documents', 'represented_employee_id')) {
                    $table->foreignId('represented_employee_id')->nullable()->after('created_by_user_id')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('hpp_documents', 'delegation_id')) {
                    $table->foreignId('delegation_id')->nullable()->after('represented_employee_id')->constrained('form_delegations')->nullOnDelete();
                }
            });

            DB::table('hpp_documents')
                ->whereNull('created_by_user_id')
                ->update([
                    'created_by_user_id' => DB::raw('created_by'),
                    'represented_employee_id' => DB::raw('created_by'),
                ]);
        }

        if (Schema::hasTable('hpp_revisions')) {
            Schema::table('hpp_revisions', function (Blueprint $table): void {
                if (!Schema::hasColumn('hpp_revisions', 'created_by_user_id')) {
                    $table->foreignId('created_by_user_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('hpp_revisions', 'updated_by_user_id')) {
                    $table->foreignId('updated_by_user_id')->nullable()->after('created_by_user_id')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('hpp_revisions', 'represented_employee_id')) {
                    $table->foreignId('represented_employee_id')->nullable()->after('updated_by_user_id')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('hpp_revisions', 'delegation_id')) {
                    $table->foreignId('delegation_id')->nullable()->after('represented_employee_id')->constrained('form_delegations')->nullOnDelete();
                }
            });

            DB::table('hpp_revisions')
                ->whereNull('created_by_user_id')
                ->update([
                    'created_by_user_id' => DB::raw('created_by'),
                    'updated_by_user_id' => DB::raw('created_by'),
                    'represented_employee_id' => DB::raw('created_by'),
                ]);
        }

        // Seed initial form_menus catalog from existing form_types + FORM HPP 1
        $now = now();
        $formTypes = DB::table('form_types')->orderBy('id')->get();
        foreach ($formTypes as $idx => $ft) {
            $exists = DB::table('form_menus')->where('code', $ft->code)->exists();
            if (!$exists) {
                DB::table('form_menus')->insert([
                    'code' => $ft->code,
                    'name' => $ft->name,
                    'category' => $ft->category ?? 'Umum',
                    'form_type_id' => $ft->id,
                    'is_active' => (bool) $ft->is_active,
                    'sort_order' => 10 + $idx,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (!DB::table('form_menus')->where('code', 'HPP1')->exists()) {
            DB::table('form_menus')->insert([
                'code' => 'HPP1',
                'name' => 'FORM HPP 1 (Harga Pokok Penjualan 1)',
                'category' => 'Divisi Bisnis',
                'form_type_id' => null,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Add audit permission without disturbing existing role permissions
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $auditPermission = Permission::firstOrCreate([
            'name' => 'documents.audit',
            'guard_name' => 'web',
        ]);

        foreach (['Super Administrator', 'Administrator'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && !$role->hasPermissionTo($auditPermission)) {
                $role->givePermissionTo($auditPermission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('hpp_revisions')) {
            Schema::table('hpp_revisions', function (Blueprint $table): void {
                if (Schema::hasColumn('hpp_revisions', 'delegation_id')) {
                    $table->dropConstrainedForeignId('delegation_id');
                }
                if (Schema::hasColumn('hpp_revisions', 'represented_employee_id')) {
                    $table->dropConstrainedForeignId('represented_employee_id');
                }
                if (Schema::hasColumn('hpp_revisions', 'updated_by_user_id')) {
                    $table->dropConstrainedForeignId('updated_by_user_id');
                }
                if (Schema::hasColumn('hpp_revisions', 'created_by_user_id')) {
                    $table->dropConstrainedForeignId('created_by_user_id');
                }
            });
        }

        if (Schema::hasTable('hpp_documents')) {
            Schema::table('hpp_documents', function (Blueprint $table): void {
                if (Schema::hasColumn('hpp_documents', 'delegation_id')) {
                    $table->dropConstrainedForeignId('delegation_id');
                }
                if (Schema::hasColumn('hpp_documents', 'represented_employee_id')) {
                    $table->dropConstrainedForeignId('represented_employee_id');
                }
                if (Schema::hasColumn('hpp_documents', 'created_by_user_id')) {
                    $table->dropConstrainedForeignId('created_by_user_id');
                }
            });
        }

        Schema::table('form_submissions', function (Blueprint $table): void {
            if (Schema::hasColumn('form_submissions', 'updated_by_user_id')) {
                $table->dropConstrainedForeignId('updated_by_user_id');
            }
            if (Schema::hasColumn('form_submissions', 'delegation_id')) {
                $table->dropConstrainedForeignId('delegation_id');
            }
            if (Schema::hasColumn('form_submissions', 'represented_employee_id')) {
                $table->dropConstrainedForeignId('represented_employee_id');
            }
            if (Schema::hasColumn('form_submissions', 'created_by_user_id')) {
                $table->dropConstrainedForeignId('created_by_user_id');
            }
        });

        Schema::dropIfExists('form_delegations');
        Schema::dropIfExists('form_menus');
    }
};
