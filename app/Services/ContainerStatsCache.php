<?php

namespace App\Services;

use App\Models\Server;

class ContainerStatsCache
{
    protected array $cache = [];

    public function __construct(protected SshService $sshService) {}

    /**
     * Returns docker stats for the given server, cached per-request to avoid
     * repeated SSH connections when rendering multiple container rows.
     */
    public function for(Server $server): array
    {
        if (isset($this->cache[$server->id])) {
            return $this->cache[$server->id];
        }

        try {
            $ssh = $this->sshService->connect($server);
            $stats = $this->sshService->getContainerStats($ssh);
        } catch (\Throwable $e) {
            $stats = [];
        }

        return $this->cache[$server->id] = $stats;
    }
}
