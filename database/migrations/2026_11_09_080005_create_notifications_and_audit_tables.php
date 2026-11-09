<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sli_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('form_submission_id')->nullable()->constrained('form_submissions')->nullOnDelete();
            $table->string('title');
            $table->string('document_number')->nullable();
            $table->string('form_name')->nullable();
            $table->string('submitter_name')->nullable();
            $table->string('type'); // SUBMISSION_CREATED, APPROVAL_REQUESTED, STEP_APPROVED, DOCUMENT_APPROVED, DOCUMENT_REJECTED, DOCUMENT_VOIDED
            $table->string('status')->nullable();
            $table->text('message');
            $table->string('action_url')->nullable();
            $table->boolean('is_read')->default(false);
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
        });

        Schema::create('pdf_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_type_id')->unique()->constrained('form_types')->cascadeOnDelete();
            $table->string('paper_size')->default('A4');
            $table->string('orientation')->default('portrait'); // portrait, landscape
            $table->unsignedSmallInteger('margin_top')->default(15);
            $table->unsignedSmallInteger('margin_bottom')->default(15);
            $table->unsignedSmallInteger('margin_left')->default(15);
            $table->unsignedSmallInteger('margin_right')->default(15);
            $table->string('header_image_path')->nullable();
            $table->string('logo_image_path')->nullable();
            $table->string('footer_text')->nullable();
            $table->boolean('show_company_header')->default(true);
            $table->boolean('show_approval_signatures')->default(true);
            $table->boolean('show_qr_code')->default(true);
            $table->longText('custom_html')->nullable();
            $table->longText('custom_css')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_nip')->nullable();
            $table->string('action'); // LOGIN, CREATE_DRAFT, UPDATE_DRAFT, DELETE_DRAFT, SUBMIT_DOCUMENT, APPROVE_DOCUMENT, REJECT_DOCUMENT, VOID_DOCUMENT, DOWNLOAD_PDF, UPDATE_MASTER, DELETE_DOCUMENT
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('document_number')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['action', 'created_at']);
            $table->index(['document_number']);
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('pdf_templates');
        Schema::dropIfExists('sli_notifications');
    }
};
