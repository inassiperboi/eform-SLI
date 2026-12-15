<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add optional estimasi_harga currency column to FPB (Form Permintaan Barang) daftar_barang repeater.
     */
    public function up(): void
    {
        if (!Schema::hasTable('form_types') || !Schema::hasTable('form_fields')) {
            return;
        }

        $fpbId = DB::table('form_types')->where('code', 'FPB')->value('id');
        if (!$fpbId) {
            return;
        }

        $field = DB::table('form_fields')
            ->where('form_type_id', $fpbId)
            ->where('name', 'daftar_barang')
            ->first();

        if (!$field) {
            return;
        }

        $cols = json_decode((string) ($field->repeater_columns ?? '[]'), true);
        if (!is_array($cols)) {
            $cols = [];
        }

        $hasCol = collect($cols)->contains(fn ($c): bool => ($c['name'] ?? '') === 'estimasi_harga');
        if (!$hasCol) {
            $cols[] = [
                'name' => 'estimasi_harga',
                'label' => 'Estimasi Harga (Opsional)',
                'type' => 'currency',
            ];

            DB::table('form_fields')
                ->where('id', $field->id)
                ->update([
                    'repeater_columns' => json_encode(array_values($cols)),
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Remove optional estimasi_harga column from FPB daftar_barang repeater.
     */
    public function down(): void
    {
        if (!Schema::hasTable('form_types') || !Schema::hasTable('form_fields')) {
            return;
        }

        $fpbId = DB::table('form_types')->where('code', 'FPB')->value('id');
        if (!$fpbId) {
            return;
        }

        $field = DB::table('form_fields')
            ->where('form_type_id', $fpbId)
            ->where('name', 'daftar_barang')
            ->first();

        if (!$field) {
            return;
        }

        $cols = json_decode((string) ($field->repeater_columns ?? '[]'), true);
        if (!is_array($cols)) {
            return;
        }

        $filtered = array_values(array_filter(
            $cols,
            fn ($c): bool => ($c['name'] ?? '') !== 'estimasi_harga'
        ));

        DB::table('form_fields')
            ->where('id', $field->id)
            ->update([
                'repeater_columns' => json_encode($filtered),
                'updated_at' => now(),
            ]);
    }
};
