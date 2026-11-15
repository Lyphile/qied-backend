<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_record', function (Blueprint $table) {
            $table->id();
            $table->string('child_code');
            $table->date('record_date');
            $table->enum('category', ['makan', 'snack', 'susu']);
            $table->string('menu')->nullable();
            $table->string('status')->nullable();
            $table->text('notes')->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();

            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
            $table->index(['child_code', 'record_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_record');
    }
};
