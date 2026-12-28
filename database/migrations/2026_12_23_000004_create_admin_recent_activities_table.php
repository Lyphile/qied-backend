<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_recent_activities', function (Blueprint $table) {
            $table->id();
            $table->string('activity_type', 32);
            $table->string('source_id');
            $table->timestamps();

            $table->unique(['activity_type', 'source_id']);
            $table->index('created_at');
        });

        $cutoff = now()->subDay();
        $activities = DB::table('permission')
            ->where('created_at', '>=', $cutoff)
            ->get(['permission_code', 'created_at'])
            ->map(fn ($record) => [
                'activity_type' => 'permission',
                'source_id' => (string) $record->permission_code,
                'created_at' => $record->created_at,
                'updated_at' => $record->created_at,
            ]);

        $activities = $activities->concat(
            DB::table('pickup_record')
                ->where('created_at', '>=', $cutoff)
                ->get(['id', 'created_at'])
                ->map(fn ($record) => [
                    'activity_type' => 'pickup',
                    'source_id' => (string) $record->id,
                    'created_at' => $record->created_at,
                    'updated_at' => $record->created_at,
                ]),
        );

        foreach ($activities->chunk(500) as $batch) {
            DB::table('admin_recent_activities')->insert($batch->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_recent_activities');
    }
};
