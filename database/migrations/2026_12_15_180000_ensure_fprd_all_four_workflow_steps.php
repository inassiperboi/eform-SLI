<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ensure FPRD workflow exists and contains all 4 exact steps in order:
     * 1. HR (hcm_final) -> 2. GM (gm_division) -> 3. BOD (bod_fprd_conditional) -> 4. FAT (finance_manager)
     */
    public function up(): void
    {
        $fprdId = DB::table('form_types')->where('code', 'FPRD')->value('id');
        if (!$fprdId) {
            return;
        }

        $workflowId = DB::table('approval_workflows')
            ->where('form_type_id', $fprdId)
            ->value('id');

        if (!$workflowId) {
            $workflowId = DB::table('approval_workflows')->insertGetId([
                'form_type_id' => $fprdId,
                'name' => 'Workflow Form Pengajuan dan Realisasi Dana',
                'description' => 'Tahapan: HR (HC Manager) -> (GM Divisi untuk non-GM) -> Opsional BOD -> FAT (Finance Manager)',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('approval_workflows')
                ->where('id', $workflowId)
                ->update([
                    'description' => 'Tahapan: HR (HC Manager) -> (GM Divisi untuk non-GM) -> Opsional BOD -> FAT (Finance Manager)',
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
        }

        $desiredSteps = [
            [
                'approver_type' => 'hcm_final',
                'step_order' => 1,
                'step_name' => 'Persetujuan Human Capital Manager',
                'is_mandatory' => true,
            ],
            [
                'approver_type' => 'gm_division',
                'step_order' => 2,
                'step_name' => 'Persetujuan General Manager Divisi',
                'is_mandatory' => true,
            ],
            [
                'approver_type' => 'bod_fprd_conditional',
                'step_order' => 3,
                'step_name' => 'Persetujuan BOD (Direksi)',
                'is_mandatory' => false,
            ],
            [
                'approver_type' => 'finance_manager',
                'step_order' => 4,
                'step_name' => 'Final Approval Finance Manager',
                'is_mandatory' => true,
            ],
        ];

        foreach ($desiredSteps as $step) {
            $existing = DB::table('approval_workflow_steps')
                ->where('approval_workflow_id', $workflowId)
                ->where('approver_type', $step['approver_type'])
                ->first();

            if ($existing) {
                DB::table('approval_workflow_steps')
                    ->where('id', $existing->id)
                    ->update([
                        'step_order' => $step['step_order'],
                        'step_name' => $step['step_name'],
                        'is_mandatory' => $step['is_mandatory'],
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('approval_workflow_steps')->insert([
                    'approval_workflow_id' => $workflowId,
                    'step_order' => $step['step_order'],
                    'step_name' => $step['step_name'],
                    'approver_type' => $step['approver_type'],
                    'is_mandatory' => $step['is_mandatory'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Keep workflow integrity intact on rollback
    }
};
