<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class CreateSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-test-password';

    private function answer(string $email, string $password, string $confirmation): PendingCommand
    {
        return $this->artisan('users:create-super-admin')
            ->expectsQuestion('First name', 'Ana')
            ->expectsQuestion('Last name', 'Perez')
            ->expectsQuestion('Email', $email)
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Repeat the password', $confirmation);
    }

    public function test_the_created_account_can_sign_in_as_super_admin(): void
    {
        $this->answer(' Owner@Example.test ', self::PASSWORD, self::PASSWORD)->assertSuccessful();

        $this->assertSame(UserRole::SuperAdmin, User::where('email', 'owner@example.test')->sole()->role->name);
        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@example.test',
            'password' => self::PASSWORD,
            'token_name' => 'test',
        ])->assertOk();
    }

    public function test_invalid_answers_do_not_create_an_account(): void
    {
        $this->answer('owner@example.test', 'short', 'short')->assertFailed();
        $this->answer('owner@example.test', self::PASSWORD, 'something-different')->assertFailed();
        $this->answer('not-an-email', self::PASSWORD, self::PASSWORD)->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_email_in_use_is_rejected(): void
    {
        User::factory()->create(['email' => 'owner@example.test']);

        $this->answer('owner@example.test', self::PASSWORD, self::PASSWORD)->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_it_requires_an_interactive_terminal(): void
    {
        $this->artisan('users:create-super-admin', ['--no-interaction' => true])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
