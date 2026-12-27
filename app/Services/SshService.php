<?php

namespace App\Services;

use App\Models\Server;
use phpseclib3\Net\SSH2;
use phpseclib3\Crypt\PublicKeyLoader;

class SshService
{
    /**
     * @throws \Exception
     */
    public function connect(Server $server): SSH2
    {
        $ssh = new SSH2($server->host, $server->port);
        $ssh->setTimeout(10);

        try {
            $key = PublicKeyLoader::load($server->private_key);
        } catch (\Throwable $e) {
            throw new \Exception("Invalid private key format: {$e->getMessage()}");
        }

        if (! $ssh->login($server->username, $key)) {
            $lastError = $ssh->getLastError();
            throw new \Exception(
                $lastError ? "Authentication failed: {$lastError}" : "Authentication failed: invalid credentials or unreachable host"
            );
        }

        return $ssh;
    }

    public function getCpuUsage(SSH2 $ssh): float
    {
        $output = $ssh->exec("top -bn1 | grep 'Cpu(s)' | awk '{print $2+$4}'");
        return (float) trim($output);
    }

    public function getRamUsage(SSH2 $ssh): float
    {
        $output = $ssh->exec("free | grep Mem | awk '{print (\$3/\$2) * 100.0}'");
        return (float) trim($output);
    }

    public function getDiskUsage(SSH2 $ssh): float
    {
        $output = $ssh->exec("df -h / | tail -1 | awk '{print \$5}' | tr -d '%'");
        return (float) trim($output);
    }

    public function getUptime(SSH2 $ssh): float
    {
        $output = $ssh->exec("cat /proc/uptime | awk '{print \$1}'");
        return (float) trim($output);
    }

    public function getAvailableUpdates(SSH2 $ssh): int
    {
        $output = $ssh->exec("apt list --upgradable 2>/dev/null | grep -c upgradable");
        return (int) trim($output);
    }

    /**
     * Returns full SSL certificate details: days remaining, issued date, expiry date.
     */
    public function getSslCertificateDetails(SSH2 $ssh, string $domain): array
    {
        $arg = escapeshellarg($domain);
        $target = escapeshellarg("{$domain}:443");
        $command = "echo | openssl s_client -servername {$arg} -connect {$target} 2>/dev/null | openssl x509 -noout -dates 2>/dev/null";

        $output = trim($ssh->exec($command));

        if (empty($output)) {
            throw new \Exception("Could not retrieve SSL certificate for {$domain}");
        }

        // Output looks like:
        // notBefore=Jan 1 00:00:00 2026 GMT
        // notAfter=Apr 1 00:00:00 2026 GMT
        preg_match('/notBefore=(.+)/', $output, $issuedMatch);
        preg_match('/notAfter=(.+)/', $output, $expiryMatch);

        if (empty($issuedMatch[1]) || empty($expiryMatch[1])) {
            throw new \Exception("Could not parse SSL certificate dates for {$domain}");
        }

        $issuedAt = strtotime(trim($issuedMatch[1]));
        $expiresAt = strtotime(trim($expiryMatch[1]));

        if ($issuedAt === false || $expiresAt === false) {
            throw new \Exception("Invalid SSL certificate date format for {$domain}");
        }

        $daysRemaining = (int) floor(($expiresAt - time()) / 86400);

        return [
            'days_remaining' => $daysRemaining,
            'issued_at' => date('Y-m-d H:i:s', $issuedAt),
            'expires_at' => date('Y-m-d H:i:s', $expiresAt),
        ];
    }

    /**
     * Detects whether a domain is served by Nginx or Apache by checking
     * common config directories on the server. Returns null if undetermined.
     */
    public function detectWebServer(SSH2 $ssh, string $domain): ?string
    {
        $arg = escapeshellarg($domain);

        $nginxCheck = trim($ssh->exec(
            "grep -rlF -- {$arg} /etc/nginx/sites-enabled/ /etc/nginx/conf.d/ 2>/dev/null | head -1"
        ));

        if (! empty($nginxCheck)) {
            return 'nginx';
        }

        $apacheCheck = trim($ssh->exec(
            "grep -rlF -- {$arg} /etc/apache2/sites-enabled/ 2>/dev/null | head -1"
        ));

        if (! empty($apacheCheck)) {
            return 'apache';
        }

        return null;
    }

    /**
     * Renews the SSL certificate via certbot and reloads the detected web server.
     */
    public function renewCertificate(SSH2 $ssh, string $domain, ?string $webServer): string
    {
        $output = $ssh->exec("sudo certbot renew --cert-name " . escapeshellarg($domain) . " --non-interactive 2>&1");

        if ($webServer === 'nginx') {
            $ssh->exec('sudo systemctl reload nginx 2>&1');
        } elseif ($webServer === 'apache') {
            $ssh->exec('sudo systemctl reload apache2 2>&1');
        }

        return $output;
    }

    /**
     * Runs a command and throws on timeout or non-zero exit status.
     */
    protected function run(SSH2 $ssh, string $command, int $timeout = 30): string
    {
        $ssh->setTimeout($timeout);
        $output = trim((string) $ssh->exec($command . ' 2>&1'));
        $timedOut = $ssh->isTimeout();
        $exit = $ssh->getExitStatus();
        $ssh->setTimeout(10);

        if ($timedOut) {
            throw new \Exception("Command timed out after {$timeout}s");
        }

        if ($exit !== 0) {
            throw new \Exception($output ?: 'Command failed with no output');
        }

        return $output;
    }

    /** Parses one JSON object per line, skipping warnings. */
    protected function jsonLines(string $output): array
    {
        $rows = array_map(fn ($line) => json_decode($line, true), explode("\n", $output));

        return array_values(array_filter($rows, 'is_array'));
    }

