<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Services\Finance\GanttCashflowPsitService;
use PHPUnit\Framework\TestCase;

class GanttCashflowPsitAnalitikaTest extends TestCase
{
    public function test_feniksbus_name_adds_spaced_and_compact_terms(): void
    {
        $project = new Project;
        $project->name = '114-25-1505 FENIKSBUS';
        $project->zavodni_broj = '114-25-1505';

        $terms = (new GanttCashflowPsitService)->resolveProjectAnalitikaTerms($project);

        $this->assertContains('114-25-1505 FENIKSBUS', $terms);
        $this->assertContains('114-25-1505', $terms);
        $this->assertContains('FENIKSBUS', $terms);
    }

    public function test_feniks_bus_remainder_adds_compact_nickname(): void
    {
        $project = new Project;
        $project->name = '1681-2026 FENIKS BUS-NOVI SAD';
        $project->zavodni_broj = '1681-2026';

        $terms = (new GanttCashflowPsitService)->resolveProjectAnalitikaTerms($project);

        $this->assertContains('FENIKS BUS-NOVI SAD', $terms);
        $this->assertContains('FENIKS BUS', $terms);
        $this->assertContains('FENIKSBUS', $terms);
    }

    public function test_default_naplaceno_konta_include_avans(): void
    {
        $prefixes = (new GanttCashflowPsitService)->naplacenoKontoPrefixes();

        $this->assertContains('2040', $prefixes);
        $this->assertContains('4300', $prefixes);
    }
}
