<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['orders', 'clock_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('checkout_reference', 40)->nullable()->unique();
                $table->string('order_number', 40)->nullable()->unique();
                $table->string('customer_email')->nullable();
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('delivery_fee', 12, 2)->default(0);
                $table->json('item_snapshot')->nullable();
                $table->string('payment_method', 40)->default('manual');
                $table->string('payment_status', 24)->default('pending')->index();
                $table->string('payment_reference')->nullable()->index();
                $table->string('fulfillment_status', 24)->default('pending')->index();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->text('admin_notes')->nullable();
            });

            DB::table($tableName)->orderBy('id')->chunkById(500, function ($orders) use ($tableName): void {
                foreach ($orders as $order) {
                    $paid = (bool) ($order->is_paid ?? false) || ($order->status ?? null) === 'paid';
                    $cancelled = ($order->status ?? null) === 'cancelled';
                    $number = 'AC-'.strtoupper(substr(hash('sha256', $tableName.'-'.$order->id), 0, 12));

                    DB::table($tableName)->where('id', $order->id)->update([
                        'order_number' => $number,
                        'checkout_reference' => $number,
                        'subtotal' => $order->total_price,
                        'payment_status' => $paid ? 'paid' : ($cancelled ? 'cancelled' : 'pending'),
                        'fulfillment_status' => $cancelled ? 'cancelled' : ($paid ? 'processing' : 'pending'),
                        'paid_at' => $paid ? $order->updated_at : null,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['clock_orders', 'orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn([
                    'checkout_reference', 'order_number', 'customer_email', 'subtotal',
                    'delivery_fee', 'item_snapshot', 'payment_method', 'payment_status',
                    'payment_reference', 'fulfillment_status', 'paid_at', 'cancelled_at', 'admin_notes',
                ]);
            });
        }
    }
};
