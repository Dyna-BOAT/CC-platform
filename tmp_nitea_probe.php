<?php

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\PoslovniPartner;
use App\Models\KontaktOsoba;

$out = [];

$partners = PoslovniPartner::query()
    ->where(function ($q) {
        $q->where('naziv', 'like', '%NITEA%')
            ->orWhere('naziv', 'like', '%Nitea%')
            ->orWhere('naziv', 'like', '%nitea%');
    })
    ->get();

$out[] = 'PARTNERS_COUNT=' . $partners->count();

foreach ($partners as $p) {
    $out[] = '---';
    $out[] = "id={$p->id}";
    $out[] = 'naziv=' . $p->naziv;
    $out[] = 'tip=' . var_export($p->tip, true);
    $out[] = 'pib=' . var_export($p->pib, true);
    $out[] = 'email=' . var_export($p->email, true);
    $out[] = 'drzava=' . var_export($p->drzava, true);

    $kontakti = KontaktOsoba::where('partner_id', $p->id)->get();
    $out[] = 'kontakti_count=' . $kontakti->count();

    foreach ($kontakti as $k) {
        $out[] = sprintf(
            'kontakt id=%s inactive=%s email=%s ime=%s prezime=%s',
            $k->id,
            var_export($k->inactive ?? null, true),
            var_export($k->email, true),
            var_export($k->ime, true),
            var_export($k->prezime, true)
        );
    }

    $emails = [];
    if ($p->email) {
        $emails[] = $p->email;
    }
    foreach ($kontakti as $k) {
        if ($k->email) {
            $emails[] = $k->email;
        }
    }

    $unique = array_unique($emails);
    $out[] = 'emails_raw=' . json_encode($emails, JSON_UNESCAPED_UNICODE);
    $out[] = 'emails_unique_json=' . json_encode($unique, JSON_UNESCAPED_UNICODE);
    $out[] = 'emails_values_json=' . json_encode(array_values($unique), JSON_UNESCAPED_UNICODE);
    $out[] = 'is_object_bug=' . (json_encode($unique) !== json_encode(array_values($unique)) ? 'YES' : 'no');

    // Simulate search endpoint payload
    $searchHits = PoslovniPartner::query()
        ->with('kontakti')
        ->searchTermAutocomplete('NITEA')
        ->select('id', 'naziv', 'email', 'drzava', 'pib', 'primarna_delatnost', 'tip')
        ->limit(10)
        ->get();
}

$out[] = '=== SEARCH NITEA ===';
$searchHits = PoslovniPartner::query()
    ->with('kontakti')
    ->searchTermAutocomplete('NITEA')
    ->select('id', 'naziv', 'email', 'drzava', 'pib', 'primarna_delatnost', 'tip')
    ->limit(10)
    ->get()
    ->map(function ($partner) {
        $emails = [];
        if ($partner->email) {
            $emails[] = $partner->email;
        }
        foreach ($partner->kontakti as $kontakt) {
            if ($kontakt->email) {
                $emails[] = $kontakt->email;
            }
        }
        $partner->emails_broken = array_unique(array_filter($emails));
        $partner->emails_fixed = array_values(array_unique(array_filter($emails)));
        return [
            'id' => $partner->id,
            'naziv' => $partner->naziv,
            'tip' => $partner->tip,
            'partner_email' => $partner->email,
            'kontakti_count' => $partner->kontakti->count(),
            'kontakti_emails' => $partner->kontakti->pluck('email')->all(),
            'emails_broken_json' => json_encode($partner->emails_broken),
            'emails_fixed_json' => json_encode($partner->emails_fixed),
            'is_object_bug' => json_encode($partner->emails_broken) !== json_encode($partner->emails_fixed) ? 'YES' : 'no',
        ];
    });

foreach ($searchHits as $hit) {
    $out[] = json_encode($hit, JSON_UNESCAPED_UNICODE);
}

file_put_contents(__DIR__ . '/tmp_nitea_probe_out.txt', implode(PHP_EOL, $out) . PHP_EOL);
echo "WROTE tmp_nitea_probe_out.txt\n";
