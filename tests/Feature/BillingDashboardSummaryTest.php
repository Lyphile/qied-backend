<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BillingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingDashboardSummaryTest extends TestCase
{
    public function test_dashboard_summarizes_payment_statuses_and_current_month_paid_records(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('payment');
        Schema::dropIfExists('child');
        Schema::create('child', function (Blueprint $table): void {
            $table->string('child_code')->primary();
        });
        Schema::create('payment', function (Blueprint $table): void {
            $table->string('payment_code')->primary();
            $table->string('child_code')->nullable();
            $table->decimal('nominal', 15, 2)->default(0);
            $table->string('status');
            $table->date('due_date')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        $today = today()->toDateString();
        DB::table('payment')->insert([
            [
                'payment_code' => 'VERIFY-TODAY',
                'status' => 'waiting_verification',
                'nominal' => 100,
                'due_date' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payment_code' => 'UNPAID-TODAY',
                'status' => 'unpaid',
                'nominal' => 200,
                'due_date' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payment_code' => 'REJECTED-TODAY',
                'status' => 'rejected',
                'nominal' => 300,
                'due_date' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payment_code' => 'PAID-THIS-MONTH',
                'status' => 'paid',
                'nominal' => 450,
                'due_date' => now()->subMonth()->toDateString(),
                'paid_at' => now()->startOfMonth()->addDay(),
                'created_at' => now()->subMonth(),
                'updated_at' => now(),
            ],
            [
                'payment_code' => 'PAID-LAST-MONTH',
                'status' => 'paid',
                'nominal' => 900,
                'due_date' => now()->subMonths(2)->toDateString(),
                'paid_at' => now()->subMonth()->startOfMonth()->addDay(),
                'created_at' => now()->subMonths(2),
                'updated_at' => now()->subMonth(),
            ],
        ]);

        $data = app(BillingController::class)->dashboard()->getData(true);

        $this->assertSame(1, $data['waiting_verification']);
        $this->assertSame(2, $data['unpaid']);
        $this->assertSame(1, $data['paid_month']);
        $this->assertSame(450.0, $data['paid_total']);

        Schema::dropIfExists('payment');
        Schema::dropIfExists('child');
    }
}
