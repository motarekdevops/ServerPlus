<?php

namespace App\Jobs;

use App\Models\CheckResult;
use App\Models\ServerCheck;
use App\Services\CheckEngine;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RenewSslCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public ServerCheck $check, public ?int $userId = null) {}

    public function handle(SshService $sshService, CheckEngine $engine): void
    {
        $check = $this->check->fresh();

        if (! $check || $check->type !== 'ssl' || empty($check->domain)) {
            return;
        }

        $server = $check->server;

        try {
            $ssh = $sshService->connect($server);
            $webServer = $sshService->detectWebServer($ssh, $check->domain);

            if ($webServer === null) {
                Log::warning('SSL renewal skipped: no local web server detected', [
                    'server_id' => $server->id,
                    'check_id' => $check->id,
                    'domain' => $check->domain,
                ]);

                return;
            }

            $sshService->renewCertificate($ssh, $check->domain, $webServer);

            $check->update(['ssl_last_renewed_at' => now()]);

            // Re-check immediately so the dashboard reflects the new expiry date.
            $details = $sshService->getSslCertificateDetails($ssh, $check->domain);

            $alertThreshold = $check->alert_days_before ?: $check->warning_threshold;
            $status = $engine->evaluateSsl($details['days_remaining'], $alertThreshold, $check->critical_threshold);

            $check->update([
                'ssl_issued_at' => $details['issued_at'],
                'ssl_expires_at' => $details['expires_at'],
                'last_alerted_at' => null,
            ]);

            CheckResult::create([
                'server_check_id' => $check->id,
                'value' => $details['days_remaining'],
                'status' => $status,
            ]);

            Log::info('SSL certificate renewed', [
                'server_id' => $server->id,
                'check_id' => $check->id,
                'domain' => $check->domain,
                'days_remaining' => $details['days_remaining'],
            ]);
        } catch (\Throwable $e) {
            Log::error('SSL certificate renewal failed', [
                'server_id' => $server->id,
                'check_id' => $check->id,
                'domain' => $check->domain,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
