<?php

namespace Tests\Unit;

use App\Models\User;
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

    public function test_izlazna_offer_approvers_are_only_the_named_people(): void
    {
        $this->assertSame([
            'Ivan Tanasković',
            'Jelica Rađen',
            'Zorica Brđanin Josić',
            'Nemanja Košević',
            'Marko Rodić',
        ], PonudaOdobravanjeAccess::extraApproverNames());

        foreach ([
            'Ivan Tanasković',
            'Jelica Rađen',
            'Jelica Radjen',
            'Rađen Jelica',
            'Zorica Brđanin Josić',
            'Zorica Brdjanin-Josic',
            'Nemanja Košević',
            'Marko Rodić',
        ] as $name) {
            $user = new User;
            $user->name = $name;
            $this->assertTrue(PonudaOdobravanjeAccess::isNamedApprover($user), $name);
            $this->assertTrue(PonudaOdobravanjeAccess::isSelectableApprover($user), $name);
        }

        $other = new User;
        $other->name = 'Jelica Petrović';
        $this->assertFalse(PonudaOdobravanjeAccess::isNamedApprover($other));
        $this->assertFalse(PonudaOdobravanjeAccess::isSelectableApprover($other));
    }

    public function test_annotation_notice_roles_are_directors_only(): void
    {
        $roles = PonudaOdobravanjeAccess::anotacijaDirectorRoles();

        $this->assertContains('Direktor', $roles);
        $this->assertContains('Izvršni direktor', $roles);
        $this->assertContains('Tehnički direktor', $roles);
        $this->assertNotContains('admin', $roles);
        $this->assertNotContains('Referent tehničke pripreme', $roles);
        $this->assertNotContains('Zamenik direktora', $roles);
        $this->assertNotContains('Operativni direktor', $roles);
    }

    public function test_jelica_can_be_recorded_without_a_user_account(): void
    {
        $choice = PonudaOdobravanjeAccess::resolveApproverChoice('ime:Jelica Rađen');

        $this->assertSame(['user_id' => null, 'ime' => 'Jelica Rađen'], $choice);
        $this->assertNull(PonudaOdobravanjeAccess::resolveApproverChoice('ime:Jelica Petrović'));
    }

    public function test_admin_is_included_in_document_faksimil_roles(): void
    {
        $this->assertContains('admin', UserRoleAccess::documentFaksimilRoles());
        $this->assertContains('superadmin', UserRoleAccess::documentFaksimilRoles());
    }
}
