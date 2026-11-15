<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class GeneratorCode {
    public function generateCode($nextval, $prefix) {
        $sequences = [
            'parent_code_seq', 'child_code_seq', 'health_code_seq',
            'pickup_code_seq', 'program_code_seq', 'permission_code_seq',
            'payment_code_seq',
        ];

        if (!in_array($nextval, $sequences, true)) {
            throw new \InvalidArgumentException('Sequence kode tidak dikenal.');
        }

        $sequence = DB::selectOne("SELECT nextval('{$nextval}') AS number");
        $code = $prefix.str_pad((string) $sequence->number, 3, '0', STR_PAD_LEFT);

        return $code;
    }
}
