<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['orders', 'clock_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->decimal('exchange_rate', 18, 8)->default(1)->after('currency');
                $table->date('rate_date')->nullable()->after('exchange_rate');
                $table->decimal('payment_amount', 14, 2)->nullable()->after('payment_method');
                $table->string('payment_currency', 3)->nullable()->after('payment_amount');
            });
        }
    }

    public function down(): void
    {
        foreach (['clock_orders', 'orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['exchange_rate', 'rate_date', 'payment_amount', 'payment_currency']);
            });
        }
    }
};
