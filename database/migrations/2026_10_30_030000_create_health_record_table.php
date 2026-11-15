<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_record', function (Blueprint $table) {
            $table->id();
            $table->string('child_code');
            $table->date('record_date');
            $table->string('condition')->nullable();
            $table->string('bowel_movement')->nullable();
            $table->string('urination')->nullable();
            $table->string('medication')->nullable();
            $table->text('notes')->nullable();
            $table->string('recorded_by_employee_code')->nullable();
            $table->timestamps();

            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
            $table->unique(['child_code', 'record_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_record');
    }
};
