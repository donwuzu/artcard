<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderEvent extends Model
{
    protected $fillable = [
        'order_type', 'order_id', 'actor_id', 'event_type',
        'from_state', 'to_state', 'details',
    ];

    protected $casts = ['details' => 'array'];
}
