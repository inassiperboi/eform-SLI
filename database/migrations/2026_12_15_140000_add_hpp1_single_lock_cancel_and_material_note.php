<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hpp_document_locks')) {
            Schema::create('hpp_document_locks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('hpp_document_id')->unique()->constrained('hpp_documents')->cascadeOnDelete();
                $table->foreignId('locked_by_user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('locked_at')->nullable();
                $table->timestamp('last_heartbeat_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('hpp_documents', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_documents', 'cancelled_by_user_id')) {
                $table->foreignId('cancelled_by_user_id')->nullable()->after('updated_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('hpp_documents', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('cancelled_by_user_id');
            }
            if (!Schema::hasColumn('hpp_documents', 'cancel_reason')) {
                $table->text('cancel_reason')->nullable()->after('cancelled_at');
            }
            if (!Schema::hasColumn('hpp_documents', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('cancel_reason');
            }
        });

        Schema::table('hpp_material_items', function (Blueprint $table): void {
            if (!Schema::hasColumn('hpp_material_items', 'note')) {
                $table->text('note')->nullable()->after('so_destination');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hpp_document_locks');

        Schema::table('hpp_material_items', function (Blueprint $table): void {
            if (Schema::hasColumn('hpp_material_items', 'note')) {
                $table->dropColumn('note');
            }
        });

        Schema::table('hpp_documents', function (Blueprint $table): void {
            if (Schema::hasColumn('hpp_documents', 'cancelled_by_user_id')) {
                $table->dropConstrainedForeignId('cancelled_by_user_id');
            }
            foreach (['cancelled_at', 'cancel_reason', 'completed_at'] as $col) {
                if (Schema::hasColumn('hpp_documents', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
