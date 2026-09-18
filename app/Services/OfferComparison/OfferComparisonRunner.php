<?php

namespace App\Services\OfferComparison;

use App\Http\Adapter\ProjectStorage;
use App\Http\Adapter\TenderStorage;
use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Models\Project;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Google\Service\Drive as GoogleServiceDrive;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OfferComparisonRunner
{
    private const QTY_TOL = 0.0001;
    private const PRICE_TOL_ABS = 0.01;
    private const PRICE_TOL_REL = 0.005; // 0.5%

    public function __construct(
        private readonly PredmerExcelReader $reader,
        private readonly PredmerRowNormalizer $normalizer,
        private readonly ProjectStorage $projectStorage,
        private readonly TenderStorage $tenderStorage,
        private readonly OfferPdfItemsParser $pdfParser,
    ) {}

    public static function extractDriveFileId(?string $urlOrId): ?string
    {
        $s = trim((string) $urlOrId);
        if ($s === '') {
            return null;
        }
        if (preg_match('#/file/d/([a-zA-Z0-9_-]+)#', $s, $m)) {
            return $m[1];
        }
        if (preg_match('#[?&]id=([a-zA-Z0-9_-]+)#', $s, $m)) {
            return $m[1];
        }
        if (preg_match('#^([a-zA-Z0-9_-]{20,})$#', $s)) {
            return $s;
        }

        return null;
    }

    public function run(OfferComparison $comparison, array $localPaths = []): void
    {
        $comparison->update([
            'status' => 'processing',
            'error_message' => null,
        ]);

        $tempFiles = [];

        try {
            $project = $this->resolveProject($comparison);

            $predmerPath = $localPaths['predmer'] ?? null;
            if (! $predmerPath) {
                if (! $comparison->predmer_drive_file_id) {
                    throw new \RuntimeException('Nedostaje predmer (Drive fajl ili upload).');
                }
                $dl = $this->downloadOfferFile($project, $comparison->predmer_drive_file_id);
                $predmerPath = $dl['path'];
                $tempFiles[] = $predmerPath;
                if (! $comparison->predmer_name) {
                    $comparison->predmer_name = $dl['name'];
                }
            }

            $predmerItems = $this->parseOfferItems($predmerPath);
            if ($predmerItems === []) {
                throw new \RuntimeException('Predmer nema prepoznatih stavki (proveri Excel/PDF: poz/šifra, opis, količina…).');
            }

            $bids = $comparison->bids()->orderBy('sort_order')->orderBy('id')->get();
            if ($bids->isEmpty()) {
                throw new \RuntimeException('Dodaj bar jednu ponudu.');
            }

            $bidItems = [];
            foreach ($bids as $bid) {
                $path = $localPaths['bid_'.$bid->id] ?? null;
                if (! $path) {
                    if (! $bid->drive_file_id) {
                        throw new \RuntimeException('Ponuda „'.$bid->displayLabel().'” nema Drive fajl / upload.');
                    }
                    $dl = $this->downloadOfferFile($project, $bid->drive_file_id);
                    $path = $dl['path'];
                    $tempFiles[] = $path;
                    if (! $bid->file_name) {
                        $bid->update(['file_name' => $dl['name']]);
                    }
                }
                try {
                    $bidItems[$bid->id] = $this->parseOfferItems($path);
                } catch (\Throwable $e) {
                    throw new \RuntimeException(
                        'Ponuda „'.$bid->displayLabel().'”: '.$e->getMessage(),
                        0,
                        $e
                    );
                }
            }

            DB::transaction(function () use ($comparison, $predmerItems, $bids, $bidItems) {
                $comparison->lines()->each(function (OfferComparisonLine $line) {
                    $line->values()->delete();
                });
                $comparison->lines()->delete();

                $linesByKey = [];
                $sort = 0;

                foreach ($predmerItems as $item) {
                    $key = $item['match_key'];
                    if (isset($linesByKey[$key])) {
                        continue;
                    }
                    $line = OfferComparisonLine::create([
                        'offer_comparison_id' => $comparison->id,
                        'match_key' => $key,
                        'sifra' => $item['sifra'],
                        'redni_broj' => $item['redni_broj'],
                        'opis' => $item['opis'],
                        'jm' => $item['jm'],
                        'predmer_kolicina' => $item['kolicina'],
                        'predmer_cena' => $item['cena'],
                        'predmer_ukupno' => $item['ukupno'],
                        'in_predmer' => true,
                        'sort_order' => $sort++,
                    ]);
                    $linesByKey[$key] = $line;
                }

                foreach ($bids as $bid) {
                    $usedKeys = [];
                    foreach ($bidItems[$bid->id] ?? [] as $item) {
                        $key = $this->resolveItemMatchKey($item, $linesByKey);
                        $usedKeys[$key] = true;

                        if (! isset($linesByKey[$key])) {
                            $line = OfferComparisonLine::create([
                                'offer_comparison_id' => $comparison->id,
                                'match_key' => $key,
                                'sifra' => $item['sifra'],
                                'redni_broj' => $item['redni_broj'],
                                'opis' => $item['opis'],
                                'jm' => $item['jm'],
                                'predmer_kolicina' => null,
                                'predmer_cena' => null,
                                'predmer_ukupno' => null,
                                'in_predmer' => false,
                                'sort_order' => $sort++,
                            ]);
                            $linesByKey[$key] = $line;
                        }

                        $line = $linesByKey[$key];
                        $status = $line->in_predmer
                            ? $this->classifyChanged($line, $item)
                            : OfferComparisonLineValue::STATUS_ADDED;

                        OfferComparisonLineValue::updateOrCreate(
                            [
                                'offer_comparison_line_id' => $line->id,
                                'offer_comparison_bid_id' => $bid->id,
                            ],
                            [
                                'status' => $status,
                                'kolicina' => $item['kolicina'],
                                'cena' => $item['cena'],
                                'ukupno' => $item['ukupno'],
                                'opis' => $item['opis'],
                            ]
                        );
                    }

                    foreach ($linesByKey as $key => $line) {
                        if (! $line->in_predmer) {
                            continue;
                        }
                        if (isset($usedKeys[$key])) {
                            continue;
                        }
                        OfferComparisonLineValue::updateOrCreate(
                            [
                                'offer_comparison_line_id' => $line->id,
                                'offer_comparison_bid_id' => $bid->id,
                            ],
                            [
                                'status' => OfferComparisonLineValue::STATUS_MISSING,
                                'kolicina' => null,
                                'cena' => null,
                                'ukupno' => null,
                                'opis' => null,
                            ]
                        );
                    }
                }
            });

            $comparison->update([
                'status' => 'ready',
                'error_message' => null,
                'meta' => array_merge($comparison->meta ?? [], [
                    'predmer_rows' => count($predmerItems),
                    'bid_rows' => collect($bidItems)->map(fn ($rows) => count($rows))->all(),
                    'match_mode' => 'sifra_rb_opis',
                    'finished_at' => now()->toIso8601String(),
                ]),
            ]);
        } catch (\Throwable $e) {
            Log::error('Offer comparison failed', [
                'comparison_id' => $comparison->id,
                'error' => $e->getMessage(),
            ]);
            $comparison->update([
                'status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 1000),
            ]);
            throw $e;
        } finally {
            foreach ($tempFiles as $f) {
                if (is_string($f) && is_file($f)) {
                    @unlink($f);
                }
            }
        }
    }

    /**
     * Upari stavku ponude sa postojećom linijom: šifra/rb, pa tačan opis, pa sličan opis (≥0.78).
     *
     * @param  array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}  $item
     * @param  array<string, OfferComparisonLine>  $linesByKey
     */
    private function resolveItemMatchKey(array $item, array $linesByKey): string
    {
        $candidates = array_filter([
            $item['match_key'] ?? null,
            PredmerPositionKey::sifraKey($item['sifra'] ?? null),
            PredmerPositionKey::rbKey($item['redni_broj'] ?? null),
            PredmerSifra::isHierarchical($item['redni_broj'] ?? null)
                ? PredmerPositionKey::sifraKey($item['redni_broj'] ?? null)
                : null,
            PredmerPositionKey::rbKey($item['sifra'] ?? null),
            PredmerPositionKey::opisKey($item['opis'] ?? null),
        ], fn ($k) => is_string($k) && $k !== '');
        foreach ($candidates as $candidate) {
            if (isset($linesByKey[$candidate])) {
                return $candidate;
            }
        }

        $opisKey = PredmerPositionKey::opisKey($item['opis'] ?? null);
        if ($opisKey !== null && isset($linesByKey[$opisKey])) {
            return $opisKey;
        }

        // Fuzzy po opisu prema predmer linijama
        $bestKey = null;
        $bestScore = 0.0;
        foreach ($linesByKey as $lineKey => $line) {
            if (! $line->in_predmer) {
                continue;
            }
            $score = PredmerPositionKey::opisSimilarity($item['opis'] ?? null, $line->opis);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestKey = $lineKey;
            }
        }

        if ($bestKey !== null && $bestScore >= 0.78) {
            return $bestKey;
        }

        return $item['match_key'];
    }

    /**
     * Excel ili PDF ponuda/predmer.
     *
     * @return list<array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}>
     */
    public function parseOfferItems(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if ($ext === 'pdf') {
            return $this->pdfParser->parse($path);
        }

        return $this->parseExcelItems($path);
    }

    /**
     * @return list<array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float}>
     */
    public function parseExcelItems(string $path): array
    {
        $rawRows = $this->reader->readFile($path);
        $out = [];
        $seen = [];

        foreach ($rawRows as $raw) {
            $norm = $this->normalizer->normalize($raw['cells'] ?? [], [
                'source_sheet' => $raw['sheet'] ?? null,
                'row_number' => $raw['row_number'] ?? null,
            ]);
            if ($norm === null) {
                continue;
            }
            // Preskoči grupne/naslovne redove bez količine
            $rowType = $norm['row_type'] ?? null;
            if ($rowType === 'grupa' && ($norm['kolicina'] ?? null) === null) {
                continue;
            }

            $sifra = $norm['sifra'] ?? null;
            $rb = $norm['redni_broj_pozicije'] ?? null;
            $poz = $norm['pozicija_predmera'] ?? null;
            $opis = $norm['opis_aktivnosti'] ?? null;
            $key = PredmerPositionKey::sifraKey($sifra)
                ?? (PredmerSifra::isHierarchical($poz) ? PredmerPositionKey::sifraKey($poz) : PredmerPositionKey::rbKey($poz))
                ?? PredmerPositionKey::rbKey($rb)
                ?? PredmerPositionKey::opisKey($opis);
            if ($key === null) {
                continue;
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $kolicina = isset($norm['kolicina']) ? (float) $norm['kolicina'] : null;
            $cena = isset($norm['cena']) ? (float) $norm['cena'] : null;
            $ukupno = isset($norm['vrednost_izlazna_ponuda']) ? (float) $norm['vrednost_izlazna_ponuda'] : null;
            if ($ukupno === null && $kolicina !== null && $cena !== null) {
                $ukupno = round($kolicina * $cena, 4);
            }

            $out[] = [
                'match_key' => $key,
                'sifra' => $sifra,
                'redni_broj' => $rb !== null ? (string) $rb : ($poz !== null ? (string) $poz : null),
                'opis' => $opis,
                'jm' => $norm['jedinica_mere'] ?? null,
                'kolicina' => $kolicina,
                'cena' => $cena,
                'ukupno' => $ukupno,
            ];
        }

        usort($out, function ($a, $b) {
            return PredmerSifra::compare($a['sifra'] ?? $a['redni_broj'], $b['sifra'] ?? $b['redni_broj']);
        });

        return $out;
    }

    private function classifyChanged(OfferComparisonLine $line, array $item): string
    {
        $qtyDiff = $this->differs($line->predmer_kolicina, $item['kolicina'], self::QTY_TOL, self::QTY_TOL);
        $cenaDiff = $this->differs($line->predmer_cena, $item['cena'], self::PRICE_TOL_ABS, self::PRICE_TOL_REL);
        $ukupnoDiff = $this->differs($line->predmer_ukupno, $item['ukupno'], self::PRICE_TOL_ABS, self::PRICE_TOL_REL);

        if ($qtyDiff || $cenaDiff || $ukupnoDiff) {
            return OfferComparisonLineValue::STATUS_CHANGED;
        }

        return OfferComparisonLineValue::STATUS_OK;
    }

    private function differs(?float $a, ?float $b, float $absTol, float $relTol): bool
    {
        if ($a === null && $b === null) {
            return false;
        }
        if ($a === null || $b === null) {
            return true;
        }
        $d = abs($a - $b);
        if ($d <= $absTol) {
            return false;
        }
        $base = max(abs($a), abs($b), 1e-9);

        return ($d / $base) > $relTol;
    }

    /**
     * Preuzmi fajl sa Drive-a. Tenderi (ponude) stoje na CONFIG nalogu i ne zahtevaju projekat.
     *
     * @return array{path: string, name: string}
     */
    private function downloadOfferFile(?Project $project, string $fileId): array
    {
        $fileId = trim($fileId);
        $errors = [];

        if ($project) {
            try {
                $service = $this->projectStorage->getDriveServiceForProject($project);

                return $this->downloadViaService($service, $fileId);
            } catch (\Throwable $e) {
                $errors[] = $e;
            }
        }

        try {
            return $this->downloadViaService($this->tenderStorage->getDriveService(), $fileId);
        } catch (\Throwable $e) {
            $errors[] = $e;
        }

        $last = $errors[array_key_last($errors)] ?? null;
        $msg = $last?->getMessage() ?: 'nepoznata greška';

        throw new \RuntimeException('Preuzimanje sa Drive nije uspelo: '.$msg, 0, $last);
    }

    /**
     * @return array{path: string, name: string}
     */
    private function downloadViaService(GoogleServiceDrive $service, string $fileId): array
    {
        $meta = $service->files->get($fileId, [
            'fields' => 'id,name,mimeType',
            'supportsAllDrives' => true,
        ]);
        $name = (string) ($meta->getName() ?: 'dokument.xlsx');
        $mime = (string) ($meta->getMimeType() ?: '');

        if ($mime === 'application/vnd.google-apps.spreadsheet') {
            $exportMime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            $response = $service->files->export($fileId, $exportMime, ['alt' => 'media']);
            $ext = 'xlsx';
            if (! str_ends_with(mb_strtolower($name), '.xlsx')) {
                $name .= '.xlsx';
            }
        } else {
            $response = $service->files->get($fileId, [
                'alt' => 'media',
                'supportsAllDrives' => true,
            ]);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION) ?: '');
            if ($ext === '' && str_contains($mime, 'pdf')) {
                $ext = 'pdf';
                if (! str_ends_with(mb_strtolower($name), '.pdf')) {
                    $name .= '.pdf';
                }
            }
            if ($ext === '') {
                $ext = 'xlsx';
            }
        }

        if ($response instanceof \Psr\Http\Message\ResponseInterface) {
            $body = (string) $response->getBody();
        } elseif (is_string($response)) {
            $body = $response;
        } else {
            $body = (string) $response;
        }

        if ($body === '') {
            throw new \RuntimeException('Prazan fajl sa Drive-a.');
        }

        $path = sys_get_temp_dir().'/offer_cmp_'.uniqid('', true).'.'.$ext;
        file_put_contents($path, $body);

        return ['path' => $path, 'name' => $name];
    }

    private function resolveProject(OfferComparison $comparison): ?Project
    {
        if ($comparison->project_id) {
            return Project::find($comparison->project_id);
        }
        if ($comparison->tender_id) {
            $tender = $comparison->tender()->with('project')->first();

            return $tender?->project;
        }

        return null;
    }

    public function storeUploadedTemp(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        if (! in_array($ext, ['xlsx', 'xls', 'xlsm', 'csv', 'pdf'], true)) {
            throw new \InvalidArgumentException('Dozvoljen je Excel/CSV ili PDF.');
        }
        $path = sys_get_temp_dir().'/offer_up_'.uniqid('', true).'.'.$ext;
        $src = $file->getRealPath();
        if (! $src || ! @copy($src, $path)) {
            throw new \RuntimeException('Upload fajla nije sačuvan.');
        }

        return $path;
    }
}
