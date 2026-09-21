<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Services\Dinamika\DinamikaDependencyParser;
use Illuminate\Database\Eloquent\Model;

class DinamikaIzvodjenja extends Model
{
    use \App\Traits\ParsesLocalizedNumbers;
    public $fillable = [
        'project_id',
        'tender_id',
        'user_id',
        'updated_by',
        'sifra',
        'msp_id',
        'sifra_ugovaranja',
        'wbs_kod',
        'pozicija_predmera',
        'predmer_source_sheet',
        'predmer_prepare_draft_id',
        'plan_ugovaranja_id',
        'nadlezni_dinamika_id',
        'copied_from_id',
        'is_changed',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id',
        'opis_radova',
        'napomene',
        'dokument_izmene_path',
        'lokacija_na_objektu_opis',
        'lokacija_na_objektu_slika',
        'lokacija_pin_x',
        'lokacija_pin_y',
        'pocetak_ir',
        'kraj_ir',
        'pomereno_pocetak_ir',
        'pomereno_kraj_ir',
        'trajanje',
        'prethodnici',
        'naslednici',
        'potpisivanje_ugovora',
        'realni_pocetak',
        'realni_kraj',
        'pomereno_realni_pocetak',
        'pomereno_realni_kraj',
        'status_aktivnosti',
        'tip_angazovanja',
        'label',
        'akvizacioni_trosak',
        'planirana_vrednost_radova', //cena izlazne ponude
        'planirana_vrednost_rucno',
        'vrednost_radova_izlazna_ponuda',
        'verzija_br',
        'tip_verzije',
        'status_verzije',
        'potvrdjena_verzija_at',
        'potvrdio_user_id',
        'import_file_name',
        'import_file_google_id',
        'import_date',
        'jedinica_mere',
        'kolicina',
        'odobrena_lista_ponuda_id',
        'dopunska_ponuda',
    ];

    protected $casts = [
        'planirana_vrednost_radova' => 'decimal:2',
        'planirana_vrednost_rucno' => 'boolean',
        'kolicina' => 'decimal:3',
        'lokacija_pin_x' => 'decimal:4',
        'lokacija_pin_y' => 'decimal:4',
        'vrednost_radova_izlazna_ponuda' => 'decimal:2',
        'updated_by' => 'integer',
        'odobrena_lista_ponuda_id' => 'integer',
        'dopunska_ponuda' => 'boolean',
        'akvizacioni_trosak' => 'boolean',
        'copied_from_id' => 'integer',
        'msp_id' => 'integer',
        'is_changed' => 'boolean',
        'pocetak_ir' => 'date',
        'kraj_ir' => 'date',
        'pomereno_pocetak_ir' => 'date',
        'pomereno_kraj_ir' => 'date',
        'potpisivanje_ugovora' => 'date',
        'realni_pocetak' => 'date',
        'realni_kraj' => 'date',
        'pomereno_realni_pocetak' => 'date',
        'pomereno_realni_kraj' => 'date',
        'potvrdjena_verzija_at' => 'datetime',
        'import_date' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function planUgovaranja()
    {
        return $this->belongsTo(PlanUgovaranja::class);
    }

    public function odobrenaListaPonuda()
    {
        return $this->belongsTo(ListaPonuda::class, 'odobrena_lista_ponuda_id');
    }

    public function planLinks()
    {
        return $this->hasMany(DinamikaPlanLink::class, 'dinamika_id');
    }

    public function predecessorLinks()
    {
        return $this->hasMany(DinamikaZavisnost::class, 'to_dinamika_id');
    }

    public function successorLinks()
    {
        return $this->hasMany(DinamikaZavisnost::class, 'from_dinamika_id');
    }

    /**
     * @return list<string>
     */
    public function predecessorDisplayLines(): array
    {
        if (! $this->relationLoaded('predecessorLinks')) {
            return [];
        }

        return $this->zavisnostDisplayLines($this->predecessorLinks, 'fromDinamika');
    }

    /**
     * @return list<string>
     */
    public function successorDisplayLines(): array
    {
        if (! $this->relationLoaded('successorLinks')) {
            return [];
        }

        return $this->zavisnostDisplayLines($this->successorLinks, 'toDinamika');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DinamikaZavisnost>|iterable<DinamikaZavisnost>  $links
     * @return list<string>
     */
    private function zavisnostDisplayLines(iterable $links, string $relation): array
    {
        $lines = [];
        foreach ($links as $link) {
            $peer = $link->{$relation} ?? null;
            if (! $peer) {
                continue;
            }
            $name = trim((string) ($peer->opis_radova ?? ''));
            if ($name === '') {
                $name = trim((string) ($peer->sifra ?? ''));
            }
            $msp = (int) ($peer->msp_id ?? 0);
            $lines[] = DinamikaDependencyParser::displayLabel(
                $msp > 0 ? $msp : (int) $peer->id,
                (string) $link->type,
                (int) $link->lag_days,
                $name
            );
        }

        return $lines;
    }

    public function planNabavke()
    {
        return $this->hasMany(PlanNabavka::class, 'dinamika_izvodjenja_id');
    }

        public function grupaRadova()
    {
        return $this->belongsTo(GrupaRadova::class);
    }

    public function vrstaRadova()
    {
        return $this->belongsTo(VrstaRadova::class);
    }

    public function pozicijaRadova()
    {
        return $this->belongsTo(PozicijaRadova::class);
    }

    public function podpozicijaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\PodpozicijaRadova::class);
    }

