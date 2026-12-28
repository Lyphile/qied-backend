<?php

namespace Tests\Feature;

use App\Mail\PasswordResetOtpMail;
use App\Models\ParentModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ForgotPasswordFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! \in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO driver is not available.');
        }

        Schema::dropIfExists('parent_password_reset_codes');
        Schema::dropIfExists('parent');

        Schema::create('parent', function (Blueprint $table): void {
            $table->string('parent_code')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone');
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('parent_password_reset_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('code_hash')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->string('reset_token_hash')->nullable();
            $table->timestamp('reset_token_expires_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        if (\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::dropIfExists('parent_password_reset_codes');
            Schema::dropIfExists('parent');
        }

        parent::tearDown();
    }

    public function test_parent_can_verify_otp_and_reset_password_once(): void
    {
        Mail::fake();
        $this->createParent('parent@example.com');

        $this->postJson('/api/password/forgot/send-code', [
            'email' => 'parent@example.com',
        ])->assertOk();

        $code = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$code): bool {
            $code = $mail->code;

            return $mail->hasTo('parent@example.com');
        });
        $this->assertNotNull($code);

        $verification = $this->postJson('/api/password/forgot/verify-code', [
            'email' => 'parent@example.com',
            'code' => $code,
        ])->assertOk();

        $resetToken = $verification->json('reset_token');
        $this->assertIsString($resetToken);

        $this->postJson('/api/password/forgot/reset', [
            'email' => 'parent@example.com',
            'reset_token' => $resetToken,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $parent = ParentModel::query()->where('email', 'parent@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('new-password-123', $parent->password));
        $this->assertDatabaseMissing('parent_password_reset_codes', [
            'email' => 'parent@example.com',
        ]);

        $this->postJson('/api/password/forgot/reset', [
            'email' => 'parent@example.com',
            'reset_token' => $resetToken,
            'password' => 'another-password-123',
            'password_confirmation' => 'another-password-123',
        ])->assertUnprocessable();
    }

    public function test_unknown_email_gets_generic_response_without_sending_mail(): void
    {
        Mail::fake();

        $this->postJson('/api/password/forgot/send-code', [
            'email' => 'unknown@example.com',
        ])
            ->assertOk()
            ->assertJson([
                'message' => 'Jika email terdaftar, kode OTP akan dikirim ke alamat tersebut.',
            ]);

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('parent_password_reset_codes')->count());
    }

    public function test_wrong_and_expired_otp_codes_are_rejected(): void
    {
        Mail::fake();
        $this->createParent('parent@example.com');

        $this->postJson('/api/password/forgot/send-code', [
            'email' => 'parent@example.com',
        ])->assertOk();

        $code = Mail::sent(PasswordResetOtpMail::class)->sole()->code;

        $this->postJson('/api/password/forgot/verify-code', [
            'email' => 'parent@example.com',
            'code' => '000000',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('parent_password_reset_codes', [
            'email' => 'parent@example.com',
            'attempts' => 1,
        ]);

        $this->travel(11)->minutes();

        $this->postJson('/api/password/forgot/verify-code', [
            'email' => 'parent@example.com',
            'code' => $code,
        ])->assertUnprocessable();
    }

    private function createParent(string $email): void
    {
        ParentModel::query()->create([
            'parent_code' => 'PRT-TEST',
            'name' => 'Parent Test',
            'email' => $email,
            'phone' => '081234567890',
            'password' => 'old-password-123',
        ]);
    }
}
