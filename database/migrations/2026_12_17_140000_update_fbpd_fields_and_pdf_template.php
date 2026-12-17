<?php

use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $fbpdId = DB::table('form_types')->where('code', 'FBPD')->value('id');
        if (!$fbpdId) {
            return;
        }

        $now = now();
        $fieldsSpec = [
            'wilayah_dinas' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'tempat_tujuan' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'uraian_tugas' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'tanggal_berangkat' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'jam_berangkat' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'tanggal_kembali' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'jam_kembali' => ['section_name' => 'Informasi Perjalanan Dinas'],
            'transportasi' => ['section_name' => 'Akomodasi & Fasilitas'],
            'penginapan' => ['section_name' => 'Akomodasi & Fasilitas'],
            'passport' => ['section_name' => 'Akomodasi & Fasilitas'],
            'transportasi_lainnya' => [
                'label' => 'Sebutkan Transportasi Lain-lain',
                'type' => 'text',
                'placeholder' => 'Contoh: Kapal Ferry, Ojek Online, Sewa Mobil...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            'penginapan_lainnya' => [
                'label' => 'Sebutkan Penginapan Lain-lain',
                'type' => 'text',
                'placeholder' => 'Contoh: Guest House, Kontrakan, Kost...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            'hari_uang_makan' => ['section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)'],
            'tarif_uang_makan' => ['section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)'],
            'total_uang_makan' => ['section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)'],
            'hari_uang_transport' => ['section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)'],
            'tarif_uang_transport' => ['section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)'],
            'total_uang_transport' => ['section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)'],
            'nominal_pembayaran_dimuka' => [
                'label' => 'Nominal Pembayaran Dimuka Lainnya (Rp)',
                'type' => 'currency',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            'keterangan_pembayaran_dimuka' => [
                'label' => 'Keterangan Pembayaran Dimuka',
                'type' => 'text',
                'placeholder' => 'Keterangan dana dimuka sebelum keberangkatan (opsional)...',
                'is_required' => false,
                'column_width' => 'col-span-8',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            'biaya_lain_lain' => [
                'label' => 'Biaya Tiket / Hotel / Lain-lain (Rp)',
                'type' => 'table_repeater',
                'repeater_columns' => json_encode([
                    ['name' => 'nama_biaya', 'label' => 'Nama Biaya (Tiket / Hotel / Lain-lain)', 'type' => 'text'],
                    ['name' => 'nominal', 'label' => 'Nominal (Rp)', 'type' => 'currency'],
                    ['name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
                ]),
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'B. Rincian Biaya Tiket / Hotel / Lain-lain',
            ],
            'nominal_reimbursement' => [
                'label' => 'Nominal Lain-lain / Reimbursement (Rp)',
                'type' => 'currency',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'C. Lain-lain / Reimbursement & Total Biaya',
            ],
            'keterangan_reimbursement' => [
                'label' => 'Rincian & Keterangan Lain-lain / Reimbursement',
                'type' => 'textarea',
                'placeholder' => 'Rincian pengeluaran tambahan yang perlu diganti perusahaan...',
                'is_required' => false,
                'column_width' => 'col-span-8',
                'section_name' => 'C. Lain-lain / Reimbursement & Total Biaya',
            ],
            'total_biaya_dinas' => ['section_name' => 'C. Lain-lain / Reimbursement & Total Biaya'],
            'persetujuan_ketentuan_fbpd' => [
                'label' => 'Persetujuan Ketentuan & Kewajiban',
                'type' => 'multiple_checkbox',
                'options' => json_encode([
                    ['label' => 'Saya telah membaca, memahami, dan menyetujui seluruh Ketentuan dan Kewajiban Perjalanan Dinas di atas.', 'value' => 'setuju'],
                ]),
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Ketentuan dan Kewajiban',
            ],
        ];

        $existing = DB::table('form_fields')
            ->where('form_type_id', $fbpdId)
            ->get()
            ->keyBy('name');

        $order = 1;
        foreach ($fieldsSpec as $name => $attrs) {
            if ($existing->has($name)) {
                DB::table('form_fields')
                    ->where('id', $existing->get($name)->id)
                    ->update(array_merge($attrs, [
                        'order_index' => $order++,
                        'is_visible' => true,
                        'updated_at' => $now,
                    ]));
            } else {
                DB::table('form_fields')->insert(array_merge([
                    'form_type_id' => $fbpdId,
                    'name' => $name,
                    'order_index' => $order++,
                    'is_visible' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $attrs));
            }
        }

        // Update FBPD PDF template HTML
        $pdfService = app(PdfService::class);
        DB::table('pdf_templates')
            ->where('form_type_id', $fbpdId)
            ->update([
                'custom_html' => $pdfService->getDefaultCustomHtmlForFbpd(),
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Backward-safe field & template update
    }
};
