<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ExchangeRateService
{
    private const FALLBACK_RATES = [
        'KES' => 1.0,
        'USD' => 0.0077,
        'GBP' => 0.0058,
        'EUR' => 0.0066,
        'UGX' => 28.0,
        'TZS' => 19.5,
        'RWF' => 10.8,
    ];

    /** @return array{base:string,date:string,source:string,rates:array<string,float>} */
    public function current(): array
    {
        return Cache::remember('pricing:kes-exchange-rates:v1', now()->addDay(), function (): array {
            $rates = self::FALLBACK_RATES;
            $source = 'configured_fallback';
            $date = now('UTC')->toDateString();

            try {
                $response = Http::acceptJson()
                    ->connectTimeout(2)
                    ->timeout(4)
                    ->get('https://open.er-api.com/v6/latest/KES');

                if ($response->successful() && $response->json('result') === 'success' && is_array($response->json('rates'))) {
                    foreach ($response->json('rates') as $currency => $apiRate) {
                        $currency = strtoupper($currency);
                        if (is_numeric($apiRate) && (float) $apiRate > 0) {
                            $rates[$currency] = (float) $apiRate;
                        }
                    }

                    if (count($response->json('rates')) > 1) {
                        $source = 'exchangerate-api.com';
                        $date = $response->json('time_last_update_utc')
                            ? date('Y-m-d', strtotime($response->json('time_last_update_utc')))
                            : $date;
                    }
                }
            } catch (\Throwable) {
                // Keep checkout available when the reference-rate service is unavailable.
            }

            return ['base' => 'KES', 'date' => $date, 'source' => $source, 'rates' => $rates];
        });
    }

    public function convert(float|int|string $amount, string $currency): float
    {
        $rate = $this->rate($currency);

        if (! is_numeric($rate) || (float) $rate <= 0) {
            throw new \InvalidArgumentException("Unsupported currency: {$currency}");
        }

        return round((float) $amount * $rate, $this->minorUnits($currency));
    }

    public function rate(string $currency): float
    {
        return round((float) ($this->current()['rates'][$currency] ?? 0), 8);
    }

    public function supports(string $currency): bool
    {
        return isset($this->current()['rates'][$currency]);
    }

    public function options(): array
    {
        $options = [];
        foreach (array_keys($this->current()['rates']) as $currency) {
            $options[$currency] = "{$currency} (".$this->symbol($currency).')';
        }

        ksort($options);
        return $options;
    }

    public function symbol(string $currency): string
    {
        return [
            'KES' => 'KSh', 'UGX' => 'UGX', 'TZS' => 'TSh', 'RWF' => 'FRw',
            'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'JPY' => '¥', 'INR' => '₹',
            'CAD' => 'CA$', 'AUD' => 'A$', 'ZAR' => 'R', 'NGN' => '₦', 'GHS' => 'GH₵',
        ][$currency] ?? $currency;
    }

    public function minorUnits(string $currency): int
    {
        if (in_array($currency, ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true)) {
            return 0;
        }

        if (in_array($currency, ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'], true)) {
            return 3;
        }

        if (in_array($currency, ['CLF', 'UYW'], true)) {
            return 4;
        }

        return 2;
    }
}
