<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment', function (Blueprint $table): void {
            $table->string('payment_category')->default('billing');
        });

        Schema::table('payment_history', function (Blueprint $table): void {
            $table->string('payment_category')->default('billing');
        });
    }

    public function down(): void
    {
        Schema::table('payment_history', function (Blueprint $table): void {
            $table->dropColumn('payment_category');
        });

        Schema::table('payment', function (Blueprint $table): void {
            $table->dropColumn('payment_category');
        });
    }
};
