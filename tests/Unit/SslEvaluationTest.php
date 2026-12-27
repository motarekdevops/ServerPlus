<?php

namespace Tests\Unit;

use App\Services\CheckEngine;
use PHPUnit\Framework\TestCase;

class SslEvaluationTest extends TestCase
{
    protected CheckEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new CheckEngine;
    }

    public function test_returns_ok_when_plenty_of_days_remaining(): void
    {
        $this->assertEquals('ok', $this->engine->evaluateSsl(60, 14, 7));
    }

    public function test_returns_warning_when_within_warning_window(): void
    {
        $this->assertEquals('warning', $this->engine->evaluateSsl(10, 14, 7));
    }

    public function test_returns_critical_when_within_critical_window(): void
    {
        $this->assertEquals('critical', $this->engine->evaluateSsl(5, 14, 7));
    }

    public function test_returns_critical_when_certificate_already_expired(): void
    {
        $this->assertEquals('critical', $this->engine->evaluateSsl(-3, 14, 7));
    }

    public function test_boundary_at_exact_critical_threshold(): void
    {
        $this->assertEquals('critical', $this->engine->evaluateSsl(7, 14, 7));
    }

    public function test_boundary_at_exact_warning_threshold(): void
    {
        $this->assertEquals('warning', $this->engine->evaluateSsl(14, 14, 7));
    }
}
