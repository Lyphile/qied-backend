<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_message', function (Blueprint $table) {
            $table->timestamp('parent_hidden_at')->nullable()->after('admin_hidden_at');
        });
    }

    public function down(): void
    {
        Schema::table('chat_message', function (Blueprint $table) {
            $table->dropColumn('parent_hidden_at');
        });
    }
};
