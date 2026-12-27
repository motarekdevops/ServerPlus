<?php

namespace App\Jobs;

use App\Models\Pod;
use App\Services\PodSyncService;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DeletePodJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public Pod $pod, public ?int $userId = null) {}

    public function handle(SshService $sshService, PodSyncService $podSyncService): void
    {
        $pod = $this->pod->fresh();

        if (! $pod) {
            return;
        }

        try {
            $ssh = $sshService->connect($pod->server);
            $sshService->deletePod($ssh, $pod->namespace, $pod->name);

            $freshSsh = $sshService->connect($pod->server);
            $podSyncService->sync($pod->server, $sshService, $freshSsh);

            Log::info('Pod deleted', [
                'server_id' => $pod->server_id,
                'namespace' => $pod->namespace,
                'pod' => $pod->name,
            ]);
        } catch (\Throwable $e) {
            Log::error('Pod deletion failed', [
                'server_id' => $pod->server_id,
                'namespace' => $pod->namespace,
                'pod' => $pod->name,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
