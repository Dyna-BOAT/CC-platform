<?php

namespace Tests\Unit;

use App\Support\DirectorDeadlineStatus;
use PHPUnit\Framework\TestCase;

class DirectorDeadlineStatusTest extends TestCase
{
    public function test_overdue_is_kasni(): void
    {
        $this->assertSame('kasni', DirectorDeadlineStatus::tone(-3));
        $this->assertSame('Rok je istekao', DirectorDeadlineStatus::title(-3, false));
    }

    public function test_within_seven_days_istice(): void
    {
        $this->assertSame('istice', DirectorDeadlineStatus::tone(0));
        $this->assertSame('istice', DirectorDeadlineStatus::tone(7));
        $this->assertSame('Rok ističe danas', DirectorDeadlineStatus::title(0, false));
        $this->assertSame('Rok ističe za 1 dan', DirectorDeadlineStatus::title(1, false));
        $this->assertSame('Rok ističe za 2 dana', DirectorDeadlineStatus::title(2, false));
    }

    public function test_later_date_is_planiran(): void
    {
        $this->assertSame('planiran', DirectorDeadlineStatus::tone(8));
        $this->assertSame('Milestone planiran', DirectorDeadlineStatus::title(20, true));
        $this->assertSame('Rok planiran', DirectorDeadlineStatus::title(20, false));
    }
}
