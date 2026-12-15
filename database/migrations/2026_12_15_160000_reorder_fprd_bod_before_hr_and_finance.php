<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Reorder FPRD workflow steps:
     * 1. GM Divisi (for non-GM applicants)
     * 2. BOD / Direksi (optional, ONLY for GM applicants)
     * 3. Human Capital (HR) Manager
     * 4. Finance Manager (Final Approval)
     */
    public function up(): void
    {
        $fprdId = DB::table('form_types')->where('code', 'FPRD')->value('id');
        if (!$fprdId) {
            return;
        }

        $workflowIds = DB::table('approval_workflows')
            ->where('form_type_id', $fprdId)
            ->pluck('id');

        foreach ($workflowIds as $workflowId) {
            DB::table('approval_workflows')
                ->where('id', $workflowId)
                ->update([
                    'description' => 'Tahapan: (Non-GM: GM Divisi | GM: Opsional BOD) -> HC Manager -> Finance Manager',
                    'updated_at' => now(),
                ]);

            $desiredOrder = [
                'gm_division' => ['order' => 1, 'name' => 'Persetujuan General Manager Divisi'],
                'bod_fprd_conditional' => ['order' => 2, 'name' => 'Persetujuan BOD (Direksi)'],
                'hcm_final' => ['order' => 3, 'name' => 'Persetujuan Human Capital Manager'],
                'finance_manager' => ['order' => 4, 'name' => 'Final Approval Finance Manager'],
            ];

            foreach ($desiredOrder as $type => $meta) {
                DB::table('approval_workflow_steps')
                    ->where('approval_workflow_id', $workflowId)
                    ->where('approver_type', $type)
                    ->update([
                        'step_order' => $meta['order'],
                        'step_name' => $meta['name'],
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        $fprdId = DB::table('form_types')->where('code', 'FPRD')->value('id');
        if (!$fprdId) {
            return;
        }

        $workflowIds = DB::table('approval_workflows')
            ->where('form_type_id', $fprdId)
            ->pluck('id');

        foreach ($workflowIds as $workflowId) {
            $previousOrder = [
                'gm_division' => ['order' => 1, 'name' => 'Persetujuan General Manager Divisi'],
                'hcm_final' => ['order' => 2, 'name' => 'Persetujuan Human Capital Manager'],
                'finance_manager' => ['order' => 3, 'name' => 'Final Approval Finance Manager'],
                'bod_fprd_conditional' => ['order' => 4, 'name' => 'Persetujuan BOD (Non Project / Realisasi > Pengajuan)'],
            ];

            foreach ($previousOrder as $type => $meta) {
                DB::table('approval_workflow_steps')
                    ->where('approval_workflow_id', $workflowId)
                    ->where('approver_type', $type)
                    ->update([
                        'step_order' => $meta['order'],
                        'step_name' => $meta['name'],
                        'updated_at' => now(),
                    ]);
            }
        }
    }
};
