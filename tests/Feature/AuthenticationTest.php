<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_login_me_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'strong-password']);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => strtoupper($user->email), 'password' => 'strong-password', 'token_name' => 'test-client',
        ])->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonMissingPath('data.user.password');
        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.id', $user->id)->assertJsonMissingPath('data.password');
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_session_login_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'strong-password']);

        $this->withHeaders(['Origin' => 'http://localhost'])->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'strong-password',
        ])->assertOk()->assertJsonPath('data.id', $user->id)->assertJsonMissingPath('data.token');
        $this->assertAuthenticatedAs($user, 'web');
        $this->withHeaders(['Origin' => 'http://localhost'])->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_invalid_credentials_and_inactive_users_are_rejected(): void
    {
        $user = User::factory()->create(['password' => 'strong-password']);
        $inactive = User::factory()->create(['password' => 'strong-password', 'is_active' => false]);

        $invalid = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'incorrect', 'token_name' => 'test'])->assertUnauthorized();
        $disabled = $this->postJson('/api/v1/auth/login', ['email' => $inactive->email, 'password' => 'strong-password', 'token_name' => 'test'])->assertUnauthorized();
        $this->assertSame($invalid->json('message'), $disabled->json('message'));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_deactivated_user_cannot_use_an_existing_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $user->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $credentials = ['email' => 'missing@example.test', 'password' => 'incorrect', 'token_name' => 'test'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', $credentials)->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', $credentials)->assertTooManyRequests();
    }

    public function test_forgot_password_does_not_reveal_account_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.test'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_revokes_tokens(): void
    {
        $user = User::factory()->create();
        $accessToken = $user->createToken('test')->plainTextToken;
        $resetToken = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email, 'token' => $resetToken, 'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
        $this->withToken($accessToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email, 'token' => $resetToken, 'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertUnprocessable();
    }
}
