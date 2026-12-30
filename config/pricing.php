<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Currency Pricing Configuration
    |--------------------------------------------------------------------------
    |
    | KES is the single catalog and delivery price source.
    | Storefront quotes convert KES using ExchangeRateService.
    |
    */

    'currencies' => [

        'KES' => [
            'symbol' => 'KSh',

            'portraits' => [
                'tier1' => 250,
                'tier2' => 190,
            ],

            'decors' => [
                'tier1' => 700,
                'tier2' => 500,
            ],

            'clocks' => [
                'tier1' => 700,
                'tier2' => 500,
            ],

            'delivery' => 300,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Business Rules
    |--------------------------------------------------------------------------
    */

    'bulk_threshold' => 5,

];
