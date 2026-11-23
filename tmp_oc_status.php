<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$id = (int) App\Models\OfferComparison::query()->latest('id')->value('id');
$p = App\Services\OfferComparison\OfferComparisonRunner::readProgress($id);
$c = App\Models\OfferComparison::query()->find($id);
$m = is_array($c?->meta) ? $c->meta : [];

echo "id={$id}\n";
echo 'status='.($c?->status ?? '-')."\n";
echo 'predmer='.($c?->predmer_name ?? '-')."\n";
echo 'updated='.($c?->updated_at ?? '-')."\n";
echo 'progress='.json_encode($p, JSON_UNESCAPED_UNICODE)."\n";
echo 'pid='.($m['processing_pid'] ?? '-')."\n";
echo 'spawn='.json_encode($m['processing_spawn'] ?? null, JSON_UNESCAPED_UNICODE)."\n";
echo 'queued='.($m['processing_queued_at'] ?? '-')."\n";
echo 'started='.($m['processing_started_at'] ?? '-')."\n";
echo 'retry='.($m['processing_retry_at'] ?? '-')."\n";

$log = storage_path('logs/offer-comparison-'.$id.'.log');
echo 'log_exists='.(is_file($log) ? 'yes' : 'no')." size=".(is_file($log) ? filesize($log) : 0)."\n";
if (is_file($log)) {
    $tail = @file_get_contents($log, false, null, max(0, filesize($log) - 4000));
    echo "---- log tail ----\n".$tail."\n";
}
