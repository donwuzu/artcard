<?php

namespace App\Http\Controllers\Admin;

use App\Models\DecorOrder;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderAccountingExportController
{
    public function __invoke(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'order_number', 'checkout_reference', 'catalog', 'created_at', 'customer_name',
                'customer_email', 'phone', 'delivery_location', 'items_json', 'item_count',
                'subtotal', 'delivery_fee', 'total', 'currency', 'payment_method',
                'payment_status', 'payment_reference', 'fulfillment_status', 'paid_at', 'admin_notes',
                'exchange_rate_from_kes', 'rate_date', 'rate_source', 'payment_attempts_json', 'audit_history',
            ]);

            $exportedPaymentReferences = [];
            foreach ([[Order::class, 'portrait'], [DecorOrder::class, 'decor']] as [$model, $catalog]) {
                $model::query()->with('events')->orderBy('id')->chunkById(250, function ($orders) use ($output, $catalog, &$exportedPaymentReferences): void {
                    $references = $orders->pluck('checkout_reference')->filter()->unique()->values();
                    $attemptsByReference = PaymentAttempt::whereIn('checkout_reference', $references)->orderBy('id')->get()->groupBy('checkout_reference');
                    foreach ($orders as $order) {
                    $snapshot = $order->item_snapshot ?? [];
                    $count = collect($snapshot)->sum(fn ($line) => (int) ($line['quantity'] ?? 0));

                        $paymentAttempts = [];
                        if ($order->checkout_reference && ! isset($exportedPaymentReferences[$order->checkout_reference])) {
                            $paymentAttempts = ($attemptsByReference->get($order->checkout_reference) ?? collect())->map(fn ($attempt) => [
                                'reference' => $attempt->reference,
                                'provider' => $attempt->provider,
                                'provider_reference' => $attempt->provider_reference,
                                'amount' => $attempt->amount,
                                'currency' => $attempt->currency,
                                'status' => $attempt->status,
                                'initiated_at' => $attempt->initiated_at?->toIso8601String(),
                                'completed_at' => $attempt->completed_at?->toIso8601String(),
                                'failure_message' => $attempt->failure_message,
                                'provider_response' => $attempt->provider_response,
                            ])->all();
                            $exportedPaymentReferences[$order->checkout_reference] = true;
                        }

                        $row = [
                        $order->order_number,
                        $order->checkout_reference,
                        $catalog,
                        $order->created_at?->toIso8601String(),
                        $order->name,
                        $order->customer_email,
                        $order->phone,
                        $order->location,
                        json_encode($snapshot ?: $order->items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        $count ?: collect($order->items ?? [])->sum(fn ($quantity) => (int) $quantity),
                        $order->subtotal,
                        $order->delivery_fee,
                        $order->total_price,
                        $order->currency,
                        $order->payment_method,
                        $order->payment_status,
                        $order->payment_reference,
                        $order->fulfillment_status,
                        $order->paid_at?->toIso8601String(),
                        $order->admin_notes,
                        $order->exchange_rate,
                        $order->rate_date?->toDateString(),
                        $order->rate_source,
                        json_encode($paymentAttempts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        json_encode($order->events->map(fn ($event) => [
                            'at' => $event->created_at?->toIso8601String(),
                            'type' => $event->event_type,
                            'from' => $event->from_state,
                            'to' => $event->to_state,
                            'actor_id' => $event->actor_id,
                            'details' => $event->details,
                        ])->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ];

                    fputcsv($output, array_map(fn ($value) => $this->safeCsvValue($value), $row));
                    }
                });
            }

            fclose($output);
        }, 'artcard-orders-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function safeCsvValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^[\t\r ]*[=+\-@]/', $value) ? "'{$value}" : $value;
    }
}
