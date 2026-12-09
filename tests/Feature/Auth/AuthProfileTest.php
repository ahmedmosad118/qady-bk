<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_update_own_profile_without_escalating_status(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'phone' => '01000000000',
            'status' => UserStatus::ACTIVE,
        ]);

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/auth/profile', [
            'name' => 'New Name',
            'email' => 'new@example.com',
            'phone' => '01111111111',
            'status' => 'inactive',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'New Name')
            ->assertJsonPath('data.user.email', 'new@example.com')
            ->assertJsonPath('data.user.phone', '01111111111')
            ->assertJsonPath('data.user.status', 'active');
    }

    public function test_user_can_upload_and_replace_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $firstFile = UploadedFile::fake()->image('avatar1.png', 100, 100);
        $firstResponse = $this->postJson('/api/auth/profile/avatar', [
            'avatar' => $firstFile,
        ]);

        $firstResponse->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $firstPath = $user->avatar_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $secondFile = UploadedFile::fake()->image('avatar2.png', 100, 100);
        $this->postJson('/api/auth/profile/avatar', [
            'avatar' => $secondFile,
        ])->assertOk();

        $user->refresh();
        $this->assertNotSame($firstPath, $user->avatar_path);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($user->avatar_path);
    }

    public function test_user_can_change_password_and_other_tokens_are_revoked(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPass123!'),
        ]);

        $otherToken = $user->createToken('other-device');
        $currentToken = $user->createToken('current-device');

        $this->withToken($currentToken->plainTextToken)
            ->postJson('/api/auth/change-password', [
                'current_password' => 'WrongPass!',
                'new_password' => 'NewPass123!',
                'new_password_confirmation' => 'NewPass123!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $this->withToken($currentToken->plainTextToken)
            ->postJson('/api/auth/change-password', [
                'current_password' => 'OldPass123!',
                'new_password' => 'NewPass123!',
                'new_password_confirmation' => 'NewPass123!',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertTrue(Hash::check('NewPass123!', $user->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
    }
}
