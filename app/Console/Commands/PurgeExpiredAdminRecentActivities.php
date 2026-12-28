<?php

namespace App\Console\Commands;

use App\Models\AdminRecentActivityModel;
use Illuminate\Console\Command;

class PurgeExpiredAdminRecentActivities extends Command
{
    protected $signature = 'admin:purge-recent-activities';

    protected $description = 'Hapus feed aktivitas terakhir admin yang berumur lebih dari satu hari';

    public function handle(): int
    {
        AdminRecentActivityModel::purgeExpired();

        return self::SUCCESS;
    }
}
