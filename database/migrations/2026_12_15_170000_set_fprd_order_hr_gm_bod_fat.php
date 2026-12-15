<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Set FPRD workflow steps to:
     * 1. HR (Human Capital Manager)
     * 2. GM Divisi (skipped automatically if applicant is GM)
     * 3. BOD / Direksi (optional, selected on form)
     * 4. FAT / Finance Manager (Final Approval)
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
                    'description' => 'Tahapan: HR (HC Manager) -> (GM Divisi untuk non-GM) -> Opsional BOD -> FAT (Finance Manager)',
                    'updated_at' => now(),
                ]);

            $desiredOrder = [
                'hcm_final' => ['order' => 1, 'name' => 'Persetujuan Human Capital Manager'],
                'gm_division' => ['order' => 2, 'name' => 'Persetujuan General Manager Divisi'],
                'bod_fprd_conditional' => ['order' => 3, 'name' => 'Persetujuan BOD (Direksi)'],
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
                'bod_fprd_conditional' => ['order' => 2, 'name' => 'Persetujuan BOD (Direksi)'],
                'hcm_final' => ['order' => 3, 'name' => 'Persetujuan Human Capital Manager'],
                'finance_manager' => ['order' => 4, 'name' => 'Final Approval Finance Manager'],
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
