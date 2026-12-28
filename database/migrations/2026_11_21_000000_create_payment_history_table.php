<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_history', function (Blueprint $table) {
            $table->id();
            $table->string('payment_code')->nullable()->index();
            $table->string('parent_code')->index();
            $table->string('child_code')->index();
            $table->string('status')->default('waiting_verification');
            $table->decimal('nominal', 15, 2)->default(0);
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
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_history');
    }
};
