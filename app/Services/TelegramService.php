<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    public function send(string $message): bool
    {
        $setting = Setting::current();

        if (! $setting->telegram_enabled || ! $setting->telegram_bot_token || ! $setting->telegram_chat_id) {
            return false;
        }

        $response = Http::asForm()
            ->connectTimeout(5)
            ->timeout(10)
            ->post("https://api.telegram.org/bot{$setting->telegram_bot_token}/sendMessage", [
                'chat_id' => $setting->telegram_chat_id,
                'text' => $message,
                'parse_mode' => 'HTML',
            ]);

        if (! $response->successful()) {
            // Do not log the token embedded in the request URL.
            Log::warning('Telegram API returned an error', [
                'status' => $response->status(),
                'description' => $response->json('description'),
            ]);

            return false;
        }

        return true;
    }
}
