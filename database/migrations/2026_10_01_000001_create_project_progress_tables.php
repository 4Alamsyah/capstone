<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One check-sheet submission from the field for a project.
        Schema::create('project_progress_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('project_code')->index();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamps();
        });

        // Progress of one BOM line (material or operation) of one work order.
        Schema::create('project_progress_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_progress_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bom_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('progress_percent', 5, 2);
            $table->decimal('qty_done', 15, 4)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['work_order_id', 'bom_item_id']);
        });

        Schema::create('project_progress_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_progress_report_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_progress_photos');
        Schema::dropIfExists('project_progress_lines');
        Schema::dropIfExists('project_progress_reports');
    }
};
