<?php

namespace App\Jobs;

use App\Models\Pod;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UpdatePodStatsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Server $server) {}

    public function handle(SshService $sshService): void
    {
        try {
            $ssh = $sshService->connect($this->server);

            if (! $sshService->detectKubernetes($ssh)) {
                return;
            }

            $stats = $sshService->getPodStats($ssh);
        } catch (\Throwable $e) {
            return;
        }

        foreach ($stats as $key => $data) {
            [$namespace, $name] = explode('/', $key, 2);

            Pod::where('server_id', $this->server->id)
                ->where('namespace', $namespace)
                ->where('name', $name)
                ->update([
                    'cpu_usage' => $data['cpu_usage'],
                    'mem_usage' => $data['mem_usage'],
                    'stats_updated_at' => now(),
                ]);
        }
    }
}
