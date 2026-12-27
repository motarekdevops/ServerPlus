<?php

namespace App\Jobs;

use App\Models\Server;
use App\Services\ContainerCommandService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreateContainerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public Server $server, public array $config, public ?int $userId = null) {}

    public function handle(ContainerCommandService $service): void
    {
        $service->createContainer($this->server, $this->config, $this->userId);
    }
}
