<?php

namespace App\Services;

use App\Models\Server;

/** Reads what is running on a server. Env values never leave this class. */
class DeploymentInspector
{
    public function __construct(protected SshService $ssh) {}

    public function inspect(Server $server): array
    {
        $conn = $this->ssh->connect($server);
        $conn->setTimeout(60);
        $errors = [];

        $docker = json_decode((string) $conn->exec('ids=$(docker ps -aq) && { [ -z "$ids" ] && echo "[]" || docker inspect $ids; } 2>/dev/null'), true);
        if (! is_array($docker)) {
            $errors[] = 'Could not read Docker (is it installed and allowed for this user?)';
        }

        $k8s = json_decode((string) $conn->exec('kubectl get deployments,statefulsets,daemonsets -A -o json 2>/dev/null'), true);
        if (! isset($k8s['items'])) {
            $errors[] = 'Could not read Kubernetes (kubectl missing or no access)';
        }

        return [
            'errors' => $errors,
            'items' => array_merge(
                array_map([$this, 'docker'], is_array($docker) ? $docker : []),
                array_map([$this, 'workload'], $k8s['items'] ?? []),
            ),
        ];
    }

    protected function env(array $pairs): array
    {
        return array_map(fn ($p) => explode('=', $p, 2)[0] . '=' . Secrets::HIDDEN, $pairs);
    }

    protected function docker(array $c): array
    {
        $ports = [];
        foreach ($c['HostConfig']['PortBindings'] ?? [] as $inner => $binds) {
            foreach ($binds ?? [] as $b) {
                $ports[] = ($b['HostIp'] ?: '0.0.0.0') . ":{$b['HostPort']} → {$inner}";
            }
        }

        $command = implode(' ', array_merge((array) ($c['Config']['Entrypoint'] ?? []), (array) ($c['Config']['Cmd'] ?? [])));

        return [
            'kind' => 'Docker',
            'name' => ltrim($c['Name'], '/'),
            'state' => $c['State']['Status'],
            'details' => [
                'Image' => [$c['Config']['Image']],
                'Created' => [$c['Created']],
                'Compose project' => array_filter([$c['Config']['Labels']['com.docker.compose.project'] ?? null]),
                'Command' => array_filter([Secrets::mask($command)]),
                'Ports' => $ports,
                'Volumes' => array_map(fn ($m) => ($m['Name'] ?? $m['Source']) . ' → ' . $m['Destination'], $c['Mounts'] ?? []),
                'Networks' => array_keys($c['NetworkSettings']['Networks'] ?? []),
                'Restart policy' => [$c['HostConfig']['RestartPolicy']['Name'] ?: 'no'],
                'Env' => $this->env($c['Config']['Env'] ?? []),
            ],
        ];
    }

    protected function workload(array $w): array
    {
        $spec = $w['spec']['template']['spec'];
        $ready = $w['status']['readyReplicas'] ?? $w['status']['numberReady'] ?? 0;
        $wanted = $w['spec']['replicas'] ?? $w['status']['desiredNumberScheduled'] ?? 0;
        $images = $ports = $env = $mounts = $resources = [];

        foreach ($spec['containers'] as $c) {
            $images[] = "{$c['name']}: {$c['image']}";
            foreach ($c['ports'] ?? [] as $p) {
                $ports[] = $p['containerPort'] . '/' . ($p['protocol'] ?? 'TCP');
            }
            foreach ($c['env'] ?? [] as $e) {
                $ref = $e['valueFrom']['secretKeyRef'] ?? $e['valueFrom']['configMapKeyRef'] ?? null;
                $env[] = $e['name'] . ($ref ? " (from {$ref['name']})" : '=' . Secrets::HIDDEN);
            }
            foreach ($c['volumeMounts'] ?? [] as $m) {
                $mounts[] = "{$m['name']} → {$m['mountPath']}";
            }
            if (! empty($c['resources'])) {
                $resources[] = "{$c['name']}: " . json_encode($c['resources']);
            }
        }

        return [
            'kind' => $w['kind'],
            'name' => "{$w['metadata']['namespace']}/{$w['metadata']['name']}",
            'state' => "{$ready}/{$wanted} ready",
            'details' => [
                'Images' => $images,
                'Created' => [$w['metadata']['creationTimestamp']],
                'Ports' => $ports,
                'Volumes' => $mounts,
                'Resources' => $resources,
                'Env' => $env,
            ],
        ];
    }
}
