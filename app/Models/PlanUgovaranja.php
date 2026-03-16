<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;

class PlanUgovaranja extends Model
{
    use \App\Traits\ParsesLocalizedNumbers, SoftDeletes;
    public $fillable = [
        'project_id',
        'user_id',
        'parent_id',

        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id',
        'opis',

        'status',
        'kooperant',
        'poslovni_partner_id',
        'predlog_ugovaranja',

        'vrsta_obracuna',
        'ponuda_poslata',
        'ponuda_odbijena',
        'razlog_odbijanja_ponude',
        'evoluacija_ponude',
        'finalno_prihvatanje_ponude',

        'potpisivanje_ugovora',
        'pocetak_ir',
        'kraj_ir',
        'krajnji_datum_odobrenje_podizvodjaca',

        'vrednost_radova',
        'dinamika_placanja',
        'napomene',
        'odobreni_kooperanti',

        // (document presence flags are stored on UgovorPodizvodjac as `bznr` and `otpad`)

        'sifra',
        'sifra_ugovaranja',

        'verzija_dinamike_br',
        'vrsta_angazovanja',

        // Veze na odobrenu ponudu/dokument
        'odobrena_document_id',
        'odobrena_lista_ponuda_id',
    ];

    protected $casts = [
        'vrednost_radova' => 'decimal:2',
        'odobrena_lista_ponuda_id' => 'integer',
        // document presence is kept on UgovorPodizvodjac; no casts here
    ];

    // public function dinamika()
    // {
    //     return $this->hasOne(DinamikaIzvodjenja::class, 'verzija_br', 'verzija_dinamike_br')
    //         ->where('project_id', $this->project_id ?? 0);
    // }
    public function dinamike()
    {
        return $this->hasMany(DinamikaIzvodjenja::class, 'plan_ugovaranja_id');
    }
    public function parent()
    {
        return $this->belongsTo(PlanUgovaranja::class, 'parent_id');
    }
    public function children()
    {
        return $this->hasMany(PlanUgovaranja::class, 'parent_id');
    }
    public function odobrenaPonuda()
    {
        return $this->belongsTo(PonudaDokument::class, 'odobrena_document_id');
    }
    public function grupaRadova()
    {
        return $this->belongsTo(GrupaRadova::class, 'grupa_radova_id');
    }
    public function vrstaRadova()
    {
        return $this->belongsTo(VrstaRadova::class, 'vrsta_radova_id');
    }
    public function pozicijaRadova()
    {
        return $this->belongsTo(PozicijaRadova::class, 'pozicija_radova_id');
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function popuniAktivnosti()
    {
        $planId = $this->id;

        $stavke = DinamikaIzvodjenja::where('plan_ugovaranja_id', $planId)
            ->get();

        if ($stavke->isEmpty()) return;

        $latestPerPozicija = $stavke
            ->groupBy('pozicija_radova_id')
            ->map(fn($items) => $items->sortByDesc('verzija_br')->first());

        $first = $latestPerPozicija->first();

        $this->grupa_radova_id = $first->grupa_radova_id;
        $this->vrsta_radova_id = $first->vrsta_radova_id;
        $this->pozicija_radova_id = $first->pozicija_radova_id;

        $this->pocetak_ir = $latestPerPozicija->min(fn($d) => $d->pocetak_ir);
        $this->kraj_ir = $latestPerPozicija->max(fn($d) => $d->kraj_ir);

        $this->vrednost_radova = $latestPerPozicija->sum(fn($d) => $d->vrednost_radova ?? 0);
        $this->verzija_dinamike_br = $latestPerPozicija->max(fn($d) => $d->verzija_br);

        $this->save();
    }

    public function setVrednostRadovaAttribute($value)
    {
        $this->attributes['vrednost_radova'] = $this->parseLocalizedNumber($value);
    }


    public function approvedPonudaDokument()
    {
        return PonudaDokument::where('approved', true)
            ->whereHas('ponuda', function ($q) {

                $q->where('grupa_radova_id', $this->grupa_radova_id);

                if ($this->vrsta_radova_id) {
                    $q->whereHas('vrstaRadova', function ($q2) {
                        $q2->where('vrsta_radova_id', $this->vrsta_radova_id);
                    });
                }

                if ($this->pozicija_radova_id) {
                    $q->whereHas('pozicijaRadova', function ($q3) {
                        $q3->where('pozicija_radova_id', $this->pozicija_radova_id);
                    });
                }
            })
            ->latest()
            ->first();
    }
    public function ugovoriPodizvodjaca()
    {
        return $this->hasMany(UgovorPodizvodjac::class, 'plan_ugovaranja_id');
    }
    public function poslednjiUgovorPodizvodjac()
    {
        return $this->hasOne(UgovorPodizvodjac::class, 'plan_ugovaranja_id')->latest('created_at');
    }
    public function files()
    {
        return $this->hasMany(PlanUgovaranjaFile::class, 'plan_ugovaranja_id');
    }

    public function odobrenaPonudaFile()
    {
        return $this->files()->where('type', 'odobrena_ponuda')->latest();
    }

    public function analizaFile()
    {
        return $this->files()->where('type', 'analiza')->latest();
    }

    public function history()
    {
        return $this->hasMany(DinamikaIzvodjenjaHistory::class, 'plan_ugovaranja_id')->orderBy('created_at', 'desc');
    }

    /**
     * Create a PlanUgovaranja only when `sifra_ugovaranja` is present.
     * Returns the created model or null when creation was skipped.
     */
    public static function createIfHasSifra(array $data): ?self
    {
        $sifra = isset($data['sifra_ugovaranja']) ? trim((string)$data['sifra_ugovaranja']) : '';
        if ($sifra === '') {
            Log::info('PlanUgovaranja::createIfHasSifra skipped - missing sifra_ugovaranja', [
                'data_preview' => array_slice($data, 0, 10)
            ]);
            return null;
        }

        $model = self::create($data);
        if ($model) {
            Log::info('PlanUgovaranja created via createIfHasSifra', [
                'id' => $model->id,
                'project_id' => $model->project_id,
                'sifra_ugovaranja' => $model->sifra_ugovaranja,
            ]);
        }
        return $model;
    }

    protected static function booted()
    {
        parent::booted();

        static::creating(function ($model) {
            $sifra = isset($model->sifra_ugovaranja) ? trim((string)$model->sifra_ugovaranja) : '';
            if ($sifra === '') {
                Log::warning('Prevented PlanUgovaranja creation without sifra_ugovaranja', [
                    'project_id' => $model->project_id ?? null,
                    'attributes' => array_slice($model->getAttributes(), 0, 10),
                ]);
                return false; // cancel create
            }
            return true;
        });
    }
}
