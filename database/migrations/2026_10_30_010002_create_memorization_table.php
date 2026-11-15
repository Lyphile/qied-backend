<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memorization', function (Blueprint $table) {
            $table->id();
            $table->string('child_code');
            $table->string('surah');
            $table->unsignedInteger('total_verses')->nullable();
            $table->unsignedInteger('memorized_verses')->default(0);
            $table->string('status')->default('belum selesai');
            $table->date('recorded_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
            $table->index(['child_code', 'recorded_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorization');
    }
};
