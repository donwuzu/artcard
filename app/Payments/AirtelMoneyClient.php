<?php

namespace App\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AirtelMoneyClient
{
    private function baseUrl(): string
    {
        return config('services.airtel_money.environment') === 'production'
            ? 'https://openapi.airtel.africa'
            : 'https://openapiuat.airtel.africa';
    }

    private function token(): string
    {
        $cacheKey = 'payments:airtel:access-token:'.hash('sha256', config('services.airtel_money.environment').config('services.airtel_money.client_id'));
        return Cache::remember($cacheKey, now()->addMinutes(45), function (): string {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(10)
                ->post($this->baseUrl().'/auth/oauth2/token', [
                    'client_id' => config('services.airtel_money.client_id'),
                    'client_secret' => config('services.airtel_money.client_secret'),
                    'grant_type' => 'client_credentials',
                ])->throw()->json();

            if (! is_string($response['access_token'] ?? null) || $response['access_token'] === '') {
                throw new RuntimeException('Airtel Money did not return an access token.');
            }

            return $response['access_token'];
        });
    }

    public function initiate(string $phone, string $country, string $currency, float $amount, string $reference): array
    {
        return Http::withToken($this->token())->acceptJson()
            ->withHeaders(['X-Country' => $country, 'X-Currency' => $currency])
            ->connectTimeout(3)->timeout(15)
            ->post($this->baseUrl().'/merchant/v1/payments/', [
                'reference' => $reference,
                'subscriber' => ['country' => $country, 'currency' => $currency, 'msisdn' => $phone],
                'transaction' => [
                    'amount' => number_format($amount, 2, '.', ''),
                    'country' => $country,
                    'currency' => $currency,
                    'id' => $reference,
                ],
            ])->throw()->json();
    }

    public function query(string $reference, string $country, string $currency): array
    {
        return Http::withToken($this->token())->acceptJson()
            ->withHeaders(['X-Country' => $country, 'X-Currency' => $currency])
            ->connectTimeout(3)->timeout(12)
            ->get($this->baseUrl().'/standard/v1/payments/'.rawurlencode($reference))
            ->throw()->json();
    }
}
