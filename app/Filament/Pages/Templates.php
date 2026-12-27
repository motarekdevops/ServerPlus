<?php

namespace App\Filament\Pages;

use App\Models\ResourceTemplate;
use App\Models\Server;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Templates extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';

    protected static string $view = 'filament.pages.templates';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?int $navigationSort = 4;

    public ?int $editingTemplateId = null;

    public string $editorContent = '';

    public ?int $selectedServerId = null;

    public bool $isApplying = false;

    public ?string $applyError = null;

    public ?string $applySuccess = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(ResourceTemplate::query()->where('is_active', true))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Template')
                    ->weight('medium')
                    ->searchable(),

                Tables\Columns\TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'docker' => 'info',
                        'compose' => 'warning',
                        'k8s-deployment' => 'success',
                        'dockerfile' => 'gray',
                        'docker-command' => 'info',
                        'k8s-command' => 'success',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('description')
                    ->label('Description')
                    ->limit(60)
                    ->wrap(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'docker' => 'Docker Container',
                        'compose' => 'Docker Compose',
                        'k8s-deployment' => 'Kubernetes',
                        'dockerfile' => 'Dockerfile',
                        'docker-command' => 'Docker Commands',
                        'k8s-command' => 'Kubernetes Commands',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('use_template')
                    ->label('Use template')
                    ->icon('heroicon-o-sparkles')
                    ->color('primary')
                    ->visible(fn () => auth()->user()?->isAdmin())
                    ->action(fn ($record) => $this->startEditing($record->id)),
            ]);
    }

    public function startEditing(int $templateId): void
    {
        $this->editingTemplateId = $templateId;
        $this->selectedServerId = null;
        $this->applyError = null;
        $this->applySuccess = null;

        $template = ResourceTemplate::findOrFail($templateId);

        $values = [];
        foreach ($template->variables as $variable) {
            $values[$variable['key']] = $variable['placeholder'] ?? $variable['key'];
        }

        $this->editorContent = $template->render($values);
    }

    public function cancelEditing(): void
    {
        $this->editingTemplateId = null;
        $this->editorContent = '';
        $this->selectedServerId = null;
        $this->applyError = null;
        $this->applySuccess = null;
    }

    public function getEditingTemplateProperty(): ?ResourceTemplate
    {
        if (! $this->editingTemplateId) {
            return null;
        }

        return ResourceTemplate::find($this->editingTemplateId);
    }

    public function getEditorLanguageProperty(): string
    {
        return match ($this->editingTemplate?->type) {
            'compose', 'k8s-deployment' => 'yaml',
            'dockerfile' => 'dockerfile',
            default => 'shell',
        };
    }

    public function getFileNameProperty(): string
    {
        return match ($this->editingTemplate?->type) {
            'docker' => 'container.env',
            'compose' => 'docker-compose.yml',
            'k8s-deployment' => 'deployment.yaml',
            'dockerfile' => 'Dockerfile',
            default => 'file',
        };
    }

    public function submitTemplate(): void
    {
        $this->applyError = null;
        $this->applySuccess = null;

        $template = $this->editingTemplate;

        if (! $template) {
            return;
        }

        if (! $this->selectedServerId) {
            $this->applyError = 'Please select a target server.';
            return;
        }

        if (str_contains($this->editorContent, '{{')) {
            $this->applyError = 'Some values still look like placeholders (e.g. {{key}}). Please replace them all before applying.';
            return;
        }

        $this->isApplying = true;

        $server = Server::findOrFail($this->selectedServerId);

        try {
            $result = match ($template->type) {
                'docker' => $this->executeDockerTemplate($server, $this->editorContent),
                'compose' => $this->executeComposeTemplate($server, $this->editorContent),
                'k8s-deployment' => $this->executeK8sTemplate($server, $this->editorContent),
                'dockerfile' => $this->executeDockerfileTemplate($server, $this->editorContent),
                'docker-command', 'k8s-command' => $this->executeCommands($server, $this->editorContent),
                default => throw new \Exception("Unsupported template type: {$template->type}"),
            };

            $this->applySuccess = $result ?: 'Applied successfully.';
            $this->record($server, $template, true, $this->applySuccess);

            Notification::make()
                ->title('Template applied')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            $this->applyError = $e->getMessage();
            $this->record($server, $template, false, $this->applyError);

            Notification::make()
                ->title('Template failed')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } finally {
            $this->isApplying = false;
        }
    }

    protected function executeDockerTemplate(Server $server, string $content): string
    {
        $data = [];
        foreach (explode("\n", $content) as $line) {
            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $data[strtolower(trim($key))] = trim($value);
            }
        }

        $sshService = app(\App\Services\SshService::class);
        $ssh = $sshService->connect($server);

        $output = $sshService->createContainer($ssh, [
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

    protected function executeComposeTemplate(Server $server, string $renderedYaml): string
    {
        $sshService = app(\App\Services\SshService::class);
        $ssh = $sshService->connect($server);

        $tempPath = '/tmp/serverplus-compose-' . uniqid() . '.yml';
        $encoded = base64_encode($renderedYaml);

        $ssh->exec("echo {$encoded} | base64 -d > {$tempPath}");
        $output = trim($ssh->exec("docker compose -f {$tempPath} up -d 2>&1"));
        $ssh->exec("rm -f {$tempPath}");

        if (str_contains(strtolower($output), 'error')) {
            throw new \Exception($output);
        }

        return $output ?: 'Stack started.';
    }

    protected function executeK8sTemplate(Server $server, string $renderedYaml): string
    {
        $sshService = app(\App\Services\SshService::class);
        $ssh = $sshService->connect($server);

        $output = $sshService->applyManifest($ssh, $renderedYaml);

        if (str_contains(strtolower($output), 'error')) {
            throw new \Exception($output);
        }

        return $output;
    }

    /** Runs one docker/kubectl command per line. No shell operators allowed. */
    protected function executeCommands(Server $server, string $content): string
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

        $ssh = app(\App\Services\SshService::class)->connect($server);
        $ssh->setTimeout(300);
        $output = '';

        foreach ($lines as $line) {
            $result = trim((string) $ssh->exec("{$line} 2>&1"));
            $output .= "$ {$line}\n{$result}\n\n";

            if ($ssh->isTimeout() || $ssh->getExitStatus() !== 0) {
                throw new \Exception(\App\Services\Secrets::mask($output));
            }
        }

        return \App\Services\Secrets::mask($output);
    }

    protected function record(Server $server, $template, bool $success, string $output): void
    {
        \App\Models\Deployment::create([
            'server_id' => $server->id,
            'user_id' => auth()->id(),
            'template' => $template->name,
            'type' => $template->type,
            'content' => \App\Services\Secrets::mask($this->editorContent),
            'output' => mb_substr(\App\Services\Secrets::mask($output), 0, 20000),
            'success' => $success,
        ]);
    }

    protected function executeDockerfileTemplate(Server $server, string $dockerfileContent): string
    {
        $imageTag = null;

        if (preg_match('/^#\s*image_tag:\s*(.+)$/mi', $dockerfileContent, $m)) {
            $imageTag = trim($m[1]);
        }

        $imageTag = $imageTag ?: 'serverplus-build:' . uniqid();

        $sshService = app(\App\Services\SshService::class);
        $ssh = $sshService->connect($server);

        $buildDir = '/tmp/serverplus-build-' . uniqid();
        $ssh->exec("mkdir -p {$buildDir}");

        $encoded = base64_encode($dockerfileContent);
        $ssh->exec("echo {$encoded} | base64 -d > {$buildDir}/Dockerfile");

        $output = trim($ssh->exec("cd {$buildDir} && docker build -t " . escapeshellarg($imageTag) . " . 2>&1"));
        $ssh->exec("rm -rf {$buildDir}");

        if (str_contains(strtolower($output), 'error')) {
            throw new \Exception($output);
        }

        return "Image built: {$imageTag}";
    }
}
