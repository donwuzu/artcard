<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 26)->unique();
            $table->string('checkout_reference', 40)->index();
            $table->string('provider', 24)->index();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3);
            $table->string('status', 24)->default('initiating')->index();
            $table->string('provider_reference')->nullable()->index();
            $table->json('provider_response')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference']);
            $table->index(['checkout_reference', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
