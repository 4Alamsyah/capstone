<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_voucher_items', function (Blueprint $table): void {
            $table->string('specification', 500)->nullable()->after('unit');
            $table->string('brand', 100)->nullable()->after('specification');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_voucher_items', function (Blueprint $table): void {
            $table->dropColumn(['specification', 'brand']);
        });
    }
};
