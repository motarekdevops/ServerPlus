<?php

namespace App\Jobs;

use App\Models\Server;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class TestServerConnectionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public Server $server, public ?int $userId = null) {}

    public function handle(SshService $sshService): void
    {
        try {
            $sshService->connect($this->server);

            $this->server->update([
                'status' => 'online',
                'last_error' => null,
                'last_checked_at' => now(),
            ]);

            Log::info('Server connection test succeeded', ['server_id' => $this->server->id]);
        } catch (\Throwable $e) {
            $this->server->update([
                'status' => 'offline',
                'last_error' => $e->getMessage(),
            ]);

            Log::warning('Server connection test failed', [
                'server_id' => $this->server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
