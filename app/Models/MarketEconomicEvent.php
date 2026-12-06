<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketEconomicEvent extends Model
{
    protected $fillable = [
        'external_id',
        'title',
        'country',
        'region',
        'currency',
        'importance',
        'importance_label',
        'event_at',
        'event_date',
        'period',
        'unit',
        'forecast',
        'previous',
        'actual',
        'status',
        'outcome_status',
        'reaction_bias',
        'expected_reaction',
        'market_reaction',
        'description',
        'source',
        'pre_alert_sent_at',
    ];

    protected $casts = [
        'event_at'          => 'datetime',
        'event_date'        => 'date',
        'importance'        => 'integer',
        'pre_alert_sent_at' => 'datetime',
    ];
}
