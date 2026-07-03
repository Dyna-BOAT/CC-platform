<?php

namespace App\Services\ProjectAssistant;

use App\Models\ProjectMesecnoPracenje;

class ProjectMesecnoPracenjeSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function fromModel(ProjectMesecnoPracenje $mesecno): array
    {
        return [
            'period' => sprintf('%02d/%d', $mesecno->month, $mesecno->year),
            'period_od' => $mesecno->period_od?->format('d.m.Y'),
            'period_do' => $mesecno->period_do?->format('d.m.Y'),
            'kasnjenje_dana' => $mesecno->kasnjenje_dana,
            'kriticne_pozicije' => $mesecno->kriticne_pozicije,
            'medjurokovi' => $mesecno->medjurokovi,
            'plan_realizacija_i_troskova' => $mesecno->plan_realizacija_i_troskova,
            'cash_flow_planirana' => $mesecno->cash_flow_planirana,
            'cash_flow_ostvarena' => $mesecno->cash_flow_ostvarena,
            'dinamika_status' => $mesecno->d_dinamika_status_kriticne,
            'bzo_pracenje' => $mesecno->d_bzo_pracenje,
            'kvalitet' => $mesecno->d_kvalitet_vrsta_broj_smernice,
            'b_dinamika_korekcija_tehnologije' => $mesecno->b_dinamika_korekcija_tehnologije,
            'b_dinamika_izmena_materijalizacije' => $mesecno->b_dinamika_izmena_materijalizacije,
            'c_poslovni_korekcija_tehnologije' => $mesecno->c_poslovni_korekcija_tehnologije,
            'c_poslovni_izmena_materijalizacije' => $mesecno->c_poslovni_izmena_materijalizacije,
            'c_poslovni_prevremeno_ugovaranje' => $mesecno->c_poslovni_prevremeno_ugovaranje,
            'e_note' => $mesecno->e_note,
            'izvor' => 'mesecni_pregled_koordinaciono_telo',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labeledFields(): array
    {
        return [
            'kasnjenje_dana' => 'Kašnjenje u realizaciji (dana)',
            'kriticne_pozicije' => 'Kritične pozicije u dinamici',
            'medjurokovi' => 'Međurokovi',
            'plan_realizacija_i_troskova' => 'Plan realizacija i troškova',
            'cash_flow_planirana' => 'Cash-flow planirana',
            'cash_flow_ostvarena' => 'Cash-flow ostvarena',
            'dinamika_status' => 'Dinamika — status i kritične pozicije',
            'bzo_pracenje' => 'BZO praćenje',
            'kvalitet' => 'Kontrola kvaliteta',
            'b_dinamika_korekcija_tehnologije' => 'Korektivne mere — korekcija tehnologije (dinamika)',
            'b_dinamika_izmena_materijalizacije' => 'Korektivne mere — izmena materijalizacije (dinamika)',
            'c_poslovni_korekcija_tehnologije' => 'Poslovni rezultat — korekcija tehnologije',
            'c_poslovni_izmena_materijalizacije' => 'Poslovni rezultat — izmena materijalizacije',
            'c_poslovni_prevremeno_ugovaranje' => 'Prevremeno ugovaranje / validacija pozicija',
            'e_note' => 'Napomene (RFI/RFC i dokumentacija)',
        ];
    }
}
