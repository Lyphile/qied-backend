<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_record', function (Blueprint $table) {
            $table->string('sleep_start')->nullable()->after('medication_time');
            $table->string('sleep_end')->nullable()->after('sleep_start');
        });
    }

    public function down(): void
    {
        Schema::table('health_record', function (Blueprint $table) {
            $table->dropColumn(['sleep_start', 'sleep_end']);
        });
    }
};
