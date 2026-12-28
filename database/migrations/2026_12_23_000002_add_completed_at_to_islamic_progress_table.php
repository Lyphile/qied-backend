<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('islamic_progress', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable();
        });

        DB::table('islamic_progress')
            ->where('progress', 'Selesai')
            ->update(['completed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('islamic_progress', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
