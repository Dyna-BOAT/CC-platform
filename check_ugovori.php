<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\UgovorPodizvodjac;
use App\Models\PlanUgovaranja;

echo "=== Provera UgovorPodizvodjac tabele ===\n\n";

$ugovori = UgovorPodizvodjac::with(['planUgovaranja', 'partner'])->get();

foreach ($ugovori as $u) {
    echo "ID: {$u->id}\n";
    echo "Plan ID: {$u->plan_ugovaranja_id}\n";
    echo "Partner: " . ($u->partner->naziv ?? 'NULL') . "\n";
    echo "Google File ID: {$u->google_file_id}\n";
    echo "Vrednost: {$u->vrednost}\n";
    echo "Created at: {$u->created_at}\n";
    echo "---\n";
}

echo "\n=== Provera Plan 2 i 3 ===\n\n";

foreach ([2, 3] as $planId) {
    $plan = PlanUgovaranja::with('poslednjiUgovorPodizvodjac')->find($planId);
    if ($plan) {
        echo "Plan ID: {$plan->id}\n";
        echo "Kooperant: {$plan->kooperant}\n";
        echo "poslednjiUgovorPodizvodjac: " . ($plan->poslednjiUgovorPodizvodjac ? "EXISTS (ID: {$plan->poslednjiUgovorPodizvodjac->id})" : "NULL") . "\n";
        if ($plan->poslednjiUgovorPodizvodjac) {
            echo "  Google File ID: {$plan->poslednjiUgovorPodizvodjac->google_file_id}\n";
        }
        echo "---\n";
    }
}
