<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('health', function (Blueprint $table) {
            $table->string('health_code')->unique()->primary();
            $table->string('child_code')->unique();
            $table->string('blood_type')->nullable();
            $table->string('food_allergies')->nullable();
            $table->string('drug_allergies')->nullable();
            $table->string('disease_history')->nullable();
            $table->string('doctor_note')->nullable();
            $table->timestamps();

            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('health');
    }
};
