<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification', function (Blueprint $table) {
            $table->id();
            $table->string('parent_code');
            $table->string('title');
            $table->text('message');
            $table->string('type')->default('general');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->foreign('parent_code')->references('parent_code')->on('parent')->onDelete('cascade');
            $table->index(['parent_code', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification');
    }
};
