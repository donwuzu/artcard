<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeoCurrency
{
    private const COUNTRY_CURRENCIES = [
        'KE' => 'KES', 'UG' => 'UGX', 'TZ' => 'TZS', 'RW' => 'RWF',
        'GB' => 'GBP',
        'AT' => 'EUR', 'BE' => 'EUR', 'CY' => 'EUR', 'DE' => 'EUR', 'EE' => 'EUR',
        'ES' => 'EUR', 'FI' => 'EUR', 'FR' => 'EUR', 'GR' => 'EUR', 'HR' => 'EUR',
        'IE' => 'EUR', 'IT' => 'EUR', 'LT' => 'EUR', 'LU' => 'EUR', 'LV' => 'EUR',
        'MT' => 'EUR', 'NL' => 'EUR', 'PT' => 'EUR', 'SI' => 'EUR', 'SK' => 'EUR',
    ];

    public function forRequest(Request $request): string
    {
        $supported = array_keys(app(ExchangeRateService::class)->current()['rates']);
        $manual = $request->session()->get('currency_preference');

        if (is_string($manual) && in_array($manual, $supported, true)) {
            return $manual;
        }

        $country = strtoupper((string) $request->header('CF-IPCountry'));
        $providerCurrency = null;

        if (! preg_match('/^[A-Z]{2}$/', $country)) {
            $location = $this->locationForIp($request->ip());
            $country = $location['country'];
            $providerCurrency = $location['currency'];
        }

        $currency = $country === 'ZZ' ? 'KES' : ($providerCurrency ?: $this->currencyForCountry($country));

        return in_array($currency, $supported, true) ? $currency : 'USD';
    }

    private function currencyForCountry(string $country): string
    {
        if (class_exists(\NumberFormatter::class)) {
            try {
                $formatter = new \NumberFormatter('en_'.$country, \NumberFormatter::CURRENCY);
                $currency = strtoupper((string) $formatter->getTextAttribute(\NumberFormatter::CURRENCY_CODE));

                if (preg_match('/^[A-Z]{3}$/', $currency)) {
                    return $currency;
                }
            } catch (\Throwable) {
                // Use the regional map below when this ICU locale is unavailable.
            }
        }

        return self::COUNTRY_CURRENCIES[$country] ?? 'USD';
    }

    /** @return array{country:string,currency:?string} */
    private function locationForIp(?string $ip): array
    {
        if (! $ip || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['country' => 'ZZ', 'currency' => null];
        }

        $cacheKey = 'geo-location:v2:'.hash('sha256', $ip);

        return Cache::remember($cacheKey, now()->addDay(), function () use ($ip): array {
            try {
                $response = Http::acceptJson()
                    ->connectTimeout(1)
                    ->timeout(2)
                    ->get("https://ipwho.is/{$ip}", ['fields' => 'success,country_code,currency']);

                if ($response->successful() && $response->json('success') === true) {
                    $country = strtoupper((string) $response->json('country_code'));

                    if (preg_match('/^[A-Z]{2}$/', $country)) {
                        $currency = strtoupper((string) $response->json('currency.code'));

                        return [
                            'country' => $country,
                            'currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null,
                        ];
                    }
                }
            } catch (ConnectionException) {
                // Currency selection must never block the storefront.
            }

            return ['country' => 'ZZ', 'currency' => null];
        });
    }
}
