<?php

namespace Tests\Feature;

use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderOtvorenNotification;
use App\Notifications\TenderTimDodatNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenderTeamNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rukovodilac_otvara_tender_i_dodavanje_referenta_salje_obavestenja(): void
    {
        Notification::fake();

        foreach ([
            'Rukovodilac službe nabavke',
            'Rukovodilac pravne službe',
            'Direktor',
            'Referent tehnicke pripreme',
            'Koordinator projekta',
            'Pravnik',
        ] as $role) {
            Role::create(['name' => $role]);
        }

        $otvorio = User::factory()->create(['name' => 'Rukovodilac Nabavke', 'sektor' => 'Nabavka']);
        $otvorio->assignRole('Rukovodilac službe nabavke');
        $istiSektor = User::factory()->create(['name' => 'Rukovodilac Nabavke 2', 'sektor' => 'Nabavka']);
        $istiSektor->assignRole('Rukovodilac službe nabavke');
        $drugi = User::factory()->create(['name' => 'Rukovodilac Pravni', 'sektor' => 'Opšti i pravni']);
        $drugi->assignRole('Rukovodilac pravne službe');
        $direktor = User::factory()->create(['name' => 'Direktor', 'sektor' => 'Nabavka']);
        $direktor->assignRole('Direktor');
        $referent = User::factory()->create(['name' => 'Referent']);
        $referent->assignRole('Referent tehnicke pripreme');
        $koordinator = User::factory()->create(['name' => 'Koordinator']);
        $koordinator->assignRole('Koordinator projekta');
        $pravnik = User::factory()->create(['name' => 'Pravnik']);
        $pravnik->assignRole('Pravnik');

        $this->actingAs($otvorio)->post(route('tenders.store'), [
            'name' => 'Tender škola',
            'investitor' => 'Grad',
            'projektant' => 'Biro',
            'vrsta_projekta' => 'Rekonstrukcija',
            'sektori' => ['Nabavka'],
            'rok_za_predaju' => now()->addMonth()->toDateTimeString(),
        ])->assertRedirect(route('tenders.index'));

        $tender = Tender::query()->where('name', 'Tender škola')->first();
        $this->assertNotNull($tender);

        Notification::assertSentTo($istiSektor, TenderOtvorenNotification::class);
        Notification::assertNotSentTo($drugi, TenderOtvorenNotification::class);
        Notification::assertNotSentTo($direktor, TenderOtvorenNotification::class);
        Notification::assertNotSentTo($otvorio, TenderOtvorenNotification::class);
        Notification::assertNotSentTo($referent, TenderOtvorenNotification::class);
        Notification::assertNotSentTo($pravnik, TenderOtvorenNotification::class);

        $this->actingAs($otvorio)->put(route('tenderski-tim.update', $tender->id), [
            'tender_id' => $tender->id,
            'selected_users' => [$referent->id, $koordinator->id, $pravnik->id],
        ])->assertRedirect();

        Notification::assertSentTo($referent, TenderTimDodatNotification::class);
        Notification::assertSentTo($koordinator, TenderTimDodatNotification::class);
        Notification::assertSentTo($pravnik, TenderTimDodatNotification::class);
        Notification::assertNotSentTo($direktor, TenderTimDodatNotification::class);
        Notification::assertNotSentTo($otvorio, TenderTimDodatNotification::class);
    }
}
