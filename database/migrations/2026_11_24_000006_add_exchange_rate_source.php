<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['orders', 'clock_orders'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->string('rate_source', 40)->default('legacy')->after('rate_date'));
        }
    }

    public function down(): void
    {
        foreach (['clock_orders', 'orders'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('rate_source'));
        }
    }
};
