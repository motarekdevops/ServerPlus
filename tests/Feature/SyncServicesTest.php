<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\ContainerEvent;
use App\Models\Pod;
use App\Models\PodEvent;
use App\Models\Server;
use App\Services\ContainerSyncService;
use App\Services\PodSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use phpseclib3\Net\SSH2;
use Tests\Fakes\FakeSshService;
use Tests\TestCase;

class SyncServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function makeServer(): Server
    {
        return Server::create([
            'name' => 'Web 1',
            'host' => '203.0.113.10',
            'port' => 22,
            'username' => 'root',
            'private_key' => 'fake-key',
            'status' => 'online',
        ]);
    }

    protected function containerFixture(string $id, string $name, string $state = 'running'): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'image' => 'nginx:latest',
            'status' => $state === 'running' ? 'Up 5 minutes' : 'Exited (0) 1 minute ago',
            'state' => $state,
            'ports' => '0.0.0.0:80->80/tcp',
            'created_at' => '2026-01-01 00:00:00',
        ];
    }

    protected function podFixture(string $uid, string $name, string $phase = 'Running', int $restarts = 0): array
    {
        return [
            'uid' => $uid,
            'namespace' => 'default',
            'name' => $name,
            'phase' => $phase,
            'restarts' => $restarts,
            'node' => 'node-1',
            'created_at' => '2026-01-01 00:00:00',
        ];
    }

    public function test_container_sync_creates_containers_and_events(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->currentUser = 'deploy';
        $ssh->containers = [$this->containerFixture('c1', 'web')];

        app(ContainerSyncService::class)->sync($server, $ssh, new SSH2('example.invalid'));

        $container = Container::first();
        $this->assertNotNull($container);
        $this->assertSame('c1', $container->container_id);
        $this->assertSame('running', $container->state);
        $this->assertSame('deploy', $container->created_by);

        $event = ContainerEvent::first();
        $this->assertNotNull($event);
        $this->assertSame('created', $event->event_type);
        $this->assertSame('deploy', $event->triggered_by);
    }

    public function test_container_sync_tracks_state_changes_and_removals(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->containers = [
            $this->containerFixture('c1', 'web', 'running'),
            $this->containerFixture('c2', 'worker', 'running'),
        ];

        $sync = app(ContainerSyncService::class);
        $sync->sync($server, $ssh, new SSH2('example.invalid'));

        $ssh->containers = [$this->containerFixture('c1', 'web', 'exited')];
        $sync->sync($server, $ssh, new SSH2('example.invalid'));

        $this->assertSame('exited', Container::where('container_id', 'c1')->first()->state);
        $this->assertSame('removed', Container::where('container_id', 'c2')->first()->state);

        $this->assertDatabaseHas('container_events', [
            'container_id' => Container::where('container_id', 'c1')->first()->id,
            'event_type' => 'stopped',
            'from_state' => 'running',
            'to_state' => 'exited',
        ]);
        $this->assertDatabaseHas('container_events', [
            'container_id' => Container::where('container_id', 'c2')->first()->id,
            'event_type' => 'removed',
            'to_state' => 'removed',
        ]);
    }

    public function test_pod_sync_creates_pods_and_events(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->currentUser = 'deploy';
        $ssh->pods = [$this->podFixture('uid-1', 'web-1')];

        app(PodSyncService::class)->sync($server, $ssh, new SSH2('example.invalid'));

        $pod = Pod::first();
        $this->assertNotNull($pod);
        $this->assertSame('uid-1', $pod->uid);
        $this->assertSame('Running', $pod->phase);
        $this->assertSame('node-1', $pod->node);

        $event = PodEvent::first();
        $this->assertNotNull($event);
        $this->assertSame('created', $event->event_type);
    }

    public function test_pod_sync_tracks_restarts_phase_changes_and_removals(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->pods = [$this->podFixture('uid-1', 'web-1', 'Running', 0)];

        $sync = app(PodSyncService::class);
        $sync->sync($server, $ssh, new SSH2('example.invalid'));

        // Restart count increases while the phase stays Running.
        $ssh->pods = [$this->podFixture('uid-1', 'web-1', 'Running', 2)];
        $sync->sync($server, $ssh, new SSH2('example.invalid'));

        // Phase changes to Failed.
        $ssh->pods = [$this->podFixture('uid-1', 'web-1', 'Failed', 2)];
        $sync->sync($server, $ssh, new SSH2('example.invalid'));

        // Pod disappears.
        $ssh->pods = [];
        $sync->sync($server, $ssh, new SSH2('example.invalid'));

        $pod = Pod::first();
        $this->assertSame('removed', $pod->phase);

        $events = PodEvent::where('pod_id', $pod->id)->orderBy('id')->pluck('event_type')->all();
        $this->assertSame(['created', 'restarted', 'failed', 'removed'], $events);
    }
}
