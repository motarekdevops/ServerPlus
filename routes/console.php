<?php

use App\Jobs\CheckServerJob;
use App\Jobs\UpdateContainerStatsJob;
use App\Jobs\UpdatePodStatsJob;
use App\Models\Server;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    Server::query()->each(function (Server $server) {
        CheckServerJob::dispatch($server);
    });
})->name('serverplus:check-servers')->everyMinute()->withoutOverlapping();

Schedule::call(function () {
    Server::query()->each(function (Server $server) {
        UpdateContainerStatsJob::dispatch($server);
    });
})->name('serverplus:update-container-stats')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(function () {
    Server::query()->each(function (Server $server) {
        UpdatePodStatsJob::dispatch($server);
    });
})->name('serverplus:update-pod-stats')->everyFiveMinutes()->withoutOverlapping();

// Prunes old check results, container/pod events, resolved alerts, and commands.
Schedule::command('model:prune')->daily()->withoutOverlapping();
