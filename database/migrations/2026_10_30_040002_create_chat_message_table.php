<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_message', function (Blueprint $table) {
            $table->id();
            $table->string('parent_code')->nullable();
            $table->string('employee_code')->nullable();
            $table->string('sender_type');
            $table->text('message');
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            $table->foreign('parent_code')->references('parent_code')->on('parent')->onDelete('cascade');
            $table->foreign('employee_code')->references('employee_code')->on('employee')->onDelete('cascade');
            $table->index(['parent_code', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_message');
    }
};
