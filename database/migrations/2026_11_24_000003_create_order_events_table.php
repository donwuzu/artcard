<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->string('order_type', 24);
            $table->unsignedBigInteger('order_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 48);
            $table->string('from_state')->nullable();
            $table->string('to_state')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['order_type', 'order_id', 'created_at']);
        });

        foreach (['orders' => 'portrait', 'clock_orders' => 'decor'] as $tableName => $orderType) {
            DB::table($tableName)->select(['id', 'user_id', 'order_number', 'currency', 'total_price', 'items', 'created_at'])
                ->orderBy('id')->chunkById(500, function ($orders) use ($orderType): void {
                    $events = $orders->map(fn ($order) => [
                        'order_type' => $orderType,
                        'order_id' => $order->id,
                        'actor_id' => $order->user_id,
                        'event_type' => 'legacy_order_imported',
                        'to_state' => 'historical_record',
                        'details' => json_encode([
                            'order_number' => $order->order_number,
                            'currency' => $order->currency,
                            'total_price' => $order->total_price,
                            'items' => is_array($order->items) ? $order->items : json_decode($order->items, true),
                            'note' => 'Imported by accounting upgrade; previous change history was not stored.',
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'created_at' => $order->created_at,
                        'updated_at' => $order->created_at,
                    ])->all();

                    if ($events !== []) {
                        DB::table('order_events')->insert($events);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }
};
