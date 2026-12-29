<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class GeneratorCode
{
    private const SEQUENCES = [
        'parent_code_seq',
        'child_code_seq',
        'health_code_seq',
        'pickup_code_seq',
        'program_code_seq',
        'permission_code_seq',
        'payment_code_seq',
    ];

    public function generateCode(string $nextval, string $prefix): string
    {
        if (! in_array($nextval, self::SEQUENCES, true)) {
            throw new \InvalidArgumentException('Sequence kode tidak dikenal.');
        }

        if (DB::getDriverName() === 'pgsql') {
            $number = DB::selectOne("SELECT nextval('{$nextval}') AS number")->number;
        } else {
            $number = DB::transaction(function () use ($nextval): int {
                DB::table('code_sequence_counters')->insertOrIgnore([
                    'sequence_name' => $nextval,
                    'value' => 0,
                ]);

                DB::table('code_sequence_counters')
                    ->where('sequence_name', $nextval)
                    ->lockForUpdate()
                    ->increment('value');

                return (int) DB::table('code_sequence_counters')
                    ->where('sequence_name', $nextval)
                    ->value('value');
            });
        }

        return $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }
}
