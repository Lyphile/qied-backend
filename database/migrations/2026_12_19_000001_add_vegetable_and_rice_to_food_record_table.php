<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_record', function (Blueprint $table) {
            $table->string('vegetable')->nullable()->after('menu');
            $table->string('rice')->nullable()->after('vegetable');
        });
    }

    public function down(): void
    {
        Schema::table('food_record', function (Blueprint $table) {
            $table->dropColumn(['vegetable', 'rice']);
        });
    }
};
