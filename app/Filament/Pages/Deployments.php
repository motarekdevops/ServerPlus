<?php

namespace App\Filament\Pages;

use App\Models\Deployment;
use App\Models\Server;
use App\Services\DeploymentInspector;
use Filament\Pages\Page;

class Deployments extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-rocket-launch';

    protected static string $view = 'filament.pages.deployments';

    protected static ?int $navigationSort = 5;

    public ?int $serverId = null;

    public array $items = [];

    public array $problems = [];

    public function load(DeploymentInspector $inspector): void
    {
        $this->items = $this->problems = [];

        if (! $server = Server::find($this->serverId)) {
            return;
        }

        try {
            ['items' => $this->items, 'errors' => $this->problems] = $inspector->inspect($server);
        } catch (\Throwable $e) {
            $this->problems = [$e->getMessage()];
        }
    }

    protected function getViewData(): array
    {
        return [
            'servers' => Server::pluck('name', 'id'),
            'history' => Deployment::with('server', 'user')
                ->when($this->serverId, fn ($q) => $q->where('server_id', $this->serverId))
                ->latest()->limit(30)->get(),
        ];
    }
}
