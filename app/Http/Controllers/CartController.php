<?php

namespace App\Http\Controllers;

use App\Models\Decor;
use App\Models\DecorOrder;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Portrait;
use App\Support\ExchangeRateService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CartController extends Controller
{
    private const MAX_QTY_PER_ITEM = 1000;

    public function show()
    {
        $checkoutReference = session()->get('checkout_reference');

        if (! $checkoutReference) {
            $checkoutReference = (string) Str::ulid();
            session()->put('checkout_reference', $checkoutReference);
        }

        return view('cart.index', compact('checkoutReference'));
    }

    public function preview(Request $request)
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_keys(app(ExchangeRateService::class)->current()['rates']))],
            'portraitSelections' => ['nullable', 'json'],
            'decorSelections' => ['nullable', 'json'],
        ]);

        $currency = $validated['currency'];
        $portraitQuantities = $this->sanitizeSelections($validated['portraitSelections'] ?? null);
        $decorQuantities = $this->sanitizeSelections($validated['decorSelections'] ?? null);
        [$portraits, $portraitQuantities] = $this->onlyExistingItems(Portrait::class, $portraitQuantities);
        [$decors, $decorQuantities] = $this->onlyExistingItems(Decor::class, $decorQuantities);
        $threshold = (int) config('pricing.bulk_threshold', 5);
        $portraitSummary = $this->summarizeItems($portraitQuantities, $portraits, 'portraits', $currency, $threshold);
        $decorSummary = $this->summarizeItems($decorQuantities, $decors, 'decors', $currency, $threshold);
        $deliveryFee = ($portraitSummary['units'] + $decorSummary['units']) > 0
            ? app(ExchangeRateService::class)->convert(config('pricing.currencies.KES.delivery', 0), $currency)
            : 0;

        return response()->json([
            'currency' => $currency,
            'symbol' => app(ExchangeRateService::class)->symbol($currency),
            'portraits' => $this->snapshotItems($portraits, $portraitQuantities, $portraitSummary, $currency),
            'decors' => $this->snapshotItems($decors, $decorQuantities, $decorSummary, $currency),
            'portrait_subtotal' => $portraitSummary['subtotal'],
            'decor_subtotal' => $decorSummary['subtotal'],
            'delivery_fee' => $deliveryFee,
            'total' => $portraitSummary['subtotal'] + $decorSummary['subtotal'] + $deliveryFee,
            'rate' => app(ExchangeRateService::class)->rate($currency),
            'rate_date' => app(ExchangeRateService::class)->current()['date'],
        ]);
    }

    public function complete(string $reference)
    {
        $portraits = Order::where('checkout_reference', $reference)->get();
        $decors = DecorOrder::where('checkout_reference', $reference)->get();

        abort_if($portraits->isEmpty() && $decors->isEmpty(), 404);

        $orders = $portraits->concat($decors);

        return view('cart.complete', [
            'orders' => $orders,
            'paymentAttempt' => PaymentAttempt::where('checkout_reference', $reference)->latest()->first(),
            'whatsappUrl' => session('whatsappUrl') ?: $this->buildRecordedWhatsappUrl($orders),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'location' => ['required', 'string', 'max:255'],
            'currency' => ['nullable', 'string', Rule::in(array_keys(app(ExchangeRateService::class)->current()['rates']))],
            'checkout_reference' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'portraitSelections' => ['nullable', 'json'],
            'decorSelections' => ['nullable', 'json'],
            'clockSelections' => ['nullable', 'json'],
            'quantities' => ['nullable', 'array'],
        ]);

        $currency = $validated['currency'] ?? $request->attributes->get('currency', 'KES');
        $exchangeService = app(ExchangeRateService::class);
        if (! $exchangeService->supports($currency)) {
            return back()->withInput()->withErrors([
                'currency' => 'Please choose a supported currency.',
            ]);
        }

        $portraitQuantities = $this->sanitizeSelections(
            $validated['portraitSelections'] ?? null,
            $validated['quantities'] ?? []
        );

        $decorQuantities = $this->sanitizeSelections(
            $validated['decorSelections'] ?? ($validated['clockSelections'] ?? null)
        );

        if (empty($portraitQuantities) && empty($decorQuantities)) {
            return back()->withInput()->withErrors([
                'quantities' => 'Please select at least one item before checkout.',
            ]);
        }

        $checkoutReference = $validated['checkout_reference']
            ?? session('checkout_reference')
            ?? (string) Str::ulid();

        if (Order::where('checkout_reference', $checkoutReference)->exists()
            || DecorOrder::where('checkout_reference', $checkoutReference)->exists()) {
            return redirect()->route('cart.index')->with('success', 'This checkout was already recorded.');
        }

        [$portraits, $portraitQuantities] = $this->onlyExistingItems(Portrait::class, $portraitQuantities);
        [$decors, $decorQuantities] = $this->onlyExistingItems(Decor::class, $decorQuantities);

        if (empty($portraitQuantities) && empty($decorQuantities)) {
            return back()->withInput()->withErrors([
                'quantities' => 'The selected items are no longer available.',
            ]);
        }

        $bulkThreshold = (int) config('pricing.bulk_threshold', 5);
        $portraitSummary = $this->summarizeItems($portraitQuantities, $portraits, 'portraits', $currency, $bulkThreshold);
        $decorSummary = $this->summarizeItems($decorQuantities, $decors, 'decors', $currency, $bulkThreshold);

        $deliveryFee = ((int) $portraitSummary['units'] + (int) $decorSummary['units']) > 0
            ? app(ExchangeRateService::class)->convert(config('pricing.currencies.KES.delivery', 0), $currency)
            : 0;

        $exchangeRates = app(ExchangeRateService::class)->current();
        $exchangeRate = round((float) ($exchangeRates['rates'][$currency] ?? 1), 8);
        $rateDate = $exchangeRates['date'];
        $rateSource = $exchangeRates['source'];

        try {
            $orders = DB::transaction(function () use ($validated, $request, $currency, $checkoutReference, $portraits, $decors, $portraitQuantities, $decorQuantities, $portraitSummary, $decorSummary, $deliveryFee, $exchangeRate, $rateDate, $rateSource): array {
            $orders = [];
            $email = $validated['email'] ?? null;

            if ($portraitSummary['units'] > 0) {
                $orders['portraits'] = Order::create([
                    'name' => $validated['name'], 'phone' => $validated['phone'], 'location' => $validated['location'],
                    'customer_email' => $email, 'user_id' => $request->user()?->id,
                    'items' => $portraitQuantities,
                    'item_snapshot' => $this->snapshotItems($portraits, $portraitQuantities, $portraitSummary, $currency),
                    'subtotal' => $portraitSummary['subtotal'], 'delivery_fee' => $deliveryFee,
                    'total_price' => $portraitSummary['subtotal'] + $deliveryFee,
                    'currency' => $currency, 'status' => 'unpaid', 'is_paid' => false,
                    'exchange_rate' => $exchangeRate, 'rate_date' => $rateDate,
                    'rate_source' => $rateSource,
                    'checkout_reference' => $checkoutReference,
                    'order_number' => 'P-'.strtoupper((string) Str::ulid()),
                    'payment_method' => 'whatsapp_manual', 'payment_status' => 'pending',
                    'fulfillment_status' => 'pending',
                ]);
            }

            if ($decorSummary['units'] > 0) {
                $decorDelivery = $portraitSummary['units'] > 0 ? 0 : $deliveryFee;
                $orders['decor'] = DecorOrder::create([
                    'name' => $validated['name'], 'phone' => $validated['phone'], 'location' => $validated['location'],
                    'customer_email' => $email, 'user_id' => $request->user()?->id,
                    'items' => $decorQuantities,
                    'item_snapshot' => $this->snapshotItems($decors, $decorQuantities, $decorSummary, $currency),
                    'subtotal' => $decorSummary['subtotal'], 'delivery_fee' => $decorDelivery,
                    'total_price' => $decorSummary['subtotal'] + $decorDelivery,
                    'currency' => $currency, 'status' => 'unpaid', 'is_paid' => false,
                    'exchange_rate' => $exchangeRate, 'rate_date' => $rateDate,
                    'rate_source' => $rateSource,
                    'checkout_reference' => $checkoutReference,
                    'order_number' => 'D-'.strtoupper((string) Str::ulid()),
                    'payment_method' => 'whatsapp_manual', 'payment_status' => 'pending',
                    'fulfillment_status' => 'pending',
                ]);
            }

                return $orders;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                return redirect()->route('cart.index')->with('success', 'This checkout was already recorded.');
            }

            throw $exception;
        }

        $whatsappUrl = $this->buildWhatsappUrl(
            customer: $validated,
            orders: $orders,
            currency: $currency,
            symbol: $exchangeService->symbol($currency),
            portraits: $portraits,
            portraitQuantities: $portraitQuantities,
            portraitSummary: $portraitSummary,
            decors: $decors,
            decorQuantities: $decorQuantities,
            decorSummary: $decorSummary,
            deliveryFee: $deliveryFee
        );

        session()->flash('success', 'Your order has been recorded. Choose a mobile money prompt or continue to WhatsApp.');
        session()->flash('created_orders', collect($orders)->map(fn ($order) => $order->getKey())->all());
        session()->flash('whatsappUrl', $whatsappUrl);
        session()->forget('checkout_reference');

        return redirect()->route('checkout.complete', ['reference' => $checkoutReference]);
    }

    private function snapshotItems(Collection $items, array $quantities, array $summary, string $currency): array
    {
        $byId = $items->keyBy('id');
        $snapshot = [];

        foreach ($quantities as $id => $quantity) {
            $item = $byId->get($id);
            $line = $summary['line_items'][$id] ?? ['unit_price' => 0, 'subtotal' => 0];
            $snapshot[] = [
                'product_id' => (int) $id,
                'title' => $item?->title ?: (($item instanceof Decor ? 'Decor #' : 'Portrait #').$id),
                'quantity' => (int) $quantity,
                'currency' => $currency,
                'unit_price' => (float) $line['unit_price'],
                'line_total' => (float) $line['subtotal'],
                'base_currency' => 'KES',
                'base_unit_price' => (float) $line['base_unit_price'],
                'exchange_rate' => (float) $line['exchange_rate'],
                'rate_source' => $line['rate_source'],
                'image_path' => $item?->image_path,
            ];
        }

        return $snapshot;
    }

    private function buildRecordedWhatsappUrl($orders): string
    {
        $first = $orders->first();
        $message = "*ARTCARD ORDER CONFIRMATION*\n";
        $message .= "Customer: {$first->name}\nPhone: {$first->phone}\nLocation: {$first->location}\n\n";

        foreach ($orders as $order) {
            $message .= "*{$order->order_number}*\n";

            foreach ($order->item_snapshot ?? [] as $item) {
                $message .= "{$item['title']} x {$item['quantity']} — {$order->currency} ".$this->formatMoney($item['line_total'])."\n";
            }

            $message .= "Total: {$order->currency} ".$this->formatMoney($order->total_price)."\n\n";
        }

        $phone = config('services.whatsapp.orders_phone', '256781716748');

        return "https://wa.me/{$phone}?text=".rawurlencode($message);
    }

    private function sanitizeSelections(?string $jsonSelections, array $fallbackSelections = []): array
    {
        $selections = $fallbackSelections;

        if ($jsonSelections !== null) {
            try {
                $decoded = json_decode($jsonSelections, true, 512, JSON_THROW_ON_ERROR);
                $selections = is_array($decoded) ? $decoded : [];
            } catch (\JsonException) {
                $selections = [];
            }
        }

        $clean = [];

        foreach ($selections as $id => $qty) {
            $id = filter_var($id, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            $qty = filter_var($qty, FILTER_VALIDATE_INT, [
                'options' => [
                    'min_range' => 1,
                    'max_range' => self::MAX_QTY_PER_ITEM,
                ],
            ]);

            if ($id && $qty) {
                $clean[$id] = $qty;
            }
        }

        return $clean;
    }

    private function onlyExistingItems(string $modelClass, array $quantities): array
    {
        if (empty($quantities)) {
            return [new Collection, []];
        }

        $items = $modelClass::whereIn('id', array_keys($quantities))->get();
        $validIds = $items->pluck('id')->all();

        return [
            $items,
            array_intersect_key($quantities, array_flip($validIds)),
        ];
    }

    private function summarizeItems(array $quantities, Collection $items, string $category, string $currency, int $bulkThreshold): array
    {
        $units = array_sum($quantities);
        $tier = $units >= $bulkThreshold ? 'tier2' : 'tier1';
        $itemsById = $items->keyBy('id');
        $lines = [];
        $subtotal = 0;

        foreach ($quantities as $id => $quantity) {
            $baseUnitPrice = (float) (data_get($itemsById->get($id)?->prices, "KES.{$tier}") ?? config("pricing.currencies.KES.{$category}.{$tier}", 0));
            $exchange = app(ExchangeRateService::class);
            $unitPrice = $exchange->convert($baseUnitPrice, $currency);
            $lines[$id] = [
                'unit_price' => $unitPrice,
                'base_unit_price' => $baseUnitPrice,
                'exchange_rate' => $exchange->rate($currency),
                'rate_source' => $exchange->current()['source'],
                'subtotal' => $quantity * $unitPrice,
            ];
            $subtotal += $lines[$id]['subtotal'];
        }

        return [
            'units' => $units,
            'unit_price' => $lines ? reset($lines)['unit_price'] : 0,
            'line_items' => $lines,
            'subtotal' => $subtotal,
        ];
    }

    private function buildWhatsappUrl(
        array $customer,
        array $orders,
        string $currency,
        string $symbol,
        Collection $portraits,
        array $portraitQuantities,
        array $portraitSummary,
        Collection $decors,
        array $decorQuantities,
        array $decorSummary,
        float $deliveryFee
    ): string {
        $message = "*NEW ARTCARD ORDER*\n\n";
        $message .= "*Customer Details*\n";
        $message .= "Name: {$customer['name']}\n";
        $message .= "Phone: {$customer['phone']}\n";
        $message .= "Location: {$customer['location']}\n\n";
        $message .= "Order reference(s): ".collect($orders)->pluck('order_number')->implode(', ')."\n\n";

        if (! empty($portraitQuantities)) {
            $message .= $this->formatOrderSection(
                title: 'Portraits',
                label: 'Portrait',
                items: $portraits,
                quantities: $portraitQuantities,
                summary: $portraitSummary,
                symbol: $symbol
            );
        }

        if (! empty($decorQuantities)) {
            $message .= $this->formatOrderSection(
                title: 'Decor',
                label: 'Decor',
                items: $decors,
                quantities: $decorQuantities,
                summary: $decorSummary,
                symbol: $symbol
            );
        }

        $subtotal = $portraitSummary['subtotal'] + $decorSummary['subtotal'];
        $total = $subtotal + $deliveryFee;

        $message .= "*Totals*\n";
        $message .= "Subtotal: {$symbol} ".$this->formatMoney($subtotal)."\n";
        $message .= "Delivery: {$symbol} ".$this->formatMoney($deliveryFee)."\n";
        $message .= "*TOTAL DUE: {$symbol} ".$this->formatMoney($total)."*\n";
        $message .= "Currency: {$currency}\n";
        $message .= 'Order Time: '.now('Africa/Nairobi')->format('Y-m-d h:i A');

        $adminPhone = config('services.whatsapp.orders_phone', '256781716748');

        return "https://wa.me/{$adminPhone}?text=".rawurlencode($message);
    }

    private function formatOrderSection(
        string $title,
        string $label,
        Collection $items,
        array $quantities,
        array $summary,
        string $symbol
    ): string {
        $itemsById = $items->keyBy('id');
        $message = "*{$title}*\n";

        foreach ($quantities as $id => $qty) {
            $item = $itemsById->get($id);
            $name = $item?->title ?: ($item?->name ?: "{$label} #{$id}");
            $line = $summary['line_items'][$id] ?? ['unit_price' => $summary['unit_price'], 'subtotal' => $qty * $summary['unit_price']];
            $message .= "{$name} x {$qty} — {$symbol} ".$this->formatMoney($line['unit_price'])." each; {$symbol} ".$this->formatMoney($line['subtotal'])."\n";
        }

        $message .= "Subtotal: {$symbol} ".$this->formatMoney($summary['subtotal'])."\n\n";

        return $message;
    }

    private function formatMoney(float|int $amount): string
    {
        return number_format((float) $amount, floor((float) $amount) === (float) $amount ? 0 : 2);
    }
}
