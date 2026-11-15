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
        Schema::create('payment', function (Blueprint $table) {
            $table->string('payment_code')->unique()->primary();
            $table->string('child_code')->nullable();
            $table->string('nominal');
            $table->string('payment_method')->nullable();
            $table->string('payment_proof')->unique()->nullable();
            $table->boolean('is_pending')->default(false);
            $table->boolean('is_pay')->default(false);
            $table->timestamps();

            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment');
    }
};
