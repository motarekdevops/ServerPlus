<?php

namespace App\Filament\Pages;

use App\Jobs\ApplyTemplateJob;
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

        if (! $template->isSupportedType()) {
            $this->applyError = "Unsupported template type: {$template->type}";

            return;
        }

        $server = Server::findOrFail($this->selectedServerId);

        ApplyTemplateJob::dispatch($server, $template, $this->editorContent, auth()->id());

        $this->applySuccess = 'Deployment queued. The result will appear in the deployment history shortly.';

        Notification::make()
            ->title('Template deployment queued')
            ->success()
            ->send();
    }
}
