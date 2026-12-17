<?php

namespace Database\Seeders;

use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\FormField;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Models\User;
use App\Services\PdfService;
use Illuminate\Database\Seeder;

class HcFormsCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('username', 'superadmin')->first() ?: User::first();
        $createdBy = $admin?->id;
        $pdfService = app(PdfService::class);

        // 0. Ensure existing Form Cuti (FPC) has standardized FORM-CUTI-HC-001 & unified template
        $fpc = FormType::where('code', 'FPC')->first();
        if ($fpc) {
            $fpc->update([
                'form_identifier' => 'FORM-CUTI-HC-001',
            ]);
            if ($fpc->pdfTemplate) {
                $fpc->pdfTemplate->update([
                    'custom_html' => $pdfService->getDefaultCustomHtmlForFpc(),
                    'custom_css' => $pdfService->getUnifiedHcCss(),
                ]);
            }
        }

        // 0b. Ensure existing Form Perjalanan Dinas (FPD) supports "Lain-lain (Sebutkan)" + custom text box
        $fpd = FormType::where('code', 'FPD')->first();
        if ($fpd) {
            $modaField = FormField::where('form_type_id', $fpd->id)
                ->where('name', 'moda_transportasi')
                ->first();

            if ($modaField) {
                $modaField->update([
                    'options' => [
                        ['label' => 'Pesawat Terbang (Komersial)', 'value' => 'pesawat'],
                        ['label' => 'Kereta Api Eksekutif', 'value' => 'kereta'],
                        ['label' => 'Mobil Operasional Perusahaan', 'value' => 'mobil_dinas'],
                        ['label' => 'Kapal Laut / Ferry', 'value' => 'kapal'],
                        ['label' => 'Lain-lain (Sebutkan)', 'value' => 'lainnya'],
                    ],
                ]);
            }

            FormField::updateOrCreate(
                ['form_type_id' => $fpd->id, 'name' => 'moda_transportasi_lainnya'],
                [
                    'label' => 'Sebutkan Moda Transportasi Lain-lain',
                    'type' => 'text',
                    'placeholder' => 'Contoh: Travel, Bus Antar Kota, Kendaraan Pribadi, Ojek Online...',
                    'is_required' => false,
                    'column_width' => 'col-span-12',
                    'section_name' => 'Detail Perjalanan',
                    'order_index' => 3,
                    'is_visible' => true,
                ]
            );

            $orderMap = [
                'kota_tujuan' => 1,
                'moda_transportasi' => 2,
                'moda_transportasi_lainnya' => 3,
                'tanggal_berangkat' => 4,
                'tanggal_kembali' => 5,
                'estimasi_biaya' => 6,
                'maksud_tujuan' => 7,
            ];
            foreach ($orderMap as $fName => $ord) {
                FormField::where('form_type_id', $fpd->id)
                    ->where('name', $fName)
                    ->update(['order_index' => $ord]);
            }
        }

        // Define helper to create/sync a standard or custom-workflow HC/FAT form
        $syncHcForm = function (array $meta, array $fields, ?array $workflowSteps = null, ?string $workflowDesc = null) use ($createdBy, $pdfService) {
            $formType = FormType::updateOrCreate(
                ['code' => $meta['code']],
                [
                    'form_identifier' => $meta['form_identifier'],
                    'name' => $meta['name'],
                    'category' => $meta['category'] ?? 'Human Capital',
                    'description' => $meta['description'],
                    'document_number_prefix' => $meta['prefix'],
                    'version' => 1,
                    'is_active' => true,
                    'created_by' => $createdBy,
                ]
            );

            // Sync fields cleanly (idempotent by form_type_id + name)
            foreach ($fields as $index => $fData) {
                FormField::updateOrCreate(
                    [
                        'form_type_id' => $formType->id,
                        'name' => $fData['name'],
                    ],
                    [
                        'label' => $fData['label'],
                        'type' => $fData['type'],
                        'placeholder' => $fData['placeholder'] ?? null,
                        'default_value' => $fData['default_value'] ?? null,
                        'is_required' => $fData['is_required'] ?? false,
                        'options' => $fData['options'] ?? null,
                        'repeater_columns' => $fData['repeater_columns'] ?? null,
                        'column_width' => $fData['column_width'] ?? 'col-span-12',
                        'section_name' => $fData['section_name'] ?? null,
                        'order_index' => $index + 1,
                        'is_visible' => true,
                        'scope_division' => $fData['scope_division'] ?? false,
                        'help_text' => $fData['help_text'] ?? null,
                    ]
                );
            }

            $stepsToSeed = $workflowSteps ?? [
                [
                    'step_name' => 'Persetujuan General Manager Divisi',
                    'approver_type' => 'gm_division',
                    'is_mandatory' => true,
                ],
                [
                    'step_name' => 'Final Approval Human Capital Manager',
                    'approver_type' => 'hcm_final',
                    'is_mandatory' => true,
                ],
            ];

            // Ensure Workflow
            $workflow = ApprovalWorkflow::firstOrCreate(
                ['form_type_id' => $formType->id],
                [
                    'name' => 'Workflow ' . $meta['name'],
                    'description' => $workflowDesc ?? 'Tahapan Berjenjang: General Manager Divisi -> Human Capital Manager (Final Approval)',
                    'is_active' => true,
                ]
            );

            if ($workflow->steps()->count() === 0) {
                foreach ($stepsToSeed as $stepIdx => $sData) {
                    ApprovalWorkflowStep::create([
                        'approval_workflow_id' => $workflow->id,
                        'step_order' => $stepIdx + 1,
                        'step_name' => $sData['step_name'],
                        'approver_type' => $sData['approver_type'],
                        'is_mandatory' => $sData['is_mandatory'] ?? true,
                    ]);
                }
            }

            // Ensure Official Unified PDF Template
            $customHtml = $pdfService->getCustomHtmlForFormCode($meta['code']);
            PdfTemplate::updateOrCreate(
                ['form_type_id' => $formType->id],
                [
                    'paper_size' => 'A4',
                    'orientation' => 'portrait',
                    'margin_top' => 10,
                    'margin_bottom' => 10,
                    'margin_left' => 12,
                    'margin_right' => 12,
                    'footer_text' => 'PT Sarana Logistik Indonesia - ' . $meta['name'],
                    'show_company_header' => false,
                    'show_approval_signatures' => false,
                    'show_qr_code' => false,
                    'custom_html' => $customHtml,
                    'custom_css' => $pdfService->getUnifiedHcCss(),
                    'is_active' => true,
                ]
            );
        };

        // 1. FIMP: Formulir Izin Meninggalkan Pekerjaan (FORM-IZIN-HC-002)
        $syncHcForm([
            'code' => 'FIMP',
            'form_identifier' => 'FORM-IZIN-HC-002',
            'name' => 'Formulir Izin Meninggalkan Pekerjaan',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FIMP',
            'description' => 'Permohonan izin meninggalkan pekerjaan lebih awal, izin keluar kantor sementara, atau keterlambatan masuk kerja.',
        ], [
            [
                'name' => 'jenis_izin',
                'label' => 'Jenis Izin Meninggalkan Pekerjaan / Terlambat',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Meninggalkan Pekerjaan Lebih Awal (Pulang Awal)', 'value' => 'pulang_awal'],
                    ['label' => 'Izin Keluar Kantor Sementara (Kembali Bertugas)', 'value' => 'keluar_sementara'],
                    ['label' => 'Izin Datang Terlambat', 'value' => 'terlambat'],
                    ['label' => 'Keperluan Mendesak / Keluarga Lainnya', 'value' => 'lainnya'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Keterangan Izin Meninggalkan Pekerjaan',
            ],
            [
                'name' => 'tanggal_izin',
                'label' => 'Hari / Tanggal Izin',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Keterangan Izin Meninggalkan Pekerjaan',
            ],
            [
                'name' => 'jam_mulai',
                'label' => 'Dari Jam',
                'type' => 'time',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Keterangan Izin Meninggalkan Pekerjaan',
            ],
            [
                'name' => 'jam_selesai',
                'label' => 'Sampai Dengan Jam',
                'type' => 'time',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Keterangan Izin Meninggalkan Pekerjaan',
            ],
            [
                'name' => 'alasan_izin',
                'label' => 'Alasan / Keperluan Izin',
                'type' => 'textarea',
                'placeholder' => 'Jelaskan keperluan atau alasan pengajuan izin secara singkat dan jelas...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Keterangan Izin Meninggalkan Pekerjaan',
            ],
        ]);

        // 2. FLH: Formulir Lembur Harian (FORM-LEMBUR-HC-003)
        $syncHcForm([
            'code' => 'FLH',
            'form_identifier' => 'FORM-LEMBUR-HC-003',
            'name' => 'Formulir Lembur Harian',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FLH',
            'description' => 'Pengajuan persetujuan pelaksanaan kerja lembur harian di luar jam kerja reguler atau hari libur.',
        ], [
            [
                'name' => 'tanggal_lembur',
                'label' => 'Tanggal Pelaksanaan Lembur',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Waktu & Kategori Lembur',
            ],
            [
                'name' => 'jenis_hari',
                'label' => 'Kategori Hari Lembur',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Hari Kerja Biasa (Senin - Jumat / Sabtu Reguler)', 'value' => 'hari_kerja'],
                    ['label' => 'Hari Libur Resmi / Akhir Pekan', 'value' => 'hari_libur'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Waktu & Kategori Lembur',
            ],
            [
                'name' => 'jam_mulai',
                'label' => 'Jam Mulai Lembur',
                'type' => 'time',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Waktu & Kategori Lembur',
            ],
            [
                'name' => 'jam_selesai',
                'label' => 'Jam Selesai Lembur',
                'type' => 'time',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Waktu & Kategori Lembur',
            ],
            [
                'name' => 'total_jam_lembur',
                'label' => 'Total Durasi Lembur (Terhitung Otomatis)',
                'type' => 'text',
                'placeholder' => 'Otomatis terhitung dari jam mulai s/d selesai',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'Waktu & Kategori Lembur',
            ],
            [
                'name' => 'tugas_dikerjakan',
                'label' => 'Tugas / Pekerjaan yang Dikerjakan',
                'type' => 'textarea',
                'placeholder' => 'Uraikan pekerjaan spesifik atau target penyelesaian selama lembur...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Rincian Tugas & Kebutuhan',
            ],
            [
                'name' => 'dukungan_dibutuhkan',
                'label' => 'Dukungan yang Dibutuhkan (Opsional)',
                'type' => 'textarea',
                'placeholder' => 'Contoh: Akses gudang malam, listrik/AC area kerja, konsumsi, kendaraan operasional...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rincian Tugas & Kebutuhan',
            ],
            [
                'name' => 'catatan_lembur',
                'label' => 'Catatan Lainnya (Opsional)',
                'type' => 'textarea',
                'placeholder' => 'Keterangan tambahan bila ada...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rincian Tugas & Kebutuhan',
            ],
        ]);

        // 3. FPTK: Formulir Permintaan Kebutuhan Tenaga Kerja (FORM-PTK-HC-004)
        $syncHcForm([
            'code' => 'FPTK',
            'form_identifier' => 'FORM-PTK-HC-004',
            'name' => 'Formulir Permintaan Kebutuhan Tenaga Kerja',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FPTK',
            'description' => 'Pengajuan permintaan rekrutmen/pemenuhan karyawan baru baik untuk penambahan posisi maupun penggantian.',
        ], [
            [
                'name' => 'departemen_bagian',
                'label' => 'Departemen / Bagian yang Membutuhkan',
                'type' => 'text',
                'placeholder' => 'Contoh: Finance Accounting / Operational Logistik',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'jabatan_dibutuhkan',
                'label' => 'Jabatan / Posisi yang Dibutuhkan',
                'type' => 'text',
                'placeholder' => 'Contoh: Staff Operasional Gudang / Admin Tax',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'status_karyawan',
                'label' => 'Status Karyawan',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Tetap (PKWTT)', 'value' => 'pkwtt'],
                    ['label' => 'Kontrak (PKWT)', 'value' => 'kontrak'],
                    ['label' => 'Magang / Internship', 'value' => 'magang'],
                    ['label' => 'Harian / Lepas', 'value' => 'harian'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'jumlah_kebutuhan',
                'label' => 'Jumlah Kebutuhan (Orang)',
                'type' => 'number',
                'placeholder' => '1',
                'default_value' => '1',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'tanggal_dibutuhkan',
                'label' => 'Tanggal Mulai Dibutuhkan',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'alasan_permintaan',
                'label' => 'Alasan Permintaan',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Penambahan Tenaga Kerja Baru (Ekspansi / Beban Kerja)', 'value' => 'penambahan'],
                    ['label' => 'Menggantikan Karyawan (Resign / Mutasi / Promosi / Pensiun)', 'value' => 'menggantikan'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'uraian_tugas',
                'label' => 'Uraian Tugas dan Tanggung Jawab (Job Description)',
                'type' => 'textarea',
                'placeholder' => "1. ...\n2. ...\n3. ...",
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Kebutuhan Posisi',
            ],
            [
                'name' => 'jenis_kelamin',
                'label' => '1. Jenis Kelamin',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Laki-laki', 'value' => 'laki_laki'],
                    ['label' => 'Perempuan', 'value' => 'perempuan'],
                    ['label' => 'Laki-laki / Perempuan (Bebas)', 'value' => 'bebas'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'batas_umur',
                'label' => '2. Rentang Usia (Umur)',
                'type' => 'text',
                'placeholder' => 'Contoh: Min 21 th, Maks 35 th',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'pendidikan_terakhir',
                'label' => '3. Pendidikan Minimal',
                'type' => 'multiple_checkbox',
                'options' => [
                    ['label' => 'SMA / SMK / D1', 'value' => 'sma'],
                    ['label' => 'D2 / D3 / D4', 'value' => 'diploma'],
                    ['label' => 'S1 (Sarjana)', 'value' => 's1'],
                    ['label' => 'S2 (Magister)', 'value' => 's2'],
                    ['label' => 'Lain-lain', 'value' => 'lainnya'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'keterampilan',
                'label' => '4. Keterampilan / Keahlian Teknis',
                'type' => 'textarea',
                'placeholder' => 'Contoh: Menguasai Ms. Excel, sistem administrasi logistik/ERP, SIM B1 Umum...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'pengalaman_kerja',
                'label' => '5. Pengalaman Kerja',
                'type' => 'text',
                'placeholder' => 'Contoh: Minimal 1-2 tahun di bidang terkait (Fresh graduate dipertimbangkan)',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'kemampuan_bahasa',
                'label' => '6. Kemampuan Bahasa',
                'type' => 'text',
                'placeholder' => 'Contoh: Bahasa Indonesia (Aktif), Bahasa Inggris (Pasif/Aktif)',
                'default_value' => 'Bahasa Indonesia (Aktif)',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'kepribadian',
                'label' => '7. Kepribadian / Karakter',
                'type' => 'textarea',
                'placeholder' => 'Contoh: Teliti, jujur, komunikatif, siap bekerja di bawah tekanan dan target...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
            [
                'name' => 'kualifikasi_lain',
                'label' => '8. Kualifikasi Lain-lain (Opsional)',
                'type' => 'textarea',
                'placeholder' => 'Persyaratan tambahan lain seperti bersedia ditempatkan di area Merauke/Timika/Plant...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kualifikasi yang Dibutuhkan',
            ],
        ]);

        // 4. FBPD: Formulir Biaya Perjalanan Dinas (FORM-BPD-HC-005)
        $syncHcForm([
            'code' => 'FBPD',
            'form_identifier' => 'FORM-BPD-HC-005',
            'name' => 'Formulir Biaya Perjalanan Dinas',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FBPD',
            'description' => 'Pengajuan rincian estimasi akomodasi, transportasi, uang makan, uang saku, dan reimbursement perjalanan dinas.',
        ], [
            [
                'name' => 'wilayah_dinas',
                'label' => 'Kategori Wilayah Dinas',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Dalam Negeri', 'value' => 'dalam_negeri'],
                    ['label' => 'Luar Negeri', 'value' => 'luar_negeri'],
                ],
                'default_value' => 'dalam_negeri',
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'tempat_tujuan',
                'label' => 'Tempat / Kota Tujuan Dinas',
                'type' => 'text',
                'placeholder' => 'Contoh: Merauke / Surabaya / Makassar',
                'is_required' => true,
                'column_width' => 'col-span-8',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'uraian_tugas',
                'label' => 'Uraian Tugas / Agenda Dinas',
                'type' => 'textarea',
                'placeholder' => 'Rincikan aktivitas, kunjungan klien/depo, atau inspeksi selama perjalanan dinas...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'tanggal_berangkat',
                'label' => 'Tanggal Berangkat',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-3',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'jam_berangkat',
                'label' => 'Jam Berangkat',
                'type' => 'time',
                'is_required' => false,
                'column_width' => 'col-span-3',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'tanggal_kembali',
                'label' => 'Tanggal Kembali',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-3',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'jam_kembali',
                'label' => 'Jam Kembali',
                'type' => 'time',
                'is_required' => false,
                'column_width' => 'col-span-3',
                'section_name' => 'Informasi Perjalanan Dinas',
            ],
            [
                'name' => 'transportasi',
                'label' => 'Moda Transportasi',
                'type' => 'multiple_checkbox',
                'options' => [
                    ['label' => 'Pesawat Terbang', 'value' => 'pesawat'],
                    ['label' => 'Kereta Api', 'value' => 'kereta'],
                    ['label' => 'Bus / Travel', 'value' => 'bus_travel'],
                    ['label' => 'Kendaraan Perusahaan', 'value' => 'kendaraan_perusahaan'],
                    ['label' => 'Kendaraan Pribadi', 'value' => 'kendaraan_pribadi'],
                    ['label' => 'Lain-lain', 'value' => 'lainnya'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            [
                'name' => 'penginapan',
                'label' => 'Akomodasi / Penginapan',
                'type' => 'multiple_checkbox',
                'options' => [
                    ['label' => 'Hotel', 'value' => 'hotel'],
                    ['label' => 'Mes / Asrama Perusahaan', 'value' => 'mes'],
                    ['label' => 'Rumah Saudara / Kenalan', 'value' => 'rumah_saudara'],
                    ['label' => 'Lain-lain', 'value' => 'lainnya'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-4',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            [
                'name' => 'passport',
                'label' => 'Status Passport (Untuk Dinas Luar Negeri)',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Tidak Perlu (Dalam Negeri)', 'value' => 'tidak_perlu'],
                    ['label' => 'Ada & Aktif', 'value' => 'ada'],
                    ['label' => 'Belum Ada', 'value' => 'belum_ada'],
                    ['label' => 'Perlu Diperpanjang', 'value' => 'perpanjang'],
                ],
                'default_value' => 'tidak_perlu',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            [
                'name' => 'transportasi_lainnya',
                'label' => 'Sebutkan Transportasi Lain-lain',
                'type' => 'text',
                'placeholder' => 'Contoh: Kapal Ferry, Ojek Online, Sewa Mobil...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            [
                'name' => 'penginapan_lainnya',
                'label' => 'Sebutkan Penginapan Lain-lain',
                'type' => 'text',
                'placeholder' => 'Contoh: Guest House, Kontrakan, Kost...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Akomodasi & Fasilitas',
            ],
            [
                'name' => 'hari_uang_makan',
                'label' => 'Jumlah Hari Uang Makan',
                'type' => 'number',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'tarif_uang_makan',
                'label' => 'Tarif Uang Makan / Hari (Rp)',
                'type' => 'currency',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'total_uang_makan',
                'label' => 'Subtotal Uang Makan (Otomatis)',
                'type' => 'currency',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'hari_uang_transport',
                'label' => 'Jumlah Hari Uang Transport',
                'type' => 'number',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'tarif_uang_transport',
                'label' => 'Tarif Uang Transport / Hari (Rp)',
                'type' => 'currency',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'total_uang_transport',
                'label' => 'Subtotal Uang Transport (Otomatis)',
                'type' => 'currency',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'nominal_pembayaran_dimuka',
                'label' => 'Nominal Pembayaran Dimuka Lainnya (Rp)',
                'type' => 'currency',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'keterangan_pembayaran_dimuka',
                'label' => 'Keterangan Pembayaran Dimuka',
                'type' => 'text',
                'placeholder' => 'Keterangan dana dimuka sebelum keberangkatan (opsional)...',
                'is_required' => false,
                'column_width' => 'col-span-8',
                'section_name' => 'A. Pembayaran Dimuka (Terhitung Otomatis)',
            ],
            [
                'name' => 'biaya_lain_lain',
                'label' => 'Biaya Tiket / Hotel / Lain-lain (Rp)',
                'type' => 'table_repeater',
                'repeater_columns' => [
                    ['name' => 'nama_biaya', 'label' => 'Nama Biaya (Tiket / Hotel / Lain-lain)', 'type' => 'text'],
                    ['name' => 'nominal', 'label' => 'Nominal (Rp)', 'type' => 'currency'],
                    ['name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
                ],
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'B. Rincian Biaya Tiket / Hotel / Lain-lain',
                'help_text' => 'Klik "+ Tambah Baris Baru" untuk menambahkan rincian nama biaya, nominal, dan keterangannya.',
            ],
            [
                'name' => 'nominal_reimbursement',
                'label' => 'Nominal Lain-lain / Reimbursement (Rp)',
                'type' => 'currency',
                'placeholder' => '0',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'C. Lain-lain / Reimbursement & Total Biaya',
            ],
            [
                'name' => 'keterangan_reimbursement',
                'label' => 'Rincian & Keterangan Lain-lain / Reimbursement',
                'type' => 'textarea',
                'placeholder' => 'Rincian pengeluaran tambahan yang perlu diganti perusahaan...',
                'is_required' => false,
                'column_width' => 'col-span-8',
                'section_name' => 'C. Lain-lain / Reimbursement & Total Biaya',
            ],
            [
                'name' => 'total_biaya_dinas',
                'label' => 'Total Pengajuan Biaya Perjalanan Dinas (Otomatis)',
                'type' => 'currency',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'C. Lain-lain / Reimbursement & Total Biaya',
            ],
            [
                'name' => 'persetujuan_ketentuan_fbpd',
                'label' => 'Persetujuan Ketentuan & Kewajiban',
                'type' => 'multiple_checkbox',
                'options' => [
                    ['label' => 'Saya telah membaca, memahami, dan menyetujui seluruh Ketentuan dan Kewajiban Perjalanan Dinas di atas.', 'value' => 'setuju'],
                ],
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Ketentuan dan Kewajiban',
            ],
        ]);

        // 5. FSPPD: Formulir Surat Perintah Kerja - Perjalanan Dinas (FORM-SPPD-HC-006)
        $syncHcForm([
            'code' => 'FSPPD',
            'form_identifier' => 'FORM-SPPD-HC-006',
            'name' => 'Formulir Surat Perintah Kerja - Perjalanan Dinas (SPPD)',
            'category' => 'Human Capital',
            'prefix' => 'SLI/SPPD',
            'description' => 'Surat perintah resmi penugasan perjalanan dinas luar kota lengkap dengan rundown aktivitas harian.',
        ], [
            [
                'name' => 'penerima_tugas_nama',
                'label' => 'Nama Pegawai Penerima Tugas',
                'type' => 'employee_selector',
                'placeholder' => 'Pilih pegawai penerima tugas (sedivisi)',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'penerima_tugas_nip',
                'label' => 'NIP / ID Penerima Tugas',
                'type' => 'text',
                'placeholder' => 'Otomatis terisi dari data pegawai',
                'is_required' => false,
                'column_width' => 'col-span-3',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'penerima_tugas_jabatan',
                'label' => 'Jabatan Penerima Tugas',
                'type' => 'text',
                'placeholder' => 'Otomatis terisi / diisi oleh pemberi tugas',
                'is_required' => true,
                'column_width' => 'col-span-3',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'tujuan_kota',
                'label' => 'Kota / Wilayah Tujuan',
                'type' => 'text',
                'placeholder' => 'Contoh: Jakarta - Merauke / Timika / Surabaya',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'pengikut',
                'label' => 'Pengikut / Tim Pendamping (Opsional)',
                'type' => 'text',
                'placeholder' => 'Sebutkan nama rekan pendamping jika ada...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'alasan_perjalanan',
                'label' => 'Jenis / Alasan Perjalanan Dinas',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Penugasan Operasional / Inspeksi Lapangan', 'value' => 'operasional'],
                    ['label' => 'Mutasi / Penempatan Sementara', 'value' => 'mutasi'],
                    ['label' => 'Tugas Lembaga / Kunjungan Klien / Vendor', 'value' => 'tugas_lembaga'],
                    ['label' => 'Training / Pelatihan / Seminar', 'value' => 'training'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'tanggal_berangkat',
                'label' => 'Tanggal Berangkat',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'tanggal_kembali',
                'label' => 'Tanggal Kembali',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'nama_agenda_training',
                'label' => 'Nama Agenda / Kegiatan / Training (Opsional)',
                'type' => 'text',
                'placeholder' => 'Contoh: Audit Stok Depo / Training K3 Logistik',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'tema_agenda',
                'label' => 'Tema / Fokus Utama Penugasan (Opsional)',
                'type' => 'text',
                'placeholder' => 'Contoh: Peningkatan Efisiensi Distribusi & Kepatuhan SOP',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Data Penugasan Perjalanan Dinas',
            ],
            [
                'name' => 'rundown_perjalanan',
                'label' => 'Rincian Tugas & Rundown Perjalanan Dinas',
                'type' => 'table_repeater',
                'repeater_columns' => [
                    ['name' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
                    ['name' => 'jam', 'label' => 'Jam (WIB/WIT)', 'type' => 'text'],
                    ['name' => 'kegiatan', 'label' => 'Rundown Perjalanan / Kegiatan', 'type' => 'text'],
                    ['name' => 'lokasi', 'label' => 'Lokasi', 'type' => 'text'],
                    ['name' => 'penjelasan_tujuan', 'label' => 'Penjelasan / Target Tujuan', 'type' => 'text'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Rundown Tugas dalam Perjalanan Dinas',
            ],
        ]);

        // 6. FPP: Formulir Permohonan Pelatihan (FORM-PELATIHAN-HC-007)
        $syncHcForm([
            'code' => 'FPP',
            'form_identifier' => 'FORM-PELATIHAN-HC-007',
            'name' => 'Formulir Permohonan Pelatihan',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FPP',
            'description' => 'Pengajuan keikutsertaan program pelatihan, sertifikasi kompetensi, atau seminar lengkap dengan rincian biaya dan sasaran program.',
        ], [
            [
                'name' => 'nama_program',
                'label' => 'Nama Program Pelatihan / Sertifikasi',
                'type' => 'text',
                'placeholder' => 'Contoh: Pelatihan Ahli K3 Umum / Supply Chain & Warehouse Management',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Program Pelatihan',
            ],
            [
                'name' => 'penyelenggara',
                'label' => 'Penyelenggara / Lembaga Pelatihan',
                'type' => 'text',
                'placeholder' => 'Contoh: Lembaga Sertifikasi Profesi / Vendor Pelatihan',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Program Pelatihan',
            ],
            [
                'name' => 'tempat_pelatihan',
                'label' => 'Tempat / Lokasi Pelaksanaan',
                'type' => 'text',
                'placeholder' => 'Contoh: Hotel Aryaduta Jakarta / Online Via Zoom',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Program Pelatihan',
            ],
            [
                'name' => 'tanggal_mulai',
                'label' => 'Tanggal Mulai Pelatihan',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Program Pelatihan',
            ],
            [
                'name' => 'tanggal_selesai',
                'label' => 'Tanggal Akhir Pelatihan',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Program Pelatihan',
            ],
            [
                'name' => 'rincian_biaya',
                'label' => 'Rincian Biaya Pelatihan',
                'type' => 'table_repeater',
                'repeater_columns' => [
                    ['name' => 'keterangan', 'label' => 'Keterangan Biaya (Pendaftaran / Modul / Akomodasi / Sertifikat)', 'type' => 'text'],
                    ['name' => 'nominal', 'label' => 'Nominal (Rp)', 'type' => 'currency'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Rincian Biaya Pelatihan',
                'help_text' => 'Tambahkan baris biaya sesuai kebutuhan. Kolom Nominal akan dijumlahkan secara otomatis di bagian akhir.',
            ],
            [
                'name' => 'total_biaya',
                'label' => 'Total Biaya Pelatihan (Otomatis Terjumlah dari Nominal)',
                'type' => 'currency',
                'default_value' => '0',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Rincian Biaya Pelatihan',
            ],
            [
                'name' => 'sasaran_pelatihan',
                'label' => 'Sasaran Program Pelatihan',
                'type' => 'textarea',
                'placeholder' => 'Jelaskan target kompetensi yang diharapkan serta manfaat langsung bagi divisi/perusahaan setelah pelatihan selesai...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Sasaran Program Pelatihan',
            ],
        ]);

        // 7. FPRD: Form Pengajuan dan Realisasi Dana (FORM-FAT-001/REV1)
        $syncHcForm([
            'code' => 'FPRD',
            'form_identifier' => 'FORM-FAT-001/REV1',
            'name' => 'Form Pengajuan dan Realisasi Dana',
            'category' => 'Finance & Accounting',
            'prefix' => 'SLI/FPRD',
            'description' => 'Pengajuan dan realisasi dana operasional (Project maupun Non-Project/Overhead) beserta rincian rekening tujuan transfer.',
        ], [
            [
                'name' => 'departemen',
                'label' => 'Departement',
                'type' => 'radio',
                'options' => [
                    ['label' => 'MKT', 'value' => 'MKT'],
                    ['label' => 'BIS', 'value' => 'BIS'],
                    ['label' => 'FAT', 'value' => 'FAT'],
                    ['label' => 'HRD', 'value' => 'HRD'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Umum Pengeluaran',
            ],
            [
                'name' => 'jenis_pengeluaran',
                'label' => 'Jenis Pengeluaran',
                'type' => 'radio',
                'options' => [
                    ['label' => 'ENTERTAIN', 'value' => 'ENTERTAIN'],
                    ['label' => 'LAIN-LAIN', 'value' => 'LAIN_LAIN'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Umum Pengeluaran',
            ],
            [
                'name' => 'kategori_biaya',
                'label' => 'Kategori Biaya',
                'type' => 'radio',
                'options' => [
                    ['label' => 'PROJECT', 'value' => 'PROJECT'],
                    ['label' => 'NON PROJECT (OVERHEAD)', 'value' => 'NON_PROJECT'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Umum Pengeluaran',
            ],
            [
                'name' => 'tahap_dana',
                'label' => 'Tahap Dana (Centang yang Diajukan / Direalisasikan)',
                'type' => 'multiple_checkbox',
                'options' => [
                    ['label' => 'PENGAJUAN', 'value' => 'PENGAJUAN'],
                    ['label' => 'REALISASI', 'value' => 'REALISASI'],
                ],
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Umum Pengeluaran',
            ],
            [
                'name' => 'project_nomor_so',
                'label' => 'Nomor SO',
                'type' => 'text',
                'placeholder' => 'Contoh: SO-2026-001',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_nama',
                'label' => 'Nama Project',
                'type' => 'text',
                'placeholder' => 'Nama project terkait...',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_nilai',
                'label' => 'Nilai Project (Rp)',
                'type' => 'currency',
                'is_required' => false,
                'column_width' => 'col-span-4',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_nama_perusahaan',
                'label' => 'Nama Perusahaan (Project)',
                'type' => 'text',
                'placeholder' => 'Nama perusahaan / PIC klien...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_jabatan',
                'label' => 'Jabatan (Project)',
                'type' => 'text',
                'placeholder' => 'Jabatan pihak terkait...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_keperluan',
                'label' => 'Keperluan (Project)',
                'type' => 'text',
                'placeholder' => 'Jelaskan keperluan pengeluaran project...',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_lokasi',
                'label' => 'Lokasi (Project)',
                'type' => 'text',
                'placeholder' => 'Contoh: Surabaya / Sidoarjo / Makassar',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'project_nominal',
                'label' => 'Nominal Biaya Project (Rp)',
                'type' => 'currency',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - PROJECT',
            ],
            [
                'name' => 'non_project_nama_perusahaan',
                'label' => 'Nama Perusahaan / PIC Penerima',
                'type' => 'text',
                'placeholder' => 'Contoh: Bapak Yudi Harsono / Nama Instansi',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - NON PROJECT (OVERHEAD)',
            ],
            [
                'name' => 'non_project_jabatan',
                'label' => 'Jabatan',
                'type' => 'text',
                'placeholder' => 'Contoh: KAM AP 5 PT SIG',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - NON PROJECT (OVERHEAD)',
            ],
            [
                'name' => 'non_project_keperluan',
                'label' => 'Keperluan',
                'type' => 'text',
                'placeholder' => 'Contoh: Bingkisan untuk tim SIG Makassar',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Kategori Biaya - NON PROJECT (OVERHEAD)',
            ],
            [
                'name' => 'non_project_lokasi',
                'label' => 'Lokasi',
                'type' => 'text',
                'placeholder' => 'Contoh: Sidoarjo',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - NON PROJECT (OVERHEAD)',
            ],
            [
                'name' => 'non_project_nominal',
                'label' => 'Nominal (Rp)',
                'type' => 'currency',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Kategori Biaya - NON PROJECT (OVERHEAD)',
            ],
            [
                'name' => 'pengajuan_tanggal',
                'label' => 'Tanggal Pengajuan',
                'type' => 'date',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rincian Pengajuan Dana',
            ],
            [
                'name' => 'pengajuan_nominal',
                'label' => 'Nominal Pengajuan (Rp)',
                'type' => 'currency',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rincian Pengajuan Dana',
            ],
            [
                'name' => 'pengajuan_rincian',
                'label' => 'Rincian Pengajuan',
                'type' => 'textarea',
                'placeholder' => 'Rincian penggunaan dana yang diajukan...',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Rincian Pengajuan Dana',
            ],
            [
                'name' => 'realisasi_tanggal',
                'label' => 'Tanggal Realisasi',
                'type' => 'date',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rincian Realisasi Dana',
            ],
            [
                'name' => 'realisasi_nominal',
                'label' => 'Nominal Realisasi (Rp)',
                'type' => 'currency',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rincian Realisasi Dana',
            ],
            [
                'name' => 'realisasi_rincian',
                'label' => 'Rincian Realisasi',
                'type' => 'textarea',
                'placeholder' => 'Rincian realisasi pengeluaran aktual...',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Rincian Realisasi Dana',
            ],
            [
                'name' => 'dibayarkan_kepada',
                'label' => 'Dibayarkan Kepada',
                'type' => 'text',
                'placeholder' => 'Nama pihak penerima pembayaran...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rekening Tujuan Transfer',
            ],
            [
                'name' => 'transfer_bank',
                'label' => 'Bank',
                'type' => 'text',
                'placeholder' => 'Contoh: BCA / Mandiri / BRI',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rekening Tujuan Transfer',
            ],
            [
                'name' => 'transfer_atas_nama',
                'label' => 'Atas Nama',
                'type' => 'text',
                'placeholder' => 'Nama pemilik rekening sesuai buku tabungan...',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rekening Tujuan Transfer',
            ],
            [
                'name' => 'transfer_no_rekening',
                'label' => 'No. Rekening',
                'type' => 'text',
                'placeholder' => 'Contoh: 1500631267',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Rekening Tujuan Transfer',
            ],
        ], [
            [
                'step_name' => 'Persetujuan Human Capital Manager',
                'approver_type' => 'hcm_final',
                'is_mandatory' => true,
            ],
            [
                'step_name' => 'Persetujuan General Manager Divisi',
                'approver_type' => 'gm_division',
                'is_mandatory' => true,
            ],
            [
                'step_name' => 'Persetujuan BOD (Direksi)',
                'approver_type' => 'bod_fprd_conditional',
                'is_mandatory' => false,
            ],
            [
                'step_name' => 'Final Approval Finance Manager',
                'approver_type' => 'finance_manager',
                'is_mandatory' => true,
            ],
        ], 'Tahapan: HR (HC Manager) -> (GM Divisi untuk non-GM) -> Opsional BOD -> FAT (Finance Manager)');

        // 8. FBAP: Form Berita Acara Penyimpangan (FORM-HC-026-REV02)
        $syncHcForm([
            'code' => 'FBAP',
            'form_identifier' => 'FORM-HC-026-REV02',
            'name' => 'Form Berita Acara Penyimpangan',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FBAP',
            'description' => 'Berita acara penyimpangan prosedur/SOP operasional dengan persetujuan Atasan dan Dewan Direksi (BOD).',
        ], [
            [
                'name' => 'tanggal_berita_acara',
                'label' => 'Hari / Tanggal Berita Acara',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Uraian Berita Acara Penyimpangan',
            ],
            [
                'name' => 'penyimpangan_berupa',
                'label' => 'Akan Melakukan Penyimpangan Berupa',
                'type' => 'textarea',
                'placeholder' => 'Jelaskan penyimpangan prosedur/administrasi yang diajukan...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Uraian Berita Acara Penyimpangan',
            ],
            [
                'name' => 'penyimpangan_karena',
                'label' => 'Karena (Alasan / Latar Belakang)',
                'type' => 'textarea',
                'placeholder' => 'Jelaskan alasan atau kondisi yang mendasari penyimpangan...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Uraian Berita Acara Penyimpangan',
            ],
            [
                'name' => 'seharusnya_sop',
                'label' => 'Seharusnya Sesuai SOP',
                'type' => 'textarea',
                'placeholder' => 'Jelaskan ketentuan standar operasional (SOP) yang seharusnya berlaku...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Uraian Berita Acara Penyimpangan',
            ],
            [
                'name' => 'solusi',
                'label' => 'Solusinya',
                'type' => 'textarea',
                'placeholder' => 'Rincikan langkah mitigasi atau solusi pengendalian yang dilakukan...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Uraian Berita Acara Penyimpangan',
            ],
            [
                'name' => 'cc_departemen',
                'label' => 'Cc: Departemen',
                'type' => 'text',
                'placeholder' => 'Contoh: FAT / Marketing',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Tembusan (Cc)',
            ],
            [
                'name' => 'cc_pic',
                'label' => 'Cc: PIC',
                'type' => 'text',
                'placeholder' => 'Contoh: P. Yosi, P. Firman, B. Nicole, B. Sherly, B. Hetty',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Tembusan (Cc)',
            ],
        ], [
            [
                'step_name' => 'Persetujuan Manager',
                'approver_type' => 'department_manager',
                'is_mandatory' => false,
            ],
            [
                'step_name' => 'Mengetahui Atasan',
                'approver_type' => 'gm_division',
                'is_mandatory' => true,
            ],
            [
                'step_name' => 'Menyetujui BOD (Final Approval)',
                'approver_type' => 'bod_final',
                'is_mandatory' => true,
            ],
        ], 'Tahapan: Yang Membuat Karyawan -> Manager (untuk Staff) -> Mengetahui Atasan (GM) -> Menyetujui BOD');

        // 9. FPR: Form Pengunduran Diri (FORM-RESIGN-HC-001)
        $syncHcForm([
            'code' => 'FPR',
            'form_identifier' => 'FORM-RESIGN-HC-001',
            'name' => 'Form Pengunduran Diri',
            'category' => 'Human Capital',
            'prefix' => 'SLI/FPR',
            'description' => 'Formulir resmi permohonan pengunduran diri karyawan berjenjang dari Pemohon (Hormat saya), Atasan (Level 2), hingga Human Capital (Level 3).',
        ], [
            [
                'name' => 'tanggal_efektif_resign',
                'label' => 'Tanggal Efektif Pengunduran Diri (Last Working Day)',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Pengunduran Diri',
                'help_text' => 'Cantumkan tanggal hari kerja terakhir sesuai ketentuan pemberitahuan pengunduran diri (one month notice).',
            ],
            [
                'name' => 'masa_kerja',
                'label' => 'Masa Kerja di Perusahaan',
                'type' => 'text',
                'placeholder' => 'Contoh: 2 Tahun 5 Bulan',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Pengunduran Diri',
            ],
            [
                'name' => 'alasan_pengunduran_diri',
                'label' => 'Alasan Pengunduran Diri',
                'type' => 'textarea',
                'placeholder' => 'Tuliskan alasan pengunduran diri secara profesional dan jelas...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Pengunduran Diri',
            ],
            [
                'name' => 'catatan_serah_terima',
                'label' => 'Rencana Serah Terima Tugas & Aset Perusahaan',
                'type' => 'textarea',
                'placeholder' => 'Sebutkan PIC penerima serah terima tugas, berkas, maupun inventaris perusahaan (laptop, kartu akses, dll)...',
                'is_required' => false,
                'column_width' => 'col-span-12',
                'section_name' => 'Serah Terima Tugas & Aset',
            ],
        ], [
            [
                'step_name' => 'Persetujuan Atasan (Mengetahui)',
                'approver_type' => 'gm_division',
                'is_mandatory' => true,
            ],
            [
                'step_name' => 'Final Approval Human Capital Manager',
                'approver_type' => 'hcm_final',
                'is_mandatory' => true,
            ],
        ], 'Tahapan Approval Level Karyawan: Hormat Saya (Pemohon) -> Atasan (Level 2) -> HR Manager (Level 3)');
    }
}
