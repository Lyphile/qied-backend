<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('islamic_progress', function (Blueprint $table) {
            $table->id();
            $table->string('child_code');
            $table->string('category');
            $table->string('iqra')->nullable();
            $table->unsignedInteger('verse')->nullable();
            $table->string('practice_type')->nullable();
            $table->string('practice_name')->nullable();
            $table->string('progress')->nullable();
            $table->timestamps();
            $table->foreign('child_code')->references('child_code')->on('child')->onDelete('cascade');
            $table->index(['child_code', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('islamic_progress');
    }
};
