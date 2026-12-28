<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminRecentActivityModel extends Model
{
    protected $table = 'admin_recent_activities';

    protected $fillable = [
        'activity_type',
        'source_id',
    ];

    public static function purgeExpired(): void
    {
        self::where('created_at', '<', now()->subDay())->delete();
    }
}
