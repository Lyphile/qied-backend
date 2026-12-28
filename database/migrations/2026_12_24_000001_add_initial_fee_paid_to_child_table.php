<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('child', function (Blueprint $table): void {
            $table->boolean('initial_fee_paid')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('child', function (Blueprint $table): void {
            $table->dropColumn('initial_fee_paid');
        });
    }
};
