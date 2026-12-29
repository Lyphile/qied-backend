<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pickup_record', function (Blueprint $table) {
            $table->dropUnique(['pickup_code', 'pickup_date']);
            $table->unique(['pickup_code', 'pickup_date', 'child_code']);
        });
    }

    public function down(): void
    {
        Schema::table('pickup_record', function (Blueprint $table) {
            $table->dropUnique(['pickup_code', 'pickup_date', 'child_code']);
            $table->unique(['pickup_code', 'pickup_date']);
        });
    }
};
