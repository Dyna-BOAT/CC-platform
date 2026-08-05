<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UgovorPodizvodjac extends Model
{
    use HasFactory;

    /** Procenat zadržavanja na ime garancije za dobro izvršenje posla. */
    public const ZADRZAVANJE_PROCENAT = 10.0;

    protected $fillable = [
        'plan_ugovaranja_id',
        'created_by',
        'odobrena_ponuda_file_id',
        'poslovni_partner_id',
        'google_file_id',
        'vrednost',
        'valuta',
        'uslovi_placanja',
        'bznr',
        'otpad',
        'bankarska_garancija',
        'menica',
        'avans',
        'avans_iznos',
        'avans_tip',
        'avans_osnova_datuma',
        'datum_potpisivanja',
        'pocetak',
        'kraj',
        'dobro_izvrsenje_posla',
        'garancija_garantni_rok',
        'depozit',
        'garancija_procenat',
        'napomene',

    ];

    protected $casts = [
        'vrednost' => 'decimal:2',
        'bznr' => 'boolean',
        'otpad' => 'boolean',
        'bankarska_garancija' => 'boolean',
        'menica' => 'boolean',
        'avans' => 'boolean',
        'avans_iznos' => 'decimal:2',
        'datum_potpisivanja' => 'date',
        'pocetak' => 'date',
        'kraj' => 'date',
        'dobro_izvrsenje_posla' => 'boolean',
        'garancija_garantni_rok' => 'boolean',
        'depozit' => 'boolean',
        'garancija_procenat' => 'decimal:2',
    ];

    public const AVANS_TIP_PROCENAT = 'procenat';

    public const AVANS_TIP_IZNOS = 'iznos';

    public const AVANS_OSNOVA_POTPISIVANJE = 'potpisivanje_ugovora';

    public const AVANS_OSNOVA_UVODJENJE = 'uvodjenje_u_posao';

    public function planUgovaranja()
    {
        return $this->belongsTo(PlanUgovaranja::class);
    }

    /** Veza 1:1 sa dokumentom odobrene ponude (plan_ugovaranja_files, type=odobrena_ponuda). */
    public function odobrenaPonudaFile()
    {
        return $this->belongsTo(PlanUgovaranjaFile::class, 'odobrena_ponuda_file_id');
    }

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function aneksi()
    {
        return $this->hasMany(AnexUgovorPodizvodjac::class, 'ugovor_podizvodjac_id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Brisanje: autor ugovora ili admin/superadmin.
     * Stari zapisi bez created_by — dozvoljeno ulogovanom korisniku sa pristupom stranici.
     */
    public function canBeDeletedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        $createdBy = (int) ($this->created_by ?? 0);
        if ($createdBy <= 0) {
            return true;
        }

        return $createdBy === (int) $user->id;
    }

    /** Vrednost u `avans_iznos`: procenat (0–100) ili fiksni iznos, zavisno od `avans_tip`. */
    public function avansTip(): string
    {
        $tip = strtolower(trim((string) ($this->avans_tip ?? '')));

        return $tip === self::AVANS_TIP_IZNOS
            ? self::AVANS_TIP_IZNOS
            : self::AVANS_TIP_PROCENAT;
    }

    public function avansJeProcenat(): bool
    {
        return $this->avansTip() === self::AVANS_TIP_PROCENAT;
    }

    /** Avans kao procenat (0–100) — samo kad je tip = procenat. */
    public function avansProcenat(): float
    {
        if (! $this->avansJeProcenat()) {
            return 0.0;
        }

        return (float) ($this->avans_iznos ?? 0);
    }

    /**
     * Ima ugovoren avans ako je checkbox uključen ILI je uneta vrednost (> 0).
     */
    public function imaAvans(): bool
    {
        return (bool) $this->avans || (float) ($this->avans_iznos ?? 0) > 0;
    }

    public function avansOsnovica(): float
    {
        $vrednostUgovora = (float) ($this->vrednost ?? 0);
        if ($vrednostUgovora > 0) {
            return $vrednostUgovora;
        }

        $vrednostOdobrenePonude = (float) ($this->odobrenaPonudaFile?->value ?? 0);
        if ($vrednostOdobrenePonude > 0) {
            return $vrednostOdobrenePonude;
        }

        return 0.0;
    }

    public function avansValuta(): string
    {
        $ugovorValuta = strtoupper(trim((string) ($this->valuta ?? '')));
        if ($ugovorValuta !== '') {
            return $ugovorValuta;
        }

        $odobrenaValuta = strtoupper(trim((string) ($this->odobrenaPonudaFile?->currency ?? '')));
        if ($odobrenaValuta !== '') {
            return $odobrenaValuta;
        }

        return 'RSD';
    }

    /** Osnova za rok plaćanja avansa. */
    public function avansOsnovaDatuma(): string
    {
        $v = strtolower(trim((string) ($this->avans_osnova_datuma ?? '')));

        // Default: datum zaključenja ugovora (potpisivanje) — plan avansa
        if ($v === self::AVANS_OSNOVA_UVODJENJE) {
            return self::AVANS_OSNOVA_UVODJENJE;
        }

        return self::AVANS_OSNOVA_POTPISIVANJE;
    }

    /** Alias: datum zaključenja ugovora (kolona datum_potpisivanja). */
    public function datumZakljucenjaUgovora(): ?\Carbon\CarbonInterface
    {
        return $this->datum_potpisivanja;
    }

    public function izracunatiAvansIznos(): float
    {
        $raw = (float) ($this->avans_iznos ?? 0);
        if ($raw <= 0) {
            return 0.0;
        }

        if ($this->avansTip() === self::AVANS_TIP_IZNOS) {
            return round($raw, 2);
        }

        $vrednost = $this->avansOsnovica();
        if ($vrednost <= 0) {
            return 0.0;
        }

        return round($vrednost * $raw / 100, 2);
    }

    /** Kratak opis za izvoz / prikaz (npr. „Avans 15%“ ili „Avans 50.000 RSD“). */
    public function avansPrikaz(): string
    {
        if (! $this->imaAvans()) {
            return 'Bez avansa';
        }

        $raw = (float) ($this->avans_iznos ?? 0);
        $fmt = $raw > 0
            ? rtrim(rtrim(number_format($raw, 2, '.', ''), '0'), '.')
            : null;

        if ($this->avansTip() === self::AVANS_TIP_IZNOS) {
            return $fmt !== null && $fmt !== ''
                ? ('Avans '.$fmt.' '.$this->avansValuta())
                : 'Avans';
        }

        return $fmt !== null && $fmt !== ''
            ? ('Avans '.$fmt.'%')
            : 'Avans';
    }

    public function garancijaProcenat(): float
    {
        $p = (float) ($this->garancija_procenat ?? 0);
        if ($p > 0) {
            return max(0.0, min(100.0, $p));
        }

        return (bool) $this->dobro_izvrsenje_posla ? self::ZADRZAVANJE_PROCENAT : 0.0;
    }

    public function aktivnaGarancijaTip(): ?string
    {
        if ((bool) $this->dobro_izvrsenje_posla) {
            return 'dobro_izvrsenje_posla';
        }
        if ((bool) $this->garancija_garantni_rok) {
            return 'garancija_garantni_rok';
        }
        if ((bool) $this->depozit) {
            return 'depozit';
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

    public function izracunatiZadrzavanjeIznos(): float
    {
        if (!(bool) $this->dobro_izvrsenje_posla) {
            return 0.0;
        }

        $vrednost = (float) ($this->vrednost ?? 0);
        if ($vrednost <= 0) {
            return 0.0;
        }

        return round($vrednost * $this->garancijaProcenat() / 100, 2);
    }
}
