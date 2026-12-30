<?php

namespace App\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class DarajaClient
{
    private function baseUrl(): string
    {
        return config('services.mpesa.environment') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    private function token(): string
    {
        $cacheKey = 'payments:daraja:access-token:'.hash('sha256', config('services.mpesa.environment').config('services.mpesa.consumer_key'));
        $token = Cache::remember($cacheKey, now()->addMinutes(50), function (): string {
            $response = Http::withBasicAuth(
                (string) config('services.mpesa.consumer_key'),
                (string) config('services.mpesa.consumer_secret')
            )->acceptJson()->connectTimeout(3)->timeout(10)->get($this->baseUrl().'/oauth/v1/generate', [
                'grant_type' => 'client_credentials',
            ])->throw()->json('access_token');

            if (! is_string($response) || $response === '') {
                throw new RuntimeException('M-Pesa did not return an access token.');
            }

            return $response;
        });

        return $token;
    }

    public function initiate(string $phone, int $amount, string $reference, string $callbackUrl): array
    {
        $shortcode = (string) config('services.mpesa.shortcode');
        $passkey = (string) config('services.mpesa.passkey');
        $timestamp = now('Africa/Nairobi')->format('YmdHis');
        $password = base64_encode($shortcode.$passkey.$timestamp);

        return Http::withToken($this->token())->acceptJson()->connectTimeout(3)->timeout(15)
            ->post($this->baseUrl().'/mpesa/stkpush/v1/processrequest', [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => config('services.mpesa.transaction_type', 'CustomerPayBillOnline'),
                'Amount' => $amount,
                'PartyA' => $phone,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone,
                'CallBackURL' => $callbackUrl,
                'AccountReference' => Str::limit($reference, 12, ''),
                'TransactionDesc' => 'ArtCard order',
            ])->throw()->json();
    }

    public function query(string $checkoutRequestId): array
    {
        $shortcode = (string) config('services.mpesa.shortcode');
        $passkey = (string) config('services.mpesa.passkey');
        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        return Http::withToken($this->token())->acceptJson()->connectTimeout(3)->timeout(12)
            ->post($this->baseUrl().'/mpesa/stkpushquery/v1/query', [
                'BusinessShortCode' => $shortcode,
                'Password' => base64_encode($shortcode.$passkey.$timestamp),
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkoutRequestId,
            ])->throw()->json();
    }
}
