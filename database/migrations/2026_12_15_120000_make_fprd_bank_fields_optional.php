<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Make the 4 Rekening Tujuan Transfer fields optional on FPRD (Form Pengajuan dan Realisasi Dana).
     */
    public function up(): void
    {
        if (!Schema::hasTable('form_types') || !Schema::hasTable('form_fields')) {
            return;
        }

        $fprdId = DB::table('form_types')->where('code', 'FPRD')->value('id');
        if (!$fprdId) {
            return;
        }

        DB::table('form_fields')
            ->where('form_type_id', $fprdId)
            ->whereIn('name', [
                'dibayarkan_kepada',
                'transfer_bank',
                'transfer_atas_nama',
                'transfer_no_rekening',
            ])
            ->update([
                'is_required' => false,
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the optional setting back to required.
     */
    public function down(): void
    {
        if (!Schema::hasTable('form_types') || !Schema::hasTable('form_fields')) {
            return;
        }

        $fprdId = DB::table('form_types')->where('code', 'FPRD')->value('id');
        if (!$fprdId) {
            return;
        }

        DB::table('form_fields')
            ->where('form_type_id', $fprdId)
            ->whereIn('name', [
                'dibayarkan_kepada',
                'transfer_bank',
                'transfer_atas_nama',
                'transfer_no_rekening',
            ])
            ->update([
                'is_required' => true,
                'updated_at' => now(),
            ]);
    }
};
