<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private User $otherMember;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::create([
            'name' => 'Admin Proyek',
            'email' => 'admin@example.com',
            'password' => bcrypt('password123'),
        ]);
        $this->admin->assignRole('admin');

        $this->member = User::create([
            'name' => 'Penerima Tugas',
            'email' => 'member@example.com',
            'password' => bcrypt('password123'),
        ]);
        $this->member->assignRole('member');

        $this->otherMember = User::create([
            'name' => 'Pengguna Lain',
            'email' => 'other@example.com',
            'password' => bcrypt('password123'),
        ]);
        $this->otherMember->assignRole('member');

        $this->project = Project::create([
            'name' => 'Proyek API Notifikasi',
            'created_by' => $this->admin->id,
        ]);
    }

    private function createDatabaseNotification(User $recipient, string $title, ?string $readAt = null): string
    {
        $task = Task::create([
            'project_id' => $this->project->id,
            'title' => $title,
            'status' => 'todo',
            'assigned_to' => $recipient->id,
        ]);

        $id = (string) Str::uuid();

        $recipient->notifications()->create([
            'id' => $id,
            'type' => TaskAssignedNotification::class,
            'data' => [
                'event' => 'task.assigned',
                'task_id' => $task->id,
                'project_id' => $this->project->id,
                'project_name' => $this->project->name,
                'task_title' => $title,
                'task_status' => 'todo',
                'due_date' => null,
                'assigned_by_id' => $this->admin->id,
                'assigned_by_name' => $this->admin->name,
                'task_url' => 'http://localhost:5101/projects/'.$this->project->id,
                'title' => 'Tugas Baru Didelegasikan',
                'message' => 'Anda ditugaskan pada tugas "'.$title.'".',
            ],
            'read_at' => $readAt,
        ]);

        return $id;
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson(route('notifications.index'))->assertStatus(401);
        $this->patchJson(route('notifications.read-all'))->assertStatus(401);
    }

    public function test_user_can_list_notifications_with_cursor_pagination_and_unread_count(): void
    {
        $this->createDatabaseNotification($this->member, 'Tugas 1', now()->toDateTimeString());
        $this->createDatabaseNotification($this->member, 'Tugas 2');
        $this->createDatabaseNotification($this->member, 'Tugas 3');
        $this->createDatabaseNotification($this->otherMember, 'Milik Pengguna Lain');

        $token = $this->member->createToken('api')->plainTextToken;

        $firstPage = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->getJson(route('notifications.index', ['per_page' => 2]));

        $firstPage->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.has_next_page', true)
            ->assertJsonPath('meta.unread_count', 2);

        $nextCursor = (string) $firstPage->json('meta.next_cursor');
        $this->assertNotSame('', $nextCursor);

        $secondPage = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->getJson(route('notifications.index', [
            'per_page' => 2,
            'cursor' => $nextCursor,
        ]));

        $secondPage->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.has_next_page', false)
            ->assertJsonPath('meta.unread_count', 2);
    }

    public function test_unread_only_filter_returns_only_unread_notifications(): void
    {
        $this->createDatabaseNotification($this->member, 'Sudah Dibaca', now()->toDateTimeString());
        $unreadId = $this->createDatabaseNotification($this->member, 'Belum Dibaca');

        $token = $this->member->createToken('api')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->getJson(route('notifications.index', ['unread_only' => 'true']));

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unreadId)
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('meta.unread_count', 1);
    }

    public function test_user_can_mark_own_notification_as_read(): void
    {
        $notificationId = $this->createDatabaseNotification($this->member, 'Perlu Dibaca');
        $token = $this->member->createToken('api')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->patchJson(route('notifications.read', $notificationId));

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $notificationId)
            ->assertJsonPath('data.is_read', true);

        $this->assertSame(0, $this->member->unreadNotifications()->count());
    }

    public function test_user_cannot_mark_another_users_notification_as_read_and_missing_uuid_returns_404(): void
    {
        $otherNotificationId = $this->createDatabaseNotification($this->otherMember, 'Notifikasi Rahasia');
        $token = $this->member->createToken('api')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->patchJson(route('notifications.read', $otherNotificationId))
            ->assertStatus(403);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->patchJson(route('notifications.read', (string) Str::uuid()))
            ->assertStatus(404);
    }

    public function test_user_can_mark_all_own_notifications_as_read_without_affecting_other_users(): void
    {
        $this->createDatabaseNotification($this->member, 'Notif A');
        $this->createDatabaseNotification($this->member, 'Notif B');
        $this->createDatabaseNotification($this->otherMember, 'Notif Orang Lain');

        $token = $this->member->createToken('api')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->patchJson(route('notifications.read-all'));

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.marked_count', 2);

        $this->assertSame(0, $this->member->unreadNotifications()->count());
        $this->assertSame(1, $this->otherMember->unreadNotifications()->count());
    }
}
