<?php

use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $fsppdId = DB::table('form_types')->where('code', 'FSPPD')->value('id');
        if (!$fsppdId) {
            return;
        }

        // 1. Change penerima_tugas_nama to employee_selector (same-division dropdown)
        DB::table('form_fields')
            ->where('form_type_id', $fsppdId)
            ->where('name', 'penerima_tugas_nama')
            ->update([
                'type' => 'employee_selector',
                'placeholder' => 'Pilih pegawai penerima tugas (sedivisi)',
                'column_width' => 'col-span-6',
                'updated_at' => now(),
            ]);

        // 2. Ensure penerima_tugas_nip & penerima_tugas_jabatan exist right after penerima_tugas_nama
        $orderedSpecs = [
            'penerima_tugas_nama' => null,
            'penerima_tugas_nip' => [
                'label' => 'NIP / ID Penerima Tugas',
                'type' => 'text',
                'placeholder' => 'Otomatis terisi dari data pegawai',
                'is_required' => false,
                'column_width' => 'col-span-3',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            'penerima_tugas_jabatan' => [
                'label' => 'Jabatan Penerima Tugas',
                'type' => 'text',
                'placeholder' => 'Otomatis terisi / diisi oleh pemberi tugas',
                'is_required' => true,
                'column_width' => 'col-span-3',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
        ];

        $existingFields = DB::table('form_fields')
            ->where('form_type_id', $fsppdId)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();

        $otherFields = $existingFields->reject(fn ($f) => in_array($f->name, ['penerima_tugas_nama', 'penerima_tugas_nip', 'penerima_tugas_jabatan'], true))->values();

        $order = 1;
        $namaField = $existingFields->firstWhere('name', 'penerima_tugas_nama');
        if ($namaField) {
            DB::table('form_fields')->where('id', $namaField->id)->update(['order_index' => $order++]);
        }

        foreach (['penerima_tugas_nip', 'penerima_tugas_jabatan'] as $fieldName) {
            $spec = $orderedSpecs[$fieldName];
            $existing = $existingFields->firstWhere('name', $fieldName);
            if ($existing) {
                DB::table('form_fields')->where('id', $existing->id)->update([
                    'label' => $spec['label'],
                    'type' => $spec['type'],
                    'placeholder' => $spec['placeholder'],
                    'is_required' => $spec['is_required'],
                    'column_width' => $spec['column_width'],
                    'section_name' => $spec['section_name'],
                    'order_index' => $order++,
                    'is_visible' => true,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('form_fields')->insert([
                    'form_type_id' => $fsppdId,
                    'name' => $fieldName,
                    'label' => $spec['label'],
                    'type' => $spec['type'],
                    'placeholder' => $spec['placeholder'],
                    'is_required' => $spec['is_required'],
                    'column_width' => $spec['column_width'],
                    'section_name' => $spec['section_name'],
                    'order_index' => $order++,
                    'is_visible' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        foreach ($otherFields as $field) {
            DB::table('form_fields')->where('id', $field->id)->update(['order_index' => $order++]);
        }

        // 3. Update FSPPD PDF template HTML
        $pdfService = app(PdfService::class);
        DB::table('pdf_templates')
            ->where('form_type_id', $fsppdId)
            ->update([
                'custom_html' => $pdfService->getDefaultCustomHtmlForFsppd(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        $fsppdId = DB::table('form_types')->where('code', 'FSPPD')->value('id');
        if (!$fsppdId) {
            return;
        }

        DB::table('form_fields')
            ->where('form_type_id', $fsppdId)
            ->where('name', 'penerima_tugas_nama')
            ->update(['type' => 'text', 'updated_at' => now()]);
    }
};
