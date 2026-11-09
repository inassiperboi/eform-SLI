<?php

namespace Database\Seeders;

use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormField;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Models\Position;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Roles and Permissions
        $roles = [
            'Super Administrator' => 'Akses penuh ke seluruh konfigurasi sistem, audit, dan override.',
            'Administrator' => 'Pengelolaan data master, form builder, template, dan monitoring dokumen.',
            'Verifier' => 'Pejabat yang memiliki wewenang verifikasi dan persetujuan bertingkat.',
            'Employee' => 'Pegawai umum yang dapat membuat, mengedit draft, dan memantau pengajuan.',
        ];

        $permissions = [
            'users.manage',
            'divisions.manage',
            'departments.manage',
            'positions.manage',
            'roles.manage',
            'forms.manage',
            'workflows.manage',
            'workflows.reassign',
            'pdf_templates.manage',
            'documents.view_all',
            'documents.void',
            'audit.view',
            'submissions.create',
            'submissions.view_own',
        ];

        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $createdRoles = [];
        foreach ($roles as $roleName => $desc) {
            $createdRoles[$roleName] = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $createdRoles['Super Administrator']->givePermissionTo(Permission::all());
        $createdRoles['Administrator']->givePermissionTo([
            'users.manage',
            'divisions.manage',
            'departments.manage',
            'positions.manage',
            'forms.manage',
            'workflows.manage',
            'pdf_templates.manage',
            'documents.view_all',
            'documents.void',
            'audit.view',
            'submissions.create',
            'submissions.view_own',
        ]);
        $createdRoles['Verifier']->givePermissionTo(['submissions.create', 'submissions.view_own']);
        $createdRoles['Employee']->givePermissionTo(['submissions.create', 'submissions.view_own']);

        // 2. Master Divisions
        $divFin = Division::create(['code' => 'DIV-FIN', 'name' => 'Divisi Keuangan & Akuntansi', 'description' => 'Pengelolaan keuangan, anggaran, dan akuntansi']);
        $divLog = Division::create(['code' => 'DIV-LOG', 'name' => 'Divisi Logistik & Operasional Armada', 'description' => 'Operasional gudang, trucking, dan armada']);
        $divProc = Division::create(['code' => 'DIV-PROC', 'name' => 'Divisi Pengadaan & Fasilitas', 'description' => 'Pengadaan barang jasa dan pemeliharaan fasilitas']);
        $divHc = Division::create(['code' => 'DIV-HC', 'name' => 'Divisi Human Capital & Legal', 'description' => 'SDM, umum, kepatuhan, dan urusan hukum']);
        $divMkt = Division::create(['code' => 'DIV-MKT', 'name' => 'Divisi Pemasaran & Komersial', 'description' => 'Penjualan, hubungan klien, dan pemasaran']);

        // 3. Master Departments
        $depAcc = Department::create(['division_id' => $divFin->id, 'code' => 'DEP-ACC', 'name' => 'Departemen Akuntansi & Pajak']);
        $depTrs = Department::create(['division_id' => $divFin->id, 'code' => 'DEP-TRS', 'name' => 'Departemen Treasury & Kasir']);
        
        $depWh = Department::create(['division_id' => $divLog->id, 'code' => 'DEP-WH', 'name' => 'Departemen Pergudangan / Warehousing']);
        $depFleet = Department::create(['division_id' => $divLog->id, 'code' => 'DEP-FLEET', 'name' => 'Departemen Pengelolaan Armada']);

        $depPurch = Department::create(['division_id' => $divProc->id, 'code' => 'DEP-PURCH', 'name' => 'Departemen Pembelian']);
        $depAsset = Department::create(['division_id' => $divProc->id, 'code' => 'DEP-ASSET', 'name' => 'Departemen Manajemen Aset']);

        $depHr = Department::create(['division_id' => $divHc->id, 'code' => 'DEP-HR', 'name' => 'Departemen Personalia & Industrial']);
        $depGa = Department::create(['division_id' => $divHc->id, 'code' => 'DEP-GA', 'name' => 'Departemen General Affairs']);

        // 4. Master Positions
        $posStaff = Position::create(['code' => 'POS-STF', 'name' => 'Staff', 'level' => 1, 'description' => 'Pelaksana operasional teknis']);
        $posSpv = Position::create(['code' => 'POS-SPV', 'name' => 'Supervisor', 'level' => 2, 'description' => 'Pengawas lini pertama']);
        $posAmgr = Position::create(['code' => 'POS-AMGR', 'name' => 'Assistant Manager', 'level' => 3, 'description' => 'Membantu manajer divisi/departemen']);
        $posMgr = Position::create(['code' => 'POS-MGR', 'name' => 'Manager', 'level' => 4, 'description' => 'Pimpinan operasional departemen']);
        $posGm = Position::create(['code' => 'POS-GM', 'name' => 'General Manager', 'level' => 5, 'description' => 'Pimpinan tertinggi operasional divisi']);
        $posHcm = Position::create(['code' => 'POS-HCM', 'name' => 'Human Capital Manager', 'level' => 6, 'description' => 'Pimpinan Divisi SDM dan Approval Akhir Wajib']);
        $posDir = Position::create(['code' => 'POS-DIR', 'name' => 'Direktur', 'level' => 7, 'description' => 'Dewan Direksi PT SLI']);

        // 5. Users
        $password = Hash::make('password');

        // Super Admin
        $superadmin = User::create([
            'name' => 'Super Administrator SLI',
            'employee_id' => 'SLI-0001',
            'username' => 'superadmin',
            'email' => 'superadmin@sli.co.id',
            'password' => $password,
            'division_id' => $divHc->id,
            'department_id' => $depHr->id,
            'position_id' => $posDir->id,
            'phone' => '08110000001',
            'is_active' => true,
        ]);
        $superadmin->assignRole('Super Administrator');

        // Administrator
        $admin = User::create([
            'name' => 'Administrator Dokumen',
            'employee_id' => 'SLI-0002',
            'username' => 'admin',
            'email' => 'admin@sli.co.id',
            'password' => $password,
            'division_id' => $divHc->id,
            'department_id' => $depGa->id,
            'position_id' => $posAmgr->id,
            'phone' => '08110000002',
            'is_active' => true,
        ]);
        $admin->assignRole('Administrator');

        // Human Capital Manager (Mandatory Final Verifier)
        $hcmUser = User::create([
            'name' => 'Ibu Ratna Dewi, S.Psi., M.M.',
            'employee_id' => 'SLI-HC-001',
            'username' => 'hcm',
            'email' => 'ratna.dewi@sli.co.id',
            'password' => $password,
            'division_id' => $divHc->id,
            'department_id' => $depHr->id,
            'position_id' => $posHcm->id,
            'phone' => '08110000003',
            'is_active' => true,
        ]);
        $hcmUser->assignRole('Verifier');

        // GM Logistics
        $gmLog = User::create([
            'name' => 'Bapak Bambang Santoso, S.T.',
            'employee_id' => 'SLI-LOG-001',
            'username' => 'gm.logistics',
            'email' => 'bambang.santoso@sli.co.id',
            'password' => $password,
            'division_id' => $divLog->id,
            'department_id' => $depWh->id,
            'position_id' => $posGm->id,
            'phone' => '08110000004',
            'is_active' => true,
        ]);
        $gmLog->assignRole('Verifier');

        // GM Finance
        $gmFin = User::create([
            'name' => 'Bapak Hendra Wijaya, S.E., Ak.',
            'employee_id' => 'SLI-FIN-001',
            'username' => 'gm.finance',
            'email' => 'hendra.wijaya@sli.co.id',
            'password' => $password,
            'division_id' => $divFin->id,
            'department_id' => $depAcc->id,
            'position_id' => $posGm->id,
            'phone' => '08110000005',
            'is_active' => true,
        ]);
        $gmFin->assignRole('Verifier');

        // Manager Warehouse (Logistics)
        $mgrWh = User::create([
            'name' => 'Bapak Dedi Pratama',
            'employee_id' => 'SLI-LOG-002',
            'username' => 'mgr.warehouse',
            'email' => 'dedi.pratama@sli.co.id',
            'password' => $password,
            'division_id' => $divLog->id,
            'department_id' => $depWh->id,
            'position_id' => $posMgr->id,
            'phone' => '08110000006',
            'is_active' => true,
        ]);
        $mgrWh->assignRole('Verifier');

        // Employee 1: Warehouse Staff
        $empBudi = User::create([
            'name' => 'Budi Setiawan',
            'employee_id' => 'SLI-EMP-101',
            'username' => 'budi',
            'email' => 'budi.setiawan@sli.co.id',
            'password' => $password,
            'division_id' => $divLog->id,
            'department_id' => $depWh->id,
            'position_id' => $posStaff->id,
            'phone' => '08110000010',
            'is_active' => true,
        ]);
        $empBudi->assignRole('Employee');

        // Employee 2: Finance Staff
        $empSiti = User::create([
            'name' => 'Siti Rahmawati',
            'employee_id' => 'SLI-EMP-102',
            'username' => 'siti',
            'email' => 'siti.rahmawati@sli.co.id',
            'password' => $password,
            'division_id' => $divFin->id,
            'department_id' => $depAcc->id,
            'position_id' => $posStaff->id,
            'phone' => '08110000011',
            'is_active' => true,
        ]);
        $empSiti->assignRole('Employee');

        // 6. System Settings
        SystemSetting::set('company_name', 'PT Sarana Logistik Indonesia (SLI)', 'Nama resmi entitas perusahaan');
        SystemSetting::set('company_tagline', 'Integrated Supply Chain & Nationwide Logistics Solutions', 'Tagline perusahaan');
        SystemSetting::set('company_address', 'Gedung Logistik Center Lt. 4, Kawasan Industri Maritim, Jakarta Utara 14350', 'Alamat kantor pusat');
        SystemSetting::set('auto_gm_lookup', 'division', 'Metode penentuan GM: division / department_parent');

        // 7. Seed Sample Dynamic Forms
        // FORM 1: Form Permintaan Barang (FPB)
        $formFpb = FormType::create([
            'code' => 'FPB',
            'name' => 'Form Permintaan Barang',
            'category' => 'Logistik & Gudang',
            'description' => 'Formulir pengajuan permintaan barang material, perlengkapan operasional, atau suku cadang armada.',
            'document_number_prefix' => 'SLI/FPB',
            'version' => 1,
            'is_active' => true,
            'created_by' => $superadmin->id,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Keperluan & Justifikasi Permintaan',
            'name' => 'keperluan',
            'type' => 'textarea',
            'placeholder' => 'Jelaskan tujuan permintaan barang dan urgensi pemakaian...',
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Informasi Kebutuhan',
            'order_index' => 1,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Tanggal Dibutuhkan',
            'name' => 'tanggal_dibutuhkan',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Kebutuhan',
            'order_index' => 2,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Tingkat Prioritas',
            'name' => 'prioritas',
            'type' => 'select',
            'options' => [
                ['label' => 'Rendah (Paling lambat 2 minggu)', 'value' => 'rendah'],
                ['label' => 'Sedang (Paling lambat 1 minggu)', 'value' => 'sedang'],
                ['label' => 'Mendesak / Urgent (Segera)', 'value' => 'urgent'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Kebutuhan',
            'order_index' => 3,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Lokasi Penyerahan / Drop Point',
            'name' => 'lokasi_penyerahan',
            'type' => 'select',
            'options' => [
                ['label' => 'Gudang Maritim Tj. Priok (Jakarta)', 'value' => 'wh_priok'],
                ['label' => 'Hub Logistik Cakung (Jakarta Timur)', 'value' => 'hub_cakung'],
                ['label' => 'Kantor Pusat SLI Jakarta', 'value' => 'hq_jakarta'],
                ['label' => 'Depo Surabaya', 'value' => 'depo_sby'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Kebutuhan',
            'order_index' => 4,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Rekan Koordinasi (Divisi Sama)',
            'name' => 'rekan_koordinasi',
            'type' => 'employee_selector',
            'placeholder' => 'Pilih rekan kerja untuk serah terima...',
            'scope_division' => true, // Enforce same-division rule!
            'is_required' => false,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Kebutuhan',
            'order_index' => 5,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Daftar Rincian Barang yang Diminta',
            'name' => 'daftar_barang',
            'type' => 'table_repeater',
            'repeater_columns' => [
                ['name' => 'nama_barang', 'label' => 'Nama / Deskripsi Barang', 'type' => 'text'],
                ['name' => 'jumlah', 'label' => 'Jumlah', 'type' => 'number'],
                ['name' => 'satuan', 'label' => 'Satuan (Unit/Pcs/Box)', 'type' => 'text'],
                ['name' => 'spesifikasi', 'label' => 'Spesifikasi / Merk', 'type' => 'text'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Rincian Barang',
            'order_index' => 6,
        ]);

        FormField::create([
            'form_type_id' => $formFpb->id,
            'label' => 'Catatan Tambahan',
            'name' => 'catatan',
            'type' => 'textarea',
            'placeholder' => 'Keterangan tambahan jika ada...',
            'is_required' => false,
            'column_width' => 'col-span-12',
            'order_index' => 7,
        ]);

        // Approval Workflow for FPB
        $wfFpb = ApprovalWorkflow::create([
            'form_type_id' => $formFpb->id,
            'name' => 'Workflow Permintaan Barang SLI',
            'description' => 'Tahapan: Manager Departemen -> GM Divisi Terkait -> HCM Final Approval',
            'is_active' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpb->id,
            'step_order' => 1,
            'step_name' => 'Review Manager Departemen',
            'approver_type' => 'department_manager',
            'is_mandatory' => false, // optional if submitter has no dept mgr
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpb->id,
            'step_order' => 2,
            'step_name' => 'Persetujuan General Manager Divisi',
            'approver_type' => 'gm_division', // Auto-lookup GM
            'is_mandatory' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpb->id,
            'step_order' => 3,
            'step_name' => 'Final Approval Human Capital Manager',
            'approver_type' => 'hcm_final', // Auto-lookup HCM
            'is_mandatory' => true,
        ]);

        PdfTemplate::create([
            'form_type_id' => $formFpb->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_left' => 15,
            'margin_right' => 15,
            'show_company_header' => true,
            'show_approval_signatures' => true,
            'footer_text' => 'PT Sarana Logistik Indonesia - Dokumen Resmi Formulir Permintaan Barang',
        ]);

        // FORM 2: Form Perjalanan Dinas (FPD)
        $formFpd = FormType::create([
            'code' => 'FPD',
            'name' => 'Form Perjalanan Dinas',
            'category' => 'Operasional & Bisnis',
            'description' => 'Formulir pengajuan penugasan perjalanan dinas luar kota dan estimasi uang muka operasional.',
            'document_number_prefix' => 'SLI/FPD',
            'version' => 1,
            'is_active' => true,
            'created_by' => $superadmin->id,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Kota / Lokasi Tujuan Penugasan',
            'name' => 'kota_tujuan',
            'type' => 'text',
            'placeholder' => 'Contoh: Surabaya, Semarang, Balikpapan',
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 1,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Tanggal Keberangkatan',
            'name' => 'tanggal_berangkat',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 2,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Tanggal Kembali',
            'name' => 'tanggal_kembali',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 3,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Moda Transportasi Utama',
            'name' => 'moda_transportasi',
            'type' => 'select',
            'options' => [
                ['label' => 'Pesawat Terbang', 'value' => 'pesawat'],
                ['label' => 'Kereta Api Eksekutif', 'value' => 'kereta'],
                ['label' => 'Kendaraan Dinas / Operasional SLI', 'value' => 'kendaraan_dinas'],
                ['label' => 'Mobil Sewa / Travel', 'value' => 'sewa_mobil'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 4,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Estimasi Total Biaya Perjalanan (Rp)',
            'name' => 'estimasi_biaya',
            'type' => 'currency',
            'placeholder' => 'Masukkan estimasi biaya tiket, hotel & uang saku...',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 5,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Maksud & Target Hasil Perjalanan Dinas',
            'name' => 'maksud_tujuan',
            'type' => 'textarea',
            'placeholder' => 'Rincikan agenda kerja, klien/cabang yang dikunjungi, dan hasil yang diharapkan...',
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 6,
        ]);

        $wfFpd = ApprovalWorkflow::create([
            'form_type_id' => $formFpd->id,
            'name' => 'Workflow Perjalanan Dinas SLI',
            'description' => 'Tahapan: GM Divisi -> HCM Final Approval',
            'is_active' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpd->id,
            'step_order' => 1,
            'step_name' => 'Persetujuan General Manager Divisi',
            'approver_type' => 'gm_division',
            'is_mandatory' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpd->id,
            'step_order' => 2,
            'step_name' => 'Final Approval Human Capital Manager',
            'approver_type' => 'hcm_final',
            'is_mandatory' => true,
        ]);

        PdfTemplate::create([
            'form_type_id' => $formFpd->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 15,
            'margin_bottom' => 15,
            'margin_left' => 15,
            'margin_right' => 15,
            'show_company_header' => true,
            'show_approval_signatures' => true,
            'footer_text' => 'PT Sarana Logistik Indonesia - Surat Tugas & Pengajuan Perjalanan Dinas',
        ]);

        // FORM 3: Form Pengajuan Cuti (FPC)
        $formFpc = FormType::create([
            'code' => 'FPC',
            'name' => 'Form Pengajuan Cuti Pegawai',
            'category' => 'SDM & Kepegawaian',
            'description' => 'Formulir pengajuan cuti tahunan, cuti khusus, atau izin meninggalkan dinas.',
            'document_number_prefix' => 'SLI/FPC',
            'version' => 1,
            'is_active' => true,
            'created_by' => $superadmin->id,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Kategori Cuti',
            'name' => 'kategori_cuti',
            'type' => 'select',
            'options' => [
                ['label' => 'Cuti Tahunan', 'value' => 'tahunan'],
                ['label' => 'Cuti Sakit (Disertai Surat Dokter)', 'value' => 'sakit'],
                ['label' => 'Cuti Alasan Penting / Keluarga', 'value' => 'alasan_penting'],
                ['label' => 'Cuti Melahirkan / Gugur Kandungan', 'value' => 'melahirkan'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 1,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Jumlah Hari Kerja Cuti',
            'name' => 'jumlah_hari',
            'type' => 'number',
            'placeholder' => 'Contoh: 3',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 2,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Tanggal Mulai Cuti',
            'name' => 'tanggal_mulai',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 3,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Tanggal Selesai Cuti',
            'name' => 'tanggal_selesai',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 4,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Alasan Pengajuan Cuti',
            'name' => 'alasan_cuti',
            'type' => 'textarea',
            'placeholder' => 'Jelaskan keperluan cuti...',
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Informasi Cuti',
            'order_index' => 5,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Pegawai Pengganti Sementara (Handover)',
            'name' => 'pejabat_pengganti',
            'type' => 'employee_selector',
            'placeholder' => 'Pilih rekan yang membackup tugas...',
            'scope_division' => true,
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Pelimpahan Tugas & Kontak',
            'order_index' => 6,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Nomor Telepon Selama Cuti',
            'name' => 'telepon_cuti',
            'type' => 'text',
            'placeholder' => '08xxxxxxxxxx',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Pelimpahan Tugas & Kontak',
            'order_index' => 7,
        ]);

        $wfFpc = ApprovalWorkflow::create([
            'form_type_id' => $formFpc->id,
            'name' => 'Workflow Cuti Pegawai',
            'description' => 'GM Divisi -> Human Capital Manager Final Approval',
            'is_active' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpc->id,
            'step_order' => 1,
            'step_name' => 'Persetujuan General Manager Divisi',
            'approver_type' => 'gm_division',
            'is_mandatory' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpc->id,
            'step_order' => 2,
            'step_name' => 'Final Approval Human Capital Manager',
            'approver_type' => 'hcm_final',
            'is_mandatory' => true,
        ]);

        PdfTemplate::create([
            'form_type_id' => $formFpc->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 15,
            'margin_bottom' => 15,
            'margin_left' => 15,
            'margin_right' => 15,
            'show_company_header' => true,
            'show_approval_signatures' => true,
            'footer_text' => 'PT Sarana Logistik Indonesia - Formulir Hak Cuti Karyawan',
        ]);
    }
}
