<?php

namespace App\Http\Middleware;

use App\Support\GeoCurrency;
use App\Support\ExchangeRateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class DetectCurrency
{
    public function __construct(private readonly GeoCurrency $currency)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('payments/*/callback')) {
            return $next($request);
        }

        $supported = array_keys(app(ExchangeRateService::class)->current()['rates']);
        $selected = $request->input('currency');

        if ($selected === 'AUTO') {
            $request->session()->forget('currency_preference');
        } elseif (is_string($selected) && in_array($selected, $supported, true)) {
            $request->session()->put('currency_preference', $selected);
        }

        $detected = $this->currency->forRequest($request);
        $request->attributes->set('currency', $detected);
        View::share('detectedCurrency', $detected);
        $rates = app(ExchangeRateService::class);
        $rateData = $rates->current();
        $rateData['rates'] = array_map(fn (float|int $rate): float => round((float) $rate, 8), $rateData['rates']);
        View::share('currencyRates', $rateData);
        View::share('supportedCurrencies', $rates->options());
        View::share('currencySymbols', collect(array_keys($rateData['rates']))
            ->mapWithKeys(fn (string $code): array => [$code => $rates->symbol($code)])->all());
        View::share('currencyMinorUnits', collect(array_keys($rateData['rates']))
            ->mapWithKeys(fn (string $code): array => [$code => $rates->minorUnits($code)])->all());

        return $next($request);
    }
}
