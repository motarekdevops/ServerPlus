<?php

namespace App\Jobs;

use App\Models\Deployment;
use App\Models\ResourceTemplate;
use App\Models\Server;
use App\Services\Secrets;
use App\Services\TemplateApplier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ApplyTemplateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public Server $server,
        public ResourceTemplate $template,
        public string $content,
        public ?int $userId = null,
    ) {}

    public function handle(TemplateApplier $applier): void
    {
        $maskedContent = Secrets::mask($this->content);

        try {
            $output = $applier->apply($this->server, $this->template, $this->content);
            $this->record(true, $maskedContent, $output);

            Log::info('Template deployed', [
                'server_id' => $this->server->id,
                'template' => $this->template->name,
            ]);
        } catch (\Throwable $e) {
            $this->record(false, $maskedContent, $e->getMessage());

            Log::error('Template deployment failed', [
                'server_id' => $this->server->id,
                'template' => $this->template->name,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function record(bool $success, string $content, string $output): void
    {
        Deployment::create([
            'server_id' => $this->server->id,
            'user_id' => $this->userId,
            'template' => $this->template->name,
            'type' => $this->template->type,
            'content' => $content,
            'output' => mb_substr(Secrets::mask($output), 0, 20000),
            'success' => $success,
        ]);
    }
}
