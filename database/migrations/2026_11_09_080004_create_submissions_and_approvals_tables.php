<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_type_id')->constrained('form_types')->cascadeOnDelete();
            $table->unsignedInteger('form_version')->default(1);
            $table->string('document_number')->nullable()->unique();
            $table->string('title')->nullable();
            $table->string('status')->default('draft'); // draft, submitted, waiting_approval, in_review, rejected, approved, completed, void
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            
            // Workflow progress
            $table->unsignedSmallInteger('current_step_order')->default(1);
            $table->unsignedSmallInteger('total_steps')->default(0);
            $table->unsignedSmallInteger('approved_steps_count')->default(0); // Critical: If >= 1, STRICTLY locked from deletion

            // Submitter Identity Snapshot
            $table->string('submitter_name');
            $table->string('submitter_employee_id');
            $table->string('submitter_division_name')->nullable();
            $table->unsignedBigInteger('submitter_division_id')->nullable();
            $table->string('submitter_department_name')->nullable();
            $table->unsignedBigInteger('submitter_department_id')->nullable();
            $table->string('submitter_position_name')->nullable();
            $table->unsignedBigInteger('submitter_position_id')->nullable();
            $table->string('submitter_email')->nullable();

            $table->timestamps();
        });

        Schema::create('form_submission_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->foreignId('form_field_id')->nullable()->constrained('form_fields')->nullOnDelete();
            $table->string('field_name');
            $table->string('field_label');
            $table->longText('value')->nullable();
            $table->timestamps();
            
            $table->index(['form_submission_id', 'field_name']);
        });

        Schema::create('form_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->foreignId('form_field_id')->nullable()->constrained('form_fields')->nullOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_type')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('form_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->unsignedSmallInteger('step_order')->default(1);
            $table->string('step_name');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // Verifier Snapshot at time of generation/approval
            $table->string('verifier_name');
            $table->string('verifier_employee_id');
            $table->string('verifier_position')->nullable();
            $table->string('verifier_division')->nullable();

            $table->string('status')->default('pending'); // pending, in_review, approved, rejected, skipped
            $table->dateTime('received_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();

            $table->index(['form_submission_id', 'step_order']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('approval_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->foreignId('form_approval_id')->nullable()->constrained('form_approvals')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action'); // SUBMIT, APPROVE, REJECT, REASSIGN, VOID
            $table->unsignedSmallInteger('step_order')->default(1);
            $table->string('step_name');
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->text('comments')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address')->nullable();
            $table->dateTime('action_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_histories');
        Schema::dropIfExists('form_approvals');
        Schema::dropIfExists('form_attachments');
        Schema::dropIfExists('form_submission_values');
        Schema::dropIfExists('form_submissions');
    }
};
