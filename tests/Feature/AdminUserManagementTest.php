<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OAuthProvider;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_list_users_with_search_filters_and_pagination(): void
    {
        $admin = $this->createUserWithRole('admin', [
            'name' => 'Admin Utama',
            'email' => 'admin.utama@example.com',
        ]);
        $activeMember = $this->createUserWithRole('member', [
            'name' => 'Budi Santoso',
            'email' => 'budi.santoso@example.com',
            'is_active' => true,
        ]);
        $inactiveMember = $this->createUserWithRole('member', [
            'name' => 'Citra Nonaktif',
            'email' => 'citra.nonaktif@example.com',
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/admin/users?per_page=2');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'email',
                        'avatar_url',
                        'is_active',
                        'is_oauth_user',
                        'has_local_password',
                        'roles',
                        'last_login_at',
                        'deactivated_at',
                        'created_at',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total', 'has_next_page'],
            ]);

        foreach ($response->json('data') as $item) {
            $this->assertArrayNotHasKey('password', $item);
            $this->assertArrayNotHasKey('remember_token', $item);
        }

        $searchResponse = $this->getJson('/api/admin/users?search=budi');
        $searchResponse->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $activeMember->id);

        $wildcardResponse = $this->getJson('/api/admin/users?search=%25');
        $wildcardResponse->assertStatus(200)
            ->assertJsonPath('meta.total', 0);

        $roleResponse = $this->getJson('/api/admin/users?role=admin');
        $roleResponse->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $admin->id);

        $statusResponse = $this->getJson('/api/admin/users?status=inactive');
        $statusResponse->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inactiveMember->id);
    }

    public function test_member_and_guest_cannot_access_admin_user_endpoints(): void
    {
        $member = $this->createUserWithRole('member');
        $target = $this->createUserWithRole('member');

        $this->getJson('/api/admin/users')->assertStatus(401);
        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'admin'])->assertStatus(401);
        $this->patchJson("/api/admin/users/{$target->id}/status", ['is_active' => false])->assertStatus(401);

        Sanctum::actingAs($member);

        $this->getJson('/api/admin/users')->assertStatus(403)->assertJsonPath('success', false);
        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'admin'])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->patchJson("/api/admin/users/{$target->id}/status", ['is_active' => false])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_admin_can_change_role_and_protects_self_and_last_active_admin(): void
    {
        $adminA = $this->createUserWithRole('admin');
        $adminB = $this->createUserWithRole('admin');
        $member = $this->createUserWithRole('member');

        Sanctum::actingAs($adminA);

        $this->patchJson("/api/admin/users/{$member->id}/role", ['role' => 'admin'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.roles.0', 'admin');
        $this->assertTrue($member->fresh()->hasRole('admin'));

        $this->patchJson("/api/admin/users/{$adminA->id}/role", ['role' => 'member'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertTrue($adminA->fresh()->hasRole('admin'));

        $this->patchJson("/api/admin/users/{$member->id}/role", ['role' => 'member'])
            ->assertStatus(200);
        $this->patchJson("/api/admin/users/{$adminB->id}/role", ['role' => 'member'])
            ->assertStatus(200);

        $this->assertTrue($adminA->fresh()->hasRole('admin'));

        $inactiveAdmin = $this->createUserWithRole('admin', [
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        $this->patchJson("/api/admin/users/{$inactiveAdmin->id}/role", ['role' => 'member'])
            ->assertStatus(200);
        $this->assertTrue($inactiveAdmin->fresh()->hasRole('member'));
    }

    public function test_admin_cannot_demote_or_deactivate_last_active_admin_or_self(): void
    {
        $onlyAdmin = $this->createUserWithRole('admin');

        Sanctum::actingAs($onlyAdmin);

        $this->patchJson("/api/admin/users/{$onlyAdmin->id}/status", ['is_active' => false])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->patchJson("/api/admin/users/{$onlyAdmin->id}/role", ['role' => 'member'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertTrue($onlyAdmin->fresh()->is_active);
        $this->assertTrue($onlyAdmin->fresh()->hasRole('admin'));
    }

    public function test_deactivating_user_revokes_tokens_blocks_login_and_oauth_and_can_reactivate(): void
    {
        $admin = $this->createUserWithRole('admin');
        $member = $this->createUserWithRole('member', [
            'email' => 'member.target@example.com',
            'password' => Hash::make('Password123!'),
            'has_local_password' => true,
        ]);

        OAuthProvider::create([
            'user_id' => $member->id,
            'provider' => 'google',
            'provider_id' => 'google-deactivated-01',
            'email' => 'member.target@example.com',
        ]);

        $memberToken = $member->createToken('device_1')->plainTextToken;
        $member->createToken('device_2');

        $adminToken = $admin->createToken('admin_session')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$adminToken])
            ->patchJson("/api/admin/users/{$member->id}/status", ['is_active' => false])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $member->tokens()->count());
        $this->assertNotNull($member->fresh()->deactivated_at);

        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => 'Bearer '.$memberToken])
            ->getJson('/api/auth/me')
            ->assertStatus(401);

        $this->postJson('/api/auth/login', [
            'email' => 'member.target@example.com',
            'password' => 'WrongPassword123!',
        ])->assertStatus(401);

        $this->postJson('/api/auth/login', [
            'email' => 'member.target@example.com',
            'password' => 'Password123!',
        ])->assertStatus(403)->assertJsonPath('success', false);

        $this->mockSocialite('google', [
            'id' => 'google-deactivated-01',
            'email' => 'member.target@example.com',
            'name' => 'Member Target',
        ]);
        $this->getJson(route('oauth.callback', ['provider' => 'google', 'code' => 'mock-code']))
            ->assertStatus(403)
            ->assertJsonPath('success', false);

        $this->mockSocialite('google', [
            'id' => 'google-deactivated-01',
            'email' => 'member.target@example.com',
            'name' => 'Member Target',
        ]);
        $browserResponse = $this->get(route('oauth.callback', ['provider' => 'google', 'code' => 'mock-code']));
        $browserResponse->assertStatus(302);
        $this->assertStringContainsString(
            '/login?error=account_deactivated',
            (string) $browserResponse->headers->get('Location'),
        );

        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => 'Bearer '.$adminToken])
            ->patchJson("/api/admin/users/{$member->id}/status", ['is_active' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.deactivated_at', null);

        $this->postJson('/api/auth/login', [
            'email' => 'member.target@example.com',
            'password' => 'Password123!',
        ])->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_inactive_user_cannot_access_protected_routes_even_with_acting_as(): void
    {
        $inactiveMember = $this->createUserWithRole('member', [
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        Sanctum::actingAs($inactiveMember);

        $this->getJson('/api/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_deactivated_user_cannot_be_assigned_to_new_tasks_and_skips_notifications(): void
    {
        $admin = $this->createUserWithRole('admin');
        $activeMember = $this->createUserWithRole('member');
        $inactiveMember = $this->createUserWithRole('member', [
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        $project = Project::factory()->create(['created_by' => $admin->id]);
        $existingTask = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $inactiveMember->id,
            'title' => 'Tugas Historis',
        ]);

        Sanctum::actingAs($admin);

        $this->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->postJson('/api/tasks', [
                'project_id' => $project->id,
                'title' => 'Tugas Baru',
                'assigned_to' => $inactiveMember->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assigned_to']);

        $otherTask = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $activeMember->id,
        ]);

        $this->putJson("/api/tasks/{$otherTask->id}", [
            'title' => 'Ganti Assignee Nonaktif',
            'assigned_to' => $inactiveMember->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assigned_to']);

        $this->putJson("/api/tasks/{$existingTask->id}", [
            'title' => 'Judul Tugas Historis Diubah',
            'assigned_to' => $inactiveMember->id,
        ])->assertStatus(200);

        $notification = new TaskAssignedNotification($existingTask, $inactiveMember->id, $admin->id);
        $this->assertFalse($notification->shouldSend($inactiveMember, 'mail'));
        $this->assertFalse($notification->shouldSend($inactiveMember, 'database'));
    }

    public function test_account_management_migration_rolls_back_and_reapplies_cleanly_on_sqlite(): void
    {
        $migration = require database_path('migrations/2026_12_01_000002_add_account_management_columns_to_users_table.php');

        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'avatar_url'));
        $this->assertFalse(Schema::hasColumn('users', 'is_active'));
        $this->assertFalse(Schema::hasColumn('users', 'has_local_password'));
        $this->assertFalse(Schema::hasColumn('users', 'deactivated_at'));

        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'avatar_url'));
        $this->assertTrue(Schema::hasColumn('users', 'is_active'));
        $this->assertTrue(Schema::hasColumn('users', 'has_local_password'));
        $this->assertTrue(Schema::hasColumn('users', 'deactivated_at'));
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

    /**
     * @param  array<string, mixed>  $userData
     */
    private function mockSocialite(string $provider, array $userData): void
    {
        $abstractUser = Mockery::mock(SocialiteUser::class);
        $abstractUser->shouldReceive('getId')->andReturn($userData['id']);
        $abstractUser->shouldReceive('getEmail')->andReturn($userData['email']);
        $abstractUser->shouldReceive('getName')->andReturn($userData['name']);
        $abstractUser->shouldReceive('getAvatar')->andReturn($userData['avatar'] ?? 'https://example.com/avatar.png');
        $abstractUser->shouldReceive('getNickname')->andReturn('nick');
        $abstractUser->shouldReceive('getRaw')->andReturn([]);

        $providerMock = Mockery::mock(AbstractProvider::class);
        $providerMock->shouldReceive('stateless')->andReturnSelf();
        $providerMock->shouldReceive('user')->andReturn($abstractUser);

        Socialite::shouldReceive('driver')->with($provider)->andReturn($providerMock);
    }
}
