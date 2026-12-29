<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $sequences = [
        'parent_code_seq' => ['parent', 'parent_code'],
        'child_code_seq' => ['child', 'child_code'],
        'health_code_seq' => ['health', 'health_code'],
        'pickup_code_seq' => ['pickup', 'pickup_code'],
        'program_code_seq' => ['program', 'program_code'],
        'permission_code_seq' => ['permission', 'permission_code'],
        'payment_code_seq' => ['payment', 'payment_code'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            return;
        }

        Schema::create('code_sequence_counters', function (Blueprint $table): void {
            $table->string('sequence_name')->primary();
            $table->unsignedBigInteger('value')->default(0);
        });

        foreach ($this->sequences as $sequence => [$table, $column]) {
            $value = 0;
            if (Schema::hasTable($table)) {
                foreach (DB::table($table)->pluck($column) as $code) {
                    if (preg_match('/(\d+)$/', (string) $code, $matches) === 1) {
                        $value = max($value, (int) $matches[1]);
                    }
                }
            }

            DB::table('code_sequence_counters')->insert([
                'sequence_name' => $sequence,
                'value' => $value,
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::dropIfExists('code_sequence_counters');
        }
    }
};
