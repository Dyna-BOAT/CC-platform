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

    public function test_record_successful_send_increments_counts_for_to_and_cc(): void
    {
        $partner = PoslovniPartner::create([
            'naziv' => 'Test Partner',
            'email' => 'glavni@partner.rs',
        ]);

        $service = new PartnerEmailUpitStatsService();
        $service->recordSuccessfulSend($partner->id, 'glavni@partner.rs', ['kontakt@partner.rs']);

        $this->assertDatabaseHas('partner_email_upit_stats', [
            'poslovni_partner_id' => $partner->id,
            'email' => 'glavni@partner.rs',
            'sent_count' => 1,
        ]);
        $this->assertDatabaseHas('partner_email_upit_stats', [
            'poslovni_partner_id' => $partner->id,
            'email' => 'kontakt@partner.rs',
            'sent_count' => 1,
        ]);

        $service->recordSuccessfulSend($partner->id, 'glavni@partner.rs', []);

        $this->assertSame(
            2,
            PartnerEmailUpitStat::query()
                ->where('poslovni_partner_id', $partner->id)
                ->where('email', 'glavni@partner.rs')
                ->value('sent_count')
        );
    }

    public function test_stats_for_partner_display_merges_known_emails_and_archived_stats(): void
    {
        $partner = PoslovniPartner::create([
            'naziv' => 'Test Partner',
            'email' => 'glavni@partner.rs',
        ]);

        PartnerEmailUpitStat::create([
            'poslovni_partner_id' => $partner->id,
            'email' => 'stari@partner.rs',
            'sent_count' => 3,
            'last_sent_at' => now()->subDay(),
        ]);

        $rows = (new PartnerEmailUpitStatsService())->statsForPartnerDisplay($partner->fresh());

        $this->assertCount(2, $rows);
        $this->assertSame('glavni@partner.rs', $rows[1]['email']);
        $this->assertSame(0, $rows[1]['sent_count']);
        $this->assertSame('stari@partner.rs', $rows[0]['email']);
        $this->assertSame(3, $rows[0]['sent_count']);
    }
}
