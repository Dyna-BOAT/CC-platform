<?php

namespace Tests\Unit;

use App\Support\TechnicalDirectorRoles;
use App\Support\UserRoleAccess;
use Tests\TestCase;

class UserRoleAccessFaksimilTest extends TestCase
{
    public function test_document_faksimil_roles_include_director_titles(): void
    {
        $roles = UserRoleAccess::documentFaksimilRoles();

        foreach ([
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
}
