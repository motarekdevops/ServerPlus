<?php

namespace App\Services;

class CheckEngine
{
    /**
     * Evaluates percentage-style checks (CPU, RAM, disk, updates), where a
     * higher value is worse.
     */
    public function evaluate(string $type, float $value, float $warning, float $critical): string
    {
        // Uptime is informational only, not a percentage — never mark it critical/warning
        if ($type === 'uptime') {
            return 'ok';
        }

        if ($value >= $critical) {
            return 'critical';
        }

        if ($value >= $warning) {
            return 'warning';
        }

        return 'ok';
    }

    /**
     * SSL logic is inverted compared to CPU/RAM/Disk: fewer days remaining = worse.
     */
    public function evaluateSsl(int|float $daysRemaining, float $warningThreshold, float $criticalThreshold): string
    {
        if ($daysRemaining <= $criticalThreshold) {
            return 'critical';
        }

        if ($daysRemaining <= $warningThreshold) {
            return 'warning';
        }

        return 'ok';
    }
}
