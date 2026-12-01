<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class DevServeCommand extends Command
{
    protected $signature = 'app:dev
        {--host=127.0.0.1 : Host antarmuka HTTP API}
        {--port=8101 : Port antarmuka HTTP API}
        {--work : Jalankan queue:work alih-alih queue:listen}
        {--with-logs : Sertakan laravel/pail untuk streaming log}';

    protected $description = 'Menjalankan HTTP API server dan queue worker secara paralel menggunakan native PHP';

    /**
     * @return array<string, array<int, string>>
     */
    public function buildProcessDefinitions(string $host, string $port, bool $useWork, bool $withLogs): array
    {
        $notificationQueue = (string) config('queue.notification_queue', 'notifications');
        $queueList = $notificationQueue !== 'default' ? $notificationQueue.',default' : 'default';
        $queueSubcommand = $useWork ? 'queue:work' : 'queue:listen';

        $definitions = [
            'HTTP' => [
                PHP_BINARY,
                'artisan',
                'serve',
                '--host='.$host,
                '--port='.$port,
            ],
            'QUEUE' => [
                PHP_BINARY,
                'artisan',
                $queueSubcommand,
                '--queue='.$queueList,
                '--tries=3',
                '--backoff=10,60,300',
                '--timeout=30',
            ],
        ];

        if ($withLogs) {
            $definitions['LOG'] = [
                PHP_BINARY,
                'artisan',
                'pail',
                '--timeout=0',
            ];
        }

        return $definitions;
    }

    public function handle(): int
    {
        $host = (string) $this->option('host');
        $port = (string) $this->option('port');
        $useWork = (bool) $this->option('work');
        $withLogs = (bool) $this->option('with-logs');

        if ($withLogs && !array_key_exists('pail', $this->getApplication()?->all() ?? [])) {
            $this->warn('Perintah laravel/pail tidak tersedia; streaming log dinonaktifkan.');
            $withLogs = false;
        }

        $definitions = $this->buildProcessDefinitions($host, $port, $useWork, $withLogs);
        $processes = $this->startProcesses($definitions);

        if ($processes === []) {
            return self::FAILURE;
        }

        $shouldStop = false;
        $exitCode = self::SUCCESS;

        $this->registerSignalHandlers($shouldStop);

        try {
            while (!$shouldStop) {
                $this->dispatchSignals();

                foreach ($processes as $label => $process) {
                    $this->flushProcessOutput($label, $process);

                    if (!$process->isRunning()) {
                        $exitCode = $process->getExitCode() ?? self::FAILURE;
                        $this->warn(sprintf('[%s] berhenti dengan kode keluar %d; menghentikan seluruh layanan.', $label, $exitCode));
                        $shouldStop = true;

                        break;
                    }
                }

                if (!$shouldStop) {
                    usleep(100_000);
                }
            }
        } finally {
            $this->stopAllProcesses($processes);
        }

        return $exitCode;
    }

    /**
     * @param  array<string, array<int, string>>  $definitions
     * @return array<string, Process>
     */
    protected function startProcesses(array $definitions): array
    {
        $processes = [];

        foreach ($definitions as $label => $command) {
            $process = new Process($command, base_path());
            $process->setTimeout(null);
            $process->setIdleTimeout(null);
            $process->start();

            $this->line(sprintf('<info>[%s]</info> dimulai: %s', $label, implode(' ', array_slice($command, 1))));
            $processes[$label] = $process;
        }

        return $processes;
    }

    protected function registerSignalHandlers(bool &$shouldStop): void
    {
        if (!function_exists('pcntl_signal') || !defined('SIGINT') || !defined('SIGTERM')) {
            return;
        }

        $handler = static function () use (&$shouldStop): void {
            $shouldStop = true;
        };

        pcntl_signal(SIGINT, $handler);
        pcntl_signal(SIGTERM, $handler);
    }

    protected function dispatchSignals(): void
    {
        if (function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }
    }

    protected function flushProcessOutput(string $label, Process $process): void
    {
        $stdout = $process->getIncrementalOutput();
        if ($stdout !== '') {
            $this->writePrefixedLines($label, $stdout, false);
        }

        $stderr = $process->getIncrementalErrorOutput();
        if ($stderr !== '') {
            $this->writePrefixedLines($label, $stderr, true);
        }
    }

    protected function writePrefixedLines(string $label, string $chunk, bool $isError): void
    {
        foreach (preg_split('/\r\n|\r|\n/', rtrim($chunk, "\r\n")) ?: [] as $line) {
            if ($line === '') {
                continue;
            }

            $prefix = $isError ? sprintf('<comment>[%s]</comment>', $label) : sprintf('<info>[%s]</info>', $label);
            $this->line($prefix.' '.$line);
        }
    }

    /**
     * @param  array<string, Process>  $processes
     */
    protected function stopAllProcesses(array $processes): void
    {
        foreach ($processes as $label => $process) {
            $this->flushProcessOutput($label, $process);

            if ($process->isRunning()) {
                $process->stop(3);
            }
        }
    }
}
