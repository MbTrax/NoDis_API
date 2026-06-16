<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_login_and_fetch_profile(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $register
            ->assertCreated()
            ->assertJsonPath('user.email', 'alice@example.com')
            ->assertJsonStructure(['user' => ['id', 'name', 'email', 'avatar_url'], 'token']);

        $user = User::firstOrFail();
        $this->assertTrue(Hash::check('password123', $user->password));

        $login = $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'password123',
        ])->assertOk();

        $this->withToken($login->json('token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password');
    }

    public function test_protected_routes_return_json_unauthenticated_response(): void
    {
        $this->get('/api/me')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_auth_email_rejects_crlf_characters(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Alice',
            'email' => "alice@example.com\r\nBcc: attacker@example.com",
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('first')->plainTextToken;
        $user->createToken('second');

        $this->withToken($first)->postJson('/api/logout-all')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
