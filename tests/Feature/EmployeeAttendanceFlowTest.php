<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\EmployeeAttendanceController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EmployeeAttendanceFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('employee_attendance');
        Schema::create('employee_attendance', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_code');
            $table->date('attendance_date');
            $table->string('status', 16);
            $table->text('reason')->nullable();
            $table->timestamp('arrival_at')->nullable();
            $table->timestamp('departure_at')->nullable();
            $table->string('attachment_path')->nullable();
            $table->timestamps();
            $table->unique(['employee_code', 'attendance_date']);
        });
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        if (\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::dropIfExists('employee_attendance');
        }
        parent::tearDown();
    }

    public function test_hadir_attendance_records_datang_then_pulang(): void
    {
        $controller = app(EmployeeAttendanceController::class);

        $this->assertConflict(fn () => $controller->store($this->request([
            'status' => 'hadir',
            'attendance_type' => 'pulang',
        ])));

        $arrival = $controller->store($this->request([
            'status' => 'hadir',
            'attendance_type' => 'datang',
        ]));
        $this->assertSame(201, $arrival->getStatusCode());
        $this->assertNotNull($arrival->getData(true)['arrival_at']);
        $this->assertNull($arrival->getData(true)['departure_at']);

        $this->assertConflict(fn () => $controller->store($this->request([
            'status' => 'hadir',
            'attendance_type' => 'datang',
        ])));

        $departure = $controller->store($this->request([
            'status' => 'hadir',
            'attendance_type' => 'pulang',
        ]));
        $this->assertSame(200, $departure->getStatusCode());
        $this->assertNotNull($departure->getData(true)['arrival_at']);
        $this->assertNotNull($departure->getData(true)['departure_at']);

        $this->assertConflict(fn () => $controller->store($this->request([
            'status' => 'hadir',
            'attendance_type' => 'pulang',
        ])));
    }

    public function test_izin_closes_the_day_and_stores_optional_supporting_file(): void
    {
        $attachment = UploadedFile::fake()->create(
            'surat-izin.pdf',
            5,
            'application/pdf',
        );
        $response = app(EmployeeAttendanceController::class)->store(
            $this->request(
                ['status' => 'izin', 'reason' => 'Sedang sakit'],
                ['attachment' => $attachment],
            ),
        );

        $this->assertSame(201, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertSame('izin', $data['status']);
        $this->assertSame('Sedang sakit', $data['reason']);
        $this->assertNotEmpty($data['attachment_path']);
        Storage::disk('public')->assertExists($data['attachment_path']);

        $this->assertConflict(fn () => app(EmployeeAttendanceController::class)
            ->store($this->request([
                'status' => 'hadir',
                'attendance_type' => 'datang',
            ])));
    }

    public function test_izin_does_not_require_a_supporting_file(): void
    {
        $response = app(EmployeeAttendanceController::class)->store(
            $this->request(['status' => 'izin', 'reason' => 'Ada keperluan']),
        );

        $this->assertSame(201, $response->getStatusCode());
        $this->assertNull($response->getData(true)['attachment_path']);
    }

    private function request(array $data, array $files = []): Request
    {
        $request = Request::create('/api/employee-attendance', 'POST', $data, [], $files);
        $request->setUserResolver(
            fn () => (object) ['employee_code' => 'EMP-TEST'],
        );

        return $request;
    }

    private function assertConflict(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected attendance request to be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
    }
}
