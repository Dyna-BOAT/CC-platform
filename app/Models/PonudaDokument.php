<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PonudaDokument extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'lista_ponuda_id',
        'google_file_id',
        'filename',
        'poslovni_partner_name',
        'poslovni_partner_id',
        'path',
        'tender_id',
        'uracunato_u_izlaznu_ponudu',
        'saglasnost_google_file_id',
        'saglasnost_filename',
        'revizija_google_file_id',
        'revizija_filename',
        'odbijena_google_file_id',
        'odbijena_filename',
        'approved',
        'odobrio_user_id',
        'odobrio_ime',
        'odobreno_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'approved' => 'boolean',
        'uracunato_u_izlaznu_ponudu' => 'boolean',
        'odobreno_at' => 'datetime',
    ];

    public const STATUS_NEODOBRENE = 'neodobrene';
    public const STATUS_ODOBRENE = 'odobrene';
    public const STATUS_REVIDOVANJE = 'revidovanje';
    public const STATUS_ODUSTALI = 'odustali';

    /**
     * @return array<string, string>
     */
    public static function saglasnostStatusOptions(): array
    {
        return [
            self::STATUS_NEODOBRENE => 'Neodobrene',
            self::STATUS_ODOBRENE => 'Odobrene',
            self::STATUS_REVIDOVANJE => 'Revidovanje',
            self::STATUS_ODUSTALI => 'Odustali',
        ];
    }

    /**
     * @param  Builder<PonudaDokument>  $query
     * @return Builder<PonudaDokument>
     */
    public function scopeWhereSaglasnostStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            self::STATUS_ODOBRENE => $query->where('approved', true),
            self::STATUS_NEODOBRENE => $query->where(function (Builder $q) {
                $q->where('approved', false)->orWhereNull('approved');
            }),
            self::STATUS_REVIDOVANJE => $query->whereHas('ponuda', function (Builder $q) {
                $q->where('revidovanje', true);
            }),
            self::STATUS_ODUSTALI => $query->whereHas('ponuda', function (Builder $q) {
                $q->where('odustali', true);
            }),
            default => $query,
        };
    }

    // Veza ka ponudi podugovaranja
    public function ponuda()
    {
        return $this->belongsTo(ListaPonuda::class, 'lista_ponuda_id');
    }

    public function odobrioUser()
    {
        return $this->belongsTo(User::class, 'odobrio_user_id');
    }

    public function odobrioLabel(): ?string
    {
        $name = trim((string) ($this->odobrioUser?->name ?: $this->odobrio_ime));

        return $name !== '' ? $name : null;
    }

    public function odobrioChoiceKey(): string
    {
        if (! empty($this->odobrio_user_id)) {
            return (string) $this->odobrio_user_id;
        }

        $ime = trim((string) $this->odobrio_ime);

        return $ime !== '' ? \App\Support\PonudaOdobravanjeAccess::NAME_CHOICE_PREFIX.$ime : '';
    }

    /**
     * Bedž „Odobrena”: bg-darkblue (#184ea3) i bela slova.
     */
    public function odobrenaBadgeClass(): string
    {
        return $this->approved ? 'bg-darkblue' : 'bg-secondary';
    }

    public function pregledi()
    {
        return $this->hasMany(PonudaDokumentPregled::class, 'ponuda_dokument_id')
            ->orderByDesc('updated_at');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tenderPonuda()
    {
        return $this->belongsTo(TenderPonuda::class, 'tender_ponuda_id');
    }

    // Veza ka tenderu
    public function tender()
    {
        return $this->belongsTo(Tender::class, 'tender_id');
    }

    // Veza ka poslovnom partneru
    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }
    public function odobrenaPonuda()
    {
        return $this->belongsTo(PonudaDokument::class, 'odobrena_ponuda_id');
    }

    public function siblings()
    {
        return $this->hasMany(self::class, 'lista_ponuda_id', 'lista_ponuda_id');
    }

    public function hasSaglasnost(): bool
    {
        return filled($this->saglasnost_google_file_id);
    }

    public function hasRevizija(): bool
    {
        return filled($this->revizija_google_file_id);
    }

    public function hasOdbijena(): bool
    {
        return filled($this->odbijena_google_file_id);
    }

    public function userCanDelete(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->ponuda?->userCanManageDocuments($user)) {
            return true;
        }

        return (int) ($this->user_id ?? 0) === (int) $user->id;
    }

    public function storedFileOpenUrl(?string $fileId, string $izvor = 'original'): ?string
    {
        if (! filled($fileId)) {
            return null;
        }

        if (str_starts_with((string) $fileId, 'local:')) {
            $query = $izvor !== 'original' ? '?izvor='.$izvor : '';

            return url('/analiza-ponuda/anotacija/'.$this->id.'/preview'.$query);
        }

        return 'https://drive.google.com/file/d/'.$fileId.'/view?usp=sharing';
    }

    public function saglasnostOpenUrl(): ?string
    {
        if (! $this->hasSaglasnost()) {
            return null;
        }

        return $this->storedFileOpenUrl($this->saglasnost_google_file_id, 'saglasnost');
    }

    public function saglasnostPreviewUrl(): ?string
    {
        if (! $this->hasSaglasnost()) {
            return null;
        }

        return url('/analiza-ponuda/anotacija/'.$this->id.'/preview?izvor=saglasnost');
    }

    public function saglasnostEditUrl(): ?string
    {
        if (! $this->hasSaglasnost()) {
            return null;
        }

        return $this->saglasnostOpenUrl();
    }
    // Many-to-Many veza ka grupama radova
    // public function grupeRadova()
    // {
    //     return $this->belongsToMany(
    //         GrupaRadova::class,
    //         'ponuda_dokument_grupa_radova', // ime pivot tabele
    //         'ponuda_dokument_id',           // foreign key za ovaj model u pivot tabeli
    //         'grupa_radova_id'               // foreign key za GrupaRadova u pivot tabeli
    //     )->withTimestamps();
    // }
}
