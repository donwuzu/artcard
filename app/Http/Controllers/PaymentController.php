<?php

namespace App\Http\Controllers;

use App\Models\DecorOrder;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Payments\AirtelMoneyClient;
use App\Payments\DarajaClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentController extends Controller
{
    private const AIRTEL_MARKETS = [
        'KES' => ['country' => 'KE', 'prefix' => '254'],
        'UGX' => ['country' => 'UG', 'prefix' => '256'],
        'TZS' => ['country' => 'TZ', 'prefix' => '255'],
        'RWF' => ['country' => 'RW', 'prefix' => '250'],
    ];

    public function initiate(Request $request, string $reference): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'in:mpesa_stk,airtel_money'],
            'phone' => ['required', 'string', 'max:24'],
        ]);

        $orders = $this->ordersFor($reference);
        abort_if($orders->isEmpty(), 404);

        if ($orders->contains(fn ($order) => $order->payment_status === 'paid')) {
            return back()->with('success', 'This order has already been paid.');
        }

        if ($orders->contains(fn ($order) => $order->payment_status === 'cancelled')) {
            throw ValidationException::withMessages(['payment' => 'This order has been cancelled.']);
        }

        $currency = $orders->first()->currency ?: 'KES';
        abort_if($orders->contains(fn ($order) => $order->currency !== $currency), 409, 'Order currency mismatch.');
        $amount = round((float) $orders->sum(fn ($order) => (float) $order->total_price), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['payment' => 'This order has no payable balance.']);
        }

        $provider = $validated['provider'];
        $phone = $provider === 'mpesa_stk'
            ? $this->normalizeKenyanPhone($validated['phone'])
            : $this->normalizeAirtelPhone($validated['phone'], $currency);
        $paymentCurrency = $currency;
        $paymentAmount = $amount;

        if ($provider === 'mpesa_stk') {
            if ($currency !== 'KES') {
                throw ValidationException::withMessages(['payment' => 'M-Pesa STK currently charges Kenyan shillings. Select KES to use M-Pesa.']);
            }

            if (! $this->configured('mpesa')) {
                throw ValidationException::withMessages(['payment' => 'M-Pesa STK is not configured yet. Add the Daraja sandbox credentials to the server environment first.']);
            }

            $paymentAmount = (float) ceil($amount);
        } elseif (! $this->configured('airtel_money')) {
            throw ValidationException::withMessages(['payment' => 'Airtel Money is not configured yet. Add the Airtel sandbox credentials to the server environment first.']);
        }

        $attempt = DB::transaction(function () use ($reference, $provider, $paymentAmount, $paymentCurrency): PaymentAttempt {
            Order::where('checkout_reference', $reference)->lockForUpdate()->get();
            DecorOrder::where('checkout_reference', $reference)->lockForUpdate()->get();

            if (PaymentAttempt::where('checkout_reference', $reference)->whereIn('status', ['initiating', 'pending'])->exists()) {
                throw ValidationException::withMessages(['payment' => 'A payment prompt is already in progress. Please wait for the result before trying again.']);
            }

            return PaymentAttempt::create([
                'reference' => (string) Str::ulid(),
                'checkout_reference' => $reference,
                'provider' => $provider,
                'amount' => $paymentAmount,
                'currency' => $paymentCurrency,
                'status' => 'initiating',
                'initiated_at' => now(),
            ]);
        });

        try {
            if ($provider === 'mpesa_stk') {
                $callbackUrl = \URL::temporarySignedRoute('payments.mpesa.callback', now()->addDays(30));
                $response = app(DarajaClient::class)->initiate($phone, (int) $paymentAmount, $attempt->reference, $callbackUrl);
                $providerReference = $response['CheckoutRequestID'] ?? null;

                if (($response['ResponseCode'] ?? null) !== '0' || ! is_string($providerReference)) {
                    throw new \RuntimeException($response['ResponseDescription'] ?? 'Safaricom did not accept the STK request.');
                }
            } else {
                $market = self::AIRTEL_MARKETS[$currency];
                $providerReference = $attempt->reference;
                $response = app(AirtelMoneyClient::class)->initiate(
                    $phone,
                    $market['country'],
                    $currency,
                    $paymentAmount,
                    $attempt->reference
                );

                if (data_get($response, 'status.success') === false) {
                    throw new \RuntimeException(data_get($response, 'status.message', 'Airtel Money did not accept the payment request.'));
                }
            }

            DB::transaction(function () use ($attempt, $orders, $provider, $providerReference, $response, $paymentAmount, $paymentCurrency): void {
                $lockedAttempt = PaymentAttempt::query()->lockForUpdate()->find($attempt->id);
                if (! $lockedAttempt || $lockedAttempt->status !== 'initiating') {
                    return;
                }

                $lockedAttempt->update(['status' => 'pending', 'provider_reference' => $providerReference, 'provider_response' => $response]);

                foreach ($orders as $index => $order) {
                    $allocatedPayment = (float) $order->total_price;
                    if ($index === 0) {
                        $allocatedPayment += $paymentAmount - (float) $orders->sum(fn ($item) => (float) $item->total_price);
                    }
                    $order->update([
                        'payment_method' => $provider,
                        'payment_reference' => $providerReference,
                        'payment_amount' => $allocatedPayment,
                        'payment_currency' => $paymentCurrency,
                    ]);
                }
            });

            return redirect()->route('checkout.complete', ['reference' => $reference])
                ->with('success', 'Payment prompt sent. Approve it on your phone to complete payment.');
        } catch (Throwable $exception) {
            PaymentAttempt::whereKey($attempt->id)->where('status', 'initiating')->update([
                'status' => 'failed', 'failure_message' => Str::limit($exception->getMessage(), 1000), 'completed_at' => now(),
            ]);
            Log::warning('Mobile money payment initiation failed.', [
                'provider' => $provider,
                'checkout_reference' => $reference,
                'payment_attempt' => $attempt->reference,
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages(['payment' => 'The payment prompt could not be sent. Please check the phone number or try again.']);
        }
    }

    public function mpesaCallback(Request $request): JsonResponse
    {
        $callback = data_get($request->all(), 'Body.stkCallback', []);
        $providerReference = $callback['CheckoutRequestID'] ?? null;
        $attempt = $providerReference
            ? PaymentAttempt::where('provider', 'mpesa_stk')->where('provider_reference', $providerReference)->first()
            : null;

        if (! $attempt || ! in_array($attempt->status, ['initiating', 'pending'], true)) {
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Callback received']);
        }

        try {
            $verified = app(DarajaClient::class)->query($providerReference);
            $metadata = collect(data_get($callback, 'CallbackMetadata.Item', []))
                ->mapWithKeys(fn (array $item): array => [$item['Name'] ?? '' => $item['Value'] ?? null]);
            $reportedAmount = $metadata->get('Amount');
            $amountMatches = ! is_numeric($reportedAmount) || abs((float) $reportedAmount - (float) $attempt->amount) < 0.01;
            if ((string) ($callback['ResultCode'] ?? '') === '0' && ! $amountMatches) {
                Log::warning('M-Pesa callback amount does not match the recorded payment attempt.', ['attempt' => $attempt->reference]);

                return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Callback received']);
            }
            $callbackPaid = (string) ($callback['ResultCode'] ?? '') === '0';
            $verifiedPaid = (string) ($verified['ResultCode'] ?? '') === '0';
            if ($callbackPaid && ! $verifiedPaid) {
                Log::warning('M-Pesa callback could not be confirmed by transaction query.', ['attempt' => $attempt->reference]);

                return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Callback received']);
            }

            $paid = $callbackPaid && $verifiedPaid;
            $this->completeAttempt($attempt, $paid, $providerReference, [
                'callback' => $request->all(),
                'verification' => $verified,
            ]);
        } catch (Throwable $exception) {
            Log::warning('M-Pesa callback verification failed.', ['attempt' => $attempt->reference, 'exception' => $exception::class]);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Callback received']);
    }

    public function airtelCallback(Request $request): JsonResponse
    {
        $payload = $request->all();
        $providerReference = data_get($payload, 'transaction.id') ?? data_get($payload, 'data.transaction.id');
        $attempt = $providerReference
            ? PaymentAttempt::where('provider', 'airtel_money')->where('provider_reference', $providerReference)->first()
            : null;

        if (! $attempt || ! in_array($attempt->status, ['initiating', 'pending'], true)) {
            return response()->json(['status' => 'received']);
        }

        try {
            $market = self::AIRTEL_MARKETS[$attempt->currency] ?? null;
            if (! $market) {
                return response()->json(['status' => 'received']);
            }

            $verified = app(AirtelMoneyClient::class)->query($providerReference, $market['country'], $attempt->currency);
            $status = data_get($verified, 'data.transaction.status') ?? data_get($verified, 'transaction.status');
            if (! in_array($status, ['TS', 'TF'], true)) {
                return response()->json(['status' => 'received']);
            }
            $reportedAmount = data_get($verified, 'data.transaction.amount') ?? data_get($verified, 'transaction.amount');
            $amountMatches = ! is_numeric($reportedAmount) || abs((float) $reportedAmount - (float) $attempt->amount) < 0.01;
            if ($status === 'TS' && ! $amountMatches) {
                Log::warning('Airtel callback amount does not match the recorded payment attempt.', ['attempt' => $attempt->reference]);

                return response()->json(['status' => 'received']);
            }
            $paid = $status === 'TS';
            $this->completeAttempt($attempt, $paid, $providerReference, $verified);
        } catch (Throwable $exception) {
            Log::warning('Airtel callback verification failed.', ['attempt' => $attempt->reference, 'exception' => $exception::class]);
        }

        return response()->json(['status' => 'received']);
    }

    private function completeAttempt(PaymentAttempt $attempt, bool $paid, string $providerReference, array $response): void
    {
        DB::transaction(function () use ($attempt, $paid, $providerReference, $response): void {
            $locked = PaymentAttempt::query()->lockForUpdate()->find($attempt->id);
            if (! $locked || in_array($locked->status, ['paid', 'failed', 'cancelled'], true)) {
                return;
            }

            $locked->update([
                'status' => $paid ? 'paid' : 'failed',
                'provider_reference' => $providerReference,
                'provider_response' => array_merge($locked->provider_response ?? [], ['final_verification' => $response]),
                'failure_message' => $paid ? null : 'Provider reported that the customer did not complete payment.',
                'completed_at' => now(),
            ]);

            $orders = $this->ordersFor($locked->checkout_reference);
            $orderTotal = (float) $orders->sum(fn ($order) => (float) $order->total_price);
            foreach ($orders as $index => $order) {
                $allocatedPayment = (float) $order->total_price;
                if ($index === 0) {
                    $allocatedPayment += (float) $locked->amount - $orderTotal;
                }

                $order->update([
                    'payment_status' => $paid ? 'paid' : 'failed',
                    'status' => $paid ? 'paid' : 'unpaid',
                    'is_paid' => $paid,
                    'paid_at' => $paid ? now() : null,
                    'payment_method' => $locked->provider,
                    'payment_reference' => $providerReference,
                    'payment_amount' => $allocatedPayment,
                    'payment_currency' => $locked->currency,
                ]);
            }
        });
    }

    private function ordersFor(string $reference)
    {
        return Order::where('checkout_reference', $reference)->get()
            ->concat(DecorOrder::where('checkout_reference', $reference)->get());
    }

    private function configured(string $provider): bool
    {
        $keys = $provider === 'mpesa'
            ? ['consumer_key', 'consumer_secret', 'shortcode', 'passkey']
            : ['client_id', 'client_secret'];

        foreach ($keys as $key) {
            if (! is_string(config("services.{$provider}.{$key}")) || config("services.{$provider}.{$key}") === '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeKenyanPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '254'.substr($digits, 1);
        } elseif (str_starts_with($digits, '7') || str_starts_with($digits, '1')) {
            $digits = '254'.$digits;
        }

        if (! preg_match('/^254(?:7|1)\d{8}$/', $digits)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid Kenyan mobile number for M-Pesa STK.']);
        }

        return $digits;
    }

    private function normalizeAirtelPhone(string $phone, string $currency): string
    {
        $market = self::AIRTEL_MARKETS[$currency] ?? null;
        if (! $market) {
            throw ValidationException::withMessages(['payment' => 'Airtel Money is currently available for KES, UGX, TZS, and RWF orders.']);
        }

        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, $market['prefix'])) {
            $digits = substr($digits, strlen($market['prefix']));
        }
        $digits = ltrim($digits, '0');

        if (! preg_match('/^\d{8,10}$/', $digits)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number for the selected Airtel Money country.']);
        }

        return $digits;
    }
}
