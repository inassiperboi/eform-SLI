<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create relational tables for the FORM HPP 1 module.
     */
    public function up(): void
    {
        $this->down();

        Schema::create('hpp_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('default_location')->nullable();
            $table->string('default_loading_origin')->nullable();
            $table->unsignedInteger('next_sequence')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hpp_customers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->nullable()->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hpp_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('category', 30)->default('both');
            $table->string('contact_info')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hpp_shipping_conditions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_project_id')->nullable()->constrained('hpp_projects')->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->decimal('default_divisor', 14, 4)->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hpp_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_project_id')->constrained('hpp_projects')->restrictOnDelete();
            $table->unsignedInteger('sequence_number');
            $table->string('base_document_number', 80)->unique();
            $table->unsignedInteger('current_revision_number')->default(0);
            $table->unsignedBigInteger('current_revision_id')->nullable()->index();
            $table->string('status', 40)->default('Draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['hpp_project_id', 'sequence_number'], 'hpp_doc_project_seq_unique');
        });

        Schema::create('hpp_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_document_id')->constrained('hpp_documents')->cascadeOnDelete();
            $table->unsignedInteger('revision_number')->default(0);
            $table->string('document_number', 100)->unique();
            $table->unsignedBigInteger('parent_revision_id')->nullable()->index();
            $table->string('status', 40)->default('Draft')->index();
            $table->date('document_date');
            $table->foreignId('hpp_customer_id')->nullable()->constrained('hpp_customers')->nullOnDelete();
            $table->string('customer_name');
            $table->string('project_name');
            $table->string('project_location')->nullable();
            $table->string('loading_origin')->nullable();
            $table->string('item_name');
            $table->decimal('quantity', 16, 4)->nullable();
            $table->string('unit', 40)->nullable();
            $table->text('header_note')->nullable();
            $table->string('logistics_section_label', 60)->default('OPSI 1');
            $table->string('material_section_title', 120)->default('B. DATA BARANG / MATERIAL');
            $table->decimal('additional_cost_percent', 8, 4)->default(0);
            $table->string('additional_cost_label', 150)->default('Biaya Tambahan');
            $table->string('tax_note', 100)->default('EXCLUDE PPN 11%');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('validity_note', 200)->default('Harga dapat berubah sewaktu-waktu');
            $table->string('approval_mode', 20)->default('sequential');
            $table->text('revision_summary')->nullable();
            $table->timestamp('previewed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('archived_pdf_path')->nullable();
            $table->string('archived_pdf_hash', 64)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['hpp_document_id', 'revision_number'], 'hpp_rev_doc_num_unique');
        });

        Schema::create('hpp_logistics_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->unsignedInteger('option_number');
            $table->string('item_name');
            $table->foreignId('hpp_supplier_id')->nullable()->constrained('hpp_suppliers')->nullOnDelete();
            $table->string('supplier_name')->nullable();
            $table->date('offer_date')->nullable();
            $table->decimal('price', 18, 4)->default(0);
            $table->string('price_unit', 40)->default('/ctn');
            $table->decimal('qty_factor', 14, 4)->default(1);
            $table->decimal('hpp1_amount', 18, 4)->default(0);
            $table->string('price_condition', 120)->nullable();
            $table->string('tax_inclusion', 120)->nullable();
            $table->string('additional_note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hpp_material_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->unsignedInteger('option_number');
            $table->string('item_name');
            $table->foreignId('hpp_supplier_id')->nullable()->constrained('hpp_suppliers')->nullOnDelete();
            $table->string('supplier_name')->nullable();
            $table->decimal('price', 18, 4)->default(0);
            $table->string('unit', 40)->default('sak');
            $table->string('price_condition', 120)->nullable();
            $table->string('so_destination', 150)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hpp_revision_shipping_conditions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->foreignId('hpp_shipping_condition_id')->nullable()->constrained('hpp_shipping_conditions', indexName: 'hpp_rev_ship_cond_tpl_fk')->nullOnDelete();
            $table->string('code_key', 60);
            $table->string('name');
            $table->json('selected_logistics_options')->nullable();
            $table->string('formula_label')->nullable();
            $table->decimal('extra_fee', 18, 4)->default(0);
            $table->decimal('unit_divisor', 14, 4)->default(1);
            $table->string('unit_label', 40)->default('sak');
            $table->decimal('logistics_subtotal', 18, 4)->default(0);
            $table->decimal('logistics_hpp1_per_unit', 18, 4)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hpp_shipping_alternatives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->unsignedBigInteger('hpp_material_item_id')->nullable();
            $table->unsignedBigInteger('hpp_revision_shipping_condition_id')->nullable();
            $table->index('hpp_material_item_id', 'hpp_alt_mat_item_idx');
            $table->index('hpp_revision_shipping_condition_id', 'hpp_alt_rev_cond_idx');
            $table->unsignedInteger('material_option_number')->nullable();
            $table->string('condition_code_key', 60)->nullable();
            $table->string('material_name');
            $table->string('material_price_condition', 120)->nullable();
            $table->string('shipping_condition_name');
            $table->string('so_destination', 150)->nullable();
            $table->decimal('material_unit_price', 18, 4)->default(0);
            $table->decimal('logistics_unit_price', 18, 4)->default(0);
            $table->decimal('subtotal_hpp1', 18, 4)->default(0);
            $table->decimal('additional_cost_percent', 8, 4)->default(0);
            $table->decimal('additional_cost_amount', 18, 4)->default(0);
            $table->decimal('raw_total_hpp1', 18, 4)->default(0);
            $table->decimal('total_hpp1', 18, 2)->default(0);
            $table->string('unit', 40)->default('sak');
            $table->string('tax_note', 100)->default('EXCLUDE PPN 11%');
            $table->string('marketing_note')->nullable();
            $table->boolean('is_selected_for_final')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hpp_additional_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('percentage', 8, 4)->default(0);
            $table->string('notes')->nullable();
            $table->boolean('applies_to_all')->default(true);
            $table->timestamps();
        });

        Schema::create('hpp_calculation_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->unsignedBigInteger('hpp_shipping_alternative_id')->nullable();
            $table->index('hpp_shipping_alternative_id', 'hpp_calc_alt_idx');
            $table->string('component_type', 60);
            $table->string('label');
            $table->string('formula_expression')->nullable();
            $table->decimal('base_amount', 18, 4)->default(0);
            $table->decimal('rate_percent', 8, 4)->nullable();
            $table->decimal('calculated_amount', 18, 4)->default(0);
            $table->decimal('rounded_amount', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('hpp_document_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->text('content');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('hpp_signers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->string('signer_group', 30);
            $table->unsignedInteger('order_index')->default(1);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('position');
            $table->string('email', 150)->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamp('signed_at')->nullable();
            $table->longText('signature_data')->nullable();
            $table->string('signature_ip', 60)->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('hpp_approval_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hpp_document_id')->constrained('hpp_documents')->cascadeOnDelete();
            $table->foreignId('hpp_revision_id')->constrained('hpp_revisions')->cascadeOnDelete();
            $table->unsignedBigInteger('hpp_signer_id')->nullable()->index();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('actor_position')->nullable();
            $table->string('signer_group', 30)->nullable();
            $table->string('action', 40);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hpp_approval_histories');
        Schema::dropIfExists('hpp_signers');
        Schema::dropIfExists('hpp_document_notes');
        Schema::dropIfExists('hpp_calculation_details');
        Schema::dropIfExists('hpp_additional_costs');
        Schema::dropIfExists('hpp_shipping_alternatives');
        Schema::dropIfExists('hpp_revision_shipping_conditions');
        Schema::dropIfExists('hpp_material_items');
        Schema::dropIfExists('hpp_logistics_items');
        Schema::dropIfExists('hpp_revisions');
        Schema::dropIfExists('hpp_documents');
        Schema::dropIfExists('hpp_shipping_conditions');
        Schema::dropIfExists('hpp_suppliers');
        Schema::dropIfExists('hpp_customers');
        Schema::dropIfExists('hpp_projects');
    }
};
