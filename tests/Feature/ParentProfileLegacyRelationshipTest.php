<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ParentController;
use App\Models\ParentModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ParentProfileLegacyRelationshipTest extends TestCase
{
    public function test_profile_encrypts_the_database_default_relationship_before_serializing(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('parent');
        Schema::create('parent', function (Blueprint $table): void {
            $table->string('parent_code')->primary();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            $table->string('relationship')->default('N/A');
            $table->string('password');
            $table->timestamps();
        });

        try {
            DB::table('parent')->insert([
                'parent_code' => 'PRT001',
                'name' => 'Parent',
                'email' => 'parent@example.test',
                'phone' => '08123456789',
                'password' => 'password-hash',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $request = Request::create('/api/profile', 'GET');
            $request->setUserResolver(fn () => ParentModel::findOrFail('PRT001'));

            $response = app(ParentController::class)->profile($request);

            $this->assertSame('N/A', $response->getData()->relationship);
            $this->assertNotSame('N/A', DB::table('parent')->value('relationship'));
        } finally {
            Schema::dropIfExists('parent');
        }
    }
}
