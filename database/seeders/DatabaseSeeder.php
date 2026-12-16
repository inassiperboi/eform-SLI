<?php

namespace Database\Seeders;

use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormField;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Models\Position;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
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
            'documents.audit',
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
            'documents.audit',
            'audit.view',
            'submissions.create',
            'submissions.view_own',
        ]);
        $createdRoles['Verifier']->givePermissionTo(['submissions.create', 'submissions.view_own']);
        $createdRoles['Employee']->givePermissionTo(['submissions.create', 'submissions.view_own']);

        // 2. Master Divisions PT Sarana Logistik Indonesia
        $divisions = [
            'DIV-DIR' => ['name' => 'Direksi & Dewan Komisaris', 'desc' => 'Pimpinan eksekutif dan dewan pengawas perusahaan'],
            'DIV-BUS' => ['name' => 'Divisi Bisnis & Logistik', 'desc' => 'Operasional logistik darat, laut, material, armada, dan pengadaan'],
            'DIV-FAT' => ['name' => 'Divisi Keuangan & Akuntansi (FAT)', 'desc' => 'Treasury, kasir, AP, AR, perpajakan, dan pelaporan keuangan'],
            'DIV-HC' => ['name' => 'Divisi Human Capital & Umum', 'desc' => 'Pengembangan SDM, hubungan industrial, IT support, dan rumah tangga kantor'],
            'DIV-MKT' => ['name' => 'Divisi Pemasaran & Komersial', 'desc' => 'Pemasaran retail, kemitraan proyek, penjualan, dan administrasi komersial'],
            'DIV-AREA' => ['name' => 'Divisi Operasional Area Cabang', 'desc' => 'Operasional dan pemasaran cabang wilayah Merauke dan Timika'],
            'DIV-PLANT' => ['name' => 'Divisi Operasional & Batching Plant', 'desc' => 'Pengelolaan batching plant beton, armada mixer, dan kendali mutu'],
        ];

        $divModels = [];
        foreach ($divisions as $code => $data) {
            $divModels[$code] = Division::create([
                'code' => $code,
                'name' => $data['name'],
                'description' => $data['desc'],
            ]);
        }

        // 3. Master Departments (Sesuai Data Resmi PT SLI)
        $departments = [
            'DEP-DIR' => ['div' => 'DIV-DIR', 'code' => 'DEP-DIR', 'name' => 'Direksi - SLI'],
            'DEP-BUS' => ['div' => 'DIV-BUS', 'code' => 'DEP-BUS', 'name' => 'Business - SLI'],
            'DEP-FAT' => ['div' => 'DIV-FAT', 'code' => 'DEP-FAT', 'name' => 'Finance Accounting - SLI'],
            'DEP-HC' => ['div' => 'DIV-HC', 'code' => 'DEP-HC', 'name' => 'Human Capital - SLI'],
            'DEP-MKT' => ['div' => 'DIV-MKT', 'code' => 'DEP-MKT', 'name' => 'Marketing - SLI'],
            'DEP-MRK' => ['div' => 'DIV-AREA', 'code' => 'DEP-MRK', 'name' => 'Merauke - SLI'],
            'DEP-PLANT' => ['div' => 'DIV-PLANT', 'code' => 'DEP-PLANT', 'name' => 'Plant - SLI'],
        ];

        $depModels = [];
        foreach ($departments as $key => $data) {
            $depModels[$data['name']] = Department::create([
                'division_id' => $divModels[$data['div']]->id,
                'code' => $data['code'],
                'name' => $data['name'],
            ]);
        }
        // Alias Bisnis - SLI to Business - SLI
        $depModels['Bisnis - SLI'] = $depModels['Business - SLI'];

        // 4. Master Positions
        $positions = [
            'POS-KOMISARIS' => ['name' => 'KOMISARIS - SLI', 'level' => 8, 'desc' => 'Dewan Komisaris'],
            'POS-DIRUT' => ['name' => 'DIREKTUR UTAMA - SLI', 'level' => 8, 'desc' => 'Direktur Utama PT SLI'],
            'POS-DIR' => ['name' => 'DIREKTUR - SLI', 'level' => 7, 'desc' => 'Dewan Direksi'],
            'POS-GM-BISNIS' => ['name' => 'GENERAL MANAGER BISNIS - SLI', 'level' => 5, 'desc' => 'General Manager Bisnis'],
            'POS-GM-FAT' => ['name' => 'GENERAL MANAGER FAT - SLI', 'level' => 5, 'desc' => 'General Manager FAT'],
            'POS-GM-MKT' => ['name' => 'MARKETING GENERAL MANAGER - SLI', 'level' => 5, 'desc' => 'Marketing General Manager'],
            'POS-HCM' => ['name' => 'HUMAN CAPITAL MANAGER - SLI', 'level' => 6, 'desc' => 'Human Capital Manager (Final Approval)'],
            'POS-HR-MGR' => ['name' => 'HR MANAGER - SLI', 'level' => 6, 'desc' => 'HR Manager (Final Approval)'],
            'POS-HC-STF' => ['name' => 'HUMAN CAPITAL STAFF - SLI', 'level' => 2, 'desc' => 'Human Capital Staff'],
            'POS-IA-MGR' => ['name' => 'MANAGER INTERNAL AUDIT - SLI', 'level' => 4, 'desc' => 'Manager Internal Audit'],
            'POS-FAT-MGR' => ['name' => 'FAT MANAGER - SLI', 'level' => 4, 'desc' => 'FAT Manager'],
            'POS-LOG-MGR' => ['name' => 'LOGISTIK MANAGER - SLI', 'level' => 4, 'desc' => 'Logistik Manager'],
            'POS-PROC-MGR' => ['name' => 'PROCUREMENT MANAGER - SLI', 'level' => 4, 'desc' => 'Procurement Manager'],
            'POS-MKT-RETAIL-MGR' => ['name' => 'MARKETING RETAIL MANAGER - SLI', 'level' => 4, 'desc' => 'Marketing Retail Manager'],
            'POS-MKT-PROJ-MGR' => ['name' => 'MARKETING PROJECT MANAGER - SLI', 'level' => 4, 'desc' => 'Marketing Project Manager'],
            'POS-PLANT-MGR' => ['name' => 'MANAGER PLANT - SLI', 'level' => 4, 'desc' => 'Manager Plant'],
            'POS-LFM-SPV' => ['name' => 'LOGISTIK & FINANCE MERAUKE SPV - SLI', 'level' => 2, 'desc' => 'Logistik & Finance Merauke SPV'],
            'POS-LOGSEA-SPV' => ['name' => 'LOGISTIK LAUT SPV - SLI', 'level' => 2, 'desc' => 'Logistik Laut SPV'],
            'POS-LOGLAND-SPV' => ['name' => 'LOGISTIK DARAT SPV - SLI', 'level' => 2, 'desc' => 'Logistik Darat SPV'],
            'POS-SMPUK-SPV' => ['name' => 'SEMEN & PUPUK SPV - SLI', 'level' => 2, 'desc' => 'Semen & Pupuk SPV'],
            'POS-MAT-SPV' => ['name' => 'SPV MATERIAL - SLI', 'level' => 2, 'desc' => 'SPV Material'],
            'POS-APTAX-SPV' => ['name' => 'SPV AP & TAX - SLI', 'level' => 2, 'desc' => 'SPV AP & Tax'],
            'POS-AR-SPV' => ['name' => 'ACCOUNT RECEIVABLE SPV - SLI', 'level' => 2, 'desc' => 'Account Receivable SPV'],
            'POS-CASH-SPV' => ['name' => 'SPV CASHIER - SLI', 'level' => 2, 'desc' => 'SPV Cashier'],
            'POS-INV-SPV' => ['name' => 'RETENSI & INVOICE SPV - SLI', 'level' => 2, 'desc' => 'Retensi & Invoice SPV'],
            'POS-AUDITMIS-SPV' => ['name' => 'SPV AUDIT & MIS - SLI', 'level' => 2, 'desc' => 'SPV Audit & MIS'],
            'POS-SALES-SPV' => ['name' => 'SUPERVISOR SALES - SLI', 'level' => 2, 'desc' => 'Supervisor Sales'],
            'POS-ADM-MKT-SPV' => ['name' => 'ADMIN MARKETING SPV - SLI', 'level' => 2, 'desc' => 'Admin Marketing SPV'],
            'POS-SEC-DIR' => ['name' => 'SEKRETARIS DIREKTUR - SLI', 'level' => 2, 'desc' => 'Sekretaris Direktur'],
            'POS-ADM-TAX' => ['name' => 'ADMIN TAX - SLI', 'level' => 1, 'desc' => 'Admin Tax'],
            'POS-AR-STF' => ['name' => 'ACCOUNT RECEIVABLE STAFF - SLI', 'level' => 1, 'desc' => 'Account Receivable Staff'],
            'POS-AP-STF' => ['name' => 'ACCOUNT PAYABLE STAFF - SLI', 'level' => 1, 'desc' => 'Account Payable Staff'],
            'POS-CASH-STF' => ['name' => 'KASIR STAFF - SLI', 'level' => 1, 'desc' => 'Kasir Staff'],
            'POS-FAT-STF' => ['name' => 'FAT Staff - SLI', 'level' => 1, 'desc' => 'FAT Staff'],
            'POS-LOGSEA-STF' => ['name' => 'LOGISTIK LAUT STAFF - SLI', 'level' => 1, 'desc' => 'Logistik Laut Staff'],
            'POS-LOGLAND-STF' => ['name' => 'LOGISTIK DARAT STAFF - SLI', 'level' => 1, 'desc' => 'Logistik Darat Staff'],
            'POS-SMPUK-STF' => ['name' => 'SEMEN & PUPUK STAFF - SLI', 'level' => 1, 'desc' => 'Semen & Pupuk Staff'],
            'POS-PUK-STF' => ['name' => 'PUPUK STAFF - SLI', 'level' => 1, 'desc' => 'Pupuk Staff'],
            'POS-OPSLOG-STF' => ['name' => 'OPERATIONAL LOGISTIK STAFF - SLI', 'level' => 1, 'desc' => 'Operational Logistik Staff'],
            'POS-CONC-STF' => ['name' => 'CONCRETE & MATERIAL STAFF - SLI', 'level' => 1, 'desc' => 'Concrete & Material Staff'],
            'POS-TEKNIS-STF' => ['name' => 'STAFF TEKNIS - SLI', 'level' => 1, 'desc' => 'Staff Teknis'],
            'POS-INS-STF' => ['name' => 'STAFF INSURANCE - SLI', 'level' => 1, 'desc' => 'Staff Insurance'],
            'POS-MKT-MRK' => ['name' => 'MARKETING AREA MERAUKE - SLI', 'level' => 1, 'desc' => 'Marketing Area Merauke'],
            'POS-OPS-MRK' => ['name' => 'OPERATIONAL MERAUKE STAFF - SLI', 'level' => 1, 'desc' => 'Operational Merauke Staff'],
            'POS-MKT-REP' => ['name' => 'MARKETING REPRESENTATIF - SLI', 'level' => 1, 'desc' => 'Marketing Representatif'],
            'POS-ADM-MRK-STF' => ['name' => 'ADMIN MARKETING MERAUKE STAFF - SLI', 'level' => 1, 'desc' => 'Admin Marketing Merauke Staff'],
            'POS-ADM-MRK-PUK' => ['name' => 'STAFF ADMIN MARKETING PUPUK AREA MERAUKE - SLI', 'level' => 1, 'desc' => 'Staff Admin Marketing Pupuk Area Merauke'],
            'POS-MKT-TMK' => ['name' => 'STAFF MARKETING AREA TIMIKA - SLI', 'level' => 1, 'desc' => 'Staff Marketing Area Timika'],
            'POS-PROJ-STF' => ['name' => 'PROJECT LEADER STAFF - SLI', 'level' => 1, 'desc' => 'Project Leader Staff'],
            'POS-MKT-SEC' => ['name' => 'MARKETING SECRETARY - SLI', 'level' => 1, 'desc' => 'Marketing Secretary'],
            'POS-IT-STF' => ['name' => 'IT SUPPORT - SLI', 'level' => 1, 'desc' => 'IT Support'],
            'POS-GA-STF' => ['name' => 'GA STAFF - SLI', 'level' => 1, 'desc' => 'GA Staff'],
            'POS-OB-KURIR' => ['name' => 'OFFICE BOY & KURIR - SLI', 'level' => 1, 'desc' => 'Office Boy & Kurir'],
            'POS-PLANT-STF' => ['name' => 'OPERASIONAL PLANT STAFF - SLI', 'level' => 1, 'desc' => 'Operasional Plant Staff'],
            'POS-PLANT-ADM' => ['name' => 'ADMIN - SLI', 'level' => 1, 'desc' => 'Admin'],
            'POS-QC-STF' => ['name' => 'QUALITY CONTROL - SLI', 'level' => 1, 'desc' => 'Quality Control'],
            'POS-DRIVER-MIXER' => ['name' => 'SUPIR MIXER - SLI', 'level' => 1, 'desc' => 'Supir Mixer'],
            'POS-SYS-ADMIN' => ['name' => 'ADMINISTRATOR SISTEM - SLI', 'level' => 3, 'desc' => 'Administrator Sistem Dokumen'],
            'POS-SYS-SUPER' => ['name' => 'SUPER ADMINISTRATOR - SLI', 'level' => 8, 'desc' => 'Super Administrator'],
        ];

        $posModels = [];
        foreach ($positions as $code => $data) {
            $posModels[$data['name']] = Position::create([
                'code' => $code,
                'name' => $data['name'],
                'level' => $data['level'],
                'description' => $data['desc'],
            ]);
        }

        // Helper function: nama depan + id (unhashed plain text)
        $buildPassword = function (string $name, string $employeeId): string {
            $words = preg_split('/\s+/', trim($name));
            $firstWord = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $words[0] ?? 'sli'));

            if (strlen($firstWord) <= 3 && isset($words[1])) {
                $candidate = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $words[1]));
                if (!empty($candidate)) {
                    $firstWord = $candidate;
                }
            }

            $cleanId = strtolower(trim($employeeId));
            return $firstWord . $cleanId;
        };

        // 5. System Administrators
        // Super Administrator
        $superadmin = User::create([
            'name' => 'Super Administrator SLI',
            'employee_id' => 'SLI-001',
            'username' => 'superadmin',
            'email' => 'superadmin@saranalogistikindonesia.com',
            'password' => 'superadminSLI-001', // Plain-text unhashed
            'division_id' => $divModels['DIV-HC']->id,
            'department_id' => $depModels['Human Capital - SLI']->id,
            'position_id' => $posModels['SUPER ADMINISTRATOR - SLI']->id,
            'phone' => '08110000001',
            'is_active' => true,
            'has_hc_access' => true,
            'has_policy_access' => true,
            'has_document_delete_access' => true,
        ]);
        $superadmin->assignRole('Super Administrator');

        // Administrator Dokumen
        $admin = User::create([
            'name' => 'Administrator Dokumen SLI',
            'employee_id' => 'ADM-001',
            'username' => 'admin',
            'email' => 'admin@saranalogistikindonesia.com',
            'password' => 'adminADM-001', // Plain-text unhashed
            'division_id' => $divModels['DIV-HC']->id,
            'department_id' => $depModels['Human Capital - SLI']->id,
            'position_id' => $posModels['ADMINISTRATOR SISTEM - SLI']->id,
            'phone' => '08110000002',
            'is_active' => true,
            'has_policy_access' => true,
        ]);
        $admin->assignRole('Administrator');

        // 6. Real Employees Dataset (58 Employees)
        $employeesData = [
            // Batching Plant Group (902xxx)
            ['id' => '902016', 'dept' => 'Plant - SLI', 'pos' => 'OPERASIONAL PLANT STAFF - SLI', 'email' => 'anselmus.amotey@saranalogistikindonesia.com', 'name' => 'ANSELMUS AMOTEY', 'user' => 'anselmus', 'role' => 'Employee'],
            ['id' => '902006', 'dept' => 'Plant - SLI', 'pos' => 'OPERASIONAL PLANT STAFF - SLI', 'email' => 'edisiswoyo@saranalogistikindonesia.com', 'name' => 'EDI SISWOYO', 'user' => 'edisiswoyo', 'role' => 'Employee'],
            ['id' => '902002', 'dept' => 'Plant - SLI', 'pos' => 'OPERASIONAL PLANT STAFF - SLI', 'email' => 'irwan902002@saranalogistikindonesia.com', 'name' => 'MUH. IRWAN', 'user' => 'irwan902002', 'role' => 'Employee'],
            ['id' => '902032', 'dept' => 'Plant - SLI', 'pos' => 'MANAGER PLANT - SLI', 'email' => 'anwarsyaputra@saranalogistikindonesia.com', 'name' => 'MUHAMMAD ANWAR SYAPUTRA', 'user' => 'anwarsyaputra', 'role' => 'Verifier'],
            ['id' => '902031', 'dept' => 'Plant - SLI', 'pos' => 'ADMIN - SLI', 'email' => 'rusdianto@saranalogistikindonesia.com', 'name' => 'MUHAMMAD RUSDIANTO', 'user' => 'rusdianto', 'role' => 'Employee'],
            ['id' => '902030', 'dept' => 'Plant - SLI', 'pos' => 'QUALITY CONTROL - SLI', 'email' => 'sonigunawan@saranalogistikindonesia.com', 'name' => 'SONI GUNAWAN', 'user' => 'sonigunawan', 'role' => 'Employee'],
            ['id' => '902009', 'dept' => 'Plant - SLI', 'pos' => 'OPERASIONAL PLANT STAFF - SLI', 'email' => 'syamsuddin@saranalogistikindonesia.com', 'name' => 'SYAMSUDDIN', 'user' => 'syamsuddin', 'role' => 'Employee'],
            ['id' => '902027', 'dept' => 'Plant - SLI', 'pos' => 'SUPIR MIXER - SLI', 'email' => 'yosephwaewoda@saranalogistikindonesia.com', 'name' => 'YOSEPH INOVASIUS WAE WODA', 'user' => 'yosephwaewoda', 'role' => 'Employee'],

            // Business - SLI Group
            ['id' => '601002', 'dept' => 'Bisnis - SLI', 'pos' => 'LOGISTIK & FINANCE MERAUKE SPV - SLI', 'email' => 'agustina@saranalogistikindonesia.com', 'name' => 'AGUSTINA ANGGRAENI', 'user' => 'agustina', 'role' => 'Verifier'],
            ['id' => '401040', 'dept' => 'Business - SLI', 'pos' => 'LOGISTIK LAUT SPV - SLI', 'email' => 'ahmadkhusaeri@saranalogistikindonesia.com', 'name' => 'AHMAD KHUSAERI', 'user' => 'ahmadkhusaeri', 'role' => 'Verifier'],
            ['id' => '601004', 'dept' => 'Business - SLI', 'pos' => 'OPERATIONAL MERAUKE STAFF - SLI', 'email' => 'apriananggita@saranalogistikindonesia.com', 'name' => 'APRIAN ANGGITA ADI SAPUTRA', 'user' => 'apriananggita', 'role' => 'Employee'],
            ['id' => '401007', 'dept' => 'Business - SLI', 'pos' => 'LOGISTIK DARAT SPV - SLI', 'email' => 'ayunur@saranalogistikindonesia.com', 'name' => 'AYU NUR ANISA', 'user' => 'ayunur', 'role' => 'Verifier'],
            ['id' => '401039', 'dept' => 'Business - SLI', 'pos' => 'LOGISTIK LAUT STAFF - SLI', 'email' => 'diah.ks@saranalogistikindonesia.com', 'name' => 'DIAH KARTIKA SARI', 'user' => 'diah.ks', 'role' => 'Employee'],
            ['id' => '401026', 'dept' => 'Business - SLI', 'pos' => 'SEMEN & PUPUK STAFF - SLI', 'email' => 'febriantika@saranalogistikindonesia.com', 'name' => 'FEBRI ANTIKA SARI', 'user' => 'febriantika', 'role' => 'Employee'],
            ['id' => '401013', 'dept' => 'Business - SLI', 'pos' => 'PUPUK STAFF - SLI', 'email' => 'fithaayuningtyas@saranalogistikindonesia.com', 'name' => 'FITHA AYUNINGTYAS', 'user' => 'fithaayuningtyas', 'role' => 'Employee'],
            ['id' => '401008', 'dept' => 'Business - SLI', 'pos' => 'SPV MATERIAL - SLI', 'email' => 'ireneakhsa@saranalogistikindonesia.com', 'name' => 'IRENE AKHSA KURNIAWAN', 'user' => 'ireneakhsa', 'role' => 'Verifier'],
            ['id' => '401018', 'dept' => 'Business - SLI', 'pos' => 'SEMEN & PUPUK SPV - SLI', 'email' => 'azrulfaizal@saranalogistikindonesia.com', 'name' => 'MOH. AZRUL FAIZAL', 'user' => 'azrulfaizal', 'role' => 'Verifier'],
            ['id' => '401020', 'dept' => 'Business - SLI', 'pos' => 'LOGISTIK DARAT STAFF - SLI', 'email' => 'nuraini@saranalogistikindonesia.com', 'name' => 'NUR\'AINI OCTAVIA PRAYITNO', 'user' => 'nuraini', 'role' => 'Employee'],
            ['id' => '401002', 'dept' => 'Business - SLI', 'pos' => 'GENERAL MANAGER BISNIS - SLI', 'email' => 'odysseus@saranalogistikindonesia.com', 'name' => 'ODYSSEUS SANTOSO', 'user' => 'odysseus', 'role' => 'Verifier'],
            ['id' => '401043', 'dept' => 'Business - SLI', 'pos' => 'PROCUREMENT MANAGER - SLI', 'email' => 'rahendra.w@saranalogistikindonesia.com', 'name' => 'RAHENDRA WARDHANA', 'user' => 'rahendra.w', 'role' => 'Verifier'],
            ['id' => '401033', 'dept' => 'Business - SLI', 'pos' => 'CONCRETE & MATERIAL STAFF - SLI', 'email' => 'rina.ds@saranalogistikindonesia.com', 'name' => 'RINA DEWI SETYOWATI', 'user' => 'rina.ds', 'role' => 'Employee'],
            ['id' => '401014', 'dept' => 'Business - SLI', 'pos' => 'OPERATIONAL LOGISTIK STAFF - SLI', 'email' => 'suriyanto@saranalogistikindonesia.com', 'name' => 'SURIYANTO', 'user' => 'suriyanto', 'role' => 'Employee'],
            ['id' => '401036', 'dept' => 'Business - SLI', 'pos' => 'STAFF TEKNIS - SLI', 'email' => 'wendra.lm@saranalogistikindonesia.com', 'name' => 'WENDRA LAMBANG MAULANA', 'user' => 'wendra.lm', 'role' => 'Employee'],
            ['id' => '401009', 'dept' => 'Business - SLI', 'pos' => 'LOGISTIK MANAGER - SLI', 'email' => 'yanuarprasetyo@saranalogistikindonesia.com', 'name' => 'YANUAR PRASETYO', 'user' => 'yanuarprasetyo', 'role' => 'Verifier'],
            ['id' => '401041', 'dept' => 'Business - SLI', 'pos' => 'STAFF INSURANCE - SLI', 'email' => 'zoraya.cs@saranalogistikindonesia.com', 'name' => 'ZORAYA CAESARICA SAEBO', 'user' => 'zoraya.cs', 'role' => 'Employee'],

            // Direksi - SLI Group
            ['id' => '101001', 'dept' => 'Direksi - SLI', 'pos' => 'DIREKTUR UTAMA - SLI', 'email' => 'antonidavid@saranalogistikindonesia.com', 'name' => 'ANTONI DAVID', 'user' => 'antonidavid', 'role' => 'Verifier'],
            ['id' => '101003', 'dept' => 'Direksi - SLI', 'pos' => 'DIREKTUR - SLI', 'email' => 'lieyin@saranalogistikindonesia.com', 'name' => 'ENDANG HARTANTI', 'user' => 'lieyin', 'role' => 'Verifier'],
            ['id' => '101002', 'dept' => 'Direksi - SLI', 'pos' => 'KOMISARIS - SLI', 'email' => 'wiwienindarto@saranalogistikindonesia.com', 'name' => 'WIWIEN INDARTO', 'user' => 'wiwienindarto', 'role' => 'Verifier'],

            // Finance Accounting - SLI Group
            ['id' => '301023', 'dept' => 'Finance Accounting - SLI', 'pos' => 'SPV AP & TAX - SLI', 'email' => 'asaandriani@saranalogistikindonesia.com', 'name' => 'ASA ANDRIANI', 'user' => 'asaandriani', 'role' => 'Verifier'],
            ['id' => '301005', 'dept' => 'Finance Accounting - SLI', 'pos' => 'SPV CASHIER - SLI', 'email' => 'binarcahya@saranalogistikindonesia.com', 'name' => 'BINAR CAHYA NINGRUM', 'user' => 'binarcahya', 'role' => 'Verifier'],
            ['id' => '301028', 'dept' => 'Finance Accounting - SLI', 'pos' => 'SEKRETARIS DIREKTUR - SLI', 'email' => 'charina.ga@saranalogistikindonesia.com', 'name' => 'CHARINA GIOVANI ANGGASTA', 'user' => 'charina.ga', 'role' => 'Employee'],
            ['id' => '301036', 'dept' => 'Finance Accounting - SLI', 'pos' => 'ADMIN TAX - SLI', 'email' => 'denik.na@saranalogistikindonesia.com', 'name' => 'DENIK NUR ALFIONITA', 'user' => 'denik.na', 'role' => 'Employee'],
            ['id' => '301033', 'dept' => 'Finance Accounting - SLI', 'pos' => 'ACCOUNT RECEIVABLE STAFF - SLI', 'email' => 'dila.fj@saranalogistikindonesia.com', 'name' => 'DILA LAILATUL FAJRIAH', 'user' => 'dila.fj', 'role' => 'Employee'],
            ['id' => '301007', 'dept' => 'Finance Accounting - SLI', 'pos' => 'ACCOUNT RECEIVABLE SPV - SLI', 'email' => 'hettypuspita@saranalogistikindonesia.com', 'name' => 'HETTY PUSPITA YULIANI', 'user' => 'hettypuspita', 'role' => 'Verifier'],
            ['id' => '902026', 'dept' => 'Finance Accounting - SLI', 'pos' => 'FAT Staff - SLI', 'email' => 'ira.rm@saranalogistikindonesia.com', 'name' => 'IRA RESZITA MUANDARI', 'user' => 'ira.rm', 'role' => 'Employee'],
            ['id' => '301017', 'dept' => 'Finance Accounting - SLI', 'pos' => 'FAT MANAGER - SLI', 'email' => 'nicole.cv@saranalogistikindonesia.com', 'name' => 'NICOLE CHRISTIA VERENA', 'user' => 'nicole.cv', 'role' => 'Verifier'],
            ['id' => '301004', 'dept' => 'Finance Accounting - SLI', 'pos' => 'SPV AUDIT & MIS - SLI', 'email' => 'nuronkarimatun@saranalogistikindonesia.com', 'name' => 'NURON KARIMATUN NITSAK', 'user' => 'nuronkarimatun', 'role' => 'Verifier'],
            ['id' => '301026', 'dept' => 'Finance Accounting - SLI', 'pos' => 'ACCOUNT PAYABLE STAFF - SLI', 'email' => 'riska@saranalogistikindonesia.com', 'name' => 'RISKA', 'user' => 'riska', 'role' => 'Employee'],
            ['id' => '301003', 'dept' => 'Finance Accounting - SLI', 'pos' => 'GENERAL MANAGER FAT - SLI', 'email' => 'sherly@saranalogistikindonesia.com', 'name' => 'SIAN LIE', 'user' => 'sianlie', 'role' => 'Verifier'],
            ['id' => '301027', 'dept' => 'Finance Accounting - SLI', 'pos' => 'KASIR STAFF - SLI', 'email' => 'trifena@saranalogistikindonesia.com', 'name' => 'TRIFENA MARGARETHA FIRMANSYAH', 'user' => 'trifena', 'role' => 'Employee'],

            // Human Capital - SLI Group
            ['id' => '301031', 'dept' => 'Human Capital - SLI', 'pos' => 'HR MANAGER - SLI', 'email' => 'imelda.i@saranalogistikindonesia.com', 'name' => 'IMELDA INGKIRIWANG', 'user' => 'imelda.i', 'role' => 'Verifier'],
            ['id' => '201011', 'dept' => 'Human Capital - SLI', 'pos' => 'IT SUPPORT - SLI', 'email' => 'inas.nz@saranalogistikindonesia.com', 'name' => 'INAS NAJAH ZHAHIRAH', 'user' => 'inas.nz', 'role' => 'Administrator'],
            ['id' => '201012', 'dept' => 'Human Capital - SLI', 'pos' => 'GA STAFF - SLI', 'email' => 'khoirul.a@saranalogistikindonesia.com', 'name' => 'MOHAMMAD KHOIRUL AZMAN', 'user' => 'khoirul.a', 'role' => 'Employee'],
            ['id' => '201006', 'dept' => 'Human Capital - SLI', 'pos' => 'HUMAN CAPITAL STAFF - SLI', 'email' => 'rani.ap@saranalogistikindonesia.com', 'name' => 'RANI ANDRI PERMATASARI', 'user' => 'rani.ap', 'role' => 'Verifier'],
            ['id' => '201004-1', 'dept' => 'Human Capital - SLI', 'pos' => 'OFFICE BOY & KURIR - SLI', 'email' => 'wahyuertanto@saranalogistikindonesia.com', 'name' => 'WAHYU ERTANTO', 'user' => 'wahyuertanto', 'role' => 'Employee'],

            // Marketing - SLI Group
            ['id' => '601007', 'dept' => 'Marketing - SLI', 'pos' => 'MARKETING AREA MERAUKE - SLI', 'email' => 'ahmadyafis@saranalogistikindonesia.com', 'name' => 'AHMAD YAFIS', 'user' => 'ahmadyafis', 'role' => 'Employee'],
            ['id' => '501015', 'dept' => 'Marketing - SLI', 'pos' => 'PROJECT LEADER STAFF - SLI', 'email' => 'arie.f@saranalogistikindonesia.com', 'name' => 'ARIE FAUZI KURNIAWAN', 'user' => 'arie.f', 'role' => 'Employee'],
            ['id' => '701004', 'dept' => 'Marketing - SLI', 'pos' => 'STAFF MARKETING AREA TIMIKA - SLI', 'email' => 'edimirzal@saranalogistikindonesia.com', 'name' => 'EDI MIRZAL', 'user' => 'edimirzal', 'role' => 'Employee'],
            ['id' => '501019', 'dept' => 'Marketing - SLI', 'pos' => 'MARKETING RETAIL MANAGER - SLI', 'email' => 'indra.mh@saranalogistikindonesia.com', 'name' => 'INDRA MANSYAH HUTAPEA', 'user' => 'indra.mh', 'role' => 'Verifier'],
            ['id' => '501011', 'dept' => 'Marketing - SLI', 'pos' => 'SUPERVISOR SALES - SLI', 'email' => 'm.nasrulsalahudin@saranalogistikindonesia.com', 'name' => 'M. NASRUL SALAHUDIN', 'user' => 'nasrul', 'role' => 'Verifier'],
            ['id' => '501004', 'dept' => 'Marketing - SLI', 'pos' => 'MARKETING SECRETARY - SLI', 'email' => 'magdalenadwi@saranalogistikindonesia.com', 'name' => 'MAGDALENA DWI SETIARINI', 'user' => 'magdalenadwi', 'role' => 'Employee'],
            ['id' => '601001', 'dept' => 'Marketing - SLI', 'pos' => 'MARKETING REPRESENTATIF - SLI', 'email' => 'irwan@saranalogistikindonesia.com', 'name' => 'MUH. IRWAN', 'user' => 'irwan', 'role' => 'Employee'],
            ['id' => '301006', 'dept' => 'Marketing - SLI', 'pos' => 'RETENSI & INVOICE SPV - SLI', 'email' => 'muzayyinah@saranalogistikindonesia.com', 'name' => 'MUZAYYINAH', 'user' => 'muzayyinah', 'role' => 'Verifier'],
            ['id' => '501005', 'dept' => 'Marketing - SLI', 'pos' => 'ADMIN MARKETING SPV - SLI', 'email' => 'rosianidharma@saranalogistikindonesia.com', 'name' => 'ROSIANI DHARMA RINI', 'user' => 'rosianidharma', 'role' => 'Verifier'],
            ['id' => '601003', 'dept' => 'Marketing - SLI', 'pos' => 'ADMIN MARKETING MERAUKE STAFF - SLI', 'email' => 'sitirohani@saranalogistikindonesia.com', 'name' => 'SITI ROHANI', 'user' => 'sitirohani', 'role' => 'Employee'],
            ['id' => '501014', 'dept' => 'Marketing - SLI', 'pos' => 'MARKETING GENERAL MANAGER - SLI', 'email' => 'wahyufirmansyah@saranalogistikindonesia.com', 'name' => 'WAHYU FIRMANSYAH', 'user' => 'wahyufirmansyah', 'role' => 'Verifier'],
            ['id' => '501018', 'dept' => 'Marketing - SLI', 'pos' => 'MARKETING PROJECT MANAGER - SLI', 'email' => 'yosia.dd@saranalogistikindonesia.com', 'name' => 'YOSIA DEVVLENVAL DARMADJI', 'user' => 'yosia.dd', 'role' => 'Verifier'],

            // Merauke - SLI Group
            ['id' => '601008', 'dept' => 'Merauke - SLI', 'pos' => 'STAFF ADMIN MARKETING PUPUK AREA MERAUKE - SLI', 'email' => 'rohmadi.angga.a@saranalogistikindonesia.com', 'name' => 'ROHMADI ANGGA ARFIANTO', 'user' => 'rohmadi.angga.a', 'role' => 'Employee'],
        ];

        foreach ($employeesData as $emp) {
            $plainPassword = $buildPassword($emp['name'], $emp['id']);
            $department = $depModels[$emp['dept']] ?? null;
            $divisionId = $department?->division_id;

            $user = User::create([
                'name' => $emp['name'],
                'employee_id' => $emp['id'],
                'username' => $emp['user'],
                'email' => $emp['email'],
                'password' => $plainPassword, // Plain text unhashed
                'division_id' => $divisionId,
                'department_id' => $department?->id,
                'position_id' => $posModels[$emp['pos']]->id ?? null,
                'phone' => '08' . rand(110000000, 199999999),
                'is_active' => true,
                'has_hc_access' => in_array($emp['user'], ['rani.ap', 'imelda.i'], true),
                'has_policy_access' => in_array($emp['user'], ['antonidavid', 'lieyin', 'wiwienindarto', 'imelda.i'], true),
            ]);

            $user->assignRole($emp['role']);
        }

        // Configure default Approval Level 2 & Level 3 hierarchy (BOD routing for GM, Nuron, Charina, Imelda)
        $bodEndang = User::where('username', 'lieyin')->first();
        $imelda = User::where('username', 'imelda.i')->first();
        $gmBisnis = User::where('username', 'odysseus')->first();
        $gmFat = User::where('username', 'sianlie')->first();
        $gmMarketing = User::where('username', 'wahyufirmansyah')->first();

        $bodUsernames = ['antonidavid', 'lieyin', 'wiwienindarto'];
        $bodRoutedUsers = ['nuronkarimatun', 'charina.ga', 'imelda.i'];

        foreach (User::with(['position', 'division'])->get() as $seededUser) {
            $posName = strtolower((string) ($seededUser->position?->name ?? ''));
            $divName = strtolower((string) ($seededUser->division?->name ?? ''));
            $uname = strtolower((string) ($seededUser->username ?? ''));
            $empId = strtoupper((string) ($seededUser->employee_id ?? ''));

            $level2Id = null;
            $skipLevel2 = false;
            $level3Id = $imelda?->id;
            $skipLevel3 = $imelda === null;

            if (in_array($uname, ['superadmin', 'admin'], true) || in_array($empId, ['ADM-000', 'ADM-001'], true)) {
                $level2Id = null;
                $skipLevel2 = true;
                $level3Id = null;
                $skipLevel3 = true;
            } elseif (
                in_array($uname, $bodUsernames, true)
                || str_contains($divName, 'direksi')
                || (int) ($seededUser->position?->level ?? 0) >= 7
            ) {
                $level2Id = null;
                $skipLevel2 = true;
                $level3Id = $imelda?->id;
                $skipLevel3 = $imelda === null;
            } elseif ($uname === 'imelda.i' || $empId === '301031') {
                $level2Id = $bodEndang?->id;
                $skipLevel2 = $bodEndang === null;
                $level3Id = null;
                $skipLevel3 = true;
            } elseif (
                str_contains($posName, 'general manager')
                || in_array($uname, $bodRoutedUsers, true)
                || in_array($empId, ['301004', '301028'], true)
            ) {
                $level2Id = $bodEndang?->id;
                $skipLevel2 = $bodEndang === null;
                $level3Id = $imelda?->id;
                $skipLevel3 = $imelda === null;
            } elseif (str_contains($divName, 'keuangan') || str_contains($divName, 'fat')) {
                $level2Id = $gmFat?->id ?? $gmBisnis?->id;
                $skipLevel2 = $level2Id === null;
            } elseif (str_contains($divName, 'pemasaran') || str_contains($divName, 'komersial')) {
                $level2Id = $gmMarketing?->id ?? $gmBisnis?->id;
                $skipLevel2 = $level2Id === null;
            } elseif (str_contains($divName, 'human capital')) {
                $level2Id = null;
                $skipLevel2 = true;
                $level3Id = $imelda?->id;
                $skipLevel3 = $imelda === null;
            } else {
                $level2Id = $gmBisnis?->id;
                $skipLevel2 = $level2Id === null;
            }

            $seededUser->forceFill([
                'approver_level2_id' => $level2Id,
                'skip_level2_approval' => $skipLevel2,
                'approver_level3_id' => $level3Id,
                'skip_level3_approval' => $skipLevel3,
            ])->saveQuietly();
        }

        // 7. System Settings
        SystemSetting::set('company_name', 'PT Sarana Logistik Indonesia (SLI)', 'Nama resmi entitas perusahaan');
        SystemSetting::set('company_tagline', 'Integrated Supply Chain & Nationwide Logistics Solutions', 'Tagline perusahaan');
        SystemSetting::set('company_address', 'Gedung Logistik Center Lt. 4, Kawasan Industri Maritim, Jakarta Utara 14350', 'Alamat kantor pusat');
        SystemSetting::set('auto_gm_lookup', 'division', 'Metode penentuan GM: division / department_parent');

        $pdfService = app(\App\Services\PdfService::class);

        // 8. Seed Dynamic Forms
        // FORM 1: Form Permintaan Barang (FPB)
        $formFpb = FormType::create([
            'code' => 'FPB',
            'form_identifier' => 'FORM-BARANG-OPS-001',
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
            'type' => 'text',
            'placeholder' => 'Contoh: Gudang Maritim Tj. Priok / Hub Cakung / Kantor Pusat Surabaya',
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
            'scope_division' => true,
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
                ['name' => 'estimasi_harga', 'label' => 'Estimasi Harga (Opsional)', 'type' => 'currency'],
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

        // Workflow FPB
        $wfFpb = ApprovalWorkflow::create([
            'form_type_id' => $formFpb->id,
            'name' => 'Workflow Permintaan Barang SLI',
            'description' => 'Tahapan: GM Divisi Terkait -> HCM Final Approval',
            'is_active' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpb->id,
            'step_order' => 1,
            'step_name' => 'Persetujuan General Manager Divisi',
            'approver_type' => 'gm_division',
            'is_mandatory' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpb->id,
            'step_order' => 2,
            'step_name' => 'Final Approval Human Capital Manager',
            'approver_type' => 'hcm_final',
            'is_mandatory' => true,
        ]);

        PdfTemplate::create([
            'form_type_id' => $formFpb->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 12,
            'margin_right' => 12,
            'footer_text' => 'Dokumen ini sah dan diterbitkan secara digital oleh Sistem DMS PT Sarana Logistik Indonesia.',
            'show_company_header' => false,
            'show_approval_signatures' => false,
            'show_qr_code' => true,
            'custom_html' => $pdfService->getDefaultCustomHtmlForFpb(),
            'custom_css' => $pdfService->getUnifiedHcCss(),
            'is_active' => true,
        ]);

        // FORM 2: Form Perjalanan Dinas (FPD)
        $formFpd = FormType::create([
            'code' => 'FPD',
            'form_identifier' => 'FORM-DINAS-OPS-002',
            'name' => 'Form Perjalanan Dinas',
            'category' => 'Operasional & Bisnis',
            'description' => 'Surat perintah dan pengajuan biaya dinas luar kota, kunjungan depo, dan inspeksi armada.',
            'document_number_prefix' => 'SLI/FPD',
            'version' => 1,
            'is_active' => true,
            'created_by' => $superadmin->id,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Kota / Lokasi Tujuan Dinas',
            'name' => 'kota_tujuan',
            'type' => 'text',
            'placeholder' => 'Contoh: Surabaya, Semarang, Merauke, Timika...',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 1,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Moda Transportasi Utama',
            'name' => 'moda_transportasi',
            'type' => 'select',
            'options' => [
                ['label' => 'Pesawat Terbang (Komersial)', 'value' => 'pesawat'],
                ['label' => 'Kereta Api Eksekutif', 'value' => 'kereta'],
                ['label' => 'Mobil Operasional Perusahaan', 'value' => 'mobil_dinas'],
                ['label' => 'Kapal Laut / Ferry', 'value' => 'kapal'],
                ['label' => 'Lain-lain (Sebutkan)', 'value' => 'lainnya'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 2,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Sebutkan Moda Transportasi Lain-lain',
            'name' => 'moda_transportasi_lainnya',
            'type' => 'text',
            'placeholder' => 'Contoh: Travel, Bus Antar Kota, Kendaraan Pribadi, Ojek Online...',
            'is_required' => false,
            'column_width' => 'col-span-12',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 3,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Tanggal Keberangkatan',
            'name' => 'tanggal_berangkat',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 4,
        ]);

        FormField::create([
            'form_type_id' => $formFpd->id,
            'label' => 'Tanggal Kembali / Kepulangan',
            'name' => 'tanggal_kembali',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Detail Perjalanan',
            'order_index' => 5,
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
            'order_index' => 6,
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
            'order_index' => 7,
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
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 12,
            'margin_right' => 12,
            'footer_text' => 'Dokumen tugas resmi diterbitkan oleh PT Sarana Logistik Indonesia.',
            'show_company_header' => false,
            'show_approval_signatures' => false,
            'show_qr_code' => true,
            'custom_html' => $pdfService->getDefaultCustomHtmlForFpd(),
            'custom_css' => $pdfService->getUnifiedHcCss(),
            'is_active' => true,
        ]);

        // FORM 3: Form Pengajuan Cuti (FPC)
        $formFpc = FormType::create([
            'code' => 'FPC',
            'name' => 'Form Pengajuan Cuti',
            'category' => 'Human Capital',
            'description' => 'Permohonan cuti tahunan, cuti melahirkan, cuti sakit, atau keperluan khusus pegawai.',
            'document_number_prefix' => 'SLI/FPC',
            'version' => 1,
            'is_active' => true,
            'created_by' => $superadmin->id,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Jenis Cuti yang Diajukan',
            'name' => 'jenis_cuti',
            'type' => 'radio',
            'options' => [
                ['label' => 'Cuti Tahunan (Hak Regular)', 'value' => 'tahunan'],
                ['label' => 'Cuti Sakit (Wajib Surat Dokter)', 'value' => 'sakit'],
                ['label' => 'Cuti Khusus (Menikah/Duka/Keluarga)', 'value' => 'khusus'],
                ['label' => 'Cuti Melahirkan / Bersalin', 'value' => 'melahirkan'],
            ],
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Informasi Cuti',
            'order_index' => 1,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Tanggal Mulai Cuti',
            'name' => 'tanggal_mulai',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 2,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Tanggal Selesai Cuti',
            'name' => 'tanggal_selesai',
            'type' => 'date',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 3,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Total Hari Cuti (Terhitung Otomatis)',
            'name' => 'jumlah_hari',
            'type' => 'number',
            'placeholder' => 'Terhitung otomatis dari rentang tanggal cuti',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 4,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Sisa Cuti Pada Tahun Berjalan (Terhitung Otomatis)',
            'name' => 'sisa_cuti',
            'type' => 'number',
            'placeholder' => 'Terhitung otomatis dari jatah 12 hari tahun berjalan',
            'is_required' => false,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 5,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'No. Telepon / WhatsApp yang Bisa Dihubungi Selama Cuti',
            'name' => 'no_telepon',
            'type' => 'text',
            'placeholder' => 'Contoh: 08123456789 (Nomor aktif)',
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 6,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Pegawai Pengganti Sementara (Wajib - Approval Serah Terima Tugas)',
            'name' => 'pegawai_pengganti',
            'type' => 'employee_selector',
            'placeholder' => 'Pilih rekan divisi untuk serah terima tugas & approval...',
            'scope_division' => true,
            'is_required' => true,
            'column_width' => 'col-span-6',
            'section_name' => 'Informasi Cuti',
            'order_index' => 7,
        ]);

        FormField::create([
            'form_type_id' => $formFpc->id,
            'label' => 'Alasan dan Kontak Darurat Selama Cuti',
            'name' => 'alasan_cuti',
            'type' => 'textarea',
            'placeholder' => 'Cantumkan nomor telepon/WhatsApp aktif yang dapat dihubungi jika ada situasi darurat...',
            'is_required' => true,
            'column_width' => 'col-span-12',
            'section_name' => 'Informasi Cuti',
            'order_index' => 8,
        ]);

        $wfFpc = ApprovalWorkflow::create([
            'form_type_id' => $formFpc->id,
            'name' => 'Workflow Cuti Pegawai SLI',
            'description' => 'Tahapan: Pegawai Pengganti (Handover) -> GM Divisi -> HCM Final Approval',
            'is_active' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpc->id,
            'step_order' => 1,
            'step_name' => 'Persetujuan Serah Terima Tugas (Pegawai Pengganti)',
            'approver_type' => 'replacement_employee',
            'is_mandatory' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpc->id,
            'step_order' => 2,
            'step_name' => 'Persetujuan General Manager Divisi',
            'approver_type' => 'gm_division',
            'is_mandatory' => true,
        ]);

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $wfFpc->id,
            'step_order' => 3,
            'step_name' => 'Final Approval Human Capital Manager',
            'approver_type' => 'hcm_final',
            'is_mandatory' => true,
        ]);

        PdfTemplate::create([
            'form_type_id' => $formFpc->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 12,
            'margin_right' => 12,
            'footer_text' => 'PT Sarana Logistik Indonesia - Formulir Permohonan Cuti Karyawan',
            'show_company_header' => false,
            'show_approval_signatures' => false,
            'show_qr_code' => false,
            'custom_html' => $pdfService->getDefaultCustomHtmlForFpc(),
            'custom_css' => $pdfService->getDefaultCustomCssForFpc(),
            'is_active' => true,
        ]);

        // Seed 6 Additional HC Forms & Harmonize HC Header/Signatures
        $this->call(HcFormsCatalogSeeder::class);

        // Audit Trail System Init
        AuditLog::log(
            action: 'SYSTEM_INITIALIZATION',
            notes: 'Inisialisasi sistem SLI DMS, master data 58 pegawai resmi, akun administrator, dan formulir dinamis berhasil dilakukan.'
        );
    }
}
