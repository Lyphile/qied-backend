<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\EmployeeModel;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        EmployeeModel::updateOrCreate(
            ['email' => 'billing@daycare.test'],
            [
                'employee_code' => 'EMP-BILL-001',
                'name' => 'Pegawai Billing Dummy',
                'phone' => '081234567801',
                'password' => 'Daycare123!',
                'role' => 'billing',
                'is_active' => true,
            ]
        );

        EmployeeModel::updateOrCreate(
            ['email' => 'activity@daycare.test'],
            [
                'employee_code' => 'EMP-ACT-001',
                'name' => 'Pegawai Activity Dummy',
                'phone' => '081234567802',
                'password' => 'Daycare123!',
                'role' => 'activity',
                'is_active' => true,
            ]
        );

        EmployeeModel::updateOrCreate(
            ['email' => 'admin@daycare.test'],
            [
                'employee_code' => 'EMP-ADM-001',
                'name' => 'Pegawai Admin Dummy',
                'phone' => '081234567803',
                'password' => 'Daycare123!',
                'role' => 'admin',
                'is_active' => true,
            ]
        );
    }
}
