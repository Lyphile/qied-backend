<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permission', function (Blueprint $table) {
            $table->string('child_code')->nullable()->after('parent_code');
            $table->foreign('child_code')->references('child_code')->on('child')->nullOnDelete();
            $table->index('child_code');
        });
    }

    public function down(): void
    {
        Schema::table('permission', function (Blueprint $table) {
            $table->dropForeign(['child_code']);
            $table->dropIndex(['child_code']);
            $table->dropColumn('child_code');
        });
    }
};
