<?php

namespace Tests\Feature;

use App\Jobs\ApplyTemplateJob;
use App\Jobs\ContainerActionJob;
use App\Jobs\CreateContainerJob;
use App\Jobs\DeletePodJob;
use App\Jobs\RenewSslCertificateJob;
use App\Jobs\TestServerConnectionJob;
use App\Models\CheckResult;
use App\Models\Container;
use App\Models\Deployment;
use App\Models\Pod;
use App\Models\ResourceTemplate;
use App\Models\Server;
use App\Models\User;
use App\Services\CheckEngine;
use App\Services\ContainerCommandService;
use App\Services\PodSyncService;
use App\Services\SshService;
use App\Services\TemplateApplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Fakes\FakeSshService;
use Tests\TestCase;

class ServerJobsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function makeServer(array $overrides = []): Server
    {
        return Server::create(array_merge([
            'name' => 'Web 1',
            'host' => '203.0.113.10',
            'port' => 22,
            'username' => 'root',
            'private_key' => 'fake-key',
            'status' => 'unknown',
        ], $overrides));
    }

    public function test_connection_test_job_marks_server_online_on_success(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;

        (new TestServerConnectionJob($server))->handle($ssh);

        $server->refresh();
        $this->assertSame('online', $server->status);
        $this->assertNull($server->last_error);
        $this->assertNotNull($server->last_checked_at);
    }

    public function test_connection_test_job_marks_server_offline_on_failure(): void
    {
        $server = $this->makeServer(['status' => 'online']);
        $ssh = new FakeSshService;
        $ssh->connectError = new \Exception('Permission denied');

        (new TestServerConnectionJob($server))->handle($ssh);

        $server->refresh();
        $this->assertSame('offline', $server->status);
        $this->assertSame('Permission denied', $server->last_error);
    }

    public function test_renew_ssl_job_renews_and_rechecks_certificate(): void
    {
        $server = $this->makeServer();
        $check = $server->checks()->create([
            'type' => 'ssl',
            'domain' => 'example.com',
            'warning_threshold' => 14,
            'critical_threshold' => 7,
            'alert_days_before' => 15,
            'is_active' => true,
            'last_alerted_at' => now(),
        ]);

        $ssh = new FakeSshService;
        $ssh->sslDetails = [
            'days_remaining' => 88,
            'issued_at' => '2026-01-01 00:00:00',
            'expires_at' => '2026-03-30 00:00:00',
        ];

        (new RenewSslCertificateJob($check))->handle($ssh, new CheckEngine);

        $check->refresh();
        $this->assertNotNull($check->ssl_last_renewed_at);
        $this->assertSame('2026-03-30 00:00:00', $check->ssl_expires_at->toDateTimeString());
        $this->assertNull($check->last_alerted_at);
        $this->assertContains('renew:example.com:nginx', $ssh->calls);

        $result = CheckResult::first();
        $this->assertNotNull($result);
        $this->assertSame('ok', $result->status);
        $this->assertEquals(88, $result->value);
    }

    public function test_renew_ssl_job_skips_when_no_local_web_server_is_detected(): void
    {
        $server = $this->makeServer();
        $check = $server->checks()->create([
            'type' => 'ssl',
            'domain' => 'example.com',
            'warning_threshold' => 14,
            'critical_threshold' => 7,
            'alert_days_before' => 15,
            'is_active' => true,
        ]);

        $ssh = new FakeSshService;
        $ssh->webServer = null;

        (new RenewSslCertificateJob($check))->handle($ssh, new CheckEngine);

        $this->assertNull($check->fresh()->ssl_last_renewed_at);
        $this->assertDatabaseCount('check_results', 0);
        $this->assertSame([], $ssh->calls);
    }

    public function test_renew_ssl_job_handles_connection_failure_without_throwing(): void
    {
        $server = $this->makeServer();
        $check = $server->checks()->create([
            'type' => 'ssl',
            'domain' => 'example.com',
            'warning_threshold' => 14,
            'critical_threshold' => 7,
            'is_active' => true,
        ]);

        $ssh = new FakeSshService;
        $ssh->connectError = new \Exception('Connection refused');

        (new RenewSslCertificateJob($check))->handle($ssh, new CheckEngine);

        $this->assertNull($check->fresh()->ssl_last_renewed_at);
        $this->assertDatabaseCount('check_results', 0);
    }

    public function test_delete_pod_job_deletes_and_syncs(): void
    {
        $server = $this->makeServer();
        $pod = Pod::create([
            'server_id' => $server->id,
            'namespace' => 'default',
            'name' => 'web-1',
            'uid' => 'uid-1',
            'phase' => 'Running',
            'restarts' => 0,
            'last_seen_at' => now(),
        ]);

        $ssh = new FakeSshService;
        $ssh->pods = [];

        (new DeletePodJob($pod))->handle($ssh, app(PodSyncService::class));

        $this->assertContains('deletePod:default/web-1', $ssh->calls);
        $this->assertSame('removed', $pod->fresh()->phase);
        $this->assertDatabaseHas('pod_events', [
            'pod_id' => $pod->id,
            'event_type' => 'removed',
        ]);
    }

    public function test_apply_template_job_records_successful_deployment(): void
    {
        $server = $this->makeServer();
        $template = ResourceTemplate::create([
            'name' => 'Docker Container',
            'type' => 'docker',
            'content' => 'IMAGE=nginx:latest',
            'variables' => [],
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $ssh = new FakeSshService;
        $ssh->createContainerOutput = 'abc123def456';
        $this->app->instance(SshService::class, $ssh);

        (new ApplyTemplateJob($server, $template, "NAME=web\nIMAGE=nginx:latest", $user->id))
            ->handle(app(TemplateApplier::class));

        $deployment = Deployment::first();
        $this->assertNotNull($deployment);
        $this->assertTrue($deployment->success);
        $this->assertSame($server->id, $deployment->server_id);
        $this->assertSame($user->id, $deployment->user_id);
        $this->assertSame('Docker Container', $deployment->template);
        $this->assertStringContainsString('Container created: abc123def456', $deployment->output);
    }

    public function test_apply_template_job_records_failed_deployment(): void
    {
        $server = $this->makeServer();
        $template = ResourceTemplate::create([
            'name' => 'Docker Container',
            'type' => 'docker',
            'content' => 'IMAGE=missing:latest',
            'variables' => [],
            'is_active' => true,
        ]);

        $ssh = new FakeSshService;
        $ssh->createContainerOutput = 'Error: pull access denied';
        $this->app->instance(SshService::class, $ssh);

        (new ApplyTemplateJob($server, $template, 'IMAGE=missing:latest'))
            ->handle(app(TemplateApplier::class));

        $deployment = Deployment::first();
        $this->assertNotNull($deployment);
        $this->assertFalse($deployment->success);
        $this->assertStringContainsString('pull access denied', $deployment->output);
    }

    public function test_create_container_job_records_successful_command(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->createContainerOutput = 'abc123def456';
        $this->app->instance(SshService::class, $ssh);

        (new CreateContainerJob($server, ['name' => 'web', 'image' => 'nginx:latest']))
            ->handle(app(ContainerCommandService::class));

        $this->assertContains('createContainer', $ssh->calls);
        $this->assertDatabaseHas('server_commands', [
            'server_id' => $server->id,
            'container_name' => 'web',
            'command_type' => 'create',
            'status' => 'success',
        ]);
    }

    public function test_container_action_job_executes_and_syncs(): void
    {
        $server = $this->makeServer();
        $container = Container::create([
            'server_id' => $server->id,
            'container_id' => 'c1',
            'name' => 'web',
            'image' => 'nginx:latest',
            'status' => 'Up 5 minutes',
            'state' => 'running',
            'ports' => '0.0.0.0:80->80/tcp',
            'last_seen_at' => now(),
        ]);

        $ssh = new FakeSshService;
        $ssh->containers = [[
            'id' => 'c1',
            'name' => 'web',
            'image' => 'nginx:latest',
            'status' => 'Exited (0) 2 seconds ago',
            'state' => 'exited',
            'ports' => '',
            'created_at' => '2026-01-01 00:00:00',
        ]];
        $this->app->instance(SshService::class, $ssh);

        (new ContainerActionJob($container, 'stop'))->handle(app(ContainerCommandService::class));

        $this->assertContains('stop:c1', $ssh->calls);
        $this->assertDatabaseHas('server_commands', [
            'container_id' => $container->id,
            'command_type' => 'stop',
            'status' => 'success',
        ]);
        $this->assertSame('exited', $container->fresh()->state);
    }
}
