<?php

namespace App\Console\Commands;

use App\Models\IslamicProgressModel;
use Illuminate\Console\Command;

class PurgeExpiredIslamicProgress extends Command
{
    protected $signature = 'activity:purge-expired-islamic-progress';

    protected $description = 'Hapus riwayat Islami yang berumur lebih dari satu bulan';

    public function handle(): int
    {
        IslamicProgressModel::where('created_at', '<', now()->subMonth())->delete();

        return self::SUCCESS;
    }
}
