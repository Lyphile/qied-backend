<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payment', 'due_time')) {
            Schema::table('payment', function (Blueprint $table) {
                $table->dropColumn('due_time');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('payment', 'due_time')) {
            Schema::table('payment', function (Blueprint $table) {
                $table->string('due_time')->nullable()->after('due_date');
            });
        }
    }
};
