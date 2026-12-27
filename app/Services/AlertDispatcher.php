<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Setting;
use App\Notifications\ServerAlertNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class AlertDispatcher
{
    public function __construct(protected TelegramService $telegram) {}

    public function dispatch(Alert $alert): void
    {
        $setting = Setting::current();

        if ($setting->email_enabled && $setting->email_address) {
            try {
                Notification::route('mail', $setting->email_address)
                    ->notify(new ServerAlertNotification($alert));
            } catch (\Throwable $e) {
                Log::error('Failed to send email alert', [
                    'alert_id' => $alert->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($setting->telegram_enabled) {
            $message = "🔴 <b>ServerPlus Alert</b>\n\n"
                .'Server: '.e($alert->server->name)."\n"
                .'Host: '.e($alert->server->host)."\n"
                .'Rule: '.e($alert->rule_triggered)."\n"
                .e($alert->message);

            try {
                if (! $this->telegram->send($message)) {
                    Log::error('Failed to send Telegram alert', ['alert_id' => $alert->id]);
                }
            } catch (\Throwable $e) {
                Log::error('Failed to send Telegram alert', [
                    'alert_id' => $alert->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
