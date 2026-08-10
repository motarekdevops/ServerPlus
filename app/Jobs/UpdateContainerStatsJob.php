<?php

namespace App\Jobs;

use App\Models\Container;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UpdateContainerStatsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Server $server) {}

    public function handle(SshService $sshService): void
    {
        try {
            $ssh = $sshService->connect($this->server);
            $stats = $sshService->getContainerStats($ssh);
        } catch (\Throwable $e) {
            return;
        }

        foreach ($stats as $name => $data) {
            Container::where('server_id', $this->server->id)
                ->where('name', $name)
                ->update([
                    'cpu_percent' => $data['cpu_percent'],
                    'mem_usage' => $data['mem_usage'],
                    'mem_percent' => $data['mem_percent'],
                    'stats_updated_at' => now(),
                ]);
        }
    }
}
