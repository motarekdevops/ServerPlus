<?php

namespace App\Jobs;

use App\Models\Container;
use App\Services\ContainerCommandService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ContainerActionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public Container $container, public string $commandType, public ?int $userId = null) {}

    public function handle(ContainerCommandService $service): void
    {
        $service->execute($this->container, $this->commandType, $this->userId);
    }
}
