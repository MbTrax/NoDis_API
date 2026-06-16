<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_change_name_without_current_password(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('current')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/me/account', ['name' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Updated');
    }

    public function test_email_and_password_changes_require_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-password')]);
        $token = $user->createToken('current')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/me/account', ['email' => 'new@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->withToken($token)
            ->patchJson('/api/me/account', [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
                'current_password' => 'wrong-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_password_change_keeps_current_token_and_revokes_other_tokens(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-password')]);
        $currentToken = $user->createToken('current');
        $otherToken = $user->createToken('other');

        $this->withToken($currentToken->plainTextToken)
            ->patchJson('/api/me/account', [
                'email' => 'updated@example.com',
                'current_password' => 'old-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'updated@example.com');

        $user->refresh();

        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);

        $this->withToken($currentToken->plainTextToken)
            ->getJson('/api/me')
            ->assertOk();
    }
}
