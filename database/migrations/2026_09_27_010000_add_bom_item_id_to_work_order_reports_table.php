<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('work_order_reports', function (Blueprint $table): void {
            // Which BOM node (material/sub-assembly) this report was submitted
            // for. Null means it's the root - the finished part's own Good/Reject
            // Quantity report. Lets the UI show an Undo control on whichever
            // node currently owns the work order's latest report.
            $table->foreignId('bom_item_id')->nullable()->after('work_order_id')->constrained('bom_items')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_order_reports', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bom_item_id');
        });
    }
};
