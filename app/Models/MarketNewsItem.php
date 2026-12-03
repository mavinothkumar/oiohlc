<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketNewsItem extends Model
{
    protected $fillable = [
        'region',
        'source',
        'title',
        'url',
        'url_hash',
        'summary',
        'category',
        'sentiment',
        'trend_score',
        'published_at',
        'fetched_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'fetched_at'   => 'datetime',
        'trend_score'  => 'integer',
    ];
}
