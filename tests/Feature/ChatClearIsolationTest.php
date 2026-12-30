<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\ParentChatController;
use App\Models\ChatMessageModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatClearIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('chat_message');
        Schema::create('chat_message', function (Blueprint $table): void {
            $table->id();
            $table->string('parent_code');
            $table->string('employee_code')->nullable();
            $table->string('sender_type');
            $table->text('message');
            $table->string('photo')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('admin_hidden_at')->nullable();
            $table->timestamp('parent_hidden_at')->nullable();
            $table->timestamps();
        });
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::dropIfExists('chat_message');
        }
        parent::tearDown();
    }

    public function test_parent_clear_only_hides_message_in_parent_room(): void
    {
        $message = $this->createMessage();
        $request = Request::create('/api/chats', 'DELETE');
        $request->setUserResolver(fn () => (object) ['parent_code' => 'PAR-1']);

        app(ParentChatController::class)->clear($request);

        $stored = ChatMessageModel::findOrFail($message->id);
        $this->assertSame('Pesan yang sama', $stored->message);
        $this->assertSame('photos/chat/shared.jpg', $stored->photo);
        $this->assertNotNull($stored->parent_hidden_at);
        $this->assertNull($stored->admin_hidden_at);
        $this->assertFalse($stored->is_read);
    }

    public function test_employee_clear_only_hides_message_in_employee_room_and_keeps_photo_file(): void
    {
        Storage::disk('local')->put('photos/chat/shared.jpg', 'image');
        $message = $this->createMessage();

        app(AdminController::class)->clearChat('PAR-1');

        $stored = ChatMessageModel::findOrFail($message->id);
        $this->assertSame('Pesan yang sama', $stored->message);
        $this->assertSame('photos/chat/shared.jpg', $stored->photo);
        $this->assertNull($stored->parent_hidden_at);
        $this->assertNotNull($stored->admin_hidden_at);
        $this->assertFalse($stored->is_read);
        Storage::disk('local')->assertExists('photos/chat/shared.jpg');
    }

    private function createMessage(): ChatMessageModel
    {
        $id = DB::table('chat_message')->insertGetId([
            'parent_code' => 'PAR-1',
            'employee_code' => 'EMP-1',
            'sender_type' => 'parent',
            'message' => 'Pesan yang sama',
            'photo' => 'photos/chat/shared.jpg',
            'is_read' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ChatMessageModel::findOrFail($id);
    }
}
