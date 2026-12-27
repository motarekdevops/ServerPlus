<?php

namespace App\Filament\Pages;

use App\Jobs\ContainerActionJob;
use App\Jobs\CreateContainerJob;
use App\Models\Container;
use App\Models\Server;
use App\Services\SshService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Containers extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static string $view = 'filament.pages.containers';

    protected static ?string $navigationLabel = 'Containers';

    protected static ?int $navigationSort = 2;

    public function table(Table $table): Table
    {
        return $table
            ->query(Container::query()->with(['server', 'latestEvent']))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Container')
                    ->searchable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('server.name')
                    ->label('Server')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('image')
                    ->label('Image')
                    ->limit(30)
                    ->tooltip(fn ($record) => $record->image),

                Tables\Columns\BadgeColumn::make('state')
                    ->label('State')
                    ->colors([
                        'success' => 'running',
                        'danger' => 'exited',
                        'warning' => fn ($state) => str_contains($state, 'restart'),
                        'gray' => 'removed',
                    ]),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status detail')
                    ->limit(25),

                Tables\Columns\TextColumn::make('created_by')
                    ->label('Created by')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('docker_created_at')
                    ->label('Created at')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),

                Tables\Columns\TextColumn::make('cpu_percent')
                    ->label('CPU %')
                    ->formatStateUsing(fn ($state) => $state === null ? '—' : number_format($state, 1).'%')
                    ->color(fn ($state) => match (true) {
                        $state === null => 'gray',
                        $state >= 90 => 'danger',
                        $state >= 70 => 'warning',
                        default => 'success',
                    })
                    ->description(fn ($record) => $record->stats_updated_at
                        ? $record->stats_updated_at->diffForHumans()
                        : 'Not yet collected'),

                Tables\Columns\TextColumn::make('mem_usage')
                    ->label('Memory')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('latestEvent.event_type')
                    ->label('Last event')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'started', 'created' => 'success',
                        'stopped', 'removed' => 'danger',
                        'restart_loop' => 'warning',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('latestEvent.occurred_at')
                    ->label('Last change')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable()
                    ->description(fn ($record) => $record->latestEvent
                        ? $record->latestEvent->occurred_at->diffForHumans()
                        : null),

                Tables\Columns\TextColumn::make('latestEvent.triggered_by')
                    ->label('Changed by')
                    ->badge()
                    ->color('gray'),
            ])
            ->headerActions([
                Tables\Actions\Action::make('create_container')
                    ->label('Create container')
                    ->icon('heroicon-o-plus')
                    ->color('primary')
                    ->visible(fn () => auth()->user()?->isAdmin())
                    ->form([
                        Select::make('server_id')
                            ->label('Server')
                            ->options(Server::pluck('name', 'id'))
                            ->required()
                            ->searchable(),

                        TextInput::make('name')
                            ->label('Container name')
                            ->required()
                            ->regex('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/')
                            ->validationMessages([
                                'regex' => 'Use letters, numbers, dashes, dots, or underscores only.',
                            ])
                            ->maxLength(63),

                        TextInput::make('image')
                            ->label('Image')
                            ->placeholder('nginx:latest')
                            ->required()
                            ->regex('/^[a-zA-Z0-9][a-zA-Z0-9_.\/-]*(:[\w.-]+)?$/')
                            ->validationMessages([
                                'regex' => 'Enter a valid image name, e.g. nginx:latest.',
                            ]),

                        TextInput::make('ports')
                            ->label('Port mappings')
                            ->placeholder('8080:80, 8443:443')
                            ->helperText('Comma-separated host:container pairs. Leave blank for none.')
                            ->regex('/^(\d{1,5}:\d{1,5})(\s*,\s*\d{1,5}:\d{1,5})*$/')
                            ->validationMessages([
                                'regex' => 'Use host:container pairs like 8080:80, comma-separated.',
                            ]),

                        Textarea::make('env')
                            ->label('Environment variables')
                            ->placeholder("KEY=value\nANOTHER_KEY=value")
                            ->helperText('One per line. Leave blank for none.')
                            ->rows(3),
                    ])
                    ->action(function (array $data) {
                        $server = Server::findOrFail($data['server_id']);

                        CreateContainerJob::dispatch($server, $data, auth()->id());

                        Notification::make()
                            ->title('Container creation queued')
                            ->body('The new container will appear in the list once it has started.')
                            ->success()
                            ->send();
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('server_id')
                    ->label('Server')
                    ->relationship('server', 'name'),

                Tables\Filters\SelectFilter::make('state')
                    ->options([
                        'running' => 'Running',
                        'exited' => 'Exited',
                        'restarting' => 'Restarting',
                        'removed' => 'Removed',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('history')
                    ->label('History')
                    ->icon('heroicon-o-clock')
                    ->modalHeading(fn ($record) => "Event history: {$record->name}")
                    ->modalContent(fn ($record) => view('filament.pages.container-history', [
                        'events' => $record->events()->limit(50)->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Tables\Actions\Action::make('view_logs')
                    ->label('View Logs')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->modalHeading(fn ($record) => "Logs: {$record->name}")
                    ->modalContent(function ($record) {
                        try {
                            $sshService = app(SshService::class);
                            $ssh = $sshService->connect($record->server);
                            $logs = $sshService->getContainerLogs($ssh, $record->container_id ?? $record->name, 200);
                        } catch (\Throwable $e) {
                            $logs = "Could not fetch logs: {$e->getMessage()}";
                        }

                        return view('filament.pages.container-logs', [
                            'logs' => $logs,
                        ]);
                    })
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Tables\Actions\Action::make('start')
                    ->label('Start')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->visible(fn ($record) => auth()->user()?->isAdmin() && $record->state !== 'running')
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        ContainerActionJob::dispatch($record, 'start', auth()->id());
                        Notification::make()
                            ->title('Start command queued')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('stop')
                    ->label('Stop')
                    ->icon('heroicon-o-stop')
                    ->color('warning')
                    ->visible(fn ($record) => auth()->user()?->isAdmin() && $record->state === 'running')
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        ContainerActionJob::dispatch($record, 'stop', auth()->id());
                        Notification::make()
                            ->title('Stop command queued')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('restart')
                    ->label('Restart')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn () => auth()->user()?->isAdmin())
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        ContainerActionJob::dispatch($record, 'restart', auth()->id());
                        Notification::make()
                            ->title('Restart command queued')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('remove')
                    ->label('Remove')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn () => auth()->user()?->isAdmin())
                    ->requiresConfirmation()
                    ->modalHeading(fn ($record) => "Remove {$record->name}?")
                    ->modalDescription('This permanently deletes the container from the server. This cannot be undone.')
                    ->modalSubmitActionLabel('Yes, remove it')
                    ->action(function ($record) {
                        ContainerActionJob::dispatch($record, 'remove', auth()->id());
                        Notification::make()
                            ->title('Remove command queued')
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->poll('30s');
    }
}
