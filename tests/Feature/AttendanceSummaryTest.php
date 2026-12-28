<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AttendanceController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceSummaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! \in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('attendance');
        Schema::dropIfExists('child');
        Schema::create('child', function (Blueprint $table): void {
            $table->string('child_code')->primary();
            $table->string('parent_code');
        });
        Schema::create('attendance', function (Blueprint $table): void {
            $table->id();
            $table->string('child_code');
            $table->date('attendance_date');
            $table->string('status');
            $table->timestamps();
        });

        DB::table('child')->insert([
            'child_code' => 'CHD-TEST',
            'parent_code' => 'PRT-TEST',
        ]);
    }

    protected function tearDown(): void
    {
        if (\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::dropIfExists('attendance');
            Schema::dropIfExists('child');
        }

        parent::tearDown();
    }

    public function test_summary_uses_server_month_and_returns_today_permission_status(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(now()->setDate(2026, 7, 27)->setTime(12, 0));
        DB::table('attendance')->insert([
            $this->attendance('2026-07-05', 'hadir'),
            $this->attendance('2026-07-27', 'izin'),
            $this->attendance('2026-06-27', 'hadir'),
        ]);

        $response = app(AttendanceController::class)->summary(
            $this->request([
                'child_code' => 'CHD-TEST',
            ]),
        );

        $data = $response->getData(true);
        $this->assertSame(1, $data['present']);
        $this->assertSame(1, $data['permission']);
        $this->assertSame(0, $data['alpha']);
        $this->assertSame('izin', $data['today_status']);
        $this->assertSame(43200, $data['refresh_in_seconds']);
    }

    public function test_server_month_change_resets_counts_and_today_status(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(now()->setDate(2026, 7, 1)->setTime(0, 1));
        DB::table('attendance')->insert([
            $this->attendance('2026-06-27', 'hadir'),
        ]);

        $response = app(AttendanceController::class)->summary(
            $this->request([
                'child_code' => 'CHD-TEST',
            ]),
        );

        $data = $response->getData(true);
        $this->assertSame(0, $data['present']);
        $this->assertSame(0, $data['permission']);
        $this->assertSame(0, $data['sick']);
        $this->assertSame(0, $data['alpha']);
        $this->assertNull($data['today_status']);
    }

    private function attendance(string $date, string $status): array
    {
        return [
            'child_code' => 'CHD-TEST',
            'attendance_date' => $date,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function request(array $data): Request
    {
        $request = Request::create('/api/attendance/summary', 'GET', $data);
        $request->setUserResolver(
            fn () => (object) ['parent_code' => 'PRT-TEST'],
        );

        return $request;
    }
}
