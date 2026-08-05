<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UgovorInvestitor extends Model
{
    use HasFactory;

    protected $table = 'ugovor_investitors';

    protected $fillable = [
        'project_id',
        'created_by',
        'tender_id',
        'poslovni_partner_id',
        'grupa_radova',
        'vrsta_radova',
        'pocetak_radova',
        'vrednost_ugovora',
        'predmet_ugovora',
        'uslovi_placanja',
        'obaveza_izvodjaca',
        'obaveza_investitora',
        'garantni_rok',
        'primopredaja',
        'raskid_ugovora',
        'resavanje_sporova',
        'izmene_dopune',
        'prelazne_odredbe',
        'zavrsne_odredbe',
        'pocetak',
        'kraj',
        'valuta',
        'valuta_placanja',
        'avans',
        'depozit',
        'dana_od_datuma_prometa',
        'ugovor_dokument_google_file_id',
        'bznr',
        'otpad',
        'bankarska_garancija',
        'menica',
        'garancija_avans',
        'garancija_dobro_izvrsenje_posla',
        'garancija_garantni_rok',
        'garancija_depozit',
        'retencija_dobro_izvrsenje_procenat',
        'garancija_procenat',
        'primopredaja_datum',
    ];
    protected $casts = [
        'pocetak' => 'datetime',
        'kraj' => 'datetime',
        'primopredaja_datum' => 'date',
        'retencija_dobro_izvrsenje_procenat' => 'decimal:2',
        'garancija_procenat' => 'decimal:2',
        'bznr' => 'boolean',
        'otpad' => 'boolean',
        'bankarska_garancija' => 'boolean',
        'menica' => 'boolean',
        'garancija_avans' => 'boolean',
        'garancija_dobro_izvrsenje_posla' => 'boolean',
        'garancija_garantni_rok' => 'boolean',
        'garancija_depozit' => 'boolean',
    ];
    // RELACIJE

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class);
    }
    // public function grupeRadova()
    // {
    //     return $this->hasMany(GrupaRadova::class, 'ugovor_investitor_id');
    // }
    public function grupeRadova()
    {
        return $this->belongsToMany(
            GrupaRadova::class,
            'ugovor_investitor_grupa_radova',
            'ugovor_investitor_id',
            'grupa_radova_id'
        )
            ->withPivot(['vrsta_radova_id', 'napomena']) // tvoja pivot kolona
            ->withTimestamps();
    }

    public function anexi()
    {
        return $this->hasMany(AnexUgovorInvestitor::class, 'ugovor_investitor_id');
    }

    public function rekapitulacijaStavke()
    {
        return $this->hasMany(UgovorInvestitorRekapitulacijaStavka::class, 'ugovor_investitor_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** ISO kod valute ugovora (RSD/EUR/USD). */
    public function valutaKod(): string
    {
        return $this->valutaKodDetalji()['code'];
    }

    /**
     * @return array{code: string, izvor: string}
     */
    public function valutaKodDetalji(): array
    {
        if ($code = self::normalizeValutaKod($this->valuta)) {
            return ['code' => $code, 'izvor' => 'ugovor'];
        }

        if ($code = self::normalizeValutaKod($this->valuta_placanja)) {
            return ['code' => $code, 'izvor' => 'valuta_placanja'];
        }

        $tenderId = $this->tender_id;
        if (! $tenderId && $this->project_id) {
            $tenderId = $this->relationLoaded('project')
                ? $this->project?->tender_id
                : Project::query()->whereKey($this->project_id)->value('tender_id');
        }

        if ($tenderId) {
            $ponudaValuta = TenderPonuda::query()
                ->where('tender_id', $tenderId)
                ->where('prihvacena', 'da')
                ->orderByDesc('id')
                ->value('valuta');
            if ($code = self::normalizeValutaKod($ponudaValuta)) {
                return ['code' => $code, 'izvor' => 'tender_ponuda'];
            }
        }

        if ($this->project_id) {
            $listaValuta = ListaPonuda::query()
                ->where('project_id', $this->project_id)
                ->where('finalna', 'yes')
                ->orderByDesc('id')
                ->value('valuta_placanja');
            if ($code = self::normalizeValutaKod($listaValuta)) {
                return ['code' => $code, 'izvor' => 'lista_ponuda'];
            }
        }

        return ['code' => 'RSD', 'izvor' => 'podrazumevano'];
    }

    public static function normalizeValutaKod(mixed $raw): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        $upper = strtoupper($value);
        $aliases = [
            '€' => 'EUR',
            'EURO' => 'EUR',
            'EVRO' => 'EUR',
            'EUR' => 'EUR',
            '$' => 'USD',
            'USD' => 'USD',
            'DIN' => 'RSD',
            'DINAR' => 'RSD',
            'RSD' => 'RSD',
        ];

        if (isset($aliases[$upper])) {
            return $aliases[$upper];
        }

        if (preg_match('/\b(EUR|USD|RSD)\b/i', $value, $match)) {
            return strtoupper($match[1]);
        }

        return in_array($upper, ['RSD', 'EUR', 'USD'], true) ? $upper : null;
    }

    public function aktivnaGarancijaTip(): ?string
    {
        if ((bool) $this->garancija_avans) {
            return 'garancija_avans';
        }
        if ((bool) $this->garancija_dobro_izvrsenje_posla) {
            return 'garancija_dobro_izvrsenje_posla';
        }
        if ((bool) $this->garancija_garantni_rok) {
            return 'garancija_garantni_rok';
        }
        if ((bool) $this->garancija_depozit) {
            return 'garancija_depozit';
        }

        return null;
    }

    public function aktivniInstrumentGarancije(): ?string
    {
        if ((bool) $this->bankarska_garancija) {
            return 'bankarska_garancija';
        }
        if ((bool) $this->menica) {
            return 'menica';
        }

        return null;
    }

    public function garancijaProcenat(): float
    {
        $p = (float) ($this->garancija_procenat ?? 0);
        if ($p > 0) {
            return max(0.0, min(100.0, $p));
        }

        if ((bool) $this->garancija_dobro_izvrsenje_posla && $this->retencija_dobro_izvrsenje_procenat !== null) {
            return max(0.0, min(100.0, (float) $this->retencija_dobro_izvrsenje_procenat));
        }
        if ((bool) $this->garancija_depozit && $this->depozit !== null) {
            return max(0.0, min(100.0, (float) $this->depozit));
        }

        return 0.0;
    }

    /** Podrazumevani datum prometa (obično = datum izdavanja). */
    public function podrazumevaniDatumPrometa(?string $datumIzdavanja, ?string $datumSituacije = null): ?string
    {
        $base = $datumSituacije ?: $datumIzdavanja;
        if (! $base) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($base)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Datum valute plaćanja = datum prometa + rok iz ugovora (za datum prometa). */
    public function datumValuteOdPrometa(?string $datumPrometa): ?string
    {
        if ($datumPrometa === null || $datumPrometa === '' || $this->dana_od_datuma_prometa === null) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($datumPrometa)
                ->addDays((int) $this->dana_od_datuma_prometa)
                ->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    // Kasnije garantni rok kao posebnu tabelu
    // public function garantniRokovi()
    // {
    //     return $this->hasMany(GarantniRok::class);
    // }
}
