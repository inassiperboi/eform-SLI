<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Swap FPRD workflow order so Human Capital (HR) Manager approves before Finance Manager.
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
                    'description' => 'Tahapan: GM/Atasan -> HC Manager -> Finance Manager -> Kondisional BOD (Non-Project / Realisasi melebihi Pengajuan)',
                    'updated_at' => now(),
                ]);

            $hcmStep = DB::table('approval_workflow_steps')
                ->where('approval_workflow_id', $workflowId)
                ->where('approver_type', 'hcm_final')
                ->first();

            $financeStep = DB::table('approval_workflow_steps')
                ->where('approval_workflow_id', $workflowId)
                ->where('approver_type', 'finance_manager')
                ->first();

            if ($hcmStep && $financeStep && (int) $financeStep->step_order < (int) $hcmStep->step_order) {
                $earlierOrder = (int) $financeStep->step_order;
                $laterOrder = (int) $hcmStep->step_order;

                DB::table('approval_workflow_steps')
                    ->where('id', $hcmStep->id)
                    ->update([
                        'step_order' => $earlierOrder,
                        'step_name' => 'Persetujuan Human Capital Manager',
                        'updated_at' => now(),
                    ]);

                DB::table('approval_workflow_steps')
                    ->where('id', $financeStep->id)
                    ->update([
                        'step_order' => $laterOrder,
                        'step_name' => 'Final Approval Finance Manager',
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
            $hcmStep = DB::table('approval_workflow_steps')
                ->where('approval_workflow_id', $workflowId)
                ->where('approver_type', 'hcm_final')
                ->first();

            $financeStep = DB::table('approval_workflow_steps')
                ->where('approval_workflow_id', $workflowId)
                ->where('approver_type', 'finance_manager')
                ->first();

            if ($hcmStep && $financeStep && (int) $hcmStep->step_order < (int) $financeStep->step_order) {
                $earlierOrder = (int) $hcmStep->step_order;
                $laterOrder = (int) $financeStep->step_order;

                DB::table('approval_workflow_steps')
                    ->where('id', $financeStep->id)
                    ->update([
                        'step_order' => $earlierOrder,
                        'step_name' => 'Persetujuan Finance Manager',
                        'updated_at' => now(),
                    ]);

                DB::table('approval_workflow_steps')
                    ->where('id', $hcmStep->id)
                    ->update([
                        'step_order' => $laterOrder,
                        'step_name' => 'Final Approval Human Capital Manager',
                        'updated_at' => now(),
                    ]);
            }
        }
    }
};
