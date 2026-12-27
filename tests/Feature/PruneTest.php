<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\CheckResult;
use App\Models\Container;
use App\Models\ContainerEvent;
use App\Models\Pod;
use App\Models\PodEvent;
use App\Models\Server;
use App\Models\ServerCheck;
use App\Models\ServerCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_prune_removes_only_expired_data_and_keeps_unresolved_alerts(): void
    {
        $server = Server::create([
            'name' => 'Web 1',
            'host' => '203.0.113.10',
            'port' => 22,
            'username' => 'root',
            'private_key' => 'fake-key',
            'status' => 'online',
        ]);

        $check = ServerCheck::create([
            'server_id' => $server->id,
            'type' => 'cpu',
            'warning_threshold' => 70,
            'critical_threshold' => 90,
            'is_active' => true,
        ]);

        $oldResult = CheckResult::create([
            'server_check_id' => $check->id,
            'value' => 10,
            'status' => 'ok',
        ]);
        $oldResult->forceFill(['created_at' => now()->subDays(31)])->save();
        $freshResult = CheckResult::create([
            'server_check_id' => $check->id,
            'value' => 20,
            'status' => 'ok',
        ]);

        $container = Container::create([
            'server_id' => $server->id,
            'container_id' => 'c1',
            'name' => 'web',
            'image' => 'nginx:latest',
            'status' => 'Up',
            'state' => 'running',
            'last_seen_at' => now(),
        ]);
        ContainerEvent::create([
            'container_id' => $container->id,
            'server_id' => $server->id,
            'event_type' => 'created',
            'to_state' => 'running',
            'occurred_at' => now()->subDays(31),
        ]);
        $freshContainerEvent = ContainerEvent::create([
            'container_id' => $container->id,
            'server_id' => $server->id,
            'event_type' => 'started',
            'to_state' => 'running',
            'occurred_at' => now(),
        ]);

        $pod = Pod::create([
            'server_id' => $server->id,
            'namespace' => 'default',
            'name' => 'web-1',
            'uid' => 'uid-1',
            'phase' => 'Running',
            'restarts' => 0,
            'last_seen_at' => now(),
        ]);
        PodEvent::create([
            'pod_id' => $pod->id,
            'server_id' => $server->id,
            'event_type' => 'created',
            'to_phase' => 'Running',
            'occurred_at' => now()->subDays(31),
        ]);
        $freshPodEvent = PodEvent::create([
            'pod_id' => $pod->id,
            'server_id' => $server->id,
            'event_type' => 'started',
            'to_phase' => 'Running',
            'occurred_at' => now(),
        ]);

        $oldResolved = Alert::create([
            'server_id' => $server->id,
            'rule_triggered' => 'old resolved',
            'message' => 'old resolved',
            'is_resolved' => true,
        ]);
        $oldResolved->forceFill(['created_at' => now()->subDays(91)])->save();
        $oldUnresolved = Alert::create([
            'server_id' => $server->id,
            'rule_triggered' => 'old unresolved',
            'message' => 'old unresolved',
            'is_resolved' => false,
        ]);
        $oldUnresolved->forceFill(['created_at' => now()->subDays(91)])->save();
        $freshResolved = Alert::create([
            'server_id' => $server->id,
            'rule_triggered' => 'fresh resolved',
            'message' => 'fresh resolved',
            'is_resolved' => true,
        ]);

        ServerCommand::create([
            'server_id' => $server->id,
            'container_name' => 'web',
            'command_type' => 'stop',
            'status' => 'success',
            'executed_at' => now()->subDays(31),
        ]);
        $freshCommand = ServerCommand::create([
            'server_id' => $server->id,
            'container_name' => 'web',
            'command_type' => 'start',
            'status' => 'success',
            'executed_at' => now(),
        ]);

        $this->artisan('model:prune')->assertExitCode(0);

        $this->assertSame([$freshResult->id], CheckResult::pluck('id')->all());
        $this->assertSame([$freshContainerEvent->id], ContainerEvent::pluck('id')->all());
        $this->assertSame([$freshPodEvent->id], PodEvent::pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$oldUnresolved->id, $freshResolved->id],
            Alert::pluck('id')->all()
        );
        $this->assertSame([$freshCommand->id], ServerCommand::pluck('id')->all());
    }
}
