<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment', function (Blueprint $table) {
            $table->string('status')->default('unpaid')->after('is_pay');
            $table->string('billing_period')->nullable()->after('status');
            $table->date('due_date')->nullable()->after('billing_period');
            $table->text('description')->nullable()->after('due_date');
            $table->text('rejection_reason')->nullable()->after('description');
            $table->dateTime('paid_at')->nullable()->after('rejection_reason');
            $table->dateTime('rejected_at')->nullable()->after('paid_at');
            $table->string('created_by_employee_code')->nullable()->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('payment', function (Blueprint $table) {
            $table->dropColumn([
                'status', 'billing_period', 'due_date', 'description',
                'rejection_reason', 'paid_at', 'rejected_at',
                'created_by_employee_code'
            ]);
        });
    }
};
