<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Console\Commands\DevServeCommand;
use Tests\TestCase;

class DevServeCommandTest extends TestCase
{
    public function test_build_process_definitions_returns_default_http_and_queue_listen_commands(): void
    {
        config(['queue.notification_queue' => 'notifications']);

        $command = new DevServeCommand;
        $definitions = $command->buildProcessDefinitions('127.0.0.1', '8101', false, false);

        $this->assertArrayHasKey('HTTP', $definitions);
        $this->assertArrayHasKey('QUEUE', $definitions);
        $this->assertArrayNotHasKey('LOG', $definitions);

        $this->assertSame([
            PHP_BINARY,
            'artisan',
            'serve',
            '--host=127.0.0.1',
            '--port=8101',
        ], $definitions['HTTP']);

        $this->assertSame([
            PHP_BINARY,
            'artisan',
            'queue:listen',
            '--queue=notifications,default',
            '--tries=3',
            '--backoff=10,60,300',
            '--timeout=30',
        ], $definitions['QUEUE']);
    }

    public function test_build_process_definitions_supports_work_mode_custom_port_and_logs(): void
    {
        config(['queue.notification_queue' => 'notifications']);

        $command = new DevServeCommand;
        $definitions = $command->buildProcessDefinitions('0.0.0.0', '8200', true, true);

        $this->assertArrayHasKey('LOG', $definitions);
        $this->assertSame('--port=8200', $definitions['HTTP'][4]);
        $this->assertSame('queue:work', $definitions['QUEUE'][2]);
        $this->assertSame([
            PHP_BINARY,
            'artisan',
            'pail',
            '--timeout=0',
        ], $definitions['LOG']);
    }
}
