<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_reports', function (Blueprint $table): void {
            $table->string('reject_reason', 100)->nullable()->after('reject_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('work_order_reports', function (Blueprint $table): void {
            $table->dropColumn('reject_reason');
        });
    }
};
