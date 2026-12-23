<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformWebsiteStats extends Model
{
    protected $table = 'platform_website_stats';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'website_visitors' => 'integer',
            'website_visitors_today' => 'integer',
            'website_visitors_today_date' => 'date',
            'website_visitors_this_week' => 'integer',
            'website_visitors_week_start' => 'date',
            'website_visitors_this_month' => 'integer',
            'website_visitors_month_start' => 'date',
        ];
    }
}
