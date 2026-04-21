<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$latest = App\Models\DinamikaIzvodjenja::orderByDesc('id')->first();
if (!$latest) {
    echo "No dinamika rows.\n";
    exit(0);
}

$pid = (int) $latest->project_id;
$ver = (int) App\Models\DinamikaIzvodjenja::where('project_id', $pid)->max('verzija_br');

echo "Latest dinamika id={$latest->id} project={$pid} latest_ver={$ver}\n\n";

$items = App\Models\DinamikaIzvodjenja::where('project_id', $pid)
    ->where('verzija_br', $ver)
    ->orderByDesc('id')
    ->take(10)
    ->get([
        'id',
        'sifra',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id',
    ]);

foreach ($items as $it) {
    echo "#{$it->id} sifra=" . ($it->sifra ?? '') .
        " grupa=" . ($it->grupa_radova_id ?? 'null') .
        " vrsta=" . ($it->vrsta_radova_id ?? 'null') .
        " poz=" . ($it->pozicija_radova_id ?? 'null') .
        " podpoz=" . ($it->podpozicija_radova_id ?? 'null') .
        "\n";
}

$codes = $items->pluck('sifra')->filter()->unique()->values()->all();
echo "\nCode matches in kategorije tables (first 5 codes):\n";
foreach (array_slice($codes, 0, 5) as $c) {
    $g = App\Models\Kategorije\GrupaRadova::where('sifra', $c)->first();
    $v = App\Models\Kategorije\VrstaRadova::where('sifra', $c)->first();
    $p = App\Models\Kategorije\PozicijaRadova::where('sifra', $c)->first();
    $pp = App\Models\Kategorije\PodpozicijaRadova::where('sifra', $c)->first();
    echo "sifra={$c} => grupa:" . ($g ? "YES {$g->id}" : 'no') .
        " vrsta:" . ($v ? "YES {$v->id}" : 'no') .
        " poz:" . ($p ? "YES {$p->id}" : 'no') .
        " podpoz:" . ($pp ? "YES {$pp->id}" : 'no') .
        "\n";
}

