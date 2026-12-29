<?php

namespace Tests\Feature;

use App\Http\Middleware\SanitizeParentInput;
use Illuminate\Http\Request;
use Tests\TestCase;

class SanitizeParentInputTest extends TestCase
{
    public function test_it_strips_markup_from_billing_text_but_preserves_passwords_and_sql_text(): void
    {
        $request = Request::create('/api/billing/payments', 'POST', [
            'name' => '<script>alert(1)</script>Nama',
            'search' => "' OR 1=1 --",
            'password' => '<not-a-tag>secret</not-a-tag>',
        ]);

        $response = app(SanitizeParentInput::class)->handle(
            $request,
            fn (Request $request) => response()->json($request->all()),
        );

        $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('alert(1)Nama', $data['name']);
        $this->assertSame("' OR 1=1 --", $data['search']);
        $this->assertSame('<not-a-tag>secret</not-a-tag>', $data['password']);
    }

    public function test_it_sanitizes_admin_blog_chat_and_permission_text_inputs(): void
    {
        $request = Request::create('/api/admin/chats', 'POST', [
            'title' => '<b>Pengumuman</b>',
            'content' => '<script>alert(1)</script>Isi blog',
            'message' => '<img src=x onerror=alert(1)>Halo',
            'review_note' => '<svg>Ditolak</svg>',
            'search' => "' OR 1=1 --",
        ]);

        $response = app(SanitizeParentInput::class)->handle(
            $request,
            fn (Request $request) => response()->json($request->all()),
        );

        $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Pengumuman', $data['title']);
        $this->assertSame('alert(1)Isi blog', $data['content']);
        $this->assertSame('Halo', $data['message']);
        $this->assertSame('Ditolak', $data['review_note']);
        $this->assertSame("' OR 1=1 --", $data['search']);
    }

    public function test_it_sanitizes_parent_account_registration_text_and_preserves_passwords(): void
    {
        $request = Request::create('/api/register', 'POST', [
            'name' => '<b>Orang Tua</b>',
            'email' => '<i>parent@example.com</i>',
            'phone' => '<span>08123456789</span>',
            'password' => '<special>Rahasia!234</special>',
            'password_confirmation' => '<special>Rahasia!234</special>',
        ]);

        $response = app(SanitizeParentInput::class)->handle(
            $request,
            fn (Request $request) => response()->json($request->all()),
        );

        $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Orang Tua', $data['name']);
        $this->assertSame('parent@example.com', $data['email']);
        $this->assertSame('08123456789', $data['phone']);
        $this->assertSame('<special>Rahasia!234</special>', $data['password']);
        $this->assertSame('<special>Rahasia!234</special>', $data['password_confirmation']);
    }
}
