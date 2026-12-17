<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VolumeProfileShapeSnapshot extends Model
{
    protected $table = 'volume_profile_shape_snapshots';

    protected $fillable = [
        'symbol',
        'trade_date',
        'bar_time',
        'open',
        'high',
        'low',
        'close',
        'volume',
        'net_delta',
        'cvd',
        'vwap',
        'shape',
        'shape_label',
        'confidence',
        'bias',
        'poc',
        'vah',
        'val',
        'thin_stem_level',
        'lvn_gap_low',
        'lvn_gap_high',
        'target_level',
        'hint_text',
        'rule_text',
        'alert_triggered',
        'alert_direction',
        'alert_score',
        'alert_title',
        'alert_reason',
        'sl_price',
        't1_price',
        't2_price',
        'bins_summary_json',
        'meta_json',
    ];

    protected $casts = [
        'trade_date'        => 'date:Y-m-d',
        'open'              => 'float',
        'high'              => 'float',
        'low'               => 'float',
        'close'             => 'float',
        'volume'            => 'integer',
        'net_delta'         => 'integer',
        'cvd'               => 'integer',
        'vwap'              => 'float',
        'confidence'        => 'integer',
        'poc'               => 'float',
        'vah'               => 'float',
        'val'               => 'float',
        'thin_stem_level'   => 'float',
        'lvn_gap_low'       => 'float',
        'lvn_gap_high'      => 'float',
        'target_level'      => 'float',
        'alert_triggered'   => 'boolean',
        'alert_score'       => 'integer',
        'sl_price'          => 'float',
        't1_price'          => 'float',
        't2_price'          => 'float',
        'bins_summary_json' => 'array',
        'meta_json'         => 'array',
    ];
}
