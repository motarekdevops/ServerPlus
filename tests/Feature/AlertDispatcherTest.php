<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Server;
use App\Models\Setting;
use App\Notifications\ServerAlertNotification;
use App\Services\AlertDispatcher;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AlertDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_does_not_send_email_when_disabled(): void
    {
        Notification::fake();

        Setting::create(['email_enabled' => false, 'telegram_enabled' => false]);

        $server = Server::create([
            'name' => 'Test Server',
            'host' => '127.0.0.1',
            'username' => 'root',
            'private_key' => 'fake-key',
        ]);

        $alert = Alert::create([
            'server_id' => $server->id,
            'rule_triggered' => 'cpu exceeded critical threshold',
            'message' => 'Test alert',
        ]);

        $dispatcher = new AlertDispatcher(new TelegramService);
        $dispatcher->dispatch($alert);

        Notification::assertNothingSent();
    }

    public function test_sends_email_when_enabled_with_address(): void
    {
        Notification::fake();

        Setting::create([
            'email_enabled' => true,
            'email_address' => 'test@example.com',
            'telegram_enabled' => false,
        ]);

        $server = Server::create([
            'name' => 'Test Server',
            'host' => '127.0.0.1',
            'username' => 'root',
            'private_key' => 'fake-key',
        ]);

        $alert = Alert::create([
            'server_id' => $server->id,
            'rule_triggered' => 'cpu exceeded critical threshold',
            'message' => 'Test alert',
        ]);

        $dispatcher = new AlertDispatcher(new TelegramService);
        $dispatcher->dispatch($alert);

        Notification::assertSentOnDemand(ServerAlertNotification::class);
    }

    protected function makeAlert(): Alert
    {
        $server = Server::create([
            'name' => 'Test Server',
            'host' => '127.0.0.1',
            'username' => 'root',
            'private_key' => 'fake-key',
        ]);

        return Alert::create([
            'server_id' => $server->id,
            'rule_triggered' => 'cpu exceeded critical threshold',
            'message' => 'Test alert',
        ]);
    }

    public function test_telegram_token_is_encrypted_at_rest(): void
    {
        $setting = Setting::create([
            'telegram_enabled' => true,
            'telegram_bot_token' => 'secret-bot-token',
            'telegram_chat_id' => '12345',
        ]);

        $raw = DB::table('settings')->where('id', $setting->id)->value('telegram_bot_token');

        $this->assertNotSame('secret-bot-token', $raw);
        $this->assertSame('secret-bot-token', $setting->fresh()->telegram_bot_token);
    }

    public function test_sends_telegram_alert_when_enabled(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        Setting::create([
            'email_enabled' => false,
            'telegram_enabled' => true,
            'telegram_bot_token' => 'secret-bot-token',
            'telegram_chat_id' => '12345',
        ]);

        $alert = $this->makeAlert();

        (new AlertDispatcher(new TelegramService))->dispatch($alert);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/sendMessage')
                && $request['chat_id'] === '12345'
                && str_contains($request['text'], 'Test alert');
        });
    }

    public function test_telegram_failure_is_logged_without_throwing(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request'], 400),
        ]);

        Notification::fake();

        Setting::create([
            'email_enabled' => true,
            'email_address' => 'test@example.com',
            'telegram_enabled' => true,
            'telegram_bot_token' => 'secret-bot-token',
            'telegram_chat_id' => '12345',
        ]);

        $alert = $this->makeAlert();

        (new AlertDispatcher(new TelegramService))->dispatch($alert);

        Http::assertSentCount(1);
        Notification::assertSentOnDemand(ServerAlertNotification::class);
    }

    public function test_email_notification_is_queued(): void
    {
        $alert = $this->makeAlert();
        $notification = new ServerAlertNotification($alert);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
    }
}
