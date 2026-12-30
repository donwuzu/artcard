<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAttempt extends Model
{
    protected $fillable = [
        'reference', 'checkout_reference', 'provider', 'amount', 'currency', 'status',
        'provider_reference', 'provider_response', 'failure_message', 'initiated_at', 'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'provider_response' => 'array',
        'initiated_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
