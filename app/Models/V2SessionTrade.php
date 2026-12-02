<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class V2SessionTrade extends Model
{
    protected $table = 'v2_session_trades';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'strike' => 'integer',
        'entry_spot' => 'float',
        'entry_opt_price' => 'float',
        'entry_lots' => 'integer',
        'exit_spot' => 'float',
        'exit_opt_price' => 'float',
        'pnl_points' => 'float',
        'pnl_rupees' => 'float',
        'entry_score' => 'integer',
        'oi_skew_at_entry' => 'float',
        'meta_json' => 'array',
    ];
}
