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
        'pocetak' => 'date',
        'kraj' => 'date',
        'dobro_izvrsenje_posla' => 'boolean',
        'garancija_garantni_rok' => 'boolean',
        'depozit' => 'boolean',
        'garancija_procenat' => 'decimal:2',
    ];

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

    /** Avans kao procenat (0–100) od ugovorene vrednosti — čuva se u `avans_iznos`. */
    public function avansProcenat(): float
    {
        return (float) ($this->avans_iznos ?? 0);
    }

    /**
     * Ima ugovoren avans ako je checkbox uključen ILI je unet procenat (> 0).
     * Procenat je dovoljan signal — ne zahtevamo eksplicitan flag.
     */
    public function imaAvans(): bool
    {
        return (bool) $this->avans || $this->avansProcenat() > 0;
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

    public function izracunatiAvansIznos(): float
    {
        $procenat = $this->avansProcenat();
        if ($procenat <= 0) {
            return 0.0;
        }

        $vrednost = $this->avansOsnovica();
        if ($vrednost <= 0) {
            return 0.0;
        }

        return round($vrednost * $procenat / 100, 2);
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
