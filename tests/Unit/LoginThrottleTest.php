<?php

namespace Tests\Unit;

use App\Services\LoginThrottle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-30 00:00:00'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Cache::flush();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_lockout_level_allows_three_failed_attempts(): void
    {
        $throttle = new LoginThrottle;

        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertSame(60, $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertSame(60, $throttle->secondsRemaining('parent', 'parent@example.com', '192.0.2.1'));

        $this->advanceClock(61);
        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertSame(180, $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));

        $this->advanceClock(181);
        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
        $this->assertSame(300, $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.1', false));
    }

    public function test_a_failed_login_from_a_new_ip_locks_immediately_and_escalates(): void
    {
        $throttle = new LoginThrottle;

        $this->assertSame(60, $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.2', true));

        $this->advanceClock(61);
        $this->assertSame(180, $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.2', true));
    }

    public function test_lockout_state_is_separate_for_each_login_scope(): void
    {
        $throttle = new LoginThrottle;
        $throttle->recordFailedAttempt('parent', 'shared@example.com', '192.0.2.6', false);
        $throttle->recordFailedAttempt('parent', 'shared@example.com', '192.0.2.6', false);
        $this->assertSame(
            60,
            $throttle->recordFailedAttempt('parent', 'shared@example.com', '192.0.2.6', false),
        );

        $this->assertSame(0, $throttle->secondsRemaining('employee', 'shared@example.com', '192.0.2.6'));
        $this->assertNull(
            $throttle->recordFailedAttempt('employee', 'shared@example.com', '192.0.2.6', false),
        );
    }

    public function test_it_detects_ip_changes_without_storing_plain_ip_addresses(): void
    {
        $throttle = new LoginThrottle;
        $previousIpHash = $throttle->hashIp('192.0.2.4');

        $this->assertSame(64, strlen($previousIpHash));
        $this->assertFalse($throttle->ipDiffersFromLastLogin(null, $previousIpHash));
        $this->assertFalse($throttle->ipDiffersFromLastLogin(
            $previousIpHash,
            $throttle->hashIp('192.0.2.4'),
        ));
        $this->assertTrue($throttle->ipDiffersFromLastLogin(
            $previousIpHash,
            $throttle->hashIp('192.0.2.5'),
        ));
    }

    public function test_successful_login_clears_the_lockout_progression(): void
    {
        $throttle = new LoginThrottle;
        $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.3', false);
        $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.3', false);
        $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.3', false);

        $this->advanceClock(61);
        $throttle->clear('parent', 'parent@example.com', '192.0.2.3');

        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.3', false));
        $this->assertNull($throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.3', false));
        $this->assertSame(60, $throttle->recordFailedAttempt('parent', 'parent@example.com', '192.0.2.3', false));
    }

    private function advanceClock(int $seconds): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
    }
}
