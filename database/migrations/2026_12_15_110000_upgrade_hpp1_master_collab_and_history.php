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
        if (!Schema::hasTable('hpp_units')) {
            Schema::create('hpp_units', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 120);
                $table->string('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('hpp_items')) {
            Schema::create('hpp_items', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name');
                $table->string('category', 80)->default('Material');
                $table->text('description')->nullable();
                $table->foreignId('default_unit_id')->nullable()->constrained('hpp_units')->nullOnDelete();
                $table->string('standard_unit', 40)->default('sak');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // Seed standard units (editable & extensible by authorized users)
        $now = now();
        $defaultUnits = [
            ['code' => 'CTN', 'name' => 'Karton (CTN)', 'description' => 'Satuan karton / dus'],
            ['code' => 'SAK', 'name' => 'Sak (SAK)', 'description' => 'Satuan sak / karung'],
            ['code' => 'TON', 'name' => 'Ton (TON)', 'description' => 'Satuan ton metrik'],
            ['code' => 'KG', 'name' => 'Kilogram (KG)', 'description' => 'Satuan berat kilogram'],
            ['code' => 'PCS', 'name' => 'Pieces (PCS)', 'description' => 'Satuan eceran / buah'],
            ['code' => 'M3', 'name' => 'Meter Kubik (M3)', 'description' => 'Satuan volume kubikasi'],
            ['code' => 'UNIT', 'name' => 'Unit (UNIT)', 'description' => 'Satuan unit'],
        ];
        foreach ($defaultUnits as $u) {
            if (!DB::table('hpp_units')->where('code', $u['code'])->exists()) {
                DB::table('hpp_units')->insert(array_merge($u, [
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // Upgrade hpp_documents for collaboration, optimistic locking, and Last Modified tracking
        Schema::table('hpp_documents', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_documents', 'version_lock')) {
                $table->unsignedInteger('version_lock')->default(1)->after('status');
            }
            if (!Schema::hasColumn('hpp_documents', 'current_version_number')) {
                $table->unsignedInteger('current_version_number')->default(1)->after('version_lock');
            }
            if (!Schema::hasColumn('hpp_documents', 'last_modified_at')) {
                $table->timestamp('last_modified_at')->nullable()->after('updated_by');
            }
            if (!Schema::hasColumn('hpp_documents', 'last_modified_by_name')) {
                $table->string('last_modified_by_name')->nullable()->after('last_modified_at');
            }
            if (!Schema::hasColumn('hpp_documents', 'editing_by_user_id')) {
                $table->foreignId('editing_by_user_id')->nullable()->after('last_modified_by_name')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('hpp_documents', 'editing_heartbeat_at')) {
                $table->timestamp('editing_heartbeat_at')->nullable()->after('editing_by_user_id');
            }
        });

        // Upgrade hpp_revisions for nullable draft fields + Master Item/Unit snapshot links
        Schema::table('hpp_revisions', function (Blueprint $table): void {
            $table->date('document_date')->nullable()->change();
            $table->string('customer_name')->nullable()->change();
            $table->string('project_name')->nullable()->change();
            $table->string('item_name')->nullable()->change();

            if (!Schema::hasColumn('hpp_revisions', 'hpp_item_id')) {
                $table->foreignId('hpp_item_id')->nullable()->after('loading_origin')->constrained('hpp_items')->nullOnDelete();
            }
            if (!Schema::hasColumn('hpp_revisions', 'hpp_unit_id')) {
                $table->foreignId('hpp_unit_id')->nullable()->after('quantity')->constrained('hpp_units')->nullOnDelete();
            }
        });

        // Upgrade hpp_logistics_items for Bulan Penawaran, conversion_quantity, hpp1_unit, master links
        Schema::table('hpp_logistics_items', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_logistics_items', 'hpp_item_id')) {
                $table->foreignId('hpp_item_id')->nullable()->after('hpp_revision_id')->constrained('hpp_items')->nullOnDelete();
            }
            if (!Schema::hasColumn('hpp_logistics_items', 'offer_month')) {
                $table->string('offer_month', 80)->nullable()->after('supplier_name');
            }
            if (!Schema::hasColumn('hpp_logistics_items', 'conversion_quantity')) {
                $table->decimal('conversion_quantity', 14, 4)->default(1)->after('qty_factor');
            }
            if (!Schema::hasColumn('hpp_logistics_items', 'hpp1_unit')) {
                $table->string('hpp1_unit', 40)->default('sak')->after('hpp1_amount');
            }
        });

        // Upgrade hpp_material_items for Master Item link & Satuan HPP 1 + conversion
        Schema::table('hpp_material_items', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_material_items', 'hpp_item_id')) {
                $table->foreignId('hpp_item_id')->nullable()->after('hpp_revision_id')->constrained('hpp_items')->nullOnDelete();
            }
            if (!Schema::hasColumn('hpp_material_items', 'hpp1_unit')) {
                $table->string('hpp1_unit', 40)->default('sak')->after('unit');
            }
            if (!Schema::hasColumn('hpp_material_items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 14, 4)->default(1)->after('hpp1_unit');
            }
            if (!Schema::hasColumn('hpp_material_items', 'conversion_quantity')) {
                $table->decimal('conversion_quantity', 14, 4)->default(1)->after('conversion_factor');
            }
            if (!Schema::hasColumn('hpp_material_items', 'hpp1_price')) {
                $table->decimal('hpp1_price', 18, 4)->default(0)->after('conversion_quantity');
            }
        });

        if (!Schema::hasTable('hpp_document_contributors')) {
            Schema::create('hpp_document_contributors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('hpp_document_id')->constrained('hpp_documents')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role', 20)->default('editor'); // editor | viewer
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['hpp_document_id', 'user_id'], 'hpp_doc_contributor_unique');
            });
        }

        if (!Schema::hasTable('hpp_document_versions')) {
            Schema::create('hpp_document_versions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('hpp_document_id')->constrained('hpp_documents')->cascadeOnDelete();
                $table->foreignId('hpp_revision_id')->nullable()->constrained('hpp_revisions')->nullOnDelete();
                $table->unsignedInteger('version_number');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name');
                $table->string('action_type', 40)->default('updated');
                $table->string('change_summary')->nullable();
                $table->longText('snapshot_payload');
                $table->string('snapshot_hash', 64)->index();
                $table->unsignedBigInteger('restored_from_version_id')->nullable();
                $table->timestamps();

                $table->unique(['hpp_document_id', 'version_number'], 'hpp_doc_version_num_unique');
            });
        }

        if (!Schema::hasTable('hpp_document_version_details')) {
            Schema::create('hpp_document_version_details', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('hpp_document_version_id')->constrained('hpp_document_versions')->cascadeOnDelete();
                $table->string('section_name', 80);
                $table->string('field_label', 160);
                $table->string('change_type', 20)->default('modified'); // added | removed | modified
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->timestamps();
            });
        }

        // Permissions for Master Item, Master Satuan, and HPP 1
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['hpp1.access', 'hpp1.master_manage'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            foreach (['Super Administrator', 'Administrator'] as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role && !$role->hasPermissionTo($perm)) {
                    $role->givePermissionTo($perm);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('hpp_document_version_details');
        Schema::dropIfExists('hpp_document_versions');
        Schema::dropIfExists('hpp_document_contributors');

        Schema::table('hpp_material_items', function (Blueprint $table): void {
            foreach (['hpp1_price', 'conversion_quantity', 'conversion_factor', 'hpp1_unit'] as $col) {
                if (Schema::hasColumn('hpp_material_items', $col)) {
                    $table->dropColumn($col);
                }
            }
            if (Schema::hasColumn('hpp_material_items', 'hpp_item_id')) {
                $table->dropConstrainedForeignId('hpp_item_id');
            }
        });

        Schema::table('hpp_logistics_items', function (Blueprint $table): void {
            foreach (['hpp1_unit', 'conversion_quantity', 'offer_month'] as $col) {
                if (Schema::hasColumn('hpp_logistics_items', $col)) {
                    $table->dropColumn($col);
                }
            }
            if (Schema::hasColumn('hpp_logistics_items', 'hpp_item_id')) {
                $table->dropConstrainedForeignId('hpp_item_id');
            }
        });

        Schema::table('hpp_revisions', function (Blueprint $table): void {
            if (Schema::hasColumn('hpp_revisions', 'hpp_unit_id')) {
                $table->dropConstrainedForeignId('hpp_unit_id');
            }
            if (Schema::hasColumn('hpp_revisions', 'hpp_item_id')) {
                $table->dropConstrainedForeignId('hpp_item_id');
            }
        });

        Schema::table('hpp_documents', function (Blueprint $table): void {
            if (Schema::hasColumn('hpp_documents', 'editing_by_user_id')) {
                $table->dropConstrainedForeignId('editing_by_user_id');
            }
            foreach (['editing_heartbeat_at', 'last_modified_by_name', 'last_modified_at', 'current_version_number', 'version_lock'] as $col) {
                if (Schema::hasColumn('hpp_documents', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('hpp_items');
        Schema::dropIfExists('hpp_units');
    }
};
