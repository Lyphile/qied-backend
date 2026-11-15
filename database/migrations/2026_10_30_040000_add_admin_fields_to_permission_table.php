<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permission', function (Blueprint $table) {
            $table->string('status')->default('pending')->after('reason_permission');
            $table->text('review_note')->nullable()->after('status');
            $table->string('reviewed_by_employee_code')->nullable()->after('review_note');
            $table->dateTime('reviewed_at')->nullable()->after('reviewed_by_employee_code');
        });
    }

    public function down(): void
    {
        Schema::table('permission', function (Blueprint $table) {
            $table->dropColumn(['status', 'review_note', 'reviewed_by_employee_code', 'reviewed_at']);
        });
    }
};
