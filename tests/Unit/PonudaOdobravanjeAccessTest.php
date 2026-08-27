<?php

namespace Tests\Unit;

use App\Support\PonudaOdobravanjeAccess;
use App\Support\TechnicalDirectorRoles;
use App\Support\UserRoleAccess;
use Tests\TestCase;

class PonudaOdobravanjeAccessTest extends TestCase
{
    public function test_approver_roles_include_admin_and_directors(): void
    {
        $roles = PonudaOdobravanjeAccess::approverRoles();

        foreach ([
            'admin',
            'superadmin',
            'Direktor',
            'Operativni direktor',
            'Zamenik direktora',
            'Tehnički direktor',
            'Finansijski direktor',
        ] as $role) {
            $this->assertContains($role, $roles);
        }

        foreach (TechnicalDirectorRoles::NAMES as $role) {
            $this->assertContains($role, $roles);
        }
    }

    public function test_director_roles_exclude_admin(): void
    {
        $roles = PonudaOdobravanjeAccess::directorRoles();

        $this->assertNotContains('admin', $roles);
        $this->assertNotContains('superadmin', $roles);
        $this->assertContains('Direktor', $roles);
        $this->assertContains('Tehnički direktor', $roles);
    }

    public function test_admin_is_included_in_document_faksimil_roles(): void
    {
        $this->assertContains('admin', UserRoleAccess::documentFaksimilRoles());
        $this->assertContains('superadmin', UserRoleAccess::documentFaksimilRoles());
    }
}
