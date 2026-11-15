<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $sequences = [
        'parent_code_seq',
        'child_code_seq',
        'health_code_seq',
        'pickup_code_seq',
        'program_code_seq',
        'permission_code_seq',
        'payment_code_seq',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->sequences as $sequence) {
            DB::statement("CREATE SEQUENCE IF NOT EXISTS {$sequence} START WITH 1 INCREMENT BY 1");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_reverse($this->sequences) as $sequence) {
            DB::statement("DROP SEQUENCE IF EXISTS {$sequence}");
        }
    }
};