    public function nadleznaDinamika()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'nadlezni_dinamika_id');
    }

    public function podredjene()
    {
        return $this->hasMany(DinamikaIzvodjenja::class, 'nadlezni_dinamika_id');
    }

    public function potvrdioUser()
    {
        return $this->belongsTo(User::class, 'potvrdio_user_id');
    }

    public function stavkaChanges()
    {
        return $this->hasMany(DinamikaStavkaChange::class, 'dinamika_izvodjenja_id')->orderByDesc('created_at');
    }

    /**
     * ID-jevi prethodnih stavki u lancu kopiranja verzija (copied_from_id).
     *
     * @return list<int>
     */
    public function copiedFromAncestorIds(): array
    {
        $ids = [];
        $seen = [$this->id];
        $copiedFromId = (int) ($this->copied_from_id ?? 0);

        while ($copiedFromId > 0 && !in_array($copiedFromId, $seen, true)) {
            $ids[] = $copiedFromId;
            $seen[] = $copiedFromId;
            $copiedFromId = (int) (static::query()->whereKey($copiedFromId)->value('copied_from_id') ?: 0);
        }

        return $ids;
    }

    public function isDraft()
    {
        return $this->status_verzije === 'draft';
    }

    public function isConfirmed()
    {
        return $this->status_verzije === 'confirmed';
    }

    /**
     * Verzije dinamike za formu generisanja plana nabavke.
     *
     * @return array{
     *     versions: list<array{verzija_br: int, status_verzije: string}>,
     *     poslednja_potvrdjena: int|null
     * }
     */
    public static function planNabavkaGenerateContext(int $projectId): array
    {
        $versionNumbers = static::query()
            ->where('project_id', $projectId)
            ->distinct()
            ->orderByDesc('verzija_br')
            ->pluck('verzija_br');

        $versions = [];
        foreach ($versionNumbers as $verzijaBr) {
            $status = static::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $verzijaBr)
                ->orderByDesc('id')
                ->value('status_verzije');

            $versions[] = [
                'verzija_br' => (int) $verzijaBr,
                'status_verzije' => (string) ($status ?? 'draft'),
            ];
        }

        $poslednjaPotvrdjena = static::query()
            ->where('project_id', $projectId)
            ->where('status_verzije', 'confirmed')
            ->max('verzija_br');

        return [
            'versions' => $versions,
            'poslednja_potvrdjena' => $poslednjaPotvrdjena ? (int) $poslednjaPotvrdjena : null,
        ];
    }

    public function setPlaniranaVrednostRadovaAttribute($value)
    {
        $this->attributes['planirana_vrednost_radova'] = $this->parseLocalizedNumber($value);
    }

    public function setKolicinaAttribute($value)
    {
        $this->attributes['kolicina'] = $this->parseLocalizedNumber($value);
    }

    public function setVrednostRadovaIzlaznaPonudaAttribute($value)
    {
        $this->attributes['vrednost_radova_izlazna_ponuda'] = $this->parseLocalizedNumber($value);
    }
    
}
