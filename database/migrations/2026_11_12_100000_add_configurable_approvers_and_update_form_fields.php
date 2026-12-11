<?php

use App\Models\FormField;
use App\Models\FormType;
use App\Models\User;
use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add configurable optional Level 2 & Level 3 approver columns on users,
     * backfill existing employees (BOD routing for GM, Nuron, Charina, Imelda),
     * and update FPB drop-point & FBPD expense repeater definitions.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (!Schema::hasColumn('users', 'approver_level2_id')) {
                $table->foreignId('approver_level2_id')
                    ->nullable()
                    ->after('position_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('users', 'skip_level2_approval')) {
                $table->boolean('skip_level2_approval')
                    ->default(false)
                    ->after('approver_level2_id');
            }

            if (!Schema::hasColumn('users', 'approver_level3_id')) {
                $table->foreignId('approver_level3_id')
                    ->nullable()
                    ->after('skip_level2_approval')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('users', 'skip_level3_approval')) {
                $table->boolean('skip_level3_approval')
                    ->default(false)
                    ->after('approver_level3_id');
            }
        });

        $this->backfillUserApprovalHierarchy();
        $this->updateFormFieldDefinitions();
    }

    /**
     * Reverse the schema changes.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'approver_level2_id')) {
                $table->dropForeign(['approver_level2_id']);
            }
            if (Schema::hasColumn('users', 'approver_level3_id')) {
                $table->dropForeign(['approver_level3_id']);
            }

            $columnsToDrop = array_values(array_filter([
                Schema::hasColumn('users', 'approver_level2_id') ? 'approver_level2_id' : null,
                Schema::hasColumn('users', 'skip_level2_approval') ? 'skip_level2_approval' : null,
                Schema::hasColumn('users', 'approver_level3_id') ? 'approver_level3_id' : null,
                Schema::hasColumn('users', 'skip_level3_approval') ? 'skip_level3_approval' : null,
            ]));

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Populate initial Level 2 & Level 3 approvers for seeded employees in live DB.
     */
    protected function backfillUserApprovalHierarchy(): void
    {
        $bodEndang = User::where('username', 'lieyin')
            ->orWhere('employee_id', '101003')
            ->first();

        $imelda = User::where('username', 'imelda.i')
            ->orWhere('employee_id', '301031')
            ->first();

        $gmBisnis = User::where('username', 'odysseus')
            ->orWhere('employee_id', '401002')
            ->first();

        $gmFat = User::where('username', 'sianlie')
            ->orWhere('employee_id', '301003')
            ->first();

        $gmMarketing = User::where('username', 'wahyufirmansyah')
            ->orWhere('employee_id', '501014')
            ->first();

        $users = User::with(['position', 'division'])->get();
        if ($users->isEmpty()) {
            return;
        }

        $bodUsernames = ['antonidavid', 'lieyin', 'wiwienindarto'];
        $bodRoutedEmployees = ['nuronkarimatun', 'charina.ga', 'imelda.i'];

        foreach ($users as $user) {
            $posName = strtolower((string) ($user->position?->name ?? ''));
            $divName = strtolower((string) ($user->division?->name ?? ''));
            $username = strtolower((string) ($user->username ?? ''));
            $empId = strtoupper((string) ($user->employee_id ?? ''));

            $level2Id = null;
            $skipLevel2 = false;
            $level3Id = $imelda?->id;
            $skipLevel3 = $imelda === null;

            if (in_array($username, ['superadmin', 'admin'], true) || in_array($empId, ['ADM-000', 'ADM-001'], true)) {
                $level2Id = null;
                $skipLevel2 = true;
                $level3Id = null;
                $skipLevel3 = true;
            } elseif (
                in_array($username, $bodUsernames, true)
                || str_contains($divName, 'direksi')
                || (int) ($user->position?->level ?? 0) >= 7
            ) {
                $level2Id = null;
                $skipLevel2 = true;
                $level3Id = $imelda?->id;
                $skipLevel3 = $imelda === null;
            } elseif (
                $username === 'imelda.i'
                || $empId === '301031'
            ) {
                $level2Id = $bodEndang?->id;
                $skipLevel2 = $bodEndang === null;
                $level3Id = null;
                $skipLevel3 = true;
            } elseif (
                str_contains($posName, 'general manager')
                || in_array($username, $bodRoutedEmployees, true)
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

            $user->forceFill([
                'approver_level2_id' => $level2Id,
                'skip_level2_approval' => $skipLevel2,
                'approver_level3_id' => $level3Id,
                'skip_level3_approval' => $skipLevel3,
            ])->saveQuietly();
        }
    }

    /**
     * Update FPB drop-point text input and FBPD dynamic expense repeater + template in live DB.
     */
    protected function updateFormFieldDefinitions(): void
    {
        $fpb = FormType::where('code', 'FPB')->first();
        if ($fpb) {
            $dropPointField = FormField::where('form_type_id', $fpb->id)
                ->where('name', 'lokasi_penyerahan')
                ->first();

            if ($dropPointField) {
                $dropPointField->update([
                    'type' => 'text',
                    'options' => null,
                    'placeholder' => 'Contoh: Gudang Maritim Tj. Priok / Hub Cakung / Kantor Pusat Surabaya',
                ]);
            }
        }

        $fbpd = FormType::where('code', 'FBPD')->first();
        if ($fbpd) {
            $lainField = FormField::where('form_type_id', $fbpd->id)
                ->where('name', 'biaya_lain_lain')
                ->first();

            if ($lainField) {
                $lainField->update([
                    'label' => 'Biaya Tiket / Hotel / Lain-lain (Rp)',
                    'type' => 'table_repeater',
                    'column_width' => 'col-span-12',
                    'placeholder' => null,
                    'default_value' => null,
                    'repeater_columns' => [
                        ['name' => 'nama_biaya', 'label' => 'Nama Biaya (Tiket / Hotel / Lain-lain)', 'type' => 'text'],
                        ['name' => 'nominal', 'label' => 'Nominal (Rp)', 'type' => 'currency'],
                    ],
                    'help_text' => 'Klik "+ Tambah Baris Baru" untuk menambahkan rincian nama biaya dan nominalnya.',
                ]);
            }

            $totalDinasField = FormField::where('form_type_id', $fbpd->id)
                ->where('name', 'total_biaya_dinas')
                ->first();

            if ($totalDinasField) {
                $totalDinasField->update([
                    'column_width' => 'col-span-12',
                ]);
            }

            if ($fbpd->pdfTemplate) {
                $pdfService = app(PdfService::class);
                $fbpd->pdfTemplate->update([
                    'custom_html' => $pdfService->getDefaultCustomHtmlForFbpd(),
                    'custom_css' => $pdfService->getUnifiedHcCss(),
                ]);
            }
        }
    }
};
