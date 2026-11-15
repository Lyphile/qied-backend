<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('child', function (Blueprint $table) {
            $table->string('child_code')->unique()->primary();
            $table->string('parent_code');
            $table->string('child_name')->unique();
            $table->enum('gender', ['laki-laki', 'perempuan']);
            $table->date('born_date');
            $table->string('birth_certificate')->unique();
            $table->string('family_card');
            $table->string('photo')->unique();
            $table->string('sleep_time');
            $table->string('how_to_calm_children');
            $table->string('unique_habits')->nullable();
            $table->timestamps();

            $table->foreign('parent_code')->references('parent_code')->on('parent')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('child');
    }
};
