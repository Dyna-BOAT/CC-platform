<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tender extends Model
{
    /** Lista dozvoljenih sektora na tenderu i za dodelu korisniku (RSP TP). */
    public const SEKTORI = [
        'Tehnicka priprema',
        'Opremanje',
        'Izvođenje',
        'MEP',
        'Projektovanje',
        'Nabavka',
        'Opšti i pravni',
    ];

    protected $fillable = [
        'created_by',
        'name',
        'status',
        'zavodni_broj',
        'investitor',
        'projektant',
        'drzava',
        'grad',
        'adresa',
        'nacin_tenderisanja',
        'nacin_obracuna',
        'napomena',
        'verzija',
        'ten_dok_folder_ID',
        'google_client_id',
        'google_client_secret',
        'google_refresh_token',
        'google_folder_id',
        'vrsta_projekta',
        'prioritet_tendera',
        'tip_objekta',
        'sektor',
        'sektori',
        'rok_za_predaju',
        'tep0_osnovni_parametri',
        'tep0_ocekivani_prihod',
        'tep0_ocekivani_trosak',
        'tep0_planirani_pokazatelji',
        'tep0_opsti_trosak_gradilista',
        'tep0_marza_percent',
        'tep0_updated_by',
        'tep0_updated_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (Tender $tender) {
            $list = \App\Support\TenderSektori::sanitizeList(
                is_array($tender->sektori) ? $tender->sektori : []
            );
            if ($list === [] && ! empty($tender->sektor)) {
                $list = \App\Support\TenderSektori::sanitizeList([$tender->sektor]);
            }
            if ($list !== []) {
                $tender->sektori = $list;
                $tender->sektor = $list[0];
            }
        });
    }

    protected $casts = [
        'sektori' => 'array',
        'rok_za_predaju' => 'datetime',
        'tep0_marza_percent' => 'float',
        'tep0_updated_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function project()
    {
        return $this->hasOne(Project::class);
    }

    /** @deprecated use project() */
    public function projects()
    {
        return $this->project();
    }
    public function ponuda()
    {
        return $this->hasMany(TenderPonuda::class)->orderBy('verzija_br', 'desc');
    }
    public function folders()
    {
        return $this->hasMany(TenderFolder::class);
    }
    public function documents()
    {
        return $this->hasMany(TenderDocument::class);
    }

    public function dokumentacijaAnalize()
    {
        return $this->hasMany(TenderDokumentacijaAnaliza::class)->latest('id');
    }

    public function dokumentComments()
    {
        return $this->hasMany(TenderDokumentComment::class)->latest('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tep0UpdatedBy()
    {
        return $this->belongsTo(User::class, 'tep0_updated_by');
    }

    public function teamMembers()
    {
        return $this->hasMany(CommunicationPlan::class);
    }

    /**
     * @return list<string>
     */
    public function sektoriList(): array
    {
        return \App\Support\TenderSektori::listForTender($this);
    }

    public function sektoriLabel(): string
    {
        $list = $this->sektoriList();

        return $list !== [] ? implode(', ', $list) : '—';
    }
}
