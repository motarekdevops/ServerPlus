<?php

namespace Tests\Feature;

use App\Jobs\CheckServerJob;
use App\Models\Alert;
use App\Models\CheckResult;
use App\Models\Server;
use App\Models\ServerCheck;
use App\Models\Setting;
use App\Services\AlertDispatcher;
use App\Services\CheckEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Fakes\FakeSshService;
use Tests\TestCase;

class CheckServerJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Setting::create(['email_enabled' => false, 'telegram_enabled' => false]);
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

    protected function makeCheck(Server $server, string $type, array $overrides = []): ServerCheck
    {
        return $server->checks()->create(array_merge([
            'type' => $type,
            'warning_threshold' => 70,
            'critical_threshold' => 90,
            'is_active' => true,
        ], $overrides));
    }

    protected function runJob(Server $server, FakeSshService $ssh): void
    {
        (new CheckServerJob($server))->handle($ssh, new CheckEngine, app(AlertDispatcher::class));
    }

    public function test_unreachable_server_creates_a_single_down_alert(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->connectError = new \Exception('Connection timed out');

        $this->runJob($server, $ssh);

        $server->refresh();
        $this->assertSame('offline', $server->status);
        $this->assertSame('Connection timed out', $server->last_error);
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', [
            'server_id' => $server->id,
            'rule_triggered' => 'Server Is Down',
        ]);
    }

    public function test_down_alert_is_not_repeated_while_server_stays_offline(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->connectError = new \Exception('unreachable');

        $this->runJob($server, $ssh);
        $this->runJob($server->fresh(), $ssh);

        $this->assertDatabaseCount('alerts', 1);
    }

    public function test_down_alert_respects_cooldown_after_reconnect(): void
    {
        $server = $this->makeServer();
        $ssh = new FakeSshService;
        $ssh->connectError = new \Exception('unreachable');

        $this->runJob($server, $ssh);
        $this->assertDatabaseCount('alerts', 1);

        // Server briefly appears online, then goes down again within the cooldown.
        $server->refresh()->update(['status' => 'online']);
        $this->runJob($server->fresh(), $ssh);
        $this->assertDatabaseCount('alerts', 1);

        // After the cooldown has elapsed, a new down alert is allowed.
        $this->travel(31)->minutes();
        $server->refresh()->update(['status' => 'online']);
        $this->runJob($server->fresh(), $ssh);
        $this->assertDatabaseCount('alerts', 2);
    }

    public function test_online_check_records_results_and_alerts_on_critical(): void
    {
        $server = $this->makeServer();
        $check = $this->makeCheck($server, 'cpu');

        $ssh = new FakeSshService;
        $ssh->metrics['cpu'] = 95;

        $this->runJob($server, $ssh);

        $server->refresh();
        $this->assertSame('online', $server->status);
        $this->assertNull($server->last_error);
        $this->assertNotNull($server->last_checked_at);

        $this->assertDatabaseHas('check_results', [
            'server_check_id' => $check->id,
            'status' => 'critical',
        ]);
        $this->assertEquals(95, CheckResult::first()->value);
        $this->assertDatabaseHas('alerts', [
            'server_id' => $server->id,
            'rule_triggered' => 'cpu exceeded critical threshold',
        ]);
        $this->assertNotNull($check->fresh()->last_alerted_at);
    }

    public function test_critical_alert_honors_cooldown_and_ok_resets_it(): void
    {
        $server = $this->makeServer();
        $check = $this->makeCheck($server, 'cpu');
        $check->update(['last_alerted_at' => now()]);

        $ssh = new FakeSshService;
        $ssh->metrics['cpu'] = 95;

        $this->runJob($server, $ssh);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertSame('critical', CheckResult::latest('id')->first()->status);

        $ssh->metrics['cpu'] = 40;
        $this->runJob($server->fresh(), $ssh);

        $this->assertNull($check->fresh()->last_alerted_at);
        $this->assertSame('ok', CheckResult::latest('id')->first()->status);
    }

    public function test_ssl_check_updates_certificate_fields_and_warns(): void
    {
        $server = $this->makeServer();
        $check = $this->makeCheck($server, 'ssl', [
            'domain' => 'example.com',
            'warning_threshold' => 14,
            'critical_threshold' => 7,
            'alert_days_before' => 15,
        ]);

        $ssh = new FakeSshService;
        $ssh->sslDetails = [
            'days_remaining' => 10,
            'issued_at' => '2026-01-01 00:00:00',
            'expires_at' => '2026-01-11 00:00:00',
        ];

        $this->runJob($server, $ssh);

        $check->refresh();
        $this->assertSame('2026-01-01 00:00:00', $check->ssl_issued_at->toDateTimeString());
        $this->assertSame('2026-01-11 00:00:00', $check->ssl_expires_at->toDateTimeString());

        $result = CheckResult::first();
        $this->assertSame('warning', $result->status);
        $this->assertEquals(10, $result->value);

        $alert = Alert::first();
        $this->assertNotNull($alert);
        $this->assertSame('SSL certificate expiring soon', $alert->rule_triggered);
        $this->assertStringContainsString('expires in 10 days', $alert->message);
    }

    public function test_ssl_check_critical_when_expired(): void
    {
        $server = $this->makeServer();
        $check = $this->makeCheck($server, 'ssl', [
            'domain' => 'example.com',
            'warning_threshold' => 14,
            'critical_threshold' => 7,
            'alert_days_before' => 15,
        ]);

        $ssh = new FakeSshService;
        $ssh->sslDetails = [
            'days_remaining' => -3,
            'issued_at' => '2025-01-01 00:00:00',
            'expires_at' => '2025-12-24 00:00:00',
        ];

        $this->runJob($server, $ssh);

        $this->assertSame('critical', CheckResult::first()->status);
        $this->assertSame('SSL certificate critical', Alert::first()->rule_triggered);
        $this->assertStringContainsString('EXPIRED 3 days ago', Alert::first()->message);
    }

    public function test_unsupported_check_type_is_skipped_without_fake_result(): void
    {
        $server = $this->makeServer();
        $this->makeCheck($server, 'docker');

        $this->runJob($server, new FakeSshService);

        $this->assertSame('online', $server->fresh()->status);
        $this->assertDatabaseCount('check_results', 0);
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_failing_metric_does_not_stop_other_checks(): void
    {
        $server = $this->makeServer();
        $this->makeCheck($server, 'cpu');
        $ramCheck = $this->makeCheck($server, 'ram');

        $ssh = new FakeSshService;
        $ssh->metricErrors['cpu'] = new \Exception('top: command not found');
        $ssh->metrics['ram'] = 40;

        $this->runJob($server, $ssh);

        $this->assertDatabaseCount('check_results', 1);
        $this->assertDatabaseHas('check_results', [
            'server_check_id' => $ramCheck->id,
            'status' => 'ok',
        ]);
    }

    public function test_updates_metric_check_is_recorded(): void
    {
        $server = $this->makeServer();
        $check = $this->makeCheck($server, 'updates', [
            'warning_threshold' => 3,
            'critical_threshold' => 10,
        ]);

        $ssh = new FakeSshService;
        $ssh->metrics['updates'] = 5;

        $this->runJob($server, $ssh);

        $result = CheckResult::first();
        $this->assertSame($check->id, $result->server_check_id);
        $this->assertSame('warning', $result->status);
        $this->assertEquals(5, $result->value);
    }

    public function test_check_job_is_unique_per_server(): void
    {
        $server = $this->makeServer();

        $this->assertSame((string) $server->id, (new CheckServerJob($server))->uniqueId());
    }
}
