<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasOrderAuditTrail;

class DecorOrder extends Model
{
    use HasFactory;
    use HasOrderAuditTrail;

    protected $table = 'clock_orders';

    protected $fillable = [
        'name',
        'phone',
        'location',
        'items',
        'total_price',
        'status',
        'currency',
        'exchange_rate',
        'rate_date',
        'rate_source',
        'is_paid',
        'user_id',
        'checkout_reference',
        'order_number',
        'customer_email',
        'subtotal',
        'delivery_fee',
        'item_snapshot',
        'payment_method',
        'payment_amount',
        'payment_currency',
        'payment_status',
        'payment_reference',
        'fulfillment_status',
        'paid_at',
        'cancelled_at',
        'admin_notes',
    ];

    protected $casts = [
        'items' => 'array',
        'total_price' => 'decimal:2',
        'is_paid' => 'boolean',
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'exchange_rate' => 'decimal:8',
        'rate_date' => 'date',
        'payment_amount' => 'decimal:2',
        'item_snapshot' => 'array',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
