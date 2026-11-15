<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_record', function (Blueprint $table) {
            $table->id();
            $table->string('pickup_code');
            $table->string('child_code');
            $table->date('pickup_date');
            $table->string('status')->default('pending');
            $table->dateTime('picked_up_at')->nullable();
            $table->string('verified_by_employee_code')->nullable();
            $table->timestamps();

            $table->foreign('pickup_code')->references('pickup_code')->on('pickup')->onDelete('cascade');
            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
            $table->unique(['pickup_code', 'pickup_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_record');
    }
};
