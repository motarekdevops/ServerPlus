<?php

namespace App\Services;

use App\Models\ResourceTemplate;
use App\Models\Server;

class TemplateApplier
{
    public function __construct(protected SshService $sshService) {}

    /**
     * Runs the deployment described by a rendered template on the given server.
     */
    public function apply(Server $server, ResourceTemplate $template, string $content): string
    {
        return match ($template->type) {
            'docker' => $this->applyDocker($server, $content),
            'compose' => $this->applyCompose($server, $content),
            'k8s-deployment' => $this->applyK8s($server, $content),
            'dockerfile' => $this->applyDockerfile($server, $content),
            'docker-command', 'k8s-command' => $this->applyCommands($server, $content),
            default => throw new \Exception("Unsupported template type: {$template->type}"),
        };
    }

    protected function applyDocker(Server $server, string $content): string
    {
        $data = [];
        foreach (explode("\n", $content) as $line) {
            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $data[strtolower(trim($key))] = trim($value);
            }
        }

        $ssh = $this->sshService->connect($server);

        $output = $this->sshService->createContainer($ssh, [
            'name' => $data['name'] ?? null,
            'image' => $data['image'] ?? null,
            'ports' => $data['ports'] ?? null,
            'env' => $data['env'] ?? null,
        ]);

        $lines = array_filter(array_map('trim', explode("\n", $output)));
        $lastLine = end($lines) ?: '';

        if (! preg_match('/^[a-f0-9]{12,64}$/i', $lastLine)) {
            throw new \Exception($output);
        }

        return "Container created: {$lastLine}";
    }

    protected function applyCompose(Server $server, string $renderedYaml): string
    {
        $ssh = $this->sshService->connect($server);

        $tempPath = '/tmp/serverplus-compose-'.uniqid().'.yml';
        $encoded = base64_encode($renderedYaml);

        $ssh->exec("echo {$encoded} | base64 -d > {$tempPath}");
        $output = trim($ssh->exec("docker compose -f {$tempPath} up -d 2>&1"));
        $ssh->exec("rm -f {$tempPath}");

        if (str_contains(strtolower($output), 'error')) {
            throw new \Exception($output);
        }

        return $output ?: 'Stack started.';
    }

    protected function applyK8s(Server $server, string $renderedYaml): string
    {
        $ssh = $this->sshService->connect($server);

        $output = $this->sshService->applyManifest($ssh, $renderedYaml);

        if (str_contains(strtolower($output), 'error')) {
            throw new \Exception($output);
        }

        return $output;
    }

    /** Runs one docker/kubectl command per line. No shell operators allowed. */
    protected function applyCommands(Server $server, string $content): string
    {
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $content)),
            fn ($l) => $l !== '' && ! str_starts_with($l, '#'),
        ));

        foreach ($lines as $line) {
            if (! preg_match('/^(docker|kubectl) /', $line) || preg_match('/[;&|`$<>\\\\]/', $line)) {
                throw new \Exception("Only plain docker/kubectl commands are allowed: {$line}");
            }
        }

        $ssh = $this->sshService->connect($server);
        $ssh->setTimeout(300);
        $output = '';

        foreach ($lines as $line) {
            $result = trim((string) $ssh->exec("{$line} 2>&1"));
            $output .= "$ {$line}\n{$result}\n\n";

            if ($ssh->isTimeout() || $ssh->getExitStatus() !== 0) {
                throw new \Exception(Secrets::mask($output));
            }
        }

        return Secrets::mask($output);
    }

    protected function applyDockerfile(Server $server, string $dockerfileContent): string
    {
        $imageTag = null;

        if (preg_match('/^#\s*image_tag:\s*(.+)$/mi', $dockerfileContent, $m)) {
            $imageTag = trim($m[1]);
        }

        $imageTag = $imageTag ?: 'serverplus-build:'.uniqid();

        $ssh = $this->sshService->connect($server);

        $buildDir = '/tmp/serverplus-build-'.uniqid();
        $ssh->exec("mkdir -p {$buildDir}");

        $encoded = base64_encode($dockerfileContent);
        $ssh->exec("echo {$encoded} | base64 -d > {$buildDir}/Dockerfile");

        $output = trim($ssh->exec("cd {$buildDir} && docker build -t ".escapeshellarg($imageTag).' . 2>&1'));
        $ssh->exec("rm -rf {$buildDir}");

        if (str_contains(strtolower($output), 'error')) {
            throw new \Exception($output);
        }

        return "Image built: {$imageTag}";
    }
}
