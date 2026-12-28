<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('employee_notification', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code');
            $table->string('title');
            $table->text('message');
            $table->string('type')->default('payment');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['employee_code', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_notification');
    }
};
