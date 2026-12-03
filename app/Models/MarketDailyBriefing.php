<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketDailyBriefing extends Model
{
    protected $fillable = [
        'briefing_date',
        'summary_title',
        'payload',
        'notified_at',
        'acknowledged_at',
        'channels_sent',
    ];

    protected $casts = [
        'briefing_date'   => 'date',
        'payload'         => 'array',
        'channels_sent'   => 'array',
        'notified_at'     => 'datetime',
        'acknowledged_at' => 'datetime',
    ];
}
