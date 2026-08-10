<?php

namespace App\Services;

use App\Models\Container;
use App\Models\ServerCommand;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class ContainerCommandService
{
    public function __construct(
        protected SshService $sshService,
        protected ContainerSyncService $containerSyncService,
    ) {}

    public function createContainer(\App\Models\Server $server, array $config): ServerCommand
    {
        /** @var User $user */
        $user = Auth::user();

        try {
            $ssh = $this->sshService->connect($server);
            $output = $this->sshService->createContainer($ssh, $config);

            $lines = array_filter(array_map('trim', explode("\n", $output)));
            $lastLine = end($lines) ?: '';

            $isContainerId = (bool) preg_match('/^[a-f0-9]{12,64}$/i', $lastLine);
            $status = $isContainerId ? 'success' : 'failed';

            $ssh->disconnect();
            $freshSsh = $this->sshService->connect($server);
            $this->containerSyncService->sync($server, $this->sshService, $freshSsh);
        } catch (\Throwable $e) {
            $output = $e->getMessage();
            $status = 'failed';
        }

        return ServerCommand::create([
            'server_id' => $server->id,
            'container_id' => null,
            'container_name' => $config['name'] ?? $config['image'],
            'command_type' => 'create',
            'status' => $status,
            'output' => $output,
            'executed_by' => $user?->id,
            'executed_at' => now(),
        ]);
    }

    public function execute(Container $container, string $commandType): ServerCommand
    {
        /** @var User $user */
        $user = Auth::user();

        $server = $container->server;

        try {
            $ssh = $this->sshService->connect($server);

            $output = match ($commandType) {
                'start' => $this->sshService->startContainer($ssh, $container->container_id),
                'stop' => $this->sshService->stopContainer($ssh, $container->container_id),
                'restart' => $this->sshService->restartContainer($ssh, $container->container_id),
                'remove' => $this->sshService->removeContainer($ssh, $container->container_id),
                default => throw new \InvalidArgumentException("Unknown command type: {$commandType}"),
            };

            $status = 'success';

            $ssh->disconnect();
            $freshSsh = $this->sshService->connect($server);
            $this->containerSyncService->sync($server, $this->sshService, $freshSsh);
        } catch (\Throwable $e) {
            $output = $e->getMessage();
            $status = 'failed';
        }

        return ServerCommand::create([
            'server_id' => $server->id,
            'container_id' => $commandType === 'remove' ? null : $container->id,
            'container_name' => $container->name,
            'command_type' => $commandType,
            'status' => $status,
            'output' => $output,
            'executed_by' => $user?->id,
            'executed_at' => now(),
        ]);
    }
}
