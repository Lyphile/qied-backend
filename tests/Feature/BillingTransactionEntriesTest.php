<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BillingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingTransactionEntriesTest extends TestCase
{
    public function test_each_payment_history_entry_is_returned_as_its_own_transaction(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('payment_history');
        Schema::dropIfExists('payment');
        Schema::dropIfExists('program');
        Schema::dropIfExists('child');
        Schema::dropIfExists('parent');

        Schema::create('parent', function (Blueprint $table): void {
            $table->string('parent_code')->primary();
            $table->string('name');
        });
        Schema::create('child', function (Blueprint $table): void {
            $table->string('child_code')->primary();
            $table->string('parent_code');
            $table->string('child_name');
            $table->string('photo')->nullable();
            $table->timestamps();
        });
        Schema::create('program', function (Blueprint $table): void {
            $table->string('program_code')->primary();
            $table->string('child_code');
            $table->string('program_type');
            $table->timestamps();
        });
        Schema::create('payment', function (Blueprint $table): void {
            $table->string('payment_code')->primary();
            $table->string('child_code');
            $table->decimal('nominal', 15, 2);
            $table->string('payment_category');
            $table->string('status');
            $table->date('due_date')->nullable();
            $table->string('billing_period')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('payment_history', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_code')->nullable();
            $table->string('parent_code');
            $table->string('child_code');
            $table->string('status');
            $table->string('payment_category')->default('billing');
            $table->decimal('nominal', 15, 2);
            $table->string('payment_method')->nullable();
            $table->string('payment_proof')->nullable();
            $table->string('payment_type')->nullable();
            $table->unsignedTinyInteger('installment_number')->nullable();
            $table->unsignedTinyInteger('installment_count')->nullable();
            $table->string('billing_period')->nullable();
            $table->date('due_date')->nullable();
            $table->text('billing_snapshot')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('parent')->insert([
            'parent_code' => 'PARENT-1',
            'name' => 'Orang Tua',
        ]);
        DB::table('child')->insert([
            'child_code' => 'CHILD-1',
            'parent_code' => 'PARENT-1',
            'child_name' => 'Anak Satu',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('program')->insert([
            'program_code' => 'PROGRAM-1',
            'child_code' => 'CHILD-1',
            'program_type' => 'Bulanan',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('payment')->insert([
            [
                'payment_code' => 'FEE-1',
                'child_code' => 'CHILD-1',
                'nominal' => 2000000,
                'payment_category' => 'initial_fee',
                'status' => 'waiting_verification',
                'due_date' => $now->toDateString(),
                'billing_period' => $now->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'payment_code' => 'BILL-1',
                'child_code' => 'CHILD-1',
                'nominal' => 2700000,
                'payment_category' => 'billing',
                'status' => 'waiting_verification',
                'due_date' => $now->toDateString(),
                'billing_period' => $now->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'payment_code' => 'BILL-2',
                'child_code' => 'CHILD-1',
                'nominal' => 2000000,
                'payment_category' => 'billing',
                'status' => 'unpaid',
                'due_date' => $now->toDateString(),
                'billing_period' => $now->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        DB::table('payment_history')->insert([
            [
                'payment_code' => 'FEE-1',
                'parent_code' => 'PARENT-1',
                'child_code' => 'CHILD-1',
                'status' => 'paid',
                'payment_category' => 'initial_fee',
                'nominal' => 666667,
                'payment_type' => 'installment',
                'installment_number' => 1,
                'installment_count' => 3,
                'submitted_at' => $now->copy()->subMinutes(3),
                'created_at' => $now->copy()->subMinutes(3),
                'updated_at' => $now,
            ],
            [
                'payment_code' => 'FEE-1',
                'parent_code' => 'PARENT-1',
                'child_code' => 'CHILD-1',
                'status' => 'waiting_verification',
                'payment_category' => 'initial_fee',
                'nominal' => 666667,
                'payment_type' => 'installment',
                'installment_number' => 2,
                'installment_count' => 3,
                'submitted_at' => $now->copy()->subMinute(),
                'created_at' => $now->copy()->subMinute(),
                'updated_at' => $now,
            ],
            [
                'payment_code' => 'BILL-1',
                'parent_code' => 'PARENT-1',
                'child_code' => 'CHILD-1',
                'status' => 'waiting_verification',
                'payment_category' => 'billing',
                'nominal' => 2700000,
                'payment_type' => 'full',
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $response = app(BillingController::class)->transactionEntries();
        $entries = $response->getData(true)['data'];
        $historyEntries = collect($entries)->filter(
            fn ($entry) => $entry['transaction_id'] !== null,
        );

        $this->assertCount(4, $entries);
        $this->assertSame(
            2,
            $historyEntries->where('payment_category', 'initial_fee')->count(),
        );
        $this->assertSame(
            1,
            $historyEntries->where('payment_category', 'billing')->count(),
        );
        $this->assertSame(
            [1, 2, 3],
            $historyEntries
                ->pluck('transaction_id')
                ->filter()
                ->sort()
                ->values()
                ->all(),
        );
        $this->assertSame(
            1,
            collect($entries)->where('payment_code', 'BILL-2')->count(),
        );

        Schema::dropIfExists('payment_history');
        Schema::dropIfExists('payment');
        Schema::dropIfExists('program');
        Schema::dropIfExists('child');
        Schema::dropIfExists('parent');
    }
}
