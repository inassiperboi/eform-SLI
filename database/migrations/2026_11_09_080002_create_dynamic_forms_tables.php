<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_types', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('category')->default('Umum');
            $table->text('description')->nullable();
            $table->string('document_number_prefix')->default('SLI/DOC');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->json('access_roles')->nullable(); // roles permitted to submit
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('form_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_type_id')->constrained('form_types')->cascadeOnDelete();
            $table->string('label');
            $table->string('name'); // variable key in lowercase/snake_case
            $table->string('type'); // text, textarea, number, currency, date, date_range, time, select, radio, checkbox, multiple_checkbox, file, attachment, employee_selector, department_selector, division_selector, hidden, section, table_repeater
            $table->string('placeholder')->nullable();
            $table->text('default_value')->nullable();
            $table->boolean('is_required')->default(false);
            $table->json('options')->nullable(); // dropdown / radio / checkbox items
            $table->string('validation_rules')->nullable();
            $table->string('column_width')->default('col-span-12'); // col-span-12, col-span-6, col-span-4, col-span-3
            $table->string('section_name')->nullable();
            $table->integer('order_index')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->boolean('scope_division')->default(false); // scope employee selector to user division
            $table->boolean('scope_department')->default(false);
            $table->json('repeater_columns')->nullable(); // column definitions for table_repeater
            $table->text('help_text')->nullable();
            $table->timestamps();
        });

        Schema::create('form_type_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_type_id')->constrained('form_types')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition'); // snapshot of fields, validations, etc.
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_type_versions');
        Schema::dropIfExists('form_fields');
        Schema::dropIfExists('form_types');
    }
};
