
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_vouchers', function (Blueprint $table): void {
            $table->string('recipient_type', 20)->nullable();

            $table->foreignId('supplier_id')
                ->nullable()
                ->constrained('suppliers')
                ->nullOnDelete();

            $table->string('paid_to')->nullable();

            $table->foreignId('chart_of_account_id')
                ->nullable()
                ->constrained('chart_of_accounts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_vouchers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropConstrainedForeignId('chart_of_account_id');

            $table->dropColumn([
                'recipient_type',
                'paid_to',
            ]);
        });
    }
};
