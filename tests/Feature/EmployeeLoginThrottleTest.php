<?php

namespace Tests\Feature;

use App\Services\LoginThrottle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EmployeeLoginThrottleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('employee');
        Schema::create('employee', function (Blueprint $table): void {
            $table->string('employee_code')->primary();
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->string('last_login_ip_hash', 64)->nullable();
            $table->timestamps();
        });
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-30 00:00:00'));
    }

    protected function tearDown(): void
    {
        if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::dropIfExists('employee');
        }
        Cache::flush();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_employee_login_locks_after_three_then_two_failed_attempts(): void
    {
        $first = $this->login('missing@example.com', 'wrong', '192.0.2.10');
        $second = $this->login('missing@example.com', 'wrong', '192.0.2.10');
        $third = $this->login('missing@example.com', 'wrong', '192.0.2.10');

        $first->assertUnauthorized();
        $second->assertUnauthorized();
        $third->assertTooManyRequests();
        $this->assertSame(60, $third->json('retry_after_seconds'));

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->login('missing@example.com', 'wrong', '192.0.2.10')->assertUnauthorized();
        $this->login('missing@example.com', 'wrong', '192.0.2.10')->assertUnauthorized();
        $sixth = $this->login('missing@example.com', 'wrong', '192.0.2.10');

        $sixth->assertTooManyRequests();
        $this->assertSame(180, $sixth->json('retry_after_seconds'));
    }

    public function test_failed_login_from_ip_other_than_last_success_locks_immediately(): void
    {
        $throttle = app(LoginThrottle::class);
        DB::table('employee')->insert([
            'employee_code' => 'EMP-TEST',
            'email' => 'staff@example.com',
            'password' => bcrypt('correct-password'),
            'is_active' => true,
            'last_login_ip_hash' => $throttle->hashIp('192.0.2.11'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->login('staff@example.com', 'wrong', '192.0.2.12');

        $response->assertTooManyRequests();
        $this->assertSame(60, $response->json('retry_after_seconds'));
    }

    public function test_password_input_is_limited_to_255_characters(): void
    {
        $response = $this->login('staff@example.com', str_repeat('x', 256), '192.0.2.13');

        $response->assertUnprocessable();
    }

    private function login(string $email, string $password, string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/employee/login', ['email' => $email, 'password' => $password]);
    }
}
