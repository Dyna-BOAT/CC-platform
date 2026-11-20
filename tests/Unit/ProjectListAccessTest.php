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

    public function test_site_lead_roles_are_matrix_only(): void
    {
        $matrixOnly = [
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Koordinator radova na gradilištu opremanje',
            'Koordinator radova na gradilistu opremanje',
            'Koordinator radova za HVAC',
            'Koordinator radova za ViK',
            'Koordinator radova za elektro',
        ];

        foreach ($matrixOnly as $role) {
            $this->assertContains($role, ProjectListAccess::MATRIX_ONLY_ROLES);
            $this->assertNotContains($role, ProjectListAccess::allProjectsRoleNames());
        }
    }
}
