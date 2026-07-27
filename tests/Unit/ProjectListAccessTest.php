<?php

namespace Tests\Unit;

use App\Support\ProjectListAccess;
use Tests\TestCase;

class ProjectListAccessTest extends TestCase
{
    public function test_koordinator_projekta_is_matrix_only(): void
    {
        $this->assertContains('Koordinator projekta', ProjectListAccess::MATRIX_ONLY_ROLES);
        $this->assertNotContains('Koordinator projekta', ProjectListAccess::allProjectsRoleNames());
    }
}
