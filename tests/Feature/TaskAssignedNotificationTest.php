<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Listeners\LogFailedNotification;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Providers\AppServiceProvider;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class TaskAssignedNotificationTest extends TestCase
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
            'name' => 'Admin Pemilik',
            'email' => 'admin@example.com',
            'password' => bcrypt('password123'),
        ]);
        $this->admin->assignRole('admin');

        $this->member = User::create([
            'name' => 'Anggota Satu',
            'email' => 'member1@example.com',
            'password' => bcrypt('password123'),
        ]);
        $this->member->assignRole('member');

        $this->otherMember = User::create([
            'name' => 'Anggota Dua',
            'email' => 'member2@example.com',
            'password' => bcrypt('password123'),
        ]);
        $this->otherMember->assignRole('member');

        $this->project = Project::create([
            'name' => 'Proyek Notifikasi',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_creating_assigned_task_queues_isolated_mail_and_database_jobs_on_notifications_queue(): void
    {
        Queue::fake();

        $token = $this->admin->createToken('api')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Idempotency-Key' => (string) Str::uuid(),
        ])->postJson(route('tasks.create'), [
            'project_id' => $this->project->id,
            'title' => 'Integrasi Worker Antrean',
            'assigned_to' => $this->member->id,
        ]);

        $response->assertStatus(201);

        $pushedChannels = [];

        Queue::assertPushedOn('notifications', SendQueuedNotifications::class, function (SendQueuedNotifications $job) use (&$pushedChannels): bool {
            if (!$job->notification instanceof TaskAssignedNotification) {
                return false;
            }

            if ($job->afterCommit !== true) {
                return false;
            }

            foreach ($job->channels as $channel) {
                $pushedChannels[] = $channel;
            }

            return $job->notification->targetAssigneeId === $this->member->id;
        });

        sort($pushedChannels);
        $this->assertSame(['database', 'mail'], $pushedChannels);
    }

    public function test_unassigned_and_self_assigned_task_creation_do_not_queue_notifications(): void
    {
        Queue::fake();

        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Idempotency-Key' => (string) Str::uuid(),
        ])->postJson(route('tasks.create'), [
            'project_id' => $this->project->id,
            'title' => 'Tugas Tanpa Penerima',
        ])->assertStatus(201);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Idempotency-Key' => (string) Str::uuid(),
        ])->postJson(route('tasks.create'), [
            'project_id' => $this->project->id,
            'title' => 'Tugas Mandiri Admin',
            'assigned_to' => $this->admin->id,
        ])->assertStatus(201);

        Queue::assertNotPushed(SendQueuedNotifications::class);
    }

    public function test_updating_task_queues_notification_only_when_reassigned_to_another_user(): void
    {
        $task = Task::create([
            'project_id' => $this->project->id,
            'title' => 'Tugas Awal',
            'status' => 'todo',
            'assigned_to' => $this->member->id,
        ]);

        Queue::fake();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->putJson(route('tasks.update', $task->id), [
            'title' => 'Judul Diubah Tanpa Reassign',
            'assigned_to' => $this->member->id,
        ])->assertStatus(200);

        Queue::assertNotPushed(SendQueuedNotifications::class);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->putJson(route('tasks.update', $task->id), [
            'assigned_to' => null,
        ])->assertStatus(200);

        Queue::assertNotPushed(SendQueuedNotifications::class);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->putJson(route('tasks.update', $task->id), [
            'assigned_to' => $this->admin->id,
        ])->assertStatus(200);

        Queue::assertNotPushed(SendQueuedNotifications::class);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->putJson(route('tasks.update', $task->id), [
            'assigned_to' => $this->otherMember->id,
        ])->assertStatus(200);

        Queue::assertPushedOn('notifications', SendQueuedNotifications::class, function (SendQueuedNotifications $job): bool {
            return $job->notification instanceof TaskAssignedNotification
                && $job->notification->targetAssigneeId === $this->otherMember->id;
        });
    }

    public function test_mail_channel_sends_escaped_indonesian_email_to_assignee(): void
    {
        /** @var ArrayTransport $transport */
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $transport->flush();

        $task = Task::create([
            'project_id' => $this->project->id,
            'title' => 'Audit <script>alert(1)</script>',
            'description' => 'Isi <b>berbahaya</b>',
            'status' => 'todo',
            'assigned_to' => $this->member->id,
        ]);

        $this->member->notifyNow(
            new TaskAssignedNotification($task, $this->member->id, $this->admin->id),
            ['mail'],
        );

        $messages = $transport->messages();
        $this->assertCount(1, $messages);

        /** @var SentMessage $sentMessage */
        $sentMessage = $messages->first();
        /** @var Email $email */
        $email = $sentMessage->getOriginalMessage();

        $recipients = array_map(static fn ($address): string => $address->getAddress(), $email->getTo());
        $htmlBody = (string) $email->getHtmlBody();

        $this->assertContains($this->member->email, $recipients);
        $this->assertStringContainsString('Penugasan Tugas', (string) $email->getSubject());
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $htmlBody);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $htmlBody);
        $this->assertStringContainsString('Proyek Notifikasi', (string) $email->getTextBody());
    }

    public function test_database_notification_persists_once_even_when_mail_transport_fails(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new RuntimeException('SMTP connection refused'));
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP connection refused'));

        $task = Task::create([
            'project_id' => $this->project->id,
            'title' => 'Verifikasi Ketahanan Kanal',
            'status' => 'todo',
            'assigned_to' => $this->member->id,
        ]);

        $notification = new TaskAssignedNotification($task, $this->member->id, $this->admin->id);

        $this->member->notifyNow($notification, ['database']);

        try {
            $this->member->notifyNow($notification, ['mail']);
            $this->fail('Expected SMTP exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('SMTP connection refused', $e->getMessage());
        }

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => $this->member->getMorphClass(),
            'notifiable_id' => $this->member->id,
        ]);

        $stored = $this->member->notifications()->first();
        $this->assertNotNull($stored);
        $this->assertSame('task.assigned', $stored->data['event']);
        $this->assertSame($task->id, $stored->data['task_id']);
        $this->assertSame($this->admin->name, $stored->data['assigned_by_name']);
    }

    public function test_stale_reassignment_is_skipped_by_should_send_on_both_channels(): void
    {
        $task = Task::create([
            'project_id' => $this->project->id,
            'title' => 'Tugas Dipindah',
            'status' => 'todo',
            'assigned_to' => $this->member->id,
        ]);

        $notification = new TaskAssignedNotification($task, $this->member->id, $this->admin->id);

        $task->update(['assigned_to' => $this->otherMember->id]);

        $this->assertFalse($notification->shouldSend($this->member, 'database'));
        $this->assertFalse($notification->shouldSend($this->member, 'mail'));
    }

    public function test_notification_failed_event_and_failed_hook_write_structured_error_log(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        $mockLogger->expects($this->exactly(2))
            ->method('error')
            ->with(
                $this->callback(fn (string $msg): bool => str_contains($msg, 'failed')),
                $this->callback(function (array $context): bool {
                    return isset($context['task_id'], $context['exception_class'], $context['error_message'])
                        && !str_contains((string) $context['error_message'], 'secret');
                }),
            );

        Log::shouldReceive('channel')->with('notifications')->andReturn($mockLogger);

        $task = Task::create([
            'project_id' => $this->project->id,
            'title' => 'Tugas Gagal Kirim',
            'status' => 'todo',
            'assigned_to' => $this->member->id,
        ]);

        $notification = new TaskAssignedNotification($task, $this->member->id, $this->admin->id);
        $exception = new RuntimeException('Transport timeout');

        $listener = new LogFailedNotification;
        $listener->handle(new NotificationFailed(
            $this->member,
            $notification,
            'mail',
            ['exception' => $exception],
        ));

        $notification->failed($exception);
    }

    public function test_configure_queue_connection_falls_back_to_database_when_redis_is_unavailable(): void
    {
        config([
            'queue.default' => 'redis',
            'queue.notification_connection' => 'redis',
        ]);

        $provider = new class($this->app) extends AppServiceProvider
        {
            protected function isRedisQueueAvailable(): bool
            {
                return false;
            }
        };

        $provider->configureQueueConnection();

        $this->assertSame('database', config('queue.default'));
        $this->assertSame('database', config('queue.notification_connection'));
    }
}
