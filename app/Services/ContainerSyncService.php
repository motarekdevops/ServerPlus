<?php

namespace App\Services;

use App\Models\Container;
use App\Models\ContainerEvent;
use App\Models\Server;
use phpseclib3\Net\SSH2;

class ContainerSyncService
{
    public function sync(Server $server, SshService $sshService, SSH2 $ssh): void
    {
        $liveContainers = $sshService->getContainerList($ssh);
        $triggeredBy = $sshService->getCurrentSshUser($ssh);
        $now = now();

        $seenContainerIds = [];

        foreach ($liveContainers as $live) {
            $seenContainerIds[] = $live['id'];

            $existing = Container::where('server_id', $server->id)
                ->where('container_id', $live['id'])
                ->first();

            $dockerCreatedAt = strtotime($live['created_at']);
            $dockerCreatedAt = $dockerCreatedAt ? date('Y-m-d H:i:s', $dockerCreatedAt) : null;

            if (! $existing) {
                $container = Container::create([
                    'server_id' => $server->id,
                    'container_id' => $live['id'],
                    'name' => $live['name'],
                    'image' => $live['image'],
                    'status' => $live['status'],
                    'state' => $live['state'],
                    'ports' => $live['ports'],
                    'docker_created_at' => $dockerCreatedAt,
                    'created_by' => $triggeredBy,
                    'last_seen_at' => $now,
                ]);

                ContainerEvent::create([
                    'container_id' => $container->id,
                    'server_id' => $server->id,
                    'event_type' => 'created',
                    'from_state' => null,
                    'to_state' => $live['state'],
                    'triggered_by' => $triggeredBy,
                    'occurred_at' => $now,
                ]);

                continue;
            }

            $stateChanged = $existing->state !== $live['state'];
            $isRestartLoop = str_contains($live['status'], 'Restarting');

            if ($stateChanged) {
                $eventType = match (true) {
                    $isRestartLoop => 'restart_loop',
                    $live['state'] === 'running' => 'started',
                    default => 'stopped',
                };

                ContainerEvent::create([
                    'container_id' => $existing->id,
                    'server_id' => $server->id,
                    'event_type' => $eventType,
                    'from_state' => $existing->state,
                    'to_state' => $live['state'],
                    'triggered_by' => $triggeredBy,
                    'occurred_at' => $now,
                ]);
            }

            $existing->update([
                'name' => $live['name'],
                'image' => $live['image'],
                'status' => $live['status'],
                'state' => $live['state'],
                'ports' => $live['ports'],
                'last_seen_at' => $now,
            ]);
        }

        $missing = Container::where('server_id', $server->id)
            ->whereNotIn('container_id', $seenContainerIds)
            ->where('state', '!=', 'removed')
            ->get();

        foreach ($missing as $container) {
            ContainerEvent::create([
                'container_id' => $container->id,
                'server_id' => $server->id,
                'event_type' => 'removed',
                'from_state' => $container->state,
                'to_state' => 'removed',
                'triggered_by' => $triggeredBy,
                'occurred_at' => $now,
            ]);

            $container->update(['state' => 'removed', 'last_seen_at' => $now]);
        }
    }
}
