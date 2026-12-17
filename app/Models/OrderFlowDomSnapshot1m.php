<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFlowDomSnapshot1m extends Model
{
    protected $table = 'order_flow_dom_snapshots_1m';

    protected $fillable = [
        'symbol',
        'trade_date',
        'minute_time',
        'ltp',
        'best_bid',
        'best_ask',
        'spread',
        'cum_buy_qty',
        'cum_sell_qty',
        'cum_net_delta',
        'min_buy_qty',
        'min_sell_qty',
        'min_net_delta',
        'total_bid_depth',
        'total_ask_depth',
        'obi_ratio',
        'top_bid_walls_json',
        'top_ask_walls_json',
        'iceberg_count',
        'spoof_count',
        'wall_setup_signal',
        'wall_setup_price',
        'wall_setup_reason',
    ];

    protected $casts = [
        'trade_date'         => 'date:Y-m-d',
        'ltp'                => 'float',
        'best_bid'           => 'float',
        'best_ask'           => 'float',
        'spread'             => 'float',
        'cum_buy_qty'        => 'integer',
        'cum_sell_qty'       => 'integer',
        'cum_net_delta'      => 'integer',
        'min_buy_qty'        => 'integer',
        'min_sell_qty'       => 'integer',
        'min_net_delta'      => 'integer',
        'total_bid_depth'    => 'integer',
        'total_ask_depth'    => 'integer',
        'obi_ratio'          => 'float',
        'top_bid_walls_json' => 'array',
        'top_ask_walls_json' => 'array',
        'iceberg_count'      => 'integer',
        'spoof_count'        => 'integer',
        'wall_setup_price'   => 'float',
    ];
}
