<?php

use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\FormField;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Models\User;
use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Create Form Pengajuan Izin (FPI) for unpaid leave / potong gaji without deducting annual leave balance.
     */
    public function up(): void
    {
        $creator = User::orderBy('id')->first();

        $fpi = FormType::firstOrCreate(
            ['code' => 'FPI'],
            [
                'name' => 'Form Pengajuan Izin',
                'category' => 'Human Capital',
                'description' => 'Permohonan izin tidak masuk kerja bagi karyawan yang belum memiliki jatah cuti atau jatah cutinya habis (potong gaji, tidak memotong saldo cuti).',
                'document_number_prefix' => 'SLI/FPI',
                'version' => 1,
                'is_active' => true,
                'created_by' => $creator?->id,
            ]
        );

        $fields = [
            [
                'name' => 'jenis_izin',
                'label' => 'Kategori / Dasar Pengajuan Izin (Potong Gaji)',
                'type' => 'radio',
                'options' => [
                    ['label' => 'Belum Memiliki Jatah Cuti (Potong Gaji)', 'value' => 'belum_punya_jatah'],
                    ['label' => 'Jatah Cuti Tahunan Sudah Habis (Potong Gaji)', 'value' => 'jatah_cuti_habis'],
                    ['label' => 'Keperluan Pribadi / Keluarga Mendesak (Potong Gaji)', 'value' => 'keperluan_pribadi'],
                    ['label' => 'Izin Tidak Masuk Lainnya (Potong Gaji)', 'value' => 'lainnya'],
                ],
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 1,
            ],
            [
                'name' => 'tanggal_mulai',
                'label' => 'Tanggal Mulai Izin',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 2,
            ],
            [
                'name' => 'tanggal_selesai',
                'label' => 'Tanggal Selesai Izin',
                'type' => 'date',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 3,
            ],
            [
                'name' => 'jumlah_hari',
                'label' => 'Total Hari Kerja Izin / Potong Gaji (Terhitung Otomatis)',
                'type' => 'number',
                'placeholder' => 'Terhitung otomatis dari rentang tanggal izin',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 4,
            ],
            [
                'name' => 'no_telepon',
                'label' => 'No. Telepon / WhatsApp yang Bisa Dihubungi Selama Izin',
                'type' => 'text',
                'placeholder' => 'Contoh: 08123456789 (Nomor aktif)',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 5,
            ],
            [
                'name' => 'pegawai_pengganti',
                'label' => 'Pegawai Pengganti Sementara (Wajib - Approval Serah Terima Tugas)',
                'type' => 'employee_selector',
                'placeholder' => 'Pilih rekan divisi untuk serah terima tugas & approval...',
                'scope_division' => true,
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 6,
            ],
            [
                'name' => 'alasan_izin',
                'label' => 'Alasan dan Keterangan Keperluan Izin',
                'type' => 'textarea',
                'placeholder' => 'Jelaskan keperluan izin serta keterangan serah terima tugas...',
                'is_required' => true,
                'column_width' => 'col-span-12',
                'section_name' => 'Informasi Izin (Potong Gaji)',
                'order_index' => 7,
            ],
        ];

        foreach ($fields as $fieldData) {
            FormField::firstOrCreate(
                ['form_type_id' => $fpi->id, 'name' => $fieldData['name']],
                array_merge($fieldData, ['form_type_id' => $fpi->id])
            );
        }

        $workflow = ApprovalWorkflow::firstOrCreate(
            ['form_type_id' => $fpi->id],
            [
                'name' => 'Workflow Pengajuan Izin Pegawai SLI',
                'description' => 'Tahapan: Pegawai Pengganti (Handover) -> GM Divisi -> HCM Final Approval',
                'is_active' => true,
            ]
        );

        $steps = [
            1 => [
                'step_name' => 'Persetujuan Serah Terima Tugas (Pegawai Pengganti)',
                'approver_type' => 'replacement_employee',
            ],
            2 => [
                'step_name' => 'Persetujuan General Manager Divisi',
                'approver_type' => 'gm_division',
            ],
            3 => [
                'step_name' => 'Final Approval Human Capital Manager',
                'approver_type' => 'hcm_final',
            ],
        ];

        foreach ($steps as $order => $stepData) {
            ApprovalWorkflowStep::firstOrCreate(
                ['approval_workflow_id' => $workflow->id, 'step_order' => $order],
                [
                    'step_name' => $stepData['step_name'],
                    'approver_type' => $stepData['approver_type'],
                    'is_mandatory' => true,
                ]
            );
        }

        /** @var PdfService $pdfService */
        $pdfService = app(PdfService::class);
        PdfTemplate::updateOrCreate(
            ['form_type_id' => $fpi->id],
            [
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'margin_top' => 10,
                'margin_bottom' => 10,
                'margin_left' => 12,
                'margin_right' => 12,
                'footer_text' => 'PT Sarana Logistik Indonesia - Formulir Permohonan Izin Karyawan (Potong Gaji)',
                'show_company_header' => false,
                'show_approval_signatures' => false,
                'show_qr_code' => false,
                'custom_html' => $pdfService->getDefaultCustomHtmlForFpi(),
                'custom_css' => $pdfService->getUnifiedHcCss(),
                'is_active' => true,
            ]
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $fpi = FormType::where('code', 'FPI')->first();
        if ($fpi) {
            $fpi->delete();
        }
    }
};
