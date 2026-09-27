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
        Schema::table('bom_items', function (Blueprint $table): void {
            // Operation lines must live under a material (part) line - they can no
            // longer stand alone as a top-level BOM item. Null for part lines.
            $table->foreignId('parent_bom_item_id')
                ->nullable()
                ->after('bom_id')
                ->constrained('bom_items')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bom_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_bom_item_id');
        });
    }
};
