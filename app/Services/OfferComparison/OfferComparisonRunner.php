<?php

namespace App\Services\OfferComparison;

use App\Http\Adapter\ProjectStorage;
use App\Http\Adapter\TenderStorage;
use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Models\OfferComparisonLineValue;
use App\Models\Project;
use App\Services\Ponude\LocalPonudaFileStore;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Services\Tender\TenderDokumentacijaPositionComparer;
use App\Support\LocalizedNumber;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Google\Service\Drive as GoogleServiceDrive;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OfferComparisonRunner
{
    private const QTY_TOL = 0.0001;
    private const PRICE_TOL_ABS = 0.01;
    private const PRICE_TOL_REL = 0.005; // 0.5%

    /** @var array{label: string, by_sheet: array<string, int>} */
    private array $opisColumnChoice = ['label' => '', 'by_sheet' => []];

    /** @var array<string, array<string, array<string, int|null>>> file label => sheet => role => index */
    private array $predmerColumnOverrides = [];

    /** @var array<string, bool>|null */
    private ?array $lineColumnFlags = null;

    /** @var array<string, bool>|null */
    private ?array $valueColumnFlags = null;

    private const LINE_INSERT_CHUNK = 400;

    private const VALUE_INSERT_CHUNK = 400;

    public function __construct(
        private readonly PredmerExcelReader $reader,
        private readonly PredmerRowNormalizer $normalizer,
        private readonly ProjectStorage $projectStorage,
        private readonly TenderStorage $tenderStorage,
        private readonly OfferPdfItemsParser $pdfParser,
        private readonly TenderDokumentacijaPositionComparer $positionComparer,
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

    public function run(OfferComparison $comparison, array $localPaths = [], bool $preserveSelections = false): void
    {
        $comparison->update([
            'status' => 'processing',
            'error_message' => null,
        ]);

        $tempFiles = [];
        $this->loadOpisColumnChoice($comparison);

        try {
            $project = $this->resolveProject($comparison);

            $predmerPath = $localPaths['predmer'] ?? null;
            $predmerExtraPaths = [];
            if (! empty($localPaths['predmer_extra']) && is_array($localPaths['predmer_extra'])) {
                $predmerExtraPaths = array_values(array_filter($localPaths['predmer_extra'], 'is_string'));
            }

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

            // Dodatni predmer fajlovi (multi-upload) — iz localPaths ili meta Drive id-ova
            $extraDownloadedNames = [];
            if ($predmerExtraPaths === []) {
                $extraIds = $comparison->meta['predmer_extra_file_ids'] ?? [];
                if (is_array($extraIds)) {
                    foreach ($extraIds as $extraId) {
                        $fid = trim((string) $extraId);
                        if ($fid === '') {
                            continue;
                        }
                        $dl = $this->downloadOfferFile($project, $fid);
                        $predmerExtraPaths[] = $dl['path'];
                        $extraDownloadedNames[] = (string) ($dl['name'] ?? '');
                        $tempFiles[] = $dl['path'];
                    }
                }
            }

            $predmerSheets = $comparison->predmerSheets();
            $firstFileSheets = $this->listExcelSheetsSafe($predmerPath);
            $predmerAvailable = $firstFileSheets;
            $predmerDocs = is_array($comparison->meta['predmer_drive_docs'] ?? null)
                ? array_values($comparison->meta['predmer_drive_docs'])
                : [];
            $predmerFileNames = is_array($comparison->meta['predmer_file_names'] ?? null)
                ? array_values(array_map('strval', $comparison->meta['predmer_file_names']))
                : [];
            $file1Label = (string) ($predmerDocs[0]['name'] ?? $predmerFileNames[0] ?? $comparison->predmer_name ?? 'Fajl 1');
            // Ako je predmer_name agregat tipa "a.xlsx (+2)", uzmi čisti naziv prvog fajla
            if ($predmerFileNames === [] && $predmerDocs === [] && is_string($comparison->predmer_name)) {
                $file1Label = preg_replace('/\s*\(\+\d+\)\s*$/', '', $comparison->predmer_name) ?: $file1Label;
            }
            $predmerByFile = [[
                'index' => 1,
                'file_name' => $file1Label,
                'sheets' => $firstFileSheets,
            ]];

            $bids = $comparison->bids()->orderBy('sort_order')->orderBy('id')->get();
            $excelBidCount = $bids->filter(static fn ($b) => ! $b->isManualEntry())->count();
            $progressTotal = 1 + count($predmerExtraPaths) + $excelBidCount;
            $progressDone = 0;
            $this->reportProgress($comparison, [
                'done' => 0,
                'total' => $progressTotal,
                'phase' => 'predmer',
                'current' => $file1Label,
                'message' => 'Čitam predmer: '.$file1Label,
            ]);

            $originalGridSheets = $this->recapMarkedSheetTitles($comparison);
            if (is_array($predmerSheets)) {
                foreach ($originalGridSheets as $recapSheetTitle) {
                    if (! in_array($recapSheetTitle, $predmerSheets, true)) {
                        $predmerSheets[] = $recapSheetTitle;
                    }
                }
            }
            if ($this->pauseUntilColumnsConfirmed(
                $comparison,
                $predmerPath,
                $file1Label,
                is_array($predmerSheets) ? $predmerSheets : null,
                $predmerExtraPaths,
                $predmerDocs,
                $predmerFileNames,
                $extraDownloadedNames,
                $preserveSelections
            )) {
                return;
            }
            $this->predmerColumnOverrides = $this->columnOverridesFromComparison($comparison);
            $outsidePredmerGrid = false;

            // Jedan dokument po jedan: parse → blob → free RAM pre sledećeg Excela.
            $blobStore = app(OfferComparisonSheetBlobStore::class);
            $incrementalBlobs = $blobStore->tableReady();
            if ($incrementalBlobs) {
                $blobStore->clearAll($comparison);
            }
            $this->clearGridImages($comparison);

            $excelSheetGrids = [];
            $excelFormulaGrids = [];
            $excelDefinedNames = [];
            $excelGrids = [];
            $excelGridRows = [];
            $excelRecapTables = [];

            $fileProgress = function (string $message) use ($comparison, $progressTotal, $file1Label): void {
                $this->reportProgress($comparison, [
                    'done' => 0,
                    'total' => $progressTotal,
                    'phase' => 'predmer',
                    'current' => $file1Label,
                    'message' => $message,
                ]);
            };
            if ($this->fileStaysOutOfPredmerGrid($comparison, $file1Label, $firstFileSheets)) {
                $outsidePredmerGrid = true;
                $predmerItems = [];
                $fileProgress('OPIS/PRILOG ne ide u grid: '.$file1Label);
            } else {
                $predmerItems = $this->parseOfferItems($predmerPath, $predmerSheets, $file1Label, $originalGridSheets, $fileProgress);
                $predmerItems = $this->withoutPredmerGridSheets($comparison, $predmerItems, $outsidePredmerGrid);
            }
            $fileProgress('Upisujem predmer u bazu (sheet podaci)…');
            $this->flushPredmerDocumentBatch(
                $comparison,
                $blobStore,
                $incrementalBlobs,
                $predmerItems,
                $excelSheetGrids,
                $excelFormulaGrids,
                $excelDefinedNames,
                $excelGrids,
                $excelGridRows,
                $excelRecapTables
            );
            $progressDone = 1;
            $this->reportProgress($comparison, [
                'done' => $progressDone,
                'total' => $progressTotal,
                'phase' => 'predmer',
                'current' => $file1Label,
                'message' => 'Obrađen predmer: '.$file1Label,
            ]);
            $seenKeys = [];
            foreach ($predmerItems as $item) {
                $seenKeys[$item['match_key']] = true;
            }
            foreach ($predmerExtraPaths as $ei => $extraPath) {
                $extraSheets = $this->listExcelSheetsSafe($extraPath);
                $fileIndex = $ei + 2;
                $extraFileLabel = (string) (
                    $predmerDocs[$ei + 1]['name']
                    ?? $predmerFileNames[$ei + 1]
                    ?? ($extraDownloadedNames[$ei] ?? null)
                    ?? ('Fajl '.$fileIndex)
                );
                $this->reportProgress($comparison, [
                    'done' => $progressDone,
                    'total' => $progressTotal,
                    'phase' => 'predmer',
                    'current' => $extraFileLabel,
                    'message' => 'Čitam predmer: '.$extraFileLabel,
                ]);
                $labeledSheets = [];
                foreach ($extraSheets as $sheet) {
                    $label = 'F'.$fileIndex.': '.$sheet;
                    $labeledSheets[] = $label;
                    if (! in_array($label, $predmerAvailable, true) && ! in_array($sheet, $predmerAvailable, true)) {
                        $predmerAvailable[] = $label;
                    }
                }
                $predmerByFile[] = [
                    'index' => $fileIndex,
                    'file_name' => $extraFileLabel,
                    'sheets' => $labeledSheets,
                ];
                // Dodatni fajlovi: svi sheet-ovi (filter važi samo za prvi)
                $extraProgress = function (string $message) use ($comparison, $progressDone, $progressTotal, $extraFileLabel): void {
                    $this->reportProgress($comparison, [
                        'done' => $progressDone,
                        'total' => $progressTotal,
                        'phase' => 'predmer',
                        'current' => $extraFileLabel,
                        'message' => $message,
                    ]);
                };
                if ($this->fileStaysOutOfPredmerGrid($comparison, $extraFileLabel, $labeledSheets)) {
                    $outsidePredmerGrid = true;
                    $extraItems = [];
                    $extraProgress('OPIS/PRILOG ne ide u grid: '.$extraFileLabel);
                } else {
                    $extraItems = $this->parseOfferItems($extraPath, null, $extraFileLabel, $originalGridSheets, $extraProgress);
                    $extraItems = $this->withoutPredmerGridSheets($comparison, $extraItems, $outsidePredmerGrid);
                }
                $extraProgress('Upisujem predmer u bazu: '.$extraFileLabel);
                // Uvek flush sheet gridova ovog dokumenta; u linije idu samo novi match_key-evi.
                $this->flushPredmerDocumentBatch(
                    $comparison,
                    $blobStore,
                    $incrementalBlobs,
                    $extraItems,
                    $excelSheetGrids,
                    $excelFormulaGrids,
                    $excelDefinedNames,
                    $excelGrids,
                    $excelGridRows,
                    $excelRecapTables
                );
                foreach ($extraItems as $item) {
                    $key = $item['match_key'];
                    if (isset($seenKeys[$key])) {
                        continue;
                    }
                    $seenKeys[$key] = true;
                    $predmerItems[] = $item;
                }
                unset($extraItems);
                if (function_exists('gc_collect_cycles')) {
                    gc_collect_cycles();
                }
                $progressDone++;
                $this->reportProgress($comparison, [
                    'done' => $progressDone,
                    'total' => $progressTotal,
                    'phase' => 'predmer',
                    'current' => $extraFileLabel,
                    'message' => 'Obrađen predmer: '.$extraFileLabel,
                ]);
            }
            if ($predmerItems === [] && ! $outsidePredmerGrid) {
                throw new \RuntimeException('Predmer nema prepoznatih stavki (proveri Excel/PDF: poz/šifra, opis, količina…).');
            }

            $bidItems = [];
            $bidAvailableSheets = [];
            $bidSheetsByFile = [];
            $manualSnapshots = [];
            foreach ($bids as $bid) {
                if (! $bid->isManualEntry()) {
                    continue;
                }
                $manualSnapshots[(int) $bid->id] = [];
            }
            if ($manualSnapshots !== []) {
                $comparison->loadMissing(['lines.values']);
                foreach ($comparison->lines as $existingLine) {
                    foreach ($manualSnapshots as $manualBidId => $_) {
                        $existingVal = $existingLine->valueForBid((int) $manualBidId);
                        if (! $existingVal || $existingVal->status === OfferComparisonLineValue::STATUS_MISSING) {
                            continue;
                        }
                        $manualSnapshots[$manualBidId][(string) $existingLine->match_key] = [
                            'status' => $existingVal->status,
                            'kolicina' => $existingVal->kolicina,
                            'cena' => $existingVal->cena,
                            'ukupno' => $existingVal->ukupno,
                            'opis' => $existingVal->opis,
                            'isporuka' => $existingVal->isporuka ?? null,
                        ];
                    }
                }
            }

            $selectionByKey = [];
            if ($preserveSelections) {
                $comparison->loadMissing('lines');
                foreach ($comparison->lines as $existingLine) {
                    if ($existingLine->hasChosenPrice()) {
                        $selectionByKey[(string) $existingLine->match_key] = [
                            'selected_bid_id' => $existingLine->selected_bid_id ? (int) $existingLine->selected_bid_id : null,
                            'selected_rad_bid_id' => $existingLine->selected_rad_bid_id ? (int) $existingLine->selected_rad_bid_id : null,
                            'selected_materijal_bid_id' => $existingLine->selected_materijal_bid_id ? (int) $existingLine->selected_materijal_bid_id : null,
                        ];
                    }
                }
            }

            // Ručno dodate predmer pozicije (match_key = manual:…) — sačuvaj pre brisanja
            $comparison->loadMissing(['lines.values']);
            app(OfferComparisonSheetBlobStore::class)->hydrateAll($comparison);
            $manualPlaces = is_array(($comparison->meta ?? [])['manual_insert_after'] ?? null)
                ? $comparison->meta['manual_insert_after']
                : [];
            $manualGrids = is_array(($comparison->meta ?? [])['excel_grid_rows'] ?? null)
                ? $comparison->meta['excel_grid_rows']
                : [];
            $manualLineSnapshots = [];
            foreach ($comparison->lines as $existingLine) {
                if (! str_starts_with((string) $existingLine->match_key, 'manual:')) {
                    continue;
                }
                $valuesByBid = [];
                $valueCols = $this->valueColumns();
                foreach ($existingLine->values as $ev) {
                    $snapVal = [
                        'status' => $ev->status,
                        'kolicina' => $ev->kolicina,
                        'cena' => $ev->cena,
                        'ukupno' => $ev->ukupno,
                        'opis' => $ev->opis,
                        'isporuka' => $ev->isporuka ?? null,
                    ];
                    if ($valueCols['excel_headers']) {
                        $snapVal['excel_headers'] = $ev->excel_headers;
                    }
                    if ($valueCols['excel_cells']) {
                        $snapVal['excel_cells'] = $ev->excel_cells;
                    }
                    $valuesByBid[(int) $ev->offer_comparison_bid_id] = $snapVal;
                }
                $manualKey = (string) $existingLine->match_key;
                $manualLineSnapshots[] = [
                    'match_key' => $manualKey,
                    'sifra' => $existingLine->sifra,
                    'redni_broj' => $existingLine->redni_broj,
                    'opis' => $existingLine->opis,
                    'jm' => $existingLine->jm,
                    'kolicina' => $existingLine->predmer_kolicina,
                    'cena' => $existingLine->predmer_cena,
                    'ukupno' => $existingLine->predmer_ukupno,
                    'isporuka' => $existingLine->predmer_isporuka ?? null,
                    'source_file' => $existingLine->source_file ?? null,
                    'source_sheet' => $existingLine->source_sheet ?? null,
                    'after_match_key' => isset($manualPlaces[$manualKey]) ? (string) $manualPlaces[$manualKey] : null,
                    'grid' => is_array($manualGrids[$manualKey] ?? null) ? $manualGrids[$manualKey] : null,
                    'values' => $valuesByBid,
                ];
            }

            foreach ($bids as $bid) {
                if ($bid->isManualEntry()) {
                    $bidItems[$bid->id] = [];
                    $bidAvailableSheets[(string) $bid->id] = [];
                    continue;
                }

                $bidLabel = $bid->displayLabel();
                $this->reportProgress($comparison, [
                    'done' => $progressDone,
                    'total' => $progressTotal,
                    'phase' => 'ponuda',
                    'current' => $bidLabel,
                    'message' => 'Čitam ponudu: '.$bidLabel,
                ]);

                $path = $localPaths['bid_'.$bid->id] ?? null;
                if (! $path) {
                    if (! $bid->drive_file_id) {
                        throw new \RuntimeException('Ponuda „'.$bidLabel.'” nema Drive fajl / upload.');
                    }
                    $dl = $this->downloadOfferFile($project, $bid->drive_file_id);
                    $path = $dl['path'];
                    $tempFiles[] = $path;
                    if (! $bid->file_name) {
                        $bid->update(['file_name' => $dl['name']]);
                    }
                }
                try {
                    $isPdfFile = str_ends_with(strtolower((string) ($bid->file_name ?? $path)), '.pdf')
                        || strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '') === 'pdf';

                    if ($isPdfFile) {
                        $bidItems[$bid->id] = [];
                        $bidAvailableSheets[(string) $bid->id] = [];
                    } else {
                        $rawBidSheets = $bid->selected_sheets;
                        $bidSheets = is_array($rawBidSheets)
                            ? array_values(array_map('strval', $rawBidSheets))
                            : null;
                        $sheetsForBid = $this->listExcelSheetsSafe($path);
                        $bidAvailableSheets[(string) $bid->id] = $sheetsForBid;
                        $bidSheetsByFile[(string) $bid->id] = [
                            'file_name' => (string) ($bid->file_name ?: ('Ponuda #'.$bid->id)),
                            'sheets' => $sheetsForBid,
                        ];
                        $parsedBid = $this->parseOfferItems($path, $bidSheets);
                        // Ponude ne upisuju sheet_grid u meta — odmah baci teške payload-e.
                        foreach ($parsedBid as $bi => $_) {
                            unset(
                                $parsedBid[$bi]['sheet_grid'],
                                $parsedBid[$bi]['formula_grid'],
                                $parsedBid[$bi]['extra_formula_grids'],
                                $parsedBid[$bi]['defined_names'],
                            );
                        }
                        $bidItems[$bid->id] = $parsedBid;
                        unset($parsedBid);
                        if (function_exists('gc_collect_cycles')) {
                            gc_collect_cycles();
                        }
                    }
                } catch (\Throwable $e) {
                    throw new \RuntimeException(
                        'Ponuda „'.$bidLabel.'”: '.$e->getMessage(),
                        0,
                        $e
                    );
                }
                $progressDone++;
                $this->reportProgress($comparison, [
                    'done' => $progressDone,
                    'total' => $progressTotal,
                    'phase' => 'ponuda',
                    'current' => $bidLabel,
                    'message' => 'Obrađena ponuda: '.$bidLabel,
                ]);
            }

            $matchProgressTotal = max($progressTotal, $progressDone);
            $this->reportProgress($comparison, [
                'done' => $progressDone,
                'total' => $matchProgressTotal,
                'phase' => 'upparivanje',
                'current' => null,
                'message' => 'Uparivanje pozicija i upis u bazu…',
            ]);

            $matchSheetMap = [];
            foreach ($predmerItems as $item) {
                $mk = (string) ($item['match_key'] ?? '');
                if ($mk === '') {
                    continue;
                }
                $matchSheetMap[$mk] = [
                    'file' => trim((string) ($item['source_file'] ?? '')),
                    'sheet' => trim((string) ($item['source_sheet'] ?? '')),
                ];
            }
            foreach ($manualLineSnapshots as $snap) {
                $mk = (string) ($snap['match_key'] ?? '');
                $afterKey = (string) ($snap['after_match_key'] ?? '');
                if ($mk === '') {
                    continue;
                }
                if ($afterKey !== '' && isset($matchSheetMap[$afterKey])) {
                    $matchSheetMap[$mk] = $matchSheetMap[$afterKey];
                } else {
                    $matchSheetMap[$mk] = [
                        'file' => trim((string) ($snap['source_file'] ?? '')),
                        'sheet' => trim((string) ($snap['source_sheet'] ?? '')),
                    ];
                }
            }

            $manualGridRows = [];
            foreach ($manualLineSnapshots as $snap) {
                $manualKey = (string) $snap['match_key'];
                $afterKey = (string) ($snap['after_match_key'] ?? '');
                $anchorGrid = $afterKey !== '' && is_array($excelGridRows[$afterKey] ?? null) ? $excelGridRows[$afterKey] : null;
                $kept = is_array($snap['grid'] ?? null) ? $snap['grid'] : [];
                $manualGridRows[$manualKey] = [
                    'cells' => is_array($kept['cells'] ?? null) ? array_values($kept['cells']) : [],
                    'formulas' => is_array($kept['formulas'] ?? null) ? array_values($kept['formulas']) : [],
                    'images' => [],
                    'row' => is_array($anchorGrid) ? ($anchorGrid['row'] ?? ($kept['row'] ?? null)) : ($kept['row'] ?? null),
                    'height_px' => null,
                ];
            }

            $meta = $comparison->meta ?? [];
            $meta['excel_defined_names'] = $excelDefinedNames;
            $meta['available_sheets'] = [
                'predmer' => $predmerAvailable,
                'bids' => $bidAvailableSheets,
            ];
            $meta['available_sheets_by_file'] = [
                'predmer' => $predmerByFile,
                'bids' => $bidSheetsByFile,
            ];

            $this->reportProgress($comparison, [
                'done' => $progressDone,
                'total' => $matchProgressTotal,
                'phase' => 'upparivanje',
                'current' => null,
                'message' => 'Upis sheet podataka…',
            ]);

            if ($incrementalBlobs) {
                if ($manualGridRows !== []) {
                    $blobStore->upsertSheets(
                        $comparison,
                        [],
                        [],
                        [],
                        [],
                        $manualGridRows,
                        $matchSheetMap
                    );
                }
                $meta = $blobStore->stripHeavy($meta);
                $meta['sheet_blobs'] = 1;
                $comparison->update(['meta' => $meta]);
            } else {
                // Fallback bez blob tabele — stari put (sve u meta).
                $meta['excel_grids'] = $excelGrids;
                $meta['excel_grid_rows'] = array_replace($excelGridRows, $manualGridRows);
                $meta['excel_recap_tables'] = $excelRecapTables;
                $meta['excel_sheet_grids'] = $excelSheetGrids;
                $meta['excel_formula_grids'] = $excelFormulaGrids;
                $meta = $blobStore->replaceAllAndStripMeta($comparison, $meta, $matchSheetMap);
                $meta['sheet_blobs'] = 1;
                $comparison->update(['meta' => $meta]);
            }
            unset($excelSheetGrids, $excelFormulaGrids, $excelGrids, $excelGridRows, $excelRecapTables, $manualGridRows);
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }

            $predmerSheetTargets = [];
            foreach ($predmerByFile as $file) {
                $fileName = (string) ($file['file_name'] ?? '');
                foreach ($file['sheets'] ?? [] as $label) {
                    $label = (string) $label;
                    $short = $label;
                    if (preg_match('/^F\d+:\s*(.+)$/u', $label, $m)) {
                        $short = trim((string) $m[1]);
                    }
                    $predmerSheetTargets[$label] = [
                        'file' => $fileName,
                        'sheet' => $short,
                    ];
                }
            }

            $this->reportProgress($comparison, [
                'done' => $progressDone,
                'total' => $matchProgressTotal,
                'phase' => 'upparivanje',
                'current' => null,
                'message' => 'Brišem stare linije i upisujem pozicije…',
            ]);

            $lineTotal = $this->persistMatchedLines(
                $comparison,
                $predmerItems,
                $bids,
                $bidItems,
                $manualSnapshots,
                $manualLineSnapshots,
                $selectionByKey,
                $predmerSheetTargets,
                $progressDone,
                $matchProgressTotal
            );

            // Ne re-parsira Excel ovde: formule/sheet gridovi su već upisani u blob tokom
            // flushPredmerDocumentBatch. Drugi prolaz (refreshSharedFormulas allowHeavy)
            // je udvostručavao vreme obrade nove analize.
            $comparison->update([
                'status' => 'ready',
                'error_message' => null,
                'meta' => array_merge($comparison->fresh()->meta ?? [], [
                    'predmer_rows' => count($predmerItems),
                    'bid_rows' => collect($bidItems)->map(fn ($rows) => count($rows))->all(),
                    'match_mode' => 'opis_sifra_rb',
                    'line_total' => $lineTotal,
                    'finished_at' => now()->toIso8601String(),
                    'recap_full_reread' => 1,
                    'shared_formulas_expanded' => 1,
                ]),
            ]);
            $this->reportProgress($comparison, [
                'done' => $progressTotal,
                'total' => $progressTotal,
                'phase' => 'gotovo',
                'current' => null,
                'message' => 'Obrada završena',
            ]);
            $this->clearProgress($comparison);
        } catch (\Throwable $e) {
            Log::error('Offer comparison failed', [
                'comparison_id' => $comparison->id,
                'error' => $e->getMessage(),
            ]);
            $comparison->update([
                'status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 1000),
            ]);
            $this->reportProgress($comparison, [
                'done' => 0,
                'total' => 0,
                'phase' => 'failed',
                'current' => null,
                'message' => Str::limit($e->getMessage(), 200),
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
     * @param  array{file: string, sheet: string}  $target
     */
    private function lineMatchesSheetTarget(OfferComparisonLine $line, array $target): bool
    {
        $sheet = trim((string) ($line->source_sheet ?? ''));
        $wanted = trim((string) ($target['sheet'] ?? ''));
        if ($wanted === '' || $sheet !== $wanted) {
            return false;
        }
        $file = trim((string) ($target['file'] ?? ''));
        $lineFile = trim((string) ($line->source_file ?? ''));
        if ($file === '' || $lineFile === '') {
            return true;
        }

        return $lineFile === $file;
    }

    /**
     * Upari stavku ponude sa predmerom: prvo sličan opis (≥90%), pa šifra ili redni broj.
     *
     * @param  array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float, isporuka?: ?string}  $item
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @param  array<string, true>  $usedKeys
     * @param  array<string, string>  $aliases  šifra/rb/opis → ključ predmer linije
     * @param  array<string, list<string>>  $opisIndex  normalizovan opis → ključevi predmer linija
     */
    private function resolveItemMatchKey(array $item, array $linesByKey, array $usedKeys = [], array $aliases = [], array $opisIndex = []): string
    {
        $normalizedOpis = PredmerPositionKey::normalizeOpis($item['opis'] ?? null);
        if ($normalizedOpis !== null && isset($opisIndex[$normalizedOpis])) {
            foreach ($opisIndex[$normalizedOpis] as $lineKey) {
                if (isset($linesByKey[$lineKey]) && ! isset($usedKeys[$lineKey])) {
                    return $lineKey;
                }
            }
        }

        $bestKey = null;
        $bestScore = 0.0;
        $offerLen = $normalizedOpis !== null ? mb_strlen($normalizedOpis) : 0;
        foreach ($linesByKey as $lineKey => $line) {
            if (isset($usedKeys[$lineKey]) || ! $line->in_predmer) {
                continue;
            }
            $lineNorm = PredmerPositionKey::normalizeOpis($line->opis);
            if ($normalizedOpis !== null && $lineNorm === $normalizedOpis) {
                return $lineKey;
            }
            if ($offerLen > 0 && $lineNorm !== null) {
                $lineLen = mb_strlen($lineNorm);
                $lenRatio = min($offerLen, $lineLen) / max($offerLen, $lineLen);
                if ($lenRatio < 0.82) {
                    continue;
                }
            }
            $score = PredmerPositionKey::opisSimilarity($item['opis'] ?? null, $line->opis);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestKey = $lineKey;
            }
            if ($bestScore >= 1.0) {
                break;
            }
        }
        if ($bestKey !== null && $bestScore >= 0.90) {
            return $bestKey;
        }

        $candidates = array_filter([
            PredmerPositionKey::opisKey($item['opis'] ?? null),
            $item['match_key'] ?? null,
            PredmerPositionKey::sifraKey($item['sifra'] ?? null),
            PredmerPositionKey::rbKey($item['redni_broj'] ?? null),
            PredmerSifra::isHierarchical($item['redni_broj'] ?? null)
                ? PredmerPositionKey::sifraKey($item['redni_broj'] ?? null)
                : null,
            PredmerPositionKey::sifraKey($item['redni_broj'] ?? null),
            PredmerPositionKey::rbKey($item['sifra'] ?? null),
        ], fn ($k) => is_string($k) && $k !== '');
        foreach ($candidates as $candidate) {
            $primary = null;
            if (isset($linesByKey[$candidate]) && $linesByKey[$candidate]->in_predmer && ! isset($usedKeys[$candidate])) {
                $primary = $candidate;
            } elseif (isset($aliases[$candidate])) {
                $mapped = $aliases[$candidate];
                if (isset($linesByKey[$mapped]) && ! isset($usedKeys[$mapped])) {
                    $primary = $mapped;
                }
            }
            if ($primary !== null) {
                return $primary;
            }
        }

        $key = (string) ($item['match_key'] ?? '');
        if ($key === '' || isset($linesByKey[$key]) || isset($usedKeys[$key])) {
            return 'added:'.md5(($item['opis'] ?? '').'|'.($item['sifra'] ?? '').'|'.($item['redni_broj'] ?? '').'|'.uniqid('', true));
        }

        return $key;
    }

    /**
     * Predmer linija je sačuvana pod ključem opisa. Šifra i redni broj moraju da vode na istu liniju.
     *
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @return array<string, string>
     */
    private function predmerKeyAliases(array $linesByKey): array
    {
        $aliases = [];
        foreach ($linesByKey as $lineKey => $line) {
            if (! $line->in_predmer) {
                continue;
            }
            $keys = array_filter([
                PredmerPositionKey::opisKey($line->opis),
                PredmerPositionKey::sifraKey($line->sifra),
                PredmerPositionKey::rbKey($line->redni_broj),
                PredmerSifra::isHierarchical($line->redni_broj ?? null)
                    ? PredmerPositionKey::sifraKey($line->redni_broj)
                    : null,
                PredmerPositionKey::sifraKey($line->redni_broj),
                PredmerPositionKey::rbKey($line->sifra),
            ], fn ($k) => is_string($k) && $k !== '' && $k !== $lineKey);

            foreach ($keys as $alias) {
                if (! isset($aliases[$alias]) && ! isset($linesByKey[$alias])) {
                    $aliases[$alias] = (string) $lineKey;
                }
            }
        }

        return $aliases;
    }

    /**
     * @param  array<string, OfferComparisonLine>  $linesByKey
     * @return array<string, list<string>>
     */
    private function predmerOpisIndex(array $linesByKey): array
    {
        $index = [];
        foreach ($linesByKey as $lineKey => $line) {
            if (! $line->in_predmer) {
                continue;
            }
            $normalized = PredmerPositionKey::normalizeOpis($line->opis);
            if ($normalized === null) {
                continue;
            }
            $index[$normalized][] = (string) $lineKey;
        }

        return $index;
    }

    /**
     * @return list<string>
     */
    private function recapMarkedSheetTitles(OfferComparison $comparison): array
    {
        $roles = is_array($comparison->meta['sheet_roles'] ?? null) ? $comparison->meta['sheet_roles'] : [];
        $titles = [];
        foreach ($roles as $key => $role) {
            if ($role !== 'rekapitulacija') {
                continue;
            }
            $parts = explode('||', (string) $key, 2);
            $sheet = trim((string) ($parts[1] ?? ''));
            if (preg_match('/^F\d+:\s*(.+)$/u', $sheet, $match)) {
                $sheet = trim($match[1]);
            }
            if ($sheet !== '') {
                $titles[] = $sheet;
            }
        }

        return array_values(array_unique($titles));
    }

    /**
     * Excel ili PDF ponuda/predmer.
     *
     * @param  list<string>|null  $onlySheets
     * @param  list<string>  $originalGridSheets
     * @param  (callable(string): void)|null  $onProgress
     * @return list<array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float, source_sheet?: ?string, source_file?: ?string}>
     */
    public function parseOfferItems(
        string $path,
        ?array $onlySheets = null,
        ?string $sourceFile = null,
        array $originalGridSheets = [],
        ?callable $onProgress = null
    ): array {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if ($ext === 'pdf') {
            $onProgress && $onProgress('Čitam PDF…');
            $items = $this->pdfParser->parse($path);
            foreach ($items as $i => $item) {
                $items[$i]['isporuka'] = $item['isporuka']
                    ?? $this->positionComparer->pickIsporuka([], (string) ($item['opis'] ?? ''));
                if ($sourceFile !== null && $sourceFile !== '') {
                    $items[$i]['source_file'] = $sourceFile;
                    $items[$i]['source_sheet'] = $items[$i]['source_sheet'] ?? 'PDF';
                }
            }

            return $items;
        }

        return $this->parseExcelItems($path, $onlySheets, $sourceFile, $originalGridSheets, $onProgress);
    }

    /**
     * @param  list<mixed>  $formulas
     * @param  list<mixed>  $layoutCells
     */
    private function rowSumsPositions(array $formulas, array $layoutCells): bool
    {
        $texts = $formulas;
        foreach ($layoutCells as $cell) {
            if (is_array($cell) && is_string($cell['formula'] ?? null)) {
                $texts[] = $cell['formula'];
            }
        }
        foreach ($texts as $formula) {
            if (! is_string($formula)) {
                continue;
            }
            if (preg_match('/\bSUM(?:IF)?\s*\(/i', $formula)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>|null  $onlySheets
     * @param  list<string>  $originalGridSheets
     * @param  (callable(string): void)|null  $onProgress
     * @return list<array{match_key: string, sifra: ?string, redni_broj: ?string, opis: ?string, jm: ?string, kolicina: ?float, cena: ?float, ukupno: ?float, source_sheet?: ?string, source_file?: ?string}>
     */
    public function parseExcelItems(
        string $path,
        ?array $onlySheets = null,
        ?string $sourceFile = null,
        array $originalGridSheets = [],
        ?callable $onProgress = null
    ): array {
        $rawRows = $this->reader->readFile(
            $path,
            $onlySheets,
            $originalGridSheets,
            $onProgress,
            $this->predmerColumnOverrides[$sourceFile ?? ''] ?? []
        );
        $out = [];
        $pendingRecap = null;
        $pendingSheetGrid = null;
        $pendingFormulaGrid = null;
        $pendingDefinedNames = null;
        $pendingExtraGrids = null;

        foreach ($rawRows as $raw) {
            if (is_array($raw['recap_table'] ?? null)) {
                $pendingRecap = $raw['recap_table'];
            }
            if (is_array($raw['sheet_grid'] ?? null)) {
                $pendingSheetGrid = $raw['sheet_grid'];
            }
            if (is_array($raw['formula_grid'] ?? null)) {
                $pendingFormulaGrid = $raw['formula_grid'];
            }
            if (is_array($raw['defined_names'] ?? null)) {
                $pendingDefinedNames = $raw['defined_names'];
            }
            if (is_array($raw['extra_formula_grids'] ?? null)) {
                $pendingExtraGrids = $raw['extra_formula_grids'];
            }
            $norm = $this->normalizer->normalize($raw['cells'] ?? [], [
                'source_sheet' => $raw['sheet'] ?? null,
                'row_number' => $raw['row_number'] ?? null,
            ]);
            $gridImages = is_array($raw['grid_images'] ?? null) ? $raw['grid_images'] : [];
            $gridValues = is_array($raw['grid_values'] ?? null) ? array_values($raw['grid_values']) : [];
            $gridFormulas = is_array($raw['grid_formulas'] ?? null) ? array_values($raw['grid_formulas']) : [];
            $layoutCells = is_array($raw['layout_cells'] ?? null) ? array_values($raw['layout_cells']) : [];
            $hasGridText = false;
            foreach ($gridValues as $gridValue) {
                if (trim((string) $gridValue) !== '') {
                    $hasGridText = true;
                    break;
                }
            }
            $hasFormula = false;
            foreach ($gridFormulas as $gridFormula) {
                if (is_string($gridFormula) && str_starts_with(ltrim($gridFormula), '=')) {
                    $hasFormula = true;
                    break;
                }
            }
            $hasPendingGrid = $pendingSheetGrid !== null || $pendingFormulaGrid !== null || $pendingRecap !== null;
            $isException = $norm === null || $this->rowSumsPositions($gridFormulas, $layoutCells);
            if (! $isException && ($norm['kolicina'] ?? null) === null) {
                foreach ($layoutCells as $layoutCell) {
                    if (! is_array($layoutCell)) {
                        continue;
                    }
                    $layoutFormula = (string) ($layoutCell['formula'] ?? '');
                    if ((int) ($layoutCell['cs'] ?? 1) > 1 || preg_match('/\bSUM\s*\(/i', $layoutFormula)) {
                        $isException = true;
                        break;
                    }
                }
            }
            if ($norm === null && ! $hasGridText && $gridImages === [] && ! $hasFormula && ! $hasPendingGrid) {
                continue;
            }
            if ($norm === null) {
                $norm = [];
            }
            $sifra = $norm['sifra'] ?? null;
            $rb = $norm['redni_broj_pozicije'] ?? null;
            $poz = $norm['pozicija_predmera'] ?? null;
            $opis = $norm['opis_aktivnosti'] ?? null;
            $cells = is_array($raw['cells'] ?? null) ? $raw['cells'] : [];
            $gridHeaders = is_array($raw['grid_headers'] ?? null) ? array_values($raw['grid_headers']) : [];
            $sheetName = isset($raw['sheet']) ? (string) $raw['sheet'] : '';
            $rowNo = isset($raw['row_number']) ? (int) $raw['row_number'] : 0;
            $opis = $this->opisFromChosenColumn($gridHeaders, $gridValues, $sourceFile, $sheetName, $opis);
            if ($isException && ($opis === null || $opis === '')) {
                foreach ($layoutCells as $layoutCell) {
                    $layoutText = trim((string) (is_array($layoutCell) ? ($layoutCell['t'] ?? '') : ''));
                    if ($layoutText !== '') {
                        $opis = $layoutText;
                        break;
                    }
                }
            }
            if (! $hasGridText && $gridImages === [] && ! $hasFormula && ! $hasPendingGrid && ($opis === null || $opis === '') && $sifra === null && $rb === null) {
                continue;
            }
            $key = 'xl:'.md5(($sourceFile ?? '').'|'.$sheetName.'|'.$rowNo);

            $kolicina = isset($norm['kolicina']) ? (float) $norm['kolicina'] : null;
            $cena = isset($norm['cena']) ? (float) $norm['cena'] : null;
            $ukupno = isset($norm['vrednost_izlazna_ponuda']) ? (float) $norm['vrednost_izlazna_ponuda'] : null;
            if ($isException) {
                $kolicina = null;
                $cena = null;
                $ukupno = null;
            }
            if ($ukupno === null && $kolicina !== null && $cena !== null) {
                $product = $kolicina * $cena;
                if (! is_finite($product) || LocalizedNumber::toDecimal($product) === null) {
                    Log::warning('Offer comparison skipped predmer total outside DECIMAL(18,4)', [
                        'source_file' => $sourceFile,
                        'sheet' => $sheetName,
                        'row' => $rowNo,
                        'kolicina' => $kolicina,
                        'cena' => $cena,
                    ]);
                    $ukupno = null;
                } else {
                    $ukupno = round($product, 4);
                }
            }

            $out[] = [
                'match_key' => $key,
                'sifra' => $sifra,
                'redni_broj' => $rb !== null ? (string) $rb : ($poz !== null ? (string) $poz : null),
                'opis' => $opis,
                'jm' => $isException ? null : ($norm['jedinica_mere'] ?? null),
                'kolicina' => $kolicina,
                'cena' => $cena,
                'ukupno' => $ukupno,
                'isporuka' => $this->positionComparer->pickIsporuka($cells, (string) $opis),
                'source_sheet' => $sheetName !== '' ? $sheetName : null,
                'source_file' => $sourceFile !== null && $sourceFile !== '' ? $sourceFile : null,
                'row_number' => $rowNo > 0 ? $rowNo : null,
                'grid_headers' => $gridHeaders,
                'grid_values' => $gridValues,
                'grid_formulas' => $gridFormulas,
                'grid_layout' => $isException ? 'exception' : 'position',
                'layout_cells' => $isException ? $layoutCells : [],
                'grid_raw' => is_array($raw['grid_raw'] ?? null) ? array_values($raw['grid_raw']) : [],
                'grid_images' => $gridImages,
                'grid_row_height_px' => $raw['grid_row_height_px'] ?? null,
                'grid_header_height_px' => $raw['grid_header_height_px'] ?? null,
                'grid_cena_index' => isset($raw['grid_cena_index']) ? $raw['grid_cena_index'] : null,
                'grid_ukupno_index' => isset($raw['grid_ukupno_index']) ? $raw['grid_ukupno_index'] : null,
                'grid_section' => ($raw['grid_section'] ?? '') === 'recap' ? 'recap' : 'predmer',
            ];
            if ($pendingRecap !== null) {
                $out[array_key_last($out)]['recap_table'] = $pendingRecap;
                $pendingRecap = null;
            }
            if ($pendingSheetGrid !== null) {
                $out[array_key_last($out)]['sheet_grid'] = $pendingSheetGrid;
                $pendingSheetGrid = null;
            }
            if ($pendingFormulaGrid !== null) {
                $out[array_key_last($out)]['formula_grid'] = $pendingFormulaGrid;
                $pendingFormulaGrid = null;
            }
            if ($pendingDefinedNames !== null) {
                $out[array_key_last($out)]['defined_names'] = $pendingDefinedNames;
                $pendingDefinedNames = null;
            }
            if ($pendingExtraGrids !== null) {
                $out[array_key_last($out)]['extra_formula_grids'] = $pendingExtraGrids;
                $pendingExtraGrids = null;
            }
        }

        usort($out, function ($a, $b) {
            $ra = (int) ($a['row_number'] ?? 0);
            $rb = (int) ($b['row_number'] ?? 0);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            return PredmerSifra::compare($a['sifra'] ?? $a['redni_broj'], $b['sifra'] ?? $b['redni_broj']);
        });

        return $out;
    }

    private function classifyChanged(OfferComparisonLine $line, array $item): string
    {
        $qtyDiff = $this->differs($line->predmer_kolicina, $item['kolicina'], self::QTY_TOL, self::QTY_TOL);
        $cenaDiff = $this->differs($line->predmer_cena, $item['cena'], self::PRICE_TOL_ABS, self::PRICE_TOL_REL);
        $ukupnoDiff = $this->differs($line->predmer_ukupno, $item['ukupno'], self::PRICE_TOL_ABS, self::PRICE_TOL_REL);
        $opisChanged = PredmerPositionKey::normalizeOpis($line->opis)
            !== PredmerPositionKey::normalizeOpis($item['opis'] ?? null);
        $ispA = PredmerPositionKey::normalizeOpis($line->predmer_isporuka ?? null) ?? '';
        $ispB = PredmerPositionKey::normalizeOpis($item['isporuka'] ?? null) ?? '';
        $isporukaDiff = $ispA !== $ispB && ($ispA !== '' || $ispB !== '');

        if ($qtyDiff || $cenaDiff || $ukupnoDiff || $opisChanged || $isporukaDiff) {
            return OfferComparisonLineValue::STATUS_CHANGED;
        }

        return OfferComparisonLineValue::STATUS_OK;
    }

    /**
     * Bulk brisanje + batch insert linija/vrednosti (umesto N+1 create/updateOrCreate).
     *
     * @param  list<array<string, mixed>>  $predmerItems
     * @param  \Illuminate\Support\Collection<int, OfferComparisonBid>  $bids
     * @param  array<int, list<array<string, mixed>>>  $bidItems
     * @param  array<int, array<string, array<string, mixed>>>  $manualSnapshots
     * @param  list<array<string, mixed>>  $manualLineSnapshots
     * @param  array<string, mixed>  $selectionByKey
     * @param  array<string, array{file: string, sheet: string}>  $predmerSheetTargets
     */
    private function persistMatchedLines(
        OfferComparison $comparison,
        array $predmerItems,
        $bids,
        array $bidItems,
        array $manualSnapshots,
        array $manualLineSnapshots,
        array $selectionByKey,
        array $predmerSheetTargets,
        int $progressDone,
        int $progressTotal,
    ): int {
        $comparisonId = (int) $comparison->id;
        $now = now();
        $lineCols = $this->lineColumns();
        $valueCols = $this->valueColumns();

        return (int) DB::transaction(function () use (
            $comparison,
            $comparisonId,
            $predmerItems,
            $bids,
            $bidItems,
            $manualSnapshots,
            $manualLineSnapshots,
            $selectionByKey,
            $predmerSheetTargets,
            $progressDone,
            $progressTotal,
            $now,
            $lineCols,
            $valueCols
        ) {
            $this->bulkDeleteComparisonLines($comparisonId);

            $pendingLineRows = [];
            $linesByKey = [];
            $sort = 0;

            foreach ($predmerItems as $item) {
                $key = (string) ($item['match_key'] ?? '');
                if ($key === '' || isset($linesByKey[$key])) {
                    continue;
                }
                $attrs = $this->lineAttributes($comparisonId, $item, true, $sort++, $key);
                $pendingLineRows[$key] = $attrs;
                $linesByKey[$key] = $this->lineStubFromAttributes($attrs);
            }

            $manualParentByKey = [];
            foreach ($manualLineSnapshots as $snap) {
                $key = (string) ($snap['match_key'] ?? '');
                if ($key !== '') {
                    $manualParentByKey[$key] = (string) ($snap['after_match_key'] ?? '');
                }
            }
            $manualTailByAnchor = [];
            foreach ($manualLineSnapshots as $snap) {
                $key = (string) ($snap['match_key'] ?? '');
                if ($key === '' || isset($linesByKey[$key])) {
                    continue;
                }
                $afterKey = (string) ($snap['after_match_key'] ?? '');
                $tailKey = $manualTailByAnchor[$afterKey] ?? $afterKey;
                $anchor = $tailKey !== '' ? ($linesByKey[$tailKey] ?? null) : null;
                if ($anchor instanceof OfferComparisonLine) {
                    $sortOrder = $this->bumpSortAfterInMemory((int) $anchor->sort_order, $pendingLineRows, $linesByKey);
                } else {
                    $maxSortOrder = -1;
                    foreach ($linesByKey as $knownLine) {
                        $maxSortOrder = max($maxSortOrder, (int) $knownLine->sort_order);
                    }
                    $sortOrder = max($sort, $maxSortOrder + 1);
                }
                $attrs = $this->lineAttributes($comparisonId, $snap, true, $sortOrder, $key);
                $pendingLineRows[$key] = $attrs;
                $linesByKey[$key] = $this->lineStubFromAttributes($attrs);

                $ancestorKey = $afterKey;
                $seenAncestors = [];
                while ($ancestorKey !== '' && ! isset($seenAncestors[$ancestorKey])) {
                    $manualTailByAnchor[$ancestorKey] = $key;
                    $seenAncestors[$ancestorKey] = true;
                    $ancestorKey = $manualParentByKey[$ancestorKey] ?? '';
                }
            }

            $this->insertLineRows(array_values($pendingLineRows), $now);
            $linesByKey = $this->reloadLinesByKey($comparisonId);
            $pendingLineRows = [];

            $this->reportProgress($comparison, [
                'done' => $progressDone,
                'total' => $progressTotal,
                'phase' => 'upparivanje',
                'current' => null,
                'message' => 'Uparujem ponude sa predmerom…',
            ]);

            $predmerAliases = $this->predmerKeyAliases($linesByKey);
            $predmerOpisIndex = $this->predmerOpisIndex($linesByKey);
            $pairedScope = [];
            $valueRows = [];
            $valueSeen = [];

            $missingValue = [
                'status' => OfferComparisonLineValue::STATUS_MISSING,
                'kolicina' => null,
                'cena' => null,
                'ukupno' => null,
                'opis' => null,
            ];
            if ($valueCols['isporuka']) {
                $missingValue['isporuka'] = null;
            }
            if ($valueCols['excel_headers']) {
                $missingValue['excel_headers'] = null;
            }
            if ($valueCols['excel_cells']) {
                $missingValue['excel_cells'] = null;
            }

            foreach ($manualLineSnapshots as $snap) {
                $key = (string) ($snap['match_key'] ?? '');
                $line = $linesByKey[$key] ?? null;
                if (! $line instanceof OfferComparisonLine) {
                    continue;
                }
                foreach ($bids as $bid) {
                    $bidId = (int) $bid->id;
                    $val = $snap['values'][$bidId] ?? null;
                    $this->queueValueRow(
                        $valueRows,
                        $valueSeen,
                        (int) $line->id,
                        $bidId,
                        is_array($val) ? $val : $missingValue,
                        $now
                    );
                }
            }

            foreach ($bids as $bid) {
                $usedKeys = [];
                $sheetPairs = is_array($bid->meta['sheet_pairs'] ?? null) ? $bid->meta['sheet_pairs'] : [];
                foreach ($bidItems[$bid->id] ?? [] as $item) {
                    $offerSheet = trim((string) ($item['source_sheet'] ?? ''));
                    $pairLabel = $offerSheet !== '' ? trim((string) ($sheetPairs[$offerSheet] ?? '')) : '';
                    $matchLines = $linesByKey;
                    $matchAliases = $predmerAliases;
                    $matchOpis = $predmerOpisIndex;
                    if ($pairLabel !== '' && isset($predmerSheetTargets[$pairLabel])) {
                        if (! isset($pairedScope[$pairLabel])) {
                            $scoped = [];
                            foreach ($linesByKey as $lineKey => $line) {
                                if ($line->in_predmer && $this->lineMatchesSheetTarget($line, $predmerSheetTargets[$pairLabel])) {
                                    $scoped[$lineKey] = $line;
                                }
                            }
                            $pairedScope[$pairLabel] = [
                                'lines' => $scoped,
                                'aliases' => $this->predmerKeyAliases($scoped),
                                'opis' => $this->predmerOpisIndex($scoped),
                            ];
                        }
                        $matchLines = $pairedScope[$pairLabel]['lines'];
                        $matchAliases = $pairedScope[$pairLabel]['aliases'];
                        $matchOpis = $pairedScope[$pairLabel]['opis'];
                    }
                    $key = $this->resolveItemMatchKey($item, $matchLines, $usedKeys, $matchAliases, $matchOpis);
                    $usedKeys[$key] = true;

                    if (! isset($linesByKey[$key])) {
                        $attrs = $this->lineAttributes($comparisonId, $item, false, $sort++, $key);
                        $pendingLineRows[$key] = $attrs;
                        $linesByKey[$key] = $this->lineStubFromAttributes($attrs);
                    }

                    $line = $linesByKey[$key];
                    $status = $line->in_predmer
                        ? $this->classifyChanged($line, $item)
                        : OfferComparisonLineValue::STATUS_ADDED;

                    // Novi bid-only redovi još nemaju id — upis posle inserta.
                    if ((int) ($line->id ?? 0) > 0) {
                        $this->queueValueRow(
                            $valueRows,
                            $valueSeen,
                            (int) $line->id,
                            (int) $bid->id,
                            $this->valueAttributes($status, $item),
                            $now
                        );
                    } else {
                        $this->queueValueRowByKey(
                            $valueRows,
                            $valueSeen,
                            $key,
                            (int) $bid->id,
                            $this->valueAttributes($status, $item),
                            $now
                        );
                    }
                }

                $snapForBid = $manualSnapshots[(int) $bid->id] ?? [];

                foreach ($linesByKey as $key => $line) {
                    if (! $line->in_predmer) {
                        continue;
                    }
                    if (isset($usedKeys[$key])) {
                        continue;
                    }
                    if (str_starts_with((string) $key, 'manual:')) {
                        continue;
                    }
                    $payload = isset($snapForBid[(string) $key]) && is_array($snapForBid[(string) $key])
                        ? $snapForBid[(string) $key]
                        : $missingValue;
                    if ((int) ($line->id ?? 0) > 0) {
                        $this->queueValueRow(
                            $valueRows,
                            $valueSeen,
                            (int) $line->id,
                            (int) $bid->id,
                            $payload,
                            $now
                        );
                    }
                }
            }

            if ($pendingLineRows !== []) {
                $this->insertLineRows(array_values($pendingLineRows), $now);
                $fresh = $this->reloadLinesByKey($comparisonId);
                foreach ($pendingLineRows as $key => $_) {
                    if (isset($fresh[$key])) {
                        $linesByKey[$key] = $fresh[$key];
                    }
                }
                // Resolve deferred values that used match_key instead of line id.
                foreach ($valueRows as $i => $row) {
                    if (! isset($row['_match_key'])) {
                        continue;
                    }
                    $mk = (string) $row['_match_key'];
                    unset($valueRows[$i]['_match_key']);
                    $line = $linesByKey[$mk] ?? null;
                    if (! $line instanceof OfferComparisonLine || (int) $line->id <= 0) {
                        unset($valueRows[$i]);
                        continue;
                    }
                    $valueRows[$i]['offer_comparison_line_id'] = (int) $line->id;
                    $seenKey = ((int) $line->id).':'.((int) $row['offer_comparison_bid_id']);
                    $valueSeen[$seenKey] = true;
                }
                $valueRows = array_values($valueRows);
            }

            $this->reportProgress($comparison, [
                'done' => $progressDone,
                'total' => $progressTotal,
                'phase' => 'upparivanje',
                'current' => null,
                'message' => 'Upisujem vrednosti ponuda…',
            ]);

            $this->insertValueRows($valueRows);

            if ($selectionByKey !== []) {
                $validBidIds = $bids->pluck('id')->map(fn ($id) => (int) $id)->all();
                $hasSelected = $lineCols['selected_bid_id'];
                $hasRad = $lineCols['selected_rad_bid_id'];
                $hasMat = $lineCols['selected_materijal_bid_id'];
                foreach ($linesByKey as $key => $line) {
                    $snap = $selectionByKey[(string) $key] ?? null;
                    if (is_int($snap)) {
                        $snap = ['selected_bid_id' => $snap];
                    }
                    if (! is_array($snap) || (int) ($line->id ?? 0) <= 0) {
                        continue;
                    }
                    $update = [];
                    if ($hasSelected) {
                        $id = isset($snap['selected_bid_id']) ? (int) $snap['selected_bid_id'] : 0;
                        if ($id > 0 && in_array($id, $validBidIds, true)) {
                            $update['selected_bid_id'] = $id;
                        }
                    }
                    if ($hasRad) {
                        $id = isset($snap['selected_rad_bid_id']) ? (int) $snap['selected_rad_bid_id'] : 0;
                        if ($id > 0 && in_array($id, $validBidIds, true)) {
                            $update['selected_rad_bid_id'] = $id;
                        }
                    }
                    if ($hasMat) {
                        $id = isset($snap['selected_materijal_bid_id']) ? (int) $snap['selected_materijal_bid_id'] : 0;
                        if ($id > 0 && in_array($id, $validBidIds, true)) {
                            $update['selected_materijal_bid_id'] = $id;
                        }
                    }
                    if ($update !== []) {
                        OfferComparisonLine::query()->whereKey((int) $line->id)->update($update);
                    }
                }
            }

            return count($linesByKey);
        });
    }

    private function bulkDeleteComparisonLines(int $comparisonId): void
    {
        OfferComparisonLineValue::query()
            ->whereIn('offer_comparison_line_id', function ($q) use ($comparisonId) {
                $q->select('id')
                    ->from('offer_comparison_lines')
                    ->where('offer_comparison_id', $comparisonId);
            })
            ->delete();

        OfferComparisonLine::query()
            ->where('offer_comparison_id', $comparisonId)
            ->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertLineRows(array $rows, $now): void
    {
        if ($rows === []) {
            return;
        }
        foreach (array_chunk($rows, self::LINE_INSERT_CHUNK) as $chunk) {
            $payload = [];
            foreach ($chunk as $row) {
                $row['in_predmer'] = ! empty($row['in_predmer']) ? 1 : 0;
                $row['created_at'] = $now;
                $row['updated_at'] = $now;
                $payload[] = $row;
            }
            OfferComparisonLine::query()->insert($payload);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertValueRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $cols = $this->valueColumns();
        // Isti skup kolona u svakom redu — inače bulk INSERT puca (1136 column count mismatch).
        $baseKeys = [
            'offer_comparison_line_id',
            'offer_comparison_bid_id',
            'status',
            'kolicina',
            'cena',
            'ukupno',
            'opis',
            'created_at',
            'updated_at',
        ];
        if ($cols['isporuka']) {
            $baseKeys[] = 'isporuka';
        }
        if ($cols['excel_headers']) {
            $baseKeys[] = 'excel_headers';
        }
        if ($cols['excel_cells']) {
            $baseKeys[] = 'excel_cells';
        }

        foreach (array_chunk($rows, self::VALUE_INSERT_CHUNK) as $chunk) {
            $payload = [];
            foreach ($chunk as $row) {
                unset($row['_match_key']);
                $normalized = [];
                foreach ($baseKeys as $key) {
                    $value = $row[$key] ?? null;
                    if ($key === 'excel_headers' || $key === 'excel_cells') {
                        if (is_array($value)) {
                            $value = json_encode(array_values($value), JSON_UNESCAPED_UNICODE);
                        } elseif ($value !== null && ! is_string($value)) {
                            $value = null;
                        }
                    } elseif ($key === 'kolicina' || $key === 'cena' || $key === 'ukupno') {
                        $value = $this->decimalColumn($value, $key);
                    } elseif ($key === 'isporuka') {
                        if (is_array($value)) {
                            $value = null;
                        } elseif ($value !== null) {
                            $value = $this->clipText((string) $value, 255);
                        }
                    } elseif ($key === 'opis' || $key === 'status') {
                        if (is_array($value)) {
                            $value = null;
                        } elseif ($value !== null) {
                            $value = (string) $value;
                        }
                    }
                    $normalized[$key] = $value;
                }
                $payload[] = $normalized;
            }
            OfferComparisonLineValue::query()->insert($payload);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $valueRows
     * @param  array<string, true>  $valueSeen
     * @param  array<string, mixed>  $attrs
     */
    private function queueValueRow(array &$valueRows, array &$valueSeen, int $lineId, int $bidId, array $attrs, $now): void
    {
        if ($lineId <= 0 || $bidId <= 0) {
            return;
        }
        $seenKey = $lineId.':'.$bidId;
        if (isset($valueSeen[$seenKey])) {
            return;
        }
        $valueSeen[$seenKey] = true;
        $row = array_merge($attrs, [
            'offer_comparison_line_id' => $lineId,
            'offer_comparison_bid_id' => $bidId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $valueRows[] = $row;
    }

    /**
     * @param  list<array<string, mixed>>  $valueRows
     * @param  array<string, true>  $valueSeen
     * @param  array<string, mixed>  $attrs
     */
    private function queueValueRowByKey(array &$valueRows, array &$valueSeen, string $matchKey, int $bidId, array $attrs, $now): void
    {
        if ($matchKey === '' || $bidId <= 0) {
            return;
        }
        $seenKey = 'k:'.$matchKey.':'.$bidId;
        if (isset($valueSeen[$seenKey])) {
            return;
        }
        $valueSeen[$seenKey] = true;
        $valueRows[] = array_merge($attrs, [
            'offer_comparison_line_id' => 0,
            'offer_comparison_bid_id' => $bidId,
            'created_at' => $now,
            'updated_at' => $now,
            '_match_key' => $matchKey,
        ]);
    }

    /**
     * @return array<string, OfferComparisonLine>
     */
    private function reloadLinesByKey(int $comparisonId): array
    {
        $out = [];
        OfferComparisonLine::query()
            ->where('offer_comparison_id', $comparisonId)
            ->orderBy('id')
            ->get()
            ->each(function (OfferComparisonLine $line) use (&$out) {
                $out[(string) $line->match_key] = $line;
            });

        return $out;
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function lineStubFromAttributes(array $attrs): OfferComparisonLine
    {
        $line = new OfferComparisonLine($attrs);
        $line->id = 0;
        $line->exists = false;

        return $line;
    }

    /**
     * @param  array<string, array<string, mixed>>  $pendingLineRows
     * @param  array<string, OfferComparisonLine>  $linesByKey
     */
    private function bumpSortAfterInMemory(int $afterSort, array &$pendingLineRows, array &$linesByKey): int
    {
        foreach ($pendingLineRows as $key => $row) {
            if ((int) ($row['sort_order'] ?? 0) > $afterSort) {
                $newSort = (int) $row['sort_order'] + 2;
                $pendingLineRows[$key]['sort_order'] = $newSort;
                if (isset($linesByKey[$key])) {
                    $linesByKey[$key]->sort_order = $newSort;
                }
            }
        }

        return $afterSort + 1;
    }

    /**
     * @return array{predmer_isporuka: bool, source_sheet: bool, source_file: bool, selected_bid_id: bool, selected_rad_bid_id: bool, selected_materijal_bid_id: bool}
     */
    private function lineColumns(): array
    {
        if ($this->lineColumnFlags !== null) {
            return $this->lineColumnFlags;
        }

        return $this->lineColumnFlags = [
            'predmer_isporuka' => Schema::hasColumn('offer_comparison_lines', 'predmer_isporuka'),
            'source_sheet' => Schema::hasColumn('offer_comparison_lines', 'source_sheet'),
            'source_file' => Schema::hasColumn('offer_comparison_lines', 'source_file'),
            'selected_bid_id' => Schema::hasColumn('offer_comparison_lines', 'selected_bid_id'),
            'selected_rad_bid_id' => Schema::hasColumn('offer_comparison_lines', 'selected_rad_bid_id'),
            'selected_materijal_bid_id' => Schema::hasColumn('offer_comparison_lines', 'selected_materijal_bid_id'),
        ];
    }

    /**
     * @return array{isporuka: bool, excel_headers: bool, excel_cells: bool}
     */
    private function valueColumns(): array
    {
        if ($this->valueColumnFlags !== null) {
            return $this->valueColumnFlags;
        }

        return $this->valueColumnFlags = [
            'isporuka' => Schema::hasColumn('offer_comparison_line_values', 'isporuka'),
            'excel_headers' => Schema::hasColumn('offer_comparison_line_values', 'excel_headers'),
            'excel_cells' => Schema::hasColumn('offer_comparison_line_values', 'excel_cells'),
        ];
    }

    /**
     * @param  array{match_key?: string, sifra?: ?string, redni_broj?: ?string, opis?: ?string, jm?: ?string, kolicina?: ?float, cena?: ?float, ukupno?: ?float, isporuka?: ?string}  $item
     * @return array<string, mixed>
     */
    private function lineAttributes(int $comparisonId, array $item, bool $inPredmer, int $sort, string $matchKey): array
    {
        $opis = isset($item['opis']) ? (string) $item['opis'] : null;
        $jm = $this->fitUnit(isset($item['jm']) ? (string) $item['jm'] : null, $opis);
        $cols = $this->lineColumns();
        $payload = [
            'offer_comparison_id' => $comparisonId,
            'match_key' => $this->clipText($matchKey, 191) ?? $matchKey,
            'sifra' => $this->clipText(isset($item['sifra']) ? (string) $item['sifra'] : null, 128),
            'redni_broj' => $this->clipText(isset($item['redni_broj']) ? (string) $item['redni_broj'] : null, 64),
            'opis' => $opis,
            'jm' => $jm,
            'predmer_kolicina' => $inPredmer ? $this->decimalColumn($item['kolicina'] ?? null, 'predmer_kolicina') : null,
            'predmer_cena' => $inPredmer ? $this->decimalColumn($item['cena'] ?? null, 'predmer_cena') : null,
            'predmer_ukupno' => $inPredmer ? $this->decimalColumn($item['ukupno'] ?? null, 'predmer_ukupno') : null,
            'in_predmer' => $inPredmer,
            'sort_order' => $sort,
        ];
        if ($cols['predmer_isporuka']) {
            $payload['predmer_isporuka'] = $inPredmer
                ? $this->clipText(isset($item['isporuka']) ? (string) $item['isporuka'] : null, 255)
                : null;
        }
        if ($cols['source_sheet']) {
            $payload['source_sheet'] = $inPredmer
                ? $this->clipText(isset($item['source_sheet']) ? (string) $item['source_sheet'] : null, 191)
                : null;
        }
        if ($cols['source_file']) {
            $payload['source_file'] = $inPredmer
                ? $this->clipText(isset($item['source_file']) ? (string) $item['source_file'] : null, 255)
                : null;
        }

        return $payload;
    }

    /**
     * @param  array<string, OfferComparisonLine>  $linesByKey
     */
    private function openSortSlotAfter(OfferComparisonLine $after, array &$linesByKey): int
    {
        $afterSort = (int) $after->sort_order;
        $afterId = (int) $after->id;
        OfferComparisonLine::query()
            ->where('offer_comparison_id', $after->offer_comparison_id)
            ->where(function ($q) use ($afterSort, $afterId) {
                $q->where('sort_order', '>', $afterSort)
                    ->orWhere(function ($q2) use ($afterSort, $afterId) {
                        $q2->where('sort_order', $afterSort)->where('id', '>', $afterId);
                    });
            })
            ->increment('sort_order', 2);

        foreach ($linesByKey as $line) {
            $sort = (int) $line->sort_order;
            $id = (int) $line->id;
            if ($sort > $afterSort || ($sort === $afterSort && $id > $afterId)) {
                $line->sort_order = $sort + 2;
            }
        }

        return $afterSort + 1;
    }

    /**
     * Kolona jm u bazi je varchar(64). Pun tekst ćelije ostaje u gridu sheeta.
     */
    private function fitUnit(?string $jm, ?string &$opis): ?string
    {
        $jm = trim((string) $jm);
        if ($jm === '') {
            return null;
        }
        if (mb_strlen($jm) <= 64) {
            return $jm;
        }

        return mb_substr($jm, 0, 64);
    }

    private function gridImageDir(OfferComparison $comparison): string
    {
        return storage_path('app/offer-comparisons/'.$comparison->id.'/grid');
    }

    private function clearGridImages(OfferComparison $comparison): void
    {
        $dir = $this->gridImageDir($comparison);
        if (! is_dir($dir)) {
            return;
        }
        foreach (glob($dir.'/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * @param  array<int|string, list<array{bytes?: string, width?: int, height?: int}>>  $imagesByCol
     * @return array<string, list<array{file: string, width: int, height: int}>>
     */
    private function storeGridImages(OfferComparison $comparison, array $imagesByCol): array
    {
        $stored = [];
        $dir = $this->gridImageDir($comparison);
        foreach ($imagesByCol as $col => $images) {
            if (! is_array($images)) {
                continue;
            }
            foreach ($images as $image) {
                $bytes = $image['bytes'] ?? null;
                if (! is_string($bytes) || $bytes === '') {
                    continue;
                }
                if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                    continue;
                }
                $mime = strtolower(trim((string) ($image['mime'] ?? 'image/jpeg')));
                $extension = match ($mime) {
                    'image/png' => 'png',
                    'image/gif' => 'gif',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
                $name = substr(sha1($bytes), 0, 16).'.'.$extension;
                if (! is_file($dir.'/'.$name)) {
                    file_put_contents($dir.'/'.$name, $bytes);
                }
                $stored[(string) $col][] = [
                    'file' => $name,
                    'width' => max(1, (int) ($image['width'] ?? 1)),
                    'height' => max(1, (int) ($image['height'] ?? 1)),
                ];
            }
        }

        return $stored;
    }

    /**
     * Bind a DECIMAL(18,4) literal. Out-of-range amounts become null so one
     * Excel cell cannot abort the whole insert (MySQL 1264).
     */
    private function decimalColumn(mixed $value, string $column): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $stored = LocalizedNumber::toDecimal($value);
        if ($stored === null && is_numeric($value)) {
            Log::warning('Offer comparison skipped amount outside DECIMAL(18,4)', [
                'column' => $column,
                'value' => (string) $value,
            ]);
        }

        return $stored;
    }

    private function clipText(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) <= $max) {
            return $value;
        }

        return mb_substr($value, 0, $max);
    }

    /**
     * @param  array{kolicina?: ?float, cena?: ?float, ukupno?: ?float, opis?: ?string, isporuka?: ?string}  $item
     * @return array<string, mixed>
     */
    private function valueAttributes(string $status, array $item): array
    {
        $cols = $this->valueColumns();
        $payload = [
            'status' => $status,
            'kolicina' => $item['kolicina'] ?? null,
            'cena' => $item['cena'] ?? null,
            'ukupno' => $item['ukupno'] ?? null,
            'opis' => $item['opis'] ?? null,
        ];
        if ($cols['isporuka']) {
            $payload['isporuka'] = $this->clipText(isset($item['isporuka']) ? (string) $item['isporuka'] : null, 255);
        }
        if ($cols['excel_headers']) {
            $payload['excel_headers'] = is_array($item['grid_headers'] ?? null) ? array_values($item['grid_headers']) : null;
        }
        if ($cols['excel_cells']) {
            $payload['excel_cells'] = is_array($item['grid_values'] ?? null) ? array_values($item['grid_values']) : null;
        }

        return $payload;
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
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function itemsFromPdfBoq(array $rows, ?string $sourceFile = null): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $sifra = isset($row['sifra']) ? PredmerSifra::normalize((string) $row['sifra']) : null;
            $rb = isset($row['redni_broj']) ? trim((string) $row['redni_broj']) : null;
            $opis = isset($row['opis']) ? trim((string) $row['opis']) : null;
            $key = PredmerPositionKey::opisKey($opis)
                ?? PredmerPositionKey::sifraKey($sifra)
                ?? PredmerPositionKey::rbKey($rb !== '' ? $rb : null);
            if ($key === null || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [
                'match_key' => $key,
                'sifra' => $sifra,
                'redni_broj' => $rb !== '' ? $rb : null,
                'opis' => $opis,
                'jm' => $row['jm'] ?? $row['jedinica'] ?? null,
                'kolicina' => isset($row['kolicina']) ? (float) $row['kolicina'] : null,
                'cena' => isset($row['cena']) ? (float) $row['cena'] : null,
                'ukupno' => isset($row['ukupno']) ? (float) $row['ukupno'] : null,
                'source_sheet' => 'PDF',
                'source_file' => $sourceFile,
            ];
        }

        return $out;
    }

    /**
     * Originalni Excel predmera investitora, sa istim nazivima fajlova kao pri ubacivanju.
     *
     * @return list<array{label: string, path: string, name: string}>
     */
    public function downloadPredmerFiles(OfferComparison $comparison): array
    {
        $project = $this->resolveProject($comparison);
        if (! $comparison->predmer_drive_file_id) {
            throw new \RuntimeException('Nedostaje predmer investitora na Drive-u.');
        }

        $dl = $this->downloadOfferFile($project, $comparison->predmer_drive_file_id);
        $predmerDocs = is_array($comparison->meta['predmer_drive_docs'] ?? null)
            ? array_values($comparison->meta['predmer_drive_docs'])
            : [];
        $predmerFileNames = is_array($comparison->meta['predmer_file_names'] ?? null)
            ? array_values(array_map('strval', $comparison->meta['predmer_file_names']))
            : [];
        $file1Label = (string) ($predmerDocs[0]['name'] ?? $predmerFileNames[0] ?? $comparison->predmer_name ?? $dl['name']);
        if ($predmerFileNames === [] && $predmerDocs === [] && is_string($comparison->predmer_name)) {
            $file1Label = preg_replace('/\s*\(\+\d+\)\s*$/', '', $comparison->predmer_name) ?: $file1Label;
        }

        $files = [[
            'label' => $file1Label,
            'path' => $dl['path'],
            'name' => (string) ($dl['name'] ?: $file1Label),
        ]];

        $extraIds = $comparison->meta['predmer_extra_file_ids'] ?? [];
        if (! is_array($extraIds)) {
            return $files;
        }

        $ei = 0;
        foreach ($extraIds as $extraId) {
            $fid = trim((string) $extraId);
            if ($fid === '') {
                continue;
            }
            $extra = $this->downloadOfferFile($project, $fid);
            $fileIndex = $ei + 2;
            $label = (string) (
                $predmerDocs[$ei + 1]['name']
                ?? $predmerFileNames[$ei + 1]
                ?? ($extra['name'] ?? ('Fajl '.$fileIndex))
            );
            $files[] = [
                'label' => $label,
                'path' => $extra['path'],
                'name' => (string) ($extra['name'] ?: $label),
            ];
            $ei++;
        }

        return $files;
    }

    public function downloadOfferFilePublic(?Project $project, string $fileId): array
    {
        return $this->downloadOfferFile($project, $fileId);
    }

    private function downloadOfferFile(?Project $project, string $fileId): array
    {
        $fileId = trim($fileId);
        if (LocalPonudaFileStore::isLocalId($fileId)) {
            return $this->copyLocalStoredFile($fileId);
        }

        $cached = $this->readDriveFileCache($fileId);
        if ($cached !== null) {
            return $cached;
        }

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
     * Offer and predmer files stored on this machine (local: id), copied to a temp path
     * so later cleanup does not delete the stored original.
     *
     * @return array{path: string, name: string}
     */
    private function copyLocalStoredFile(string $fileId): array
    {
        $source = app(LocalPonudaFileStore::class)->absolutePath($fileId);
        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION) ?: 'xlsx');
        $temp = sys_get_temp_dir().'/offer_cmp_'.uniqid('', true).'.'.$ext;
        if (! @copy($source, $temp)) {
            throw new \RuntimeException('Lokalni fajl ne može da se pročita.');
        }

        return [
            'path' => $temp,
            'name' => basename($source),
        ];
    }

    /**
     * @return array{path: string, name: string}|null
     */
    private function readDriveFileCache(string $fileId): ?array
    {
        if ($fileId === '' || ! preg_match('/^[a-zA-Z0-9_-]{10,}$/', $fileId)) {
            return null;
        }
        $dir = storage_path('app/offer-comparison-drive-cache');
        $metaPath = $dir.'/'.$fileId.'.json';
        if (! is_file($metaPath)) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($metaPath), true);
        if (! is_array($meta)) {
            return null;
        }
        $cachedPath = (string) ($meta['path'] ?? '');
        $name = (string) ($meta['name'] ?? 'dokument.xlsx');
        $mtime = (int) ($meta['mtime'] ?? 0);
        // Reuse recent downloads when re-filtering sheets (avoid Drive round-trip).
        if ($cachedPath === '' || ! is_file($cachedPath) || $mtime < time() - 6 * 3600) {
            return null;
        }
        $ext = strtolower(pathinfo($cachedPath, PATHINFO_EXTENSION) ?: 'xlsx');
        $temp = sys_get_temp_dir().'/offer_cmp_'.uniqid('', true).'.'.$ext;
        if (! @copy($cachedPath, $temp)) {
            return null;
        }

        return ['path' => $temp, 'name' => $name !== '' ? $name : 'dokument.'.$ext];
    }

    /**
     * @param  array{path: string, name: string}  $downloaded
     */
    private function writeDriveFileCache(string $fileId, array $downloaded): void
    {
        if ($fileId === '' || ! preg_match('/^[a-zA-Z0-9_-]{10,}$/', $fileId)) {
            return;
        }
        $src = (string) ($downloaded['path'] ?? '');
        if ($src === '' || ! is_file($src)) {
            return;
        }
        $dir = storage_path('app/offer-comparison-drive-cache');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return;
        }
        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION) ?: 'xlsx');
        $dest = $dir.'/'.$fileId.'.'.$ext;
        if (! @copy($src, $dest)) {
            return;
        }
        @file_put_contents($dir.'/'.$fileId.'.json', json_encode([
            'path' => $dest,
            'name' => (string) ($downloaded['name'] ?? ('dokument.'.$ext)),
            'mtime' => time(),
        ]));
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

        $downloaded = ['path' => $path, 'name' => $name];
        $this->writeDriveFileCache($fileId, $downloaded);

        return $downloaded;
    }

    /**
     * @return list<string>
     */
    public function listExcelSheetsSafe(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if (in_array($ext, ['pdf', 'csv'], true)) {
            return $ext === 'csv' ? ['CSV'] : [];
        }

        try {
            return array_values($this->reader->listSheetNames($path));
        } catch (\Throwable) {
            return [];
        }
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

    /**
     * Ponovo čita predmer i upisuje deljene formule na ceo opseg.
     * Izbor cena, pečat i redovi poređenja ostaju.
     *
     * @param  bool  $allowHeavy  true samo tokom pozadine obrade; HTTP show nikad ne sme da re-parsira Excel
     */
    public function refreshSharedFormulas(OfferComparison $comparison, bool $allowHeavy = false): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        if (! empty($meta['recap_full_reread'])) {
            return;
        }
        if (! $allowHeavy || $this->recapMarkedSheetTitles($comparison) === []) {
            $meta['recap_full_reread'] = 1;
            $meta['shared_formulas_expanded'] = 1;
            $comparison->update(['meta' => $meta]);

            return;
        }

        @set_time_limit(120);
        $temp = [];
        try {
            $files = $this->downloadPredmerFiles($comparison);
            foreach ($files as $file) {
                if (is_string($file['path'] ?? null)) {
                    $temp[] = $file['path'];
                }
            }
            $formulaGrids = [];
            $definedNames = [];
            $patches = [];
            $original = $this->recapMarkedSheetTitles($comparison);
            foreach ($files as $index => $file) {
                $path = (string) ($file['path'] ?? '');
                if ($path === '' || ! is_file($path)) {
                    continue;
                }
                foreach ($this->parseExcelItems($path, null, (string) ($file['label'] ?? ''), $original) as $item) {
                    $gridKey = (string) (($item['source_file'] ?? '').'||'.($item['source_sheet'] ?? ''));
                    if ($gridKey === '||') {
                        continue;
                    }
                    if (is_array($item['formula_grid'] ?? null)) {
                        $formulaGrids[$gridKey] = $item['formula_grid'];
                        $this->collectFormulaPatch($patches, (string) ($item['formula_grid']['sheet'] ?? ''), $item['formula_grid']);
                    }
                    if (is_array($item['defined_names'] ?? null) && $item['defined_names'] !== []) {
                        $definedNames[(string) ($item['source_file'] ?? '')] = $item['defined_names'];
                    }
                    if (is_array($item['sheet_grid'] ?? null)) {
                        $this->collectSheetPatch($patches, (string) ($item['source_sheet'] ?? ''), $item['sheet_grid']);
                    }
                }
            }
            $blobStore = app(OfferComparisonSheetBlobStore::class);
            $blobStore->hydrateAll($comparison);
            $meta = is_array($comparison->meta) ? $comparison->meta : $meta;
            if ($formulaGrids !== []) {
                $existingGrids = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
                $meta['excel_formula_grids'] = array_replace($existingGrids, $formulaGrids);
                if ($definedNames !== []) {
                    $meta['excel_defined_names'] = $definedNames;
                }
                $meta['excel_sheet_grids'] = $this->patchVisualGrids(
                    is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [],
                    $patches
                );
                $meta['excel_recap_tables'] = $this->patchVisualGrids(
                    is_array($meta['excel_recap_tables'] ?? null) ? $meta['excel_recap_tables'] : [],
                    $patches
                );
                $meta['excel_grid_rows'] = $this->patchGridRowFormulas(
                    $comparison,
                    is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [],
                    $patches
                );
            }
            $meta['shared_formulas_expanded'] = 1;
            $meta['recap_source_reread'] = 1;
            $meta['recap_full_reread'] = 1;
            $blobStore->writeMeta($comparison, $meta);
        } catch (\Throwable $e) {
            Log::warning('Deljene formule nisu osvežene: '.$e->getMessage());
            // Ne blokiraj svaki show: označi gotovo i bez uspešnog re-parse-a.
            $fresh = $comparison->fresh();
            $meta = is_array($fresh?->meta) ? $fresh->meta : $meta;
            $meta['shared_formulas_expanded'] = 1;
            $meta['recap_full_reread'] = 1;
            $comparison->update(['meta' => $meta]);
        } finally {
            foreach ($temp as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * @param  array<string, array<string, array{formula?: string, t?: string}>>  $patches
     * @param  array<string, mixed>  $grid
     */
    private function collectFormulaPatch(array &$patches, string $sheet, array $grid): void
    {
        $sheet = trim($sheet);
        if ($sheet === '' || ! is_array($grid['cells'] ?? null)) {
            return;
        }
        foreach ($grid['cells'] as $coord => $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $formula = is_string($cell['f'] ?? null) ? ltrim($cell['f']) : '';
            $text = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
            if (! str_starts_with($formula, '=') && $text === '') {
                continue;
            }
            $key = strtoupper((string) $coord);
            if (str_starts_with($formula, '=')) {
                $patches[$sheet][$key]['formula'] = $formula;
            }
            if ($text !== '' && ! $this->displayIsZero($text)) {
                $patches[$sheet][$key]['t'] = $text;
            }
        }
    }

    /**
     * @param  array<string, array<string, array{formula?: string, t?: string}>>  $patches
     * @param  array<string, mixed>  $table
     */
    private function collectSheetPatch(array &$patches, string $sheet, array $table): void
    {
        $sheet = trim($sheet);
        if ($sheet === '' || ! is_array($table['rows'] ?? null)) {
            return;
        }
        foreach ($table['rows'] as $row) {
            $excelRow = (int) ($row['excel_row'] ?? 0);
            foreach (is_array($row['cells'] ?? null) ? $row['cells'] : [] as $cell) {
                if (! is_array($cell) || ! empty($cell['skip'])) {
                    continue;
                }
                $coord = is_string($cell['a'] ?? null) ? strtoupper($cell['a']) : '';
                if ($coord === '' && $excelRow > 0 && isset($cell['i'])) {
                    try {
                        $coord = Coordinate::stringFromColumnIndex(((int) $cell['i']) + 1).$excelRow;
                    } catch (\Throwable) {
                        $coord = '';
                    }
                }
                if ($coord === '') {
                    continue;
                }
                $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
                $text = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
                if (str_starts_with($formula, '=')) {
                    $patches[$sheet][$coord]['formula'] = $formula;
                }
                if ($text !== '' && ! $this->displayIsZero($text)) {
                    $patches[$sheet][$coord]['t'] = $text;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $grids
     * @param  array<string, array<string, array{formula?: string, t?: string}>>  $patches
     * @return array<string, mixed>
     */
    private function patchVisualGrids(array $grids, array $patches): array
    {
        foreach ($grids as $key => $grid) {
            if (! is_array($grid)) {
                continue;
            }
            $sheet = trim((string) ($grid['sheet'] ?? ''));
            if ($sheet === '' && str_contains((string) $key, '||')) {
                $sheet = trim((string) explode('||', (string) $key, 2)[1]);
            }
            $patch = $this->sheetPatch($patches, $sheet);
            if ($patch === [] || ! is_array($grid['rows'] ?? null)) {
                continue;
            }
            foreach ($grid['rows'] as $rowIndex => $row) {
                if (! is_array($row) || ! is_array($row['cells'] ?? null)) {
                    continue;
                }
                $excelRow = (int) ($row['excel_row'] ?? 0);
                foreach ($row['cells'] as $cellIndex => $cell) {
                    if (! is_array($cell) || ! empty($cell['skip'])) {
                        continue;
                    }
                    $coord = is_string($cell['a'] ?? null) ? strtoupper($cell['a']) : '';
                    if ($coord === '' && $excelRow > 0 && isset($cell['i'])) {
                        try {
                            $coord = Coordinate::stringFromColumnIndex(((int) $cell['i']) + 1).$excelRow;
                        } catch (\Throwable) {
                            $coord = '';
                        }
                    }
                    if ($coord === '' || ! isset($patch[$coord])) {
                        continue;
                    }
                    $grids[$key]['rows'][$rowIndex]['cells'][$cellIndex] = $this->applyCellPatch($cell, $patch[$coord]);
                }
            }
        }

        return $grids;
    }

    /**
     * @param  array<string, mixed>  $rows
     * @param  array<string, array<string, array{formula?: string, t?: string}>>  $patches
     * @return array<string, mixed>
     */
    private function patchGridRowFormulas(OfferComparison $comparison, array $rows, array $patches): array
    {
        $comparison->loadMissing('lines');
        foreach ($comparison->lines as $line) {
            $key = (string) $line->match_key;
            $row = is_array($rows[$key] ?? null) ? $rows[$key] : null;
            if ($row === null) {
                continue;
            }
            $excelRow = (int) ($row['row'] ?? 0);
            if ($excelRow < 1) {
                continue;
            }
            $patch = $this->sheetPatch($patches, (string) ($line->source_sheet ?? ''));
            if ($patch === []) {
                continue;
            }
            $formulas = is_array($row['formulas'] ?? null) ? $row['formulas'] : [];
            $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
            foreach ($patch as $coord => $cellPatch) {
                try {
                    [$column, $rowNumber] = Coordinate::indexesFromString($coord);
                } catch (\Throwable) {
                    continue;
                }
                if ((int) $rowNumber !== $excelRow) {
                    continue;
                }
                $index = (int) $column - 1;
                $formula = is_string($cellPatch['formula'] ?? null) ? $cellPatch['formula'] : '';
                if (str_starts_with($formula, '=')) {
                    $formulas[$index] = $formula;
                }
                $text = is_string($cellPatch['t'] ?? null) ? $cellPatch['t'] : '';
                $current = is_scalar($cells[$index] ?? null) ? trim((string) $cells[$index]) : '';
                if ($text !== '' && $this->displayIsZero($current)) {
                    $cells[$index] = $text;
                }
            }
            if ($formulas !== []) {
                ksort($formulas);
                $last = max(array_keys($formulas));
                for ($i = 0; $i <= $last; $i++) {
                    $formulas[$i] = $formulas[$i] ?? '';
                }
                ksort($formulas);
            }
            $row['formulas'] = $formulas;
            $row['cells'] = $cells;
            $rows[$key] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, array<string, array{formula?: string, t?: string}>>  $patches
     * @return array<string, array{formula?: string, t?: string}>
     */
    private function sheetPatch(array $patches, string $sheet): array
    {
        $wanted = $this->shortSheetKey($sheet);
        if ($wanted === '') {
            return [];
        }
        foreach ($patches as $title => $cells) {
            if ($this->shortSheetKey((string) $title) === $wanted && is_array($cells)) {
                return $cells;
            }
        }

        return [];
    }

    private function shortSheetKey(string $sheet): string
    {
        $sheet = trim($sheet);
        if (preg_match('/^F\d+:\s*(.+)$/u', $sheet, $match)) {
            $sheet = trim($match[1]);
        }

        return mb_strtolower($sheet);
    }

    /**
     * @param  array{formula?: string, t?: string}  $patch
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>
     */
    private function applyCellPatch(array $cell, array $patch): array
    {
        $formula = is_string($patch['formula'] ?? null) ? $patch['formula'] : '';
        if (str_starts_with($formula, '=')) {
            $cell['formula'] = $formula;
        }
        $text = is_string($patch['t'] ?? null) ? $patch['t'] : '';
        $current = is_scalar($cell['t'] ?? null) ? trim((string) $cell['t']) : '';
        if ($text !== '' && $this->displayIsZero($current)) {
            $cell['t'] = $text;
        }

        return $cell;
    }

    private function displayIsZero(string $text): bool
    {
        $text = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', trim($text));

        return $text === '' || preg_match('/^0+(?:[.,]0+)?$/', $text) === 1;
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

    /**
     * Jedan predmer dokument: skini teške gridove, upiši blob, oslobodi RAM.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $excelSheetGrids
     * @param  array<string, mixed>  $excelFormulaGrids
     * @param  array<string, mixed>  $excelDefinedNames
     * @param  array<string, mixed>  $excelGrids
     * @param  array<string, mixed>  $excelGridRows
     * @param  array<string, mixed>  $excelRecapTables
     */
    private function flushPredmerDocumentBatch(
        OfferComparison $comparison,
        OfferComparisonSheetBlobStore $blobStore,
        bool $incrementalBlobs,
        array &$items,
        array &$excelSheetGrids,
        array &$excelFormulaGrids,
        array &$excelDefinedNames,
        array &$excelGrids,
        array &$excelGridRows,
        array &$excelRecapTables,
    ): void {
        $batchSheetGrids = [];
        $batchFormulaGrids = [];
        $batchGrids = [];
        $batchGridRows = [];
        $batchRecap = [];
        $matchSheetMap = [];

        foreach ($items as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $gridKey = (string) (($item['source_file'] ?? '').'||'.($item['source_sheet'] ?? ''));
            if ($gridKey !== '||') {
                if (is_array($item['sheet_grid'] ?? null) && ! isset($batchSheetGrids[$gridKey])) {
                    $batchSheetGrids[$gridKey] = $item['sheet_grid'];
                }
                if (is_array($item['formula_grid'] ?? null) && ! isset($batchFormulaGrids[$gridKey])) {
                    $batchFormulaGrids[$gridKey] = $item['formula_grid'];
                }
                if (is_array($item['extra_formula_grids'] ?? null)) {
                    foreach ($item['extra_formula_grids'] as $extraSheet => $extraGrid) {
                        if (! is_array($extraGrid)) {
                            continue;
                        }
                        $extraKey = (string) ($item['source_file'] ?? '').'||'.(string) $extraSheet;
                        if (! isset($batchFormulaGrids[$extraKey])) {
                            $batchFormulaGrids[$extraKey] = $extraGrid;
                        }
                    }
                }
            }
            if (is_array($item['defined_names'] ?? null)) {
                $fileKey = (string) ($item['source_file'] ?? '');
                if ($fileKey !== '' && ! isset($excelDefinedNames[$fileKey])) {
                    $excelDefinedNames[$fileKey] = $item['defined_names'];
                }
            }

            $mk = (string) ($item['match_key'] ?? '');
            if ($mk !== '') {
                $matchSheetMap[$mk] = [
                    'file' => trim((string) ($item['source_file'] ?? '')),
                    'sheet' => trim((string) ($item['source_sheet'] ?? '')),
                ];
            }

            $headers = is_array($item['grid_headers'] ?? null) ? array_values($item['grid_headers']) : [];
            if ($headers !== [] && $gridKey !== '||' && ! isset($batchGrids[$gridKey])) {
                $batchGrids[$gridKey] = [
                    'file' => (string) ($item['source_file'] ?? ''),
                    'sheet' => (string) ($item['source_sheet'] ?? ''),
                    'headers' => $headers,
                    'cena_index' => $item['grid_cena_index'] ?? null,
                    'ukupno_index' => $item['grid_ukupno_index'] ?? null,
                    'header_height_px' => $item['grid_header_height_px'] ?? null,
                ];
            }
            if (is_array($item['recap_table'] ?? null) && $gridKey !== '||') {
                $batchRecap[$gridKey] = $item['recap_table'];
            }
            if ($mk !== '' && $headers !== []) {
                $formulaCells = array_values(array_map(
                    static fn ($formula) => is_string($formula) ? $formula : '',
                    is_array($item['grid_formulas'] ?? null) ? $item['grid_formulas'] : []
                ));
                $hasFormula = false;
                foreach ($formulaCells as $formulaCell) {
                    if (str_starts_with(ltrim($formulaCell), '=')) {
                        $hasFormula = true;
                        break;
                    }
                }
                $batchGridRows[$mk] = [
                    'cells' => is_array($item['grid_values'] ?? null) ? array_values($item['grid_values']) : [],
                    'raw' => is_array($item['grid_raw'] ?? null) ? array_values($item['grid_raw']) : [],
                    'section' => ($item['grid_section'] ?? '') === 'recap' ? 'recap' : 'predmer',
                    'formulas' => $hasFormula ? $formulaCells : [],
                    'images' => $this->storeGridImages($comparison, is_array($item['grid_images'] ?? null) ? $item['grid_images'] : []),
                    'row' => $item['row_number'] ?? null,
                    'height_px' => $item['grid_row_height_px'] ?? null,
                    'layout' => ($item['grid_layout'] ?? '') === 'exception' ? 'exception' : 'position',
                    'layout_cells' => ($item['grid_layout'] ?? '') === 'exception' && is_array($item['layout_cells'] ?? null)
                        ? array_values($item['layout_cells'])
                        : [],
                ];
            }

            unset(
                $items[$i]['sheet_grid'],
                $items[$i]['formula_grid'],
                $items[$i]['extra_formula_grids'],
                $items[$i]['defined_names'],
                $items[$i]['recap_table'],
                $items[$i]['grid_headers'],
                $items[$i]['grid_values'],
                $items[$i]['grid_raw'],
                $items[$i]['grid_formulas'],
                $items[$i]['grid_images'],
                $items[$i]['layout_cells'],
            );
        }

        if ($incrementalBlobs) {
            $blobStore->upsertSheets(
                $comparison,
                $batchGrids,
                $batchSheetGrids,
                $batchFormulaGrids,
                $batchRecap,
                $batchGridRows,
                $matchSheetMap
            );
            // Ne drži sheet gridove u RAM-u — sledeći Excel mora stati.
            $excelSheetGrids = [];
            $excelFormulaGrids = [];
            $excelGrids = [];
            $excelGridRows = [];
            $excelRecapTables = [];
        } else {
            $excelSheetGrids = array_replace($excelSheetGrids, $batchSheetGrids);
            $excelFormulaGrids = array_replace($excelFormulaGrids, $batchFormulaGrids);
            $excelGrids = array_replace($excelGrids, $batchGrids);
            $excelGridRows = array_replace($excelGridRows, $batchGridRows);
            $excelRecapTables = array_replace($excelRecapTables, $batchRecap);
        }

        unset($batchSheetGrids, $batchFormulaGrids, $batchGrids, $batchGridRows, $batchRecap, $matchSheetMap);
        if (function_exists('gc_collect_cycles')) {
            gc_collect_cycles();
        }
    }

    /**
     * Live napredak za UI poll (fajlovi obrađeni / ukupno).
     *
     * @param  array{done?: int, total?: int, phase?: string, current?: ?string, message?: string}  $progress
     */
    public function reportProgress(OfferComparison $comparison, array $progress): void
    {
        $done = max(0, (int) ($progress['done'] ?? 0));
        $total = max(0, (int) ($progress['total'] ?? 0));
        $payload = [
            'done' => $done,
            'total' => $total,
            'percent' => $total > 0 ? (int) min(100, round(($done / $total) * 100)) : 0,
            'phase' => (string) ($progress['phase'] ?? ''),
            'current' => $progress['current'] ?? null,
            'message' => (string) ($progress['message'] ?? ''),
            'at' => now()->toIso8601String(),
        ];
        Cache::put($this->progressCacheKey((int) $comparison->id), $payload, now()->addHours(2));
    }

    public function clearProgress(OfferComparison $comparison): void
    {
        Cache::forget($this->progressCacheKey((int) $comparison->id));
    }

    /**
     * @return array{done: int, total: int, percent: int, phase: string, current: ?string, message: string, at?: string}|null
     */
    public static function readProgress(int $comparisonId): ?array
    {
        $raw = Cache::get('offer_comparison_progress_'.$comparisonId);
        if (! is_array($raw)) {
            return null;
        }

        return [
            'done' => (int) ($raw['done'] ?? 0),
            'total' => (int) ($raw['total'] ?? 0),
            'percent' => (int) ($raw['percent'] ?? 0),
            'phase' => (string) ($raw['phase'] ?? ''),
            'current' => isset($raw['current']) ? (string) $raw['current'] : null,
            'message' => (string) ($raw['message'] ?? ''),
            'at' => isset($raw['at']) ? (string) $raw['at'] : null,
        ];
    }

    private function progressCacheKey(int $comparisonId): string
    {
        return 'offer_comparison_progress_'.$comparisonId;
    }

    private function loadOpisColumnChoice(OfferComparison $comparison): void
    {
        $label = trim((string) ($comparison->meta['price_formula']['opis'] ?? ''));
        $bySheet = [];
        foreach (is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [] as $key => $choice) {
            if (! is_array($choice) || ! array_key_exists('opis', $choice)) {
                continue;
            }
            if ($choice['opis'] === null || $choice['opis'] === '') {
                continue;
            }
            $bySheet[(string) $key] = (int) $choice['opis'];
        }
        $this->opisColumnChoice = ['label' => $label, 'by_sheet' => $bySheet];
    }

    /**
     * Excel/CSV predmer se ne upisuje dok korisnik u dijalogu ne izabere kolone.
     *
     * @param  list<string>|null  $onlySheets
     * @param  list<string>  $extraPaths
     * @param  list<array<string, mixed>>  $predmerDocs
     * @param  list<string>  $predmerFileNames
     * @param  list<string>  $extraDownloadedNames
     */
    private function pauseUntilColumnsConfirmed(
        OfferComparison $comparison,
        string $predmerPath,
        string $file1Label,
        ?array $onlySheets,
        array $extraPaths,
        array $predmerDocs,
        array $predmerFileNames,
        array $extraDownloadedNames,
        bool $preserveSelections
    ): bool {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        if ($preserveSelections || ! empty($meta['columns_confirmed'])) {
            return false;
        }

        $preview = [];
        if (! in_array($comparison->fileGridRole($file1Label), ['opis', 'prilog'], true)) {
            foreach ($this->reader->previewColumnSheets($predmerPath, $onlySheets) as $sheet) {
                $preview[] = ['file' => $file1Label] + $sheet;
            }
        }
        foreach ($extraPaths as $index => $extraPath) {
            if (! is_string($extraPath) || $extraPath === '') {
                continue;
            }
            $fileIndex = $index + 2;
            $label = (string) (
                $predmerDocs[$index + 1]['name']
                ?? $predmerFileNames[$index + 1]
                ?? ($extraDownloadedNames[$index] ?? null)
                ?? ('Fajl '.$fileIndex)
            );
            if (in_array($comparison->fileGridRole($label), ['opis', 'prilog'], true)) {
                continue;
            }
            foreach ($this->reader->previewColumnSheets($extraPath, null) as $sheet) {
                $preview[] = ['file' => $label] + $sheet;
            }
        }
        if ($preview === []) {
            return false;
        }

        $meta['column_preview'] = $preview;
        $meta['columns_confirmed'] = false;
        $comparison->update([
            'status' => 'awaiting_columns',
            'error_message' => null,
            'meta' => $meta,
        ]);
        $this->reportProgress($comparison, [
            'done' => 0,
            'total' => 1,
            'phase' => 'columns',
            'current' => null,
            'message' => 'Izaberi kolone predmera pre upisa.',
        ]);

        return true;
    }

    /**
     * Ceo dokument označen kao OPIS ili PRILOG ne ulazi u grid predmera ni predračuna.
     *
     * @param  list<string>  $sheets
     */
    private function fileStaysOutOfPredmerGrid(OfferComparison $comparison, string $fileLabel, array $sheets): bool
    {
        $role = $comparison->fileGridRole($fileLabel);
        if (! in_array($role, ['opis', 'prilog'], true)) {
            return false;
        }
        $this->stampOutsideGridSheets($comparison, $fileLabel, $sheets, $role);

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function withoutPredmerGridSheets(OfferComparison $comparison, array $items, bool &$outsidePredmerGrid): array
    {
        $kept = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $file = (string) ($item['source_file'] ?? '');
            $sheet = (string) ($item['source_sheet'] ?? '');
            if ($comparison->excludedFromPredmerGrid($file, $sheet)) {
                $outsidePredmerGrid = true;

                continue;
            }
            $kept[] = $item;
        }

        return $kept;
    }

    /**
     * @param  list<string>  $sheets
     */
    private function stampOutsideGridSheets(OfferComparison $comparison, string $fileLabel, array $sheets, string $role): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $roles = is_array($meta['sheet_roles'] ?? null) ? $meta['sheet_roles'] : [];
        $fileLabel = trim($fileLabel);
        foreach ($sheets as $sheet) {
            $sheet = trim((string) $sheet);
            if ($sheet === '') {
                continue;
            }
            $roles[$fileLabel.'||'.$sheet] = $role;
            if (preg_match('/^F\d+:\s*(.+)$/u', $sheet, $match)) {
                $short = trim((string) $match[1]);
                if ($short !== '') {
                    $roles[$fileLabel.'||'.$short] = $role;
                }
            }
        }
        $meta['sheet_roles'] = $roles;
        $comparison->meta = $meta;
        $comparison->save();
    }

    /**
     * @return array<string, array<string, array<string, int|null>>>
     */
    private function columnOverridesFromComparison(OfferComparison $comparison): array
    {
        $raw = $comparison->meta['predmer_column_map'] ?? null;
        if (! is_array($raw)) {
            return [];
        }
        $byFile = [];
        foreach ($raw as $key => $columns) {
            if (! is_array($columns)) {
                continue;
            }
            [$file, $sheet] = \App\Models\OfferComparisonSheetBlob::unpackKey((string) $key);
            if ($sheet === '') {
                continue;
            }
            $byFile[$file][$sheet] = $columns;
        }

        return $byFile;
    }

    /**
     * @param  list<mixed>  $gridHeaders
     * @param  list<mixed>  $gridValues
     */
    private function opisFromChosenColumn(
        array $gridHeaders,
        array $gridValues,
        ?string $sourceFile,
        string $sheetName,
        mixed $fallback
    ): ?string {
        $index = $this->opisColumnIndex($gridHeaders, $sourceFile, $sheetName);
        if ($index === null) {
            $text = is_string($fallback) || is_numeric($fallback) ? trim((string) $fallback) : '';

            return $text !== '' ? $text : null;
        }
        $text = trim((string) ($gridValues[$index] ?? ''));
        if ($text === '' || $text === '—') {
            $text = is_string($fallback) || is_numeric($fallback) ? trim((string) $fallback) : '';
        }

        return $text !== '' ? $text : null;
    }

    /**
     * @param  list<mixed>  $gridHeaders
     */
    private function opisColumnIndex(array $gridHeaders, ?string $sourceFile, string $sheetName): ?int
    {
        $file = trim((string) $sourceFile);
        $sheet = trim($sheetName);
        $key = $file.'||'.$sheet;
        if (isset($this->opisColumnChoice['by_sheet'][$key])) {
            $index = $this->opisColumnChoice['by_sheet'][$key];

            return $index >= 0 && $index < count($gridHeaders) ? $index : null;
        }
        $label = trim((string) ($this->opisColumnChoice['label'] ?? ''));
        if ($label === '') {
            return null;
        }
        $wanted = $this->normalizeHeaderForOpis($label);
        foreach ($gridHeaders as $index => $header) {
            if ($this->normalizeHeaderForOpis((string) $header) === $wanted) {
                return (int) $index;
            }
        }

        return null;
    }

    private function normalizeHeaderForOpis(string $label): string
    {
        $label = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $label) ?? ''));

        return \Illuminate\Support\Str::slug($label, '_');
    }
}
