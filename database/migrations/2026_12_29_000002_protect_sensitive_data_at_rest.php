<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $this->moveSensitiveFiles();

        $this->expandEncryptedTextColumns();

        $this->encryptRows('parent', ['relationship']);
        $this->encryptRows('child', [
            'sleep_time',
            'how_to_calm_children',
            'unique_habits',
        ]);
        $this->encryptRows('health', [
            'blood_type',
            'food_allergies',
            'drug_allergies',
            'disease_history',
        ]);
    }

    public function down(): void
    {
        // Encrypted database values must remain encrypted. Reversing this migration
        // automatically would expose sensitive personal data.
    }

    private function encryptRows(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $rows = DB::table($table)->get();
        foreach ($rows as $row) {
            $updates = [];
            foreach ($columns as $column) {
                $value = $row->{$column} ?? null;
                if ($value === null || $value === '') {
                    continue;
                }

                $value = (string) $value;
                if ($this->isEncrypted($value)) {
                    continue;
                }

                $updates[$column] = Crypt::encryptString($value);
            }

            if ($updates !== []) {
                $primaryKey = match ($table) {
                    'parent' => 'parent_code',
                    'child' => 'child_code',
                    'health' => 'health_code',
                    'employee' => 'employee_code',
                };
                DB::table($table)
                    ->where($primaryKey, $row->{$primaryKey})
                    ->update($updates);
            }
        }
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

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

    private function moveSensitiveFiles(): void
    {
        $paths = collect();

        if (Schema::hasTable('child')) {
            $paths = $paths->merge(DB::table('child')
                ->select(['birth_certificate', 'family_card', 'photo'])
                ->get()
                ->flatMap(fn ($row) => [
                    $row->birth_certificate,
                    $row->family_card,
                    $row->photo,
                ]));
        }
        if (Schema::hasTable('health')) {
            $paths = $paths->merge(DB::table('health')
                ->select(['doctor_note'])
                ->get()
                ->pluck('doctor_note'));
        }
        if (Schema::hasTable('parent')) {
            $paths = $paths->merge(DB::table('parent')
                ->select(['photo'])
                ->get()
                ->pluck('photo'));
        }
        if (Schema::hasTable('employee')) {
            $paths = $paths->merge(DB::table('employee')
                ->select(['photo'])
                ->get()
                ->pluck('photo'));
        }
        if (Schema::hasTable('pickup')) {
            $paths = $paths->merge(DB::table('pickup')
                ->select(['photo'])
                ->get()
                ->pluck('photo'));
        }
        if (Schema::hasTable('chat_message')) {
            $paths = $paths->merge(DB::table('chat_message')
                ->select(['photo'])
                ->get()
                ->pluck('photo'));
        }
        if (Schema::hasTable('payment')) {
            $paths = $paths->merge(DB::table('payment')
                ->select(['payment_proof'])
                ->get()
                ->pluck('payment_proof'));
        }

        $paths = $paths
            ->filter()
            ->map(fn ($path) => str_replace('\\', '/', (string) $path))
            ->filter(fn ($path) => $this->isSensitivePath($path))
            ->unique();

        foreach ($paths as $path) {
            if (! Storage::disk('public')->exists($path)) {
                continue;
            }

            if (! Storage::disk('local')->exists($path)) {
                Storage::disk('local')->put(
                    $path,
                    Storage::disk('public')->get($path),
                );
            }
            Storage::disk('public')->delete($path);
        }
    }

    private function isSensitivePath(string $path): bool
    {
        return collect([
            'document/birth_certificate/',
            'document/family_card/',
            'document/doctor_note/',
            'photos/children/',
            'photos/parents/',
            'photos/pickup/',
            'photo/pickup/',
            'photos/employees/',
            'photos/chat/',
            'photo/payment_proof/',
        ])->contains(fn (string $prefix) => str_starts_with($path, $prefix));
    }
};
