<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurgeExpiredIslamicProgressTest extends TestCase
{
    public function test_it_deletes_records_older_than_one_month_only(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('islamic_progress');
        Schema::create('islamic_progress', function (Blueprint $table): void {
            $table->id();
            $table->string('child_code');
            $table->string('category');
            $table->timestamps();
        });

        $expiredId = DB::table('islamic_progress')->insertGetId([
            'child_code' => 'CH001',
            'category' => 'hafalan',
            'created_at' => now()->subMonth()->subDay(),
            'updated_at' => now()->subMonth()->subDay(),
        ]);
        $recentId = DB::table('islamic_progress')->insertGetId([
            'child_code' => 'CH001',
            'category' => 'ngaji',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('activity:purge-expired-islamic-progress')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('islamic_progress', ['id' => $expiredId]);
        $this->assertDatabaseHas('islamic_progress', ['id' => $recentId]);

        Schema::dropIfExists('islamic_progress');
    }
}
