<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        RateLimiter::clear('api-password');
    }

    public function test_user_can_modify_profile_name_and_external_avatar_url_matching_me_contract(): void
    {
        $user = $this->createUserWithRole('member', [
            'name' => 'Nama Lama',
            'email' => 'profil@example.com',
        ]);
        $token = $user->createToken('primary_session')->plainTextToken;

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->putJson('/api/auth/profile', [
                'name' => '  Budi Santoso  ',
                'avatar_url' => 'https://cdn.example.com/avatars/budi.png',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'Budi Santoso')
            ->assertJsonPath('data.user.avatar_url', 'https://cdn.example.com/avatars/budi.png')
            ->assertJsonPath('data.user.has_local_password', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'avatar_url', 'is_active', 'is_oauth_user', 'has_local_password'],
                    'roles',
                    'permissions',
                ],
                'meta',
            ]);

        $this->assertArrayNotHasKey('password', $response->json('data.user'));

        $meResponse = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/auth/me');

        $meResponse->assertStatus(200)
            ->assertJsonPath('data.user.name', 'Budi Santoso')
            ->assertJsonPath('data.user.avatar_url', 'https://cdn.example.com/avatars/budi.png');

        $clearResponse = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->putJson('/api/auth/profile', [
                'avatar_url' => null,
            ]);

        $clearResponse->assertStatus(200)
            ->assertJsonPath('data.user.avatar_url', null);
    }

    public function test_user_can_upload_local_avatar_and_replaces_previous_file(): void
    {
        Storage::fake('public');

        $user = $this->createUserWithRole('member');
        Sanctum::actingAs($user);

        $firstFile = UploadedFile::fake()->image('first.png', 200, 200);

        $firstResponse = $this->post('/api/auth/profile', [
            '_method' => 'PUT',
            'name' => 'Pengguna Berfoto',
            'avatar' => $firstFile,
        ], ['Accept' => 'application/json']);

        $firstResponse->assertStatus(200)
            ->assertJsonPath('data.user.name', 'Pengguna Berfoto');

        $firstStoredPath = (string) $user->fresh()->avatar_url;
        $this->assertStringStartsWith("avatars/{$user->id}/", $firstStoredPath);
        $this->assertStringEndsWith('.png', $firstStoredPath);
        Storage::disk('public')->assertExists($firstStoredPath);

        $secondFile = UploadedFile::fake()->image('second.jpg', 200, 200);

        $secondResponse = $this->post('/api/auth/profile', [
            '_method' => 'PUT',
            'avatar' => $secondFile,
        ], ['Accept' => 'application/json']);

        $secondResponse->assertStatus(200);

        $secondStoredPath = (string) $user->fresh()->avatar_url;
        $this->assertNotSame($firstStoredPath, $secondStoredPath);
        Storage::disk('public')->assertMissing($firstStoredPath);
        Storage::disk('public')->assertExists($secondStoredPath);
    }

    public function test_profile_validation_rejects_unsafe_avatar_urls_invalid_files_and_empty_payload(): void
    {
        Storage::fake('public');

        $user = $this->createUserWithRole('member');
        Sanctum::actingAs($user);

        $this->putJson('/api/auth/profile', [])
            ->assertStatus(422);

        $this->putJson('/api/auth/profile', ['name' => '   '])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->putJson('/api/auth/profile', ['avatar_url' => 'javascript:alert(1)'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar_url']);

        $this->putJson('/api/auth/profile', ['avatar_url' => 'http://insecure.example.com/a.png'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar_url']);

        $this->putJson('/api/auth/profile', ['avatar_url' => 'data:image/png;base64,AAAA'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar_url']);

        $invalidFile = UploadedFile::fake()->create('script.php', 10, 'application/x-httpd-php');
        $this->post('/api/auth/profile', [
            '_method' => 'PUT',
            'avatar' => $invalidFile,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar']);

        $validFile = UploadedFile::fake()->image('both.png', 100, 100);
        $this->post('/api/auth/profile', [
            '_method' => 'PUT',
            'avatar' => $validFile,
            'avatar_url' => 'https://example.com/pic.png',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_local_user_changes_password_and_revokes_only_other_sanctum_tokens(): void
    {
        $user = $this->createUserWithRole('member', [
            'email' => 'local.pass@example.com',
            'password' => Hash::make('OldPass123!'),
            'has_local_password' => true,
            'is_oauth_user' => false,
        ]);

        $currentToken = $user->createToken('current_device')->plainTextToken;
        $otherToken = $user->createToken('other_device')->plainTextToken;

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$currentToken])
            ->putJson('/api/auth/password', [
                'current_password' => 'OldPass123!',
                'password' => 'NewPass456@',
                'password_confirmation' => 'NewPass456@',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_local_password', true)
            ->assertJsonPath('data.revoked_other_sessions', 1);

        $this->assertTrue(Hash::check('NewPass456@', (string) $user->fresh()->password));

        $this->withHeaders(['Authorization' => 'Bearer '.$currentToken])
            ->getJson('/api/auth/me')
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => 'Bearer '.$otherToken])
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_password_change_rejects_wrong_identical_weak_or_bypassed_current_password(): void
    {
        $linkedLocalUser = $this->createUserWithRole('member', [
            'password' => Hash::make('OldPass123!'),
            'is_oauth_user' => true,
            'has_local_password' => true,
        ]);

        Sanctum::actingAs($linkedLocalUser);

        $this->putJson('/api/auth/password', [
            'password' => 'NewPass456@',
            'password_confirmation' => 'NewPass456@',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->putJson('/api/auth/password', [
            'current_password' => 'WrongPass999!',
            'password' => 'NewPass456@',
            'password_confirmation' => 'NewPass456@',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->putJson('/api/auth/password', [
            'current_password' => 'OldPass123!',
            'password' => 'OldPass123!',
            'password_confirmation' => 'OldPass123!',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->putJson('/api/auth/password', [
            'current_password' => 'OldPass123!',
            'password' => 'weakpass123',
            'password_confirmation' => 'weakpass123',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_pure_oauth_user_can_set_initial_password_without_current_password_once(): void
    {
        $oauthUser = $this->createUserWithRole('member', [
            'email' => 'pure.oauth@example.com',
            'password' => Hash::make(Str::random(64)),
            'is_oauth_user' => true,
            'has_local_password' => false,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'pure.oauth@example.com',
            'password' => 'AnyPass123!',
        ])->assertStatus(401);

        $currentToken = $oauthUser->createToken('oauth_session')->plainTextToken;
        $otherToken = $oauthUser->createToken('secondary_session')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$currentToken])
            ->putJson('/api/auth/password', [
                'password' => 'InitialPass123!',
                'password_confirmation' => 'InitialPass123!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_local_password', true)
            ->assertJsonPath('data.revoked_other_sessions', 1);

        $this->assertTrue($oauthUser->fresh()->has_local_password);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$otherToken])
            ->getJson('/api/auth/me')
            ->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$currentToken])
            ->putJson('/api/auth/password', [
                'password' => 'SecondPass456@',
                'password_confirmation' => 'SecondPass456@',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $this->postJson('/api/auth/login', [
            'email' => 'pure.oauth@example.com',
            'password' => 'InitialPass123!',
        ])->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_password_endpoint_enforces_per_user_rate_limit(): void
    {
        $userA = $this->createUserWithRole('member', [
            'password' => Hash::make('OldPass123!'),
            'has_local_password' => true,
        ]);
        $userB = $this->createUserWithRole('member', [
            'password' => Hash::make('OldPass123!'),
            'has_local_password' => true,
        ]);

        $tokenA = $userA->createToken('token_a')->plainTextToken;
        $tokenB = $userB->createToken('token_b')->plainTextToken;

        for ($i = 0; $i < 10; $i++) {
            $this->withHeaders(['Authorization' => 'Bearer '.$tokenA])
                ->putJson('/api/auth/password', [
                    'current_password' => 'WrongPass123!',
                    'password' => 'NewPass456@',
                    'password_confirmation' => 'NewPass456@',
                ])
                ->assertStatus(422);
        }

        $this->withHeaders(['Authorization' => 'Bearer '.$tokenA])
            ->putJson('/api/auth/password', [
                'current_password' => 'WrongPass123!',
                'password' => 'NewPass456@',
                'password_confirmation' => 'NewPass456@',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false);

        $this->withHeaders(['Authorization' => 'Bearer '.$tokenB])
            ->putJson('/api/auth/password', [
                'current_password' => 'OldPass123!',
                'password' => 'NewPass456@',
                'password_confirmation' => 'NewPass456@',
            ])
            ->assertStatus(200);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUserWithRole(string $role, array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }
}
