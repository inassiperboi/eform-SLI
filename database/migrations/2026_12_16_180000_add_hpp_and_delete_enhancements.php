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
            if (!Schema::hasColumn('users', 'has_document_delete_access')) {
                $table->boolean('has_document_delete_access')
                    ->default(false)
                    ->after('has_policy_access');
            }
        });

        // Default document delete access only for Super Administrator
        DB::table('users')
            ->where('username', 'superadmin')
            ->orWhere('employee_id', 'SLI-001')
            ->update(['has_document_delete_access' => true]);

        if (!Schema::hasTable('hpp_item_units')) {
            Schema::create('hpp_item_units', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('hpp_item_id')->constrained('hpp_items')->cascadeOnDelete();
                $table->foreignId('hpp_unit_id')->constrained('hpp_units')->cascadeOnDelete();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['hpp_item_id', 'hpp_unit_id'], 'hpp_item_unit_unique');
            });

            // Backfill existing Master Item default units into the pivot table
            $items = DB::table('hpp_items')->whereNotNull('default_unit_id')->get(['id', 'default_unit_id']);
            foreach ($items as $item) {
                DB::table('hpp_item_units')->insertOrIgnore([
                    'hpp_item_id' => $item->id,
                    'hpp_unit_id' => $item->default_unit_id,
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::table('hpp_revisions', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_revisions', 'roundup_digits')) {
                $table->smallInteger('roundup_digits')
                    ->default(0)
                    ->after('tax_note');
            }
        });

        Schema::table('hpp_shipping_alternatives', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_shipping_alternatives', 'is_manual_composition')) {
                $table->boolean('is_manual_composition')
                    ->default(false)
                    ->after('is_selected_for_final');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hpp_shipping_alternatives', function (Blueprint $table): void {
            if (Schema::hasColumn('hpp_shipping_alternatives', 'is_manual_composition')) {
                $table->dropColumn('is_manual_composition');
            }
        });

        Schema::table('hpp_revisions', function (Blueprint $table): void {
            if (Schema::hasColumn('hpp_revisions', 'roundup_digits')) {
                $table->dropColumn('roundup_digits');
            }
        });

        Schema::dropIfExists('hpp_item_units');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'has_document_delete_access')) {
                $table->dropColumn('has_document_delete_access');
            }
        });
    }
};
