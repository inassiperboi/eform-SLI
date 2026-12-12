<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('work_calendar_years', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->unsignedSmallInteger('default_quota')->default(12);
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('work_calendar_months', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->boolean('is_active')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['year', 'month']);
            $table->index(['year', 'is_active']);
        });

        Schema::create('work_calendar_dates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('calendar_date')->unique();
            $table->string('category', 40);
            $table->string('title', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['year', 'month']);
            $table->index(['year', 'category']);
        });

        Schema::create('work_calendar_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month')->nullable();
            $table->date('target_date')->nullable();
            $table->json('affected_dates')->nullable();
            $table->string('action_type', 50);
            $table->string('previous_category', 40)->nullable();
            $table->string('new_category', 40)->nullable();
            $table->string('previous_title', 255)->nullable();
            $table->string('new_title', 255)->nullable();
            $table->text('description');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['year', 'created_at']);
        });

        // Initial implementation baseline: 2026 with ONLY December 2026 active
        $now = now();
        DB::table('work_calendar_years')->insert([
            'year' => 2026,
            'default_quota' => 12,
            'notes' => 'Inisialisasi kalender kerja awal. Penerapan dimulai Desember 2026.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $months2026 = [];
        for ($m = 1; $m <= 12; $m++) {
            $isDec = ($m === 12);
            $months2026[] = [
                'year' => 2026,
                'month' => $m,
                'is_active' => $isDec,
                'activated_at' => $isDec ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('work_calendar_months')->insert($months2026);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_calendar_histories');
        Schema::dropIfExists('work_calendar_dates');
        Schema::dropIfExists('work_calendar_months');
        Schema::dropIfExists('work_calendar_years');
    }
};
