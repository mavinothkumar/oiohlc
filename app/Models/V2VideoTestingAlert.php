<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class V2VideoTestingAlert extends Model
{
    protected $table = 'v2_video_testing_alerts';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date'      => 'date:Y-m-d',
        'allow_execution' => 'boolean',
        'price'           => 'float',
        'sl_price'        => 'float',
        'target_price'    => 'float',
        'checklist_json'  => 'array',
        'metrics_json'    => 'array',
        'snapshot_json'   => 'array',
    ];
}
