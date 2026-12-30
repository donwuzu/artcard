<?php

namespace App\Models\Concerns;

use App\Models\DecorOrder;
use App\Models\OrderEvent;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

trait HasOrderAuditTrail
{
    protected static function bootHasOrderAuditTrail(): void
    {
        static::created(function ($order): void {
            OrderEvent::create([
                'order_type' => $order instanceof DecorOrder ? 'decor' : 'portrait',
                'order_id' => $order->getKey(),
                'actor_id' => Auth::id() ?? $order->user_id,
                'event_type' => 'order_created',
                'to_state' => "payment:{$order->payment_status}; fulfilment:{$order->fulfillment_status}",
                'details' => Arr::only($order->getAttributes(), [
                    'order_number', 'checkout_reference', 'currency', 'exchange_rate', 'rate_date', 'rate_source', 'subtotal', 'delivery_fee', 'total_price',
                    'payment_method', 'payment_reference', 'items', 'item_snapshot',
                ]),
            ]);
        });

        static::updated(function ($order): void {
            $tracked = [
                'payment_status', 'payment_method', 'payment_reference', 'payment_amount', 'payment_currency', 'paid_at', 'fulfillment_status',
                'cancelled_at', 'total_price', 'subtotal', 'delivery_fee', 'admin_notes',
            ];
            $changes = Arr::only($order->getChanges(), $tracked);

            if ($changes === []) {
                return;
            }

            $before = [];

            foreach (array_keys($changes) as $field) {
                $before[$field] = $order->getOriginal($field);
            }

            $eventType = array_key_exists('payment_status', $changes) ? 'payment_status_changed'
                : (array_key_exists('fulfillment_status', $changes) ? 'fulfilment_status_changed' : 'order_details_updated');

            OrderEvent::create([
                'order_type' => $order instanceof DecorOrder ? 'decor' : 'portrait',
                'order_id' => $order->getKey(),
                'actor_id' => Auth::id(),
                'event_type' => $eventType,
                'from_state' => json_encode($before, JSON_UNESCAPED_UNICODE),
                'to_state' => json_encode($changes, JSON_UNESCAPED_UNICODE),
                'details' => ['changed' => $changes],
            ]);
        });
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class, 'order_id')
            ->where('order_type', $this instanceof DecorOrder ? 'decor' : 'portrait')
            ->orderBy('created_at');
    }
}
