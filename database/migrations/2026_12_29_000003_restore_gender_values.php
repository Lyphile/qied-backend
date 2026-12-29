<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->expandEncryptedTextColumns();

        $this->decryptColumn('parent', 'parent_code', 'gender');
        $this->decryptColumn('child', 'child_code', 'gender');
        $this->decryptColumn('parent', 'parent_code', 'photo');
        $this->decryptColumn('child', 'child_code', 'birth_certificate');
        $this->decryptColumn('child', 'child_code', 'family_card');
        $this->decryptColumn('child', 'child_code', 'photo');
        $this->decryptColumn('health', 'health_code', 'doctor_note');
        $this->decryptColumn('employee', 'employee_code', 'photo');
    }

    public function down(): void {}

    private function expandEncryptedTextColumns(): void
    {
        if (Schema::hasTable('child')) {
            Schema::table('child', function ($table): void {
                if (Schema::hasColumn('child', 'how_to_calm_children')) {
                    $table->text('how_to_calm_children')->change();
                }
                if (Schema::hasColumn('child', 'unique_habits')) {
                    $table->text('unique_habits')->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('health')) {
            Schema::table('health', function ($table): void {
                foreach ([
                    'blood_type',
                    'food_allergies',
                    'drug_allergies',
                    'disease_history',
                ] as $column) {
                    if (Schema::hasColumn('health', $column)) {
                        $table->text($column)->nullable()->change();
                    }
                }
            });
        }
    }

    private function decryptColumn(string $table, string $key, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        foreach (DB::table($table)->select([$key, $column])->get() as $row) {
            $value = $row->{$column};
            if ($value === null || $value === '') {
                continue;
            }

            try {
                $plaintext = Crypt::decryptString((string) $value);
            } catch (Throwable) {
                continue;
            }

            DB::table($table)->where($key, $row->{$key})->update([
                $column => $plaintext,
            ]);
        }
    }
};
