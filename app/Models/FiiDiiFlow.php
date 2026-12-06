<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FiiDiiFlow extends Model
{
    protected $fillable = [
        'trade_date',
        'fii_cash_buy',
        'fii_cash_sell',
        'fii_cash_net',
        'dii_cash_buy',
        'dii_cash_sell',
        'dii_cash_net',
        'fii_idx_fut_buy',
        'fii_idx_fut_sell',
        'fii_idx_fut_net',
        'fii_idx_fut_long_contracts',
        'fii_idx_fut_short_contracts',
        'fii_idx_fut_long_pct',
        'raw_payload',
    ];

    protected $casts = [
        'trade_date'                   => 'date',
        'fii_cash_buy'                 => 'float',
        'fii_cash_sell'                => 'float',
        'fii_cash_net'                 => 'float',
        'dii_cash_buy'                 => 'float',
        'dii_cash_sell'                => 'float',
        'dii_cash_net'                 => 'float',
        'fii_idx_fut_buy'              => 'float',
        'fii_idx_fut_sell'             => 'float',
        'fii_idx_fut_net'              => 'float',
        'fii_idx_fut_long_contracts'   => 'integer',
        'fii_idx_fut_short_contracts'  => 'integer',
        'fii_idx_fut_long_pct'         => 'float',
        'raw_payload'                  => 'array',
    ];
}
