<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance', function (Blueprint $table) {
            $table->id();
            $table->string('child_code');
            $table->date('attendance_date');
            $table->string('status');
            $table->timestamps();

            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
            $table->unique(['child_code', 'attendance_date']);
            $table->index(['child_code', 'attendance_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance');
    }
};
