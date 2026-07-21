<?php

namespace Tests\Unit\Ponude;

use App\Models\PartnerEmailUpitStat;
use App\Models\PoslovniPartner;
use App\Services\Ponude\PartnerEmailUpitStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnerEmailUpitStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_successful_send_counts_one_upit_for_partner_and_to_only(): void
    {
        $partner = PoslovniPartner::create([
            'naziv' => 'Test Partner',
            'email' => 'glavni@partner.rs',
        ]);

        $service = new PartnerEmailUpitStatsService();
        $service->recordSuccessfulSend($partner->id, 'glavni@partner.rs', ['kontakt@partner.rs', 'drugi@partner.rs']);

        $partner->refresh();
        $this->assertSame(1, (int) $partner->email_upiti_sent_count);

        $this->assertDatabaseHas('partner_email_upit_stats', [
            'poslovni_partner_id' => $partner->id,
            'email' => 'glavni@partner.rs',
            'sent_count' => 1,
        ]);
        $this->assertDatabaseHas('partner_email_upit_stats', [
            'poslovni_partner_id' => $partner->id,
            'email' => 'kontakt@partner.rs',
            'sent_count' => 0,
        ]);

        $service->recordSuccessfulSend($partner->id, 'glavni@partner.rs', ['kontakt@partner.rs']);

        $partner->refresh();
        $this->assertSame(2, (int) $partner->email_upiti_sent_count);
        $this->assertSame(
            2,
            PartnerEmailUpitStat::query()
                ->where('poslovni_partner_id', $partner->id)
                ->where('email', 'glavni@partner.rs')
                ->value('sent_count')
        );
        $this->assertSame(
            0,
            PartnerEmailUpitStat::query()
                ->where('poslovni_partner_id', $partner->id)
                ->where('email', 'kontakt@partner.rs')
                ->value('sent_count')
        );
        $this->assertNotNull(
            PartnerEmailUpitStat::query()
                ->where('poslovni_partner_id', $partner->id)
                ->where('email', 'kontakt@partner.rs')
                ->value('last_sent_at')
        );
    }

    public function test_stats_for_partner_display_merges_known_emails_and_archived_stats(): void
    {
        $partner = PoslovniPartner::create([
            'naziv' => 'Test Partner',
            'email' => 'glavni@partner.rs',
            'email_upiti_sent_count' => 3,
        ]);

        PartnerEmailUpitStat::create([
            'poslovni_partner_id' => $partner->id,
            'email' => 'stari@partner.rs',
            'sent_count' => 3,
            'last_sent_at' => now()->subDay(),
        ]);

        $rows = (new PartnerEmailUpitStatsService())->statsForPartnerDisplay($partner->fresh());

        $this->assertCount(2, $rows);
        $this->assertSame('stari@partner.rs', $rows[0]['email']);
        $this->assertSame(3, $rows[0]['sent_count']);
        $this->assertSame('Glavni (TO)', $rows[0]['role_label']);
    }
}
