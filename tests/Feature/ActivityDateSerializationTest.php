<?php

namespace Tests\Feature;

use App\Models\ActivityModel;
use Tests\TestCase;

class ActivityDateSerializationTest extends TestCase
{
    public function test_schedule_date_serializes_as_a_date_without_timezone_conversion(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $activity = new ActivityModel;
        $activity->activity_date = '2026-12-29';

        $this->assertSame('2026-12-29', $activity->toArray()['activity_date']);
    }
}