    public function getCurrentSshUser(SSH2 $ssh): string
    {
        return $this->run($ssh, 'whoami');
    }

    // ---------------- Docker ----------------

    public function getContainerList(SSH2 $ssh): array
    {
        $output = $this->run($ssh, "docker ps -a --no-trunc --format '{{json .}}'");

        return array_map(fn (array $c) => [
            'id' => $c['ID'],
            'name' => $c['Names'],
            'image' => $c['Image'],
            'status' => $c['Status'],
            'state' => $c['State'],
            'ports' => mb_substr($c['Ports'] ?? '', 0, 255),
            // Drop the trailing zone name (e.g. "UTC"), strtotime rejects it
            'created_at' => preg_replace('/\s+[A-Z]+$/', '', $c['CreatedAt'] ?? ''),
        ], $this->jsonLines($output));
    }

    public function getContainerStats(SSH2 $ssh): array
    {
        $output = $this->run($ssh, "docker stats --no-stream --format '{{json .}}'");
        $stats = [];

        foreach ($this->jsonLines($output) as $row) {
            $stats[$row['Name']] = [
                'cpu_percent' => (float) $row['CPUPerc'],
                'mem_usage' => $row['MemUsage'],
                'mem_percent' => (float) $row['MemPerc'],
            ];
        }

        return $stats;
    }

    public function getContainerLogs(SSH2 $ssh, string $id, int $lines = 200): string
    {
        return $this->run($ssh, 'docker logs --tail ' . $lines . ' ' . escapeshellarg($id));
    }

    public function startContainer(SSH2 $ssh, string $id): string
    {
        return $this->run($ssh, 'docker start ' . escapeshellarg($id));
    }

    public function stopContainer(SSH2 $ssh, string $id): string
    {
        return $this->run($ssh, 'docker stop ' . escapeshellarg($id), 60);
    }

    public function restartContainer(SSH2 $ssh, string $id): string
    {
        return $this->run($ssh, 'docker restart ' . escapeshellarg($id), 60);
    }

    public function removeContainer(SSH2 $ssh, string $id): string
    {
        return $this->run($ssh, 'docker rm -f ' . escapeshellarg($id), 60);
    }

    /**
     * Returns the docker output; on success the last line is the container ID.
     */
    public function createContainer(SSH2 $ssh, array $config): string
    {
        if (empty($config['image'])) {
            throw new \Exception('Image is required');
        }

        $command = 'docker run -d';

        if (! empty($config['name'])) {
            $command .= ' --name ' . escapeshellarg($config['name']);
        }

        foreach (array_filter(array_map('trim', explode(',', $config['ports'] ?? ''))) as $port) {
            $command .= ' -p ' . escapeshellarg($port);
        }

        foreach (array_filter(array_map('trim', explode("\n", $config['env'] ?? ''))) as $env) {
            $command .= ' -e ' . escapeshellarg($env);
        }

        return $this->run($ssh, $command . ' -- ' . escapeshellarg($config['image']), 300);
    }

    // ---------------- Kubernetes ----------------

    public function detectKubernetes(SSH2 $ssh): bool
    {
        $ssh->exec('kubectl get --raw=/readyz >/dev/null 2>&1');

        return $ssh->getExitStatus() === 0;
    }

    public function getPodList(SSH2 $ssh): array
    {
        $ssh->setTimeout(30);
        // stderr is discarded so warnings don't corrupt the JSON
        $output = (string) $ssh->exec('kubectl get pods -A -o json 2>/dev/null');
        $ssh->setTimeout(10);
        $data = json_decode($output, true);

        if (! isset($data['items'])) {
            throw new \Exception('Could not list pods (check kubectl access)');
        }

        return array_map(fn (array $p) => [
            'uid' => $p['metadata']['uid'],
            'namespace' => $p['metadata']['namespace'],
            'name' => $p['metadata']['name'],
            'phase' => $p['status']['phase'] ?? 'Unknown',
            'restarts' => array_sum(array_column($p['status']['containerStatuses'] ?? [], 'restartCount')),
            'node' => $p['spec']['nodeName'] ?? null,
            'created_at' => $p['metadata']['creationTimestamp'] ?? '',
        ], $data['items']);
    }

    /** Keyed by "namespace/name". Requires metrics-server. */
    public function getPodStats(SSH2 $ssh): array
    {
        $output = $this->run($ssh, 'kubectl top pods -A --no-headers');
        $stats = [];

        foreach (explode("\n", $output) as $line) {
            $cols = preg_split('/\s+/', trim($line));

            if (count($cols) === 4) {
                $stats["{$cols[0]}/{$cols[1]}"] = ['cpu_usage' => $cols[2], 'mem_usage' => $cols[3]];
            }
        }

        return $stats;
    }

    public function getPodLogs(SSH2 $ssh, string $namespace, string $name, int $lines = 200): string
    {
        return $this->run($ssh, 'kubectl logs --all-containers --tail=' . $lines
            . ' -n ' . escapeshellarg($namespace) . ' ' . escapeshellarg($name));
    }

    public function deletePod(SSH2 $ssh, string $namespace, string $name): string
    {
        return $this->run($ssh, 'kubectl delete pod -n ' . escapeshellarg($namespace)
            . ' ' . escapeshellarg($name) . ' --wait=false');
    }

    public function applyManifest(SSH2 $ssh, string $yaml): string
    {
        $encoded = base64_encode($yaml);

        return $this->run($ssh, "echo {$encoded} | base64 -d | kubectl apply -f -", 60);
    }
}