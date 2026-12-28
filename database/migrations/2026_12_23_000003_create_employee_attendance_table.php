<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_attendance', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code');
            $table->date('attendance_date');
            $table->string('status', 16);
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->foreign('employee_code')
                ->references('employee_code')
                ->on('employee')
                ->onDelete('cascade');
            $table->unique(['employee_code', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_attendance');
    }
};
