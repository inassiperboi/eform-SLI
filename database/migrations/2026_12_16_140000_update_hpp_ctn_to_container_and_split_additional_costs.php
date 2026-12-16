<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Update CTN unit label from Karton to Container and add separate Material/Logistics additional cost columns.
     */
    public function up(): void
    {
        if (Schema::hasTable('hpp_units')) {
            DB::table('hpp_units')
                ->where('code', 'CTN')
                ->update([
                    'name' => 'Container (CTN)',
                    'description' => 'Satuan container',
                    'updated_at' => now(),
                ]);
        }

        Schema::table('hpp_revisions', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_revisions', 'material_additional_cost_percent')) {
                $table->decimal('material_additional_cost_percent', 8, 4)
                    ->nullable()
                    ->after('additional_cost_percent');
            }
            if (!Schema::hasColumn('hpp_revisions', 'logistics_additional_cost_percent')) {
                $table->decimal('logistics_additional_cost_percent', 8, 4)
                    ->nullable()
                    ->after('material_additional_cost_percent');
            }
        });

        Schema::table('hpp_shipping_alternatives', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_shipping_alternatives', 'material_additional_cost_percent')) {
                $table->decimal('material_additional_cost_percent', 8, 4)
                    ->nullable()
                    ->after('additional_cost_percent');
            }
            if (!Schema::hasColumn('hpp_shipping_alternatives', 'material_additional_cost_amount')) {
                $table->decimal('material_additional_cost_amount', 18, 4)
                    ->default(0)
                    ->after('material_additional_cost_percent');
            }
            if (!Schema::hasColumn('hpp_shipping_alternatives', 'logistics_additional_cost_percent')) {
                $table->decimal('logistics_additional_cost_percent', 8, 4)
                    ->nullable()
                    ->after('material_additional_cost_amount');
            }
            if (!Schema::hasColumn('hpp_shipping_alternatives', 'logistics_additional_cost_amount')) {
                $table->decimal('logistics_additional_cost_amount', 18, 4)
                    ->default(0)
                    ->after('logistics_additional_cost_percent');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hpp_shipping_alternatives', function (Blueprint $table): void {
            foreach ([
                'logistics_additional_cost_amount',
                'logistics_additional_cost_percent',
                'material_additional_cost_amount',
                'material_additional_cost_percent',
            ] as $col) {
                if (Schema::hasColumn('hpp_shipping_alternatives', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('hpp_revisions', function (Blueprint $table): void {
            foreach (['logistics_additional_cost_percent', 'material_additional_cost_percent'] as $col) {
                if (Schema::hasColumn('hpp_revisions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
