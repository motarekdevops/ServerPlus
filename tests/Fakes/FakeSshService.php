<?php

namespace Tests\Fakes;

use App\Models\Server;
use App\Services\SshService;
use phpseclib3\Net\SSH2;

class FakeSshService extends SshService
{
    public ?\Throwable $connectError = null;

    public int $connectCalls = 0;

    public array $calls = [];

    public array $metrics = [
        'cpu' => 0.0,
        'ram' => 0.0,
        'disk' => 0.0,
        'uptime' => 0.0,
        'updates' => 0,
    ];

    public array $metricErrors = [];

    public array $sslDetails = [];

    public ?string $webServer = 'nginx';

    public string $renewOutput = 'renewed';

    public array $containers = [];

    public array $containerStats = [];

    public string $currentUser = 'tester';

    public array $pods = [];

    public array $podStats = [];

    public bool $kubernetesDetected = false;

    public string $createContainerOutput = 'abc123def456';

    public function connect(Server $server): SSH2
    {
        $this->connectCalls++;

        if ($this->connectError) {
            throw $this->connectError;
        }

        return new SSH2('example.invalid');
    }

    public function getCpuUsage(SSH2 $ssh): float
    {
        return $this->metric('cpu');
    }

    public function getRamUsage(SSH2 $ssh): float
    {
        return $this->metric('ram');
    }

    public function getDiskUsage(SSH2 $ssh): float
    {
        return $this->metric('disk');
    }

    public function getUptime(SSH2 $ssh): float
    {
        return $this->metric('uptime');
    }

    public function getAvailableUpdates(SSH2 $ssh): int
    {
        return (int) $this->metric('updates');
    }

    protected function metric(string $name): float
    {
        if (isset($this->metricErrors[$name])) {
            throw $this->metricErrors[$name];
        }

        return (float) ($this->metrics[$name] ?? 0.0);
    }

    public function getSslCertificateDetails(SSH2 $ssh, string $domain): array
    {
        if (empty($this->sslDetails)) {
            throw new \Exception("No certificate for {$domain}");
        }

        return $this->sslDetails;
    }

    public function detectWebServer(SSH2 $ssh, string $domain): ?string
    {
        return $this->webServer;
    }

    public function renewCertificate(SSH2 $ssh, string $domain, ?string $webServer): string
    {
        $this->calls[] = "renew:{$domain}:{$webServer}";

        return $this->renewOutput;
    }

    public function getContainerList(SSH2 $ssh): array
    {
        return $this->containers;
    }

    public function getContainerStats(SSH2 $ssh): array
    {
        return $this->containerStats;
    }

    public function getCurrentSshUser(SSH2 $ssh): string
    {
        return $this->currentUser;
    }

    public function createContainer(SSH2 $ssh, array $config): string
    {
        $this->calls[] = 'createContainer';

        return $this->createContainerOutput;
    }

    public function startContainer(SSH2 $ssh, string $id): string
    {
        $this->calls[] = "start:{$id}";

        return 'started';
    }

    public function stopContainer(SSH2 $ssh, string $id): string
    {
        $this->calls[] = "stop:{$id}";

        return 'stopped';
    }

    public function restartContainer(SSH2 $ssh, string $id): string
    {
        $this->calls[] = "restart:{$id}";

        return 'restarted';
    }

    public function removeContainer(SSH2 $ssh, string $id): string
    {
        $this->calls[] = "remove:{$id}";

        return 'removed';
    }

    public function getPodList(SSH2 $ssh): array
    {
        return $this->pods;
    }

    public function getPodStats(SSH2 $ssh): array
    {
        return $this->podStats;
    }

    public function detectKubernetes(SSH2 $ssh): bool
    {
        return $this->kubernetesDetected;
    }

    public function deletePod(SSH2 $ssh, string $namespace, string $name): string
    {
        $this->calls[] = "deletePod:{$namespace}/{$name}";

        return "pod \"{$name}\" deleted";
    }
}
