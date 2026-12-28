<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BillingController;
use App\Models\PaymentModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingInitialFeePersistenceTest extends TestCase
{
    public function test_approving_initial_fee_persists_paid_status_on_child(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('notification');
        Schema::dropIfExists('parent');
        Schema::dropIfExists('payment_history');
        Schema::dropIfExists('payment');
        Schema::dropIfExists('child');

        Schema::create('child', function (Blueprint $table): void {
            $table->string('child_code')->primary();
            $table->string('parent_code')->nullable();
            $table->string('child_name');
            $table->boolean('initial_fee_paid')->default(false);
            $table->timestamps();
        });
        Schema::create('parent', function (Blueprint $table): void {
            $table->string('parent_code')->primary();
        });
        Schema::create('payment', function (Blueprint $table): void {
            $table->string('payment_code')->primary();
            $table->string('child_code');
            $table->decimal('nominal', 15, 2);
            $table->string('payment_category');
            $table->string('status');
            $table->boolean('is_pay')->default(false);
            $table->boolean('is_pending')->default(true);
            $table->dateTime('paid_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('payment_history', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_code');
            $table->string('status');
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
        });
        Schema::create('notification', function (Blueprint $table): void {
            $table->id();
            $table->string('parent_code')->nullable();
            $table->string('title');
            $table->text('message');
            $table->string('type');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
        });

        DB::table('child')->insert([
            'child_code' => 'CHILD-1',
            'parent_code' => 'PARENT-1',
            'child_name' => 'Anak Satu',
            'initial_fee_paid' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payment')->insert([
            'payment_code' => 'FEE-1',
            'child_code' => 'CHILD-1',
            'nominal' => 2000000,
            'payment_category' => 'initial_fee',
            'status' => 'waiting_verification',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(BillingController::class)->approve(PaymentModel::findOrFail('FEE-1'));

        $this->assertTrue((bool) DB::table('child')
            ->where('child_code', 'CHILD-1')
            ->value('initial_fee_paid'));

        Carbon::setTestNow(now()->addMonths(2));
        try {
            $children = app(BillingController::class)->children()->getData(true);
            $this->assertTrue($children[0]['initial_fee_paid']);
        } finally {
            Carbon::setTestNow();
        }

        Schema::dropIfExists('notification');
        Schema::dropIfExists('parent');
        Schema::dropIfExists('payment_history');
        Schema::dropIfExists('payment');
        Schema::dropIfExists('child');
    }
}
