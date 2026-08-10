<?php

namespace App\Services;

use App\Models\Pod;
use App\Models\PodEvent;
use App\Models\Server;
use phpseclib3\Net\SSH2;

class PodSyncService
{
    public function sync(Server $server, SshService $sshService, SSH2 $ssh): void
    {
        $livePods = $sshService->getPodList($ssh);
        $triggeredBy = $sshService->getCurrentSshUser($ssh);
        $now = now();

        $seenUids = [];

        foreach ($livePods as $live) {
            $seenUids[] = $live['uid'];

            $existing = Pod::where('server_id', $server->id)
                ->where('uid', $live['uid'])
                ->first();

            $k8sCreatedAt = strtotime($live['created_at']);
            $k8sCreatedAt = $k8sCreatedAt ? date('Y-m-d H:i:s', $k8sCreatedAt) : null;

            if (! $existing) {
                $pod = Pod::create([
                    'server_id' => $server->id,
                    'namespace' => $live['namespace'],
                    'name' => $live['name'],
                    'uid' => $live['uid'],
                    'phase' => $live['phase'],
                    'restarts' => $live['restarts'],
                    'node' => $live['node'],
                    'k8s_created_at' => $k8sCreatedAt,
                    'last_seen_at' => $now,
                ]);

                PodEvent::create([
                    'pod_id' => $pod->id,
                    'server_id' => $server->id,
                    'event_type' => 'created',
                    'from_phase' => null,
                    'to_phase' => $live['phase'],
                    'triggered_by' => $triggeredBy,
                    'occurred_at' => $now,
                ]);

                continue;
            }

            $phaseChanged = $existing->phase !== $live['phase'];
            $restartIncreased = $live['restarts'] > $existing->restarts;

            if ($phaseChanged) {
                $eventType = match ($live['phase']) {
                    'Running' => 'started',
                    'Failed' => 'failed',
                    'Succeeded' => 'completed',
                    'Pending' => 'pending',
                    default => 'phase_changed',
                };

                PodEvent::create([
                    'pod_id' => $existing->id,
                    'server_id' => $server->id,
                    'event_type' => $eventType,
                    'from_phase' => $existing->phase,
                    'to_phase' => $live['phase'],
                    'triggered_by' => $triggeredBy,
                    'occurred_at' => $now,
                ]);
            } elseif ($restartIncreased) {
                PodEvent::create([
                    'pod_id' => $existing->id,
                    'server_id' => $server->id,
                    'event_type' => 'restarted',
                    'from_phase' => $existing->phase,
                    'to_phase' => $live['phase'],
                    'triggered_by' => $triggeredBy,
                    'occurred_at' => $now,
                ]);
            }

            $existing->update([
                'namespace' => $live['namespace'],
                'name' => $live['name'],
                'phase' => $live['phase'],
                'restarts' => $live['restarts'],
                'node' => $live['node'],
                'last_seen_at' => $now,
            ]);
        }

        $missing = Pod::where('server_id', $server->id)
            ->whereNotIn('uid', $seenUids)
            ->where('phase', '!=', 'removed')
            ->get();

        foreach ($missing as $pod) {
            PodEvent::create([
                'pod_id' => $pod->id,
                'server_id' => $server->id,
                'event_type' => 'removed',
                'from_phase' => $pod->phase,
                'to_phase' => 'removed',
                'triggered_by' => $triggeredBy,
                'occurred_at' => $now,
            ]);

            $pod->update(['phase' => 'removed', 'last_seen_at' => $now]);
        }
    }
}
