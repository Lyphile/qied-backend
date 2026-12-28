<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AdminController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminDashboardSummaryTest extends TestCase
{
    public function test_dashboard_counts_today_pending_permissions_and_unread_chat_tiles(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('permission');
        Schema::dropIfExists('parent');
        Schema::dropIfExists('child');
        Schema::dropIfExists('pickup_record');
        Schema::dropIfExists('chat_message');

        Schema::create('permission', function (Blueprint $table): void {
            $table->string('permission_code')->primary();
            $table->string('parent_code')->nullable();
            $table->string('child_code')->nullable();
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('parent', function (Blueprint $table): void {
            $table->string('parent_code')->primary();
        });
        Schema::create('child', function (Blueprint $table): void {
            $table->string('child_code')->primary();
            $table->string('parent_code')->nullable();
        });
        Schema::create('pickup_record', function (Blueprint $table): void {
            $table->id();
            $table->date('pickup_date');
            $table->string('status');
        });
        Schema::create('chat_message', function (Blueprint $table): void {
            $table->id();
            $table->string('parent_code')->nullable();
            $table->string('sender_type');
            $table->boolean('is_read');
        });

        DB::table('permission')->insert([
            [
                'permission_code' => 'OLD-PENDING',
                'parent_code' => null,
                'status' => 'pending',
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
            [
                'permission_code' => 'TODAY-PENDING',
                'parent_code' => null,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'permission_code' => 'TODAY-REVIEWED',
                'parent_code' => null,
                'status' => 'accepted',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('chat_message')->insert([
            ['parent_code' => 'PARENT-A', 'sender_type' => 'parent', 'is_read' => false],
            ['parent_code' => 'PARENT-A', 'sender_type' => 'parent', 'is_read' => false],
            ['parent_code' => 'PARENT-B', 'sender_type' => 'parent', 'is_read' => false],
            ['parent_code' => 'PARENT-B', 'sender_type' => 'parent', 'is_read' => false],
            ['parent_code' => 'PARENT-C', 'sender_type' => 'parent', 'is_read' => true],
            ['parent_code' => 'PARENT-D', 'sender_type' => 'employee', 'is_read' => false],
        ]);

        $response = app(AdminController::class)->dashboard();
        $data = $response->getData(true);

        $this->assertSame(1, $data['pending_permissions']);
        $this->assertSame(2, $data['unread_chats']);

        $permissionResponse = app(AdminController::class)->permissions(
            Request::create('/admin/permissions', 'GET', ['status' => 'pending']),
        );
        $this->assertCount(1, $permissionResponse->getData(true));
        $this->assertDatabaseHas('permission', ['permission_code' => 'OLD-PENDING']);

        Schema::dropIfExists('permission');
        Schema::dropIfExists('parent');
        Schema::dropIfExists('child');
        Schema::dropIfExists('pickup_record');
        Schema::dropIfExists('chat_message');
    }
}
