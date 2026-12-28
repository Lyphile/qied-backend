<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parent', function (Blueprint $table) {
            $table->string('security_question')->nullable();
            $table->string('security_answer')->nullable();
            $table->unsignedTinyInteger('security_failed_attempts')->default(0);
            $table->unsignedTinyInteger('security_answer_attempts')->default(0);
            $table->timestamp('security_locked_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parent', function (Blueprint $table) {
            $table->dropColumn([
                'security_question',
                'security_answer',
                'security_failed_attempts',
                'security_answer_attempts',
                'security_locked_until',
            ]);
        });
    }
};
