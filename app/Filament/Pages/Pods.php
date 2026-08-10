<?php

namespace App\Filament\Pages;

use App\Models\Pod;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Pods extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-cube-transparent';

    protected static string $view = 'filament.pages.pods';

    protected static ?string $navigationLabel = 'Pods';

    protected static ?int $navigationSort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->query(Pod::query()->with(['server', 'latestEvent']))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Pod')
                    ->searchable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('namespace')
                    ->label('Namespace')
                    ->badge()
                    ->color('gray')
                    ->searchable(),

                Tables\Columns\TextColumn::make('server.name')
                    ->label('Server')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('node')
                    ->label('Node'),

                Tables\Columns\BadgeColumn::make('phase')
                    ->label('Phase')
                    ->colors([
                        'success' => 'Running',
                        'warning' => 'Pending',
                        'danger' => fn ($state) => in_array($state, ['Failed', 'Unknown', 'removed']),
                        'gray' => 'Succeeded',
                    ]),

                Tables\Columns\TextColumn::make('restarts')
                    ->label('Restarts')
                    ->badge()
                    ->color(fn ($state) => $state > 5 ? 'danger' : ($state > 0 ? 'warning' : 'gray')),

                Tables\Columns\TextColumn::make('cpu_usage')
                    ->label('CPU')
                    ->placeholder('—')
                    ->description(fn ($record) => $record->stats_updated_at
                        ? $record->stats_updated_at->diffForHumans()
                        : null),

                Tables\Columns\TextColumn::make('mem_usage')
                    ->label('Memory')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('k8s_created_at')
                    ->label('Created at')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),

                Tables\Columns\TextColumn::make('latestEvent.event_type')
                    ->label('Last event')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'started', 'created' => 'success',
                        'failed', 'removed' => 'danger',
                        'restarted', 'pending' => 'warning',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('latestEvent.occurred_at')
                    ->label('Last change')
                    ->dateTime('Y-m-d H:i:s')
                    ->description(fn ($record) => $record->latestEvent
                        ? $record->latestEvent->occurred_at->diffForHumans()
                        : null),

                Tables\Columns\TextColumn::make('latestEvent.triggered_by')
                    ->label('Changed by')
                    ->badge()
                    ->color('gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('server_id')
                    ->label('Server')
                    ->relationship('server', 'name'),

                Tables\Filters\SelectFilter::make('namespace')
                    ->options(fn () => Pod::query()->distinct()->pluck('namespace', 'namespace')),

                Tables\Filters\SelectFilter::make('phase')
                    ->options([
                        'Running' => 'Running',
                        'Pending' => 'Pending',
                        'Failed' => 'Failed',
                        'Succeeded' => 'Succeeded',
                        'removed' => 'Removed',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('history')
                    ->label('History')
                    ->icon('heroicon-o-clock')
                    ->modalHeading(fn ($record) => "Event history: {$record->name}")
                    ->modalContent(fn ($record) => view('filament.pages.pod-history', [
                        'events' => $record->events()->limit(50)->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Tables\Actions\Action::make('logs')
                    ->label('Logs')
                    ->icon('heroicon-o-document-text')
                    ->modalHeading(fn ($record) => "Logs: {$record->name}")
                    ->modalContent(function ($record) {
                        $sshService = app(\App\Services\SshService::class);
                        try {
                            $ssh = $sshService->connect($record->server);
                            $logs = $sshService->getPodLogs($ssh, $record->namespace, $record->name);
                        } catch (\Throwable $e) {
                            $logs = "Could not fetch logs: {$e->getMessage()}";
                        }

                        return view('filament.pages.pod-logs', ['logs' => $logs]);
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Tables\Actions\Action::make('delete_pod')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn () => auth()->user()?->isAdmin())
                    ->requiresConfirmation()
                    ->modalHeading(fn ($record) => "Delete pod {$record->name}?")
                    ->modalDescription('Kubernetes will typically recreate this pod automatically if it is managed by a Deployment/ReplicaSet. This cannot be undone directly.')
                    ->modalSubmitActionLabel('Yes, delete it')
                    ->action(function ($record) {
                        $sshService = app(\App\Services\SshService::class);
                        $podSyncService = app(\App\Services\PodSyncService::class);

                        try {
                            $ssh = $sshService->connect($record->server);
                            $output = $sshService->deletePod($ssh, $record->namespace, $record->name);

                            $freshSsh = $sshService->connect($record->server);
                            $podSyncService->sync($record->server, $sshService, $freshSsh);

                            \Filament\Notifications\Notification::make()
                                ->title('Delete command sent')
                                ->body(str($output)->limit(150))
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            \Filament\Notifications\Notification::make()
                                ->title('Delete failed')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->poll('30s');
    }
}
