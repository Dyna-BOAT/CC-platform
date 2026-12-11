<?php

namespace App\Models;

use App\Support\PoslovniPartnerTaxonomy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class PoslovniPartner extends Model
{
    public const TIP_INVESTITOR = 'investitor';

    public const TIP_PODIZVODJAC = 'podizvodjac';

    public const TIP_DOBAVLJAC = 'dobavljac';

    public const TIP_PROJEKTANT = 'projektant';

  /** Ne prikazuje se u listama / autocomplete pretragama. */
    public const TIP_OSTALO = 'ostalo';

    /**
     * Hrvatski partner u polju pib čuva OIB. Ostale države ostaju na PIB-u.
     */
    public static function drzavaKey(?string $drzava): string
    {
        $value = mb_strtolower(trim((string) $drzava));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = preg_replace('/^(republika|republic of)\s+/u', '', $value) ?? $value;

        return trim($value);
    }

    public static function poreznaOznaka(?string $drzava): string
    {
        return in_array(self::drzavaKey($drzava), ['hrvatska', 'croatia', 'hr'], true) ? 'OIB' : 'PIB';
    }

    /**
     * Isti broj u drugoj državi je drugi partner (PIB i OIB se ne mešaju).
     */
    public static function findByPorezniBroj(string $pib, ?string $drzava): ?self
    {
        $pib = trim($pib);
        if ($pib === '') {
            return null;
        }

        $key = self::drzavaKey($drzava);

        return self::query()->where('pib', $pib)->get()->first(
            fn (self $partner): bool => self::drzavaKey($partner->drzava) === $key
        );
    }

    protected $table = 'poslovni_partners';

    protected $fillable = [
        'naziv',
        'email',
        'email_upiti_sent_count',
        'email_upiti_last_sent_at',
        'website',
        'pib',
        'identifikacioni_broj',
        'mesto',
        'drzava',
        'tip',
        'tip_partnera',
        'delatnost',
        'user_id',
        'primarna_delatnost',
        'partner_status',
        'partner_status_komentar',
        'prihod_2025',
        'broj_zaposlenih',
        'kadrovski_potencijal_id',
        'kadrovski_potencijal',
        'inostranstvo_opcija_id',
        'inostranstvo',
        'fleksibilnost_placanja_opcija_id',
        'fleksibilnost_placanja',
        'subcategory_id',
        'broj_dana_placanja',
        'datum_placanja',
    ];

    protected $casts = [
        'email_upiti_last_sent_at' => 'datetime',
        'tip_partnera' => 'array',
        'delatnost' => 'array',
        'prihod_2025' => 'decimal:2',
        'broj_zaposlenih' => 'integer',
    ];

    public function ugovoriInvestitora()
    {
        return $this->hasMany(UgovorInvestitor::class);
    }

    /** Prikazan kao nominovani / ugovoreni kooperant u planu nabavke */
    public function planNabavke()
    {
        return $this->hasMany(PlanNabavka::class, 'poslovni_partner_id');
    }
    // public function planUgovaranja()
    // {
    //     return $this->hasMany(PlanUgovaranja::class, 'poslovni_partner_id');
    // }

    public function isInvestitor(): bool
    {
        return $this->ugovoriInvestitora()->exists();
    }

    public function isKooperant(): bool
    {
        return $this->planNabavke()->exists()
            || $this->planUgovaranja()->exists();
    }
    public function planUgovaranja()
    {
        return $this->hasMany(PlanUgovaranja::class, 'kooperant');
    }
    public function ugovoriKooperant()
    {
        return $this->hasMany(UgovorPodizvodjac::class, 'poslovni_partner_id', 'id')
            ->with('planUgovaranja'); // eager load plana ugovaranja
    }
    public function ponudeKooperant()
    {
        return $this->hasManyThrough(
            \App\Models\PonudaDokument::class, // finalni model
            \App\Models\PlanUgovaranja::class, // posredni model
            'kooperant',   // foreign key u plan_ugovaranja koji pokazuje na poslovnog partnera
            'lista_ponuda_id', // foreign key u PonudaDokument koji pokazuje na ListaPonuda (može trebati prilagoditi)
            'id',          // local key u PoslovniPartner
            'id'           // local key u PlanUgovaranja
        );
    }

    // Broj ukupnih i odobrenih ponuda
    public function ponudeStatistika()
    {
        $ponude = $this->ponudeKooperant()->get();

        return [
            'total' => $ponude->count(),
            'approved' => $ponude->where('approved', true)->count(),
            'odobrene_vrednost' => $ponude->where('approved', true)->sum('vrednost'), // polje vrednost
        ];
    }

    // Period ugovorenih radova
    public function ugovoreniPeriod()
    {
        $planovi = $this->planUgovaranja()->get();
        return [
            'start' => $planovi->min('pocetak_ir'),
            'end' => $planovi->max('kraj_ir'),
        ];
    }
    public function kontakti()
    {
        return $this->hasMany(KontaktOsoba::class, 'partner_id');
    }

    public function emailUpitStats()
    {
        return $this->hasMany(PartnerEmailUpitStat::class, 'poslovni_partner_id');
    }

    public function ratings()
    {
        return $this->hasMany(PartnerRating::class, 'partner_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function kategorijeRadova()
    {
        return $this->hasMany(PartnerKategorijeRadova::class, 'partner_id');
    }

    public function subcategory()
    {
        return $this->belongsTo(PoslovniPartnerSubcategory::class);
    }

    public function kadrovskiPotencijal()
    {
        return $this->belongsTo(KadrovskiPotencijal::class, 'kadrovski_potencijal_id');
    }

    public function inostranstvoOpcija()
    {
        return $this->belongsTo(InostranstvoOpcija::class, 'inostranstvo_opcija_id');
    }

    public function fleksibilnostPlacanjaOpcija()
    {
        return $this->belongsTo(FleksibilnostPlacanjaOpcija::class, 'fleksibilnost_placanja_opcija_id');
    }

    /**
     * Pretraga po nazivu, PIB-u, mestu, državi, delatnosti i kategorijama radova.
     * Tip „Ostalo“ se ne prikazuje, osim kada se traži po PIB-u.
     */
    public function scopeSearchTerm($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query->visibleInLists();
        }

        $pibTerm = preg_replace('/\s+/', '', $term) ?? $term;

        return $query->where(function ($q) use ($term, $pibTerm) {
            $q->where(function ($visible) use ($term) {
                $visible->visibleInLists()
                    ->where(function ($search) use ($term) {
                        $search->where('naziv', 'like', '%'.$term.'%')
                            ->orWhere('pib', 'like', '%'.$term.'%')
                            ->orWhere('mesto', 'like', '%'.$term.'%')
                            ->orWhere('drzava', 'like', '%'.$term.'%')
                            ->orWhere('primarna_delatnost', 'like', '%'.$term.'%')
                            ->orWhereHas('kategorijeRadova.grupaRadova', function ($kategorija) use ($term) {
                                $kategorija->where('naziv', 'like', '%'.$term.'%')
                                    ->orWhere('sifra', 'like', '%'.$term.'%');
                            })
                            ->orWhereHas('kategorijeRadova.vrstaRadova', function ($kategorija) use ($term) {
                                $kategorija->where('naziv', 'like', '%'.$term.'%')
                                    ->orWhere('sifra', 'like', '%'.$term.'%');
                            })
                            ->orWhereHas('kategorijeRadova.pozicijaRadova', function ($kategorija) use ($term) {
                                $kategorija->where('naziv', 'like', '%'.$term.'%')
                                    ->orWhere('sifra', 'like', '%'.$term.'%');
                            })
                            ->orWhereHas('kategorijeRadova.podpozicijaRadova', function ($kategorija) use ($term) {
                                $kategorija->where('naziv', 'like', '%'.$term.'%')
                                    ->orWhere('sifra', 'like', '%'.$term.'%');
                            });

                        $delatnostKeys = PoslovniPartnerTaxonomy::delatnostKeysMatchingTerm($term);
                        foreach ($delatnostKeys as $delatnostKey) {
                            $search->orWhereJsonContains('delatnost', $delatnostKey);
                        }
                    });
            });

            $q->orWhere(function ($hidden) use ($term, $pibTerm) {
                $hidden->where(function ($type) {
                    if (Schema::hasColumn('poslovni_partners', 'tip')) {
                        $type->where('tip', self::TIP_OSTALO);
                    } elseif (Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
                        $type->whereJsonContains('tip_partnera', self::TIP_OSTALO);
                    } else {
                        $type->whereRaw('1 = 0');
                    }
                })
                    ->where(function ($pibQ) use ($term, $pibTerm) {
                        $pibQ->where('pib', 'like', '%'.$term.'%');
                        if ($pibTerm !== $term) {
                            $pibQ->orWhere('pib', 'like', '%'.$pibTerm.'%');
                        }
                    });
            });
        });
    }

    /**
     * Autocomplete: prazan upit ne vraća ništa; inače ista pravila kao searchTerm.
     */
    public function scopeSearchTermAutocomplete($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query->whereRaw('0 = 1');
        }

        return $query->searchTerm($term);
    }

    /** @return array<string, string> */
    public static function tipOptions(): array
    {
        return [
            self::TIP_INVESTITOR => 'Investitor',
            self::TIP_PODIZVODJAC => 'Podizvođač',
            self::TIP_DOBAVLJAC => 'Dobavljač',
            self::TIP_PROJEKTANT => 'Projektant',
            self::TIP_OSTALO => 'Ostalo',
        ];
    }

    public static function tipLabel(?string $tip): string
    {
        if ($tip === null || $tip === '') {
            return '—';
        }

        return self::tipOptions()[$tip] ?? ucfirst($tip);
    }

    /** @return array<string, string> */
    public static function tipPartneraOptions(): array
    {
        return PoslovniPartnerTaxonomy::tipPartneraOptions();
    }

    /** @return array<string, string> */
    public static function delatnostOptions(): array
    {
        return PoslovniPartnerTaxonomy::delatnostOptions();
    }

    public static function tipPartneraLabel(?string $tipPartnera): string
    {
        return PoslovniPartnerTaxonomy::tipPartneraLabel($tipPartnera);
    }

    /**
     * @param  array<int, string>|string|null  $tipPartnera
     */
    public static function tipPartneraLabels(array|string|null $tipPartnera): string
    {
        return PoslovniPartnerTaxonomy::tipPartneraLabels($tipPartnera);
    }

    public static function delatnostLabel(?string $delatnost): string
    {
        return PoslovniPartnerTaxonomy::delatnostLabel($delatnost);
    }

    /**
     * @param  array<int, string>|string|null  $delatnost
     */
    public static function delatnostLabels(array|string|null $delatnost): string
    {
        return PoslovniPartnerTaxonomy::delatnostLabels($delatnost);
    }

    public static function isHiddenFromLists(?string $tip): bool
    {
        return $tip === self::TIP_OSTALO;
    }

    /**
     * Partneri vidljivi u listama i autocomplete pretragama (bez tipa „Ostalo“).
     */
    public function scopeVisibleInLists($query)
    {
        if (! Schema::hasColumn('poslovni_partners', 'tip')) {
            if (! Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
                return $query;
            }

            return $query->where(function ($q) {
                $q->whereNull('tip_partnera')
                    ->orWhereJsonDoesntContain('tip_partnera', self::TIP_OSTALO);
            });
        }

        return $query->where(function ($q) {
            $q->whereNull('tip')
                ->orWhere('tip', '!=', self::TIP_OSTALO);
        });
    }
}
