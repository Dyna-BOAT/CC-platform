<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ListaPonuda extends Model
{
    use HasFactory;
    use \App\Traits\ParsesLocalizedNumbers;

    protected $table = 'lista_ponudas';

    protected $fillable = [
        'tender_id',
        'project_id',
        'user_id',
        'odobrio_user_id',
        'odobrio_ime',
        'finalna',
        'revidovanje',
        'revidovanje_comment',
        'revidovanje_comment_user_id',
        'revidovanje_comment_at',
        'plan_ugovaranja_id',
        'poslovni_partner_id',
        'poslovni_partner_name',
        'naziv_ponudjaca',
        'grupa_radova',
        'grupa_radova_id',
        'razlog_odbijanja',
        'dinamika_placanja',
        'datum_slanja_ponude',
        'datum_ponude',
        'ponuda_odbijena',
        'odustali',
        'odustali_komentar',
        'odustali_user_id',
        'odustali_at',
        'vrednost_radova',
        'valuta_placanja',
        'materijal',
        'radimaterijal',
        'rad',
        'email_status',
        'email_error',
        'email_subject',
        'email_body',
        'odgovor_tekst',
        'prosledjeno_obradi_at',
        'prilagodjena_ponuda',
        'saglasnost_status',
        'investitor_komentar',
        'investitor_odgovorio_at',
        'nabavka_zatrazena_at',
        'poruceno_at',
        'email_recipients',
        'emails_sent_count',
        'email_sent_at',
    ];

    protected $casts = [
        'materijal' => 'boolean',
        'radimaterijal' => 'boolean',
        'rad' => 'boolean',
        'revidovanje' => 'boolean',
        'odustali' => 'boolean',
        'odustali_at' => 'datetime',
        'revidovanje_comment_at' => 'datetime',
        'vrednost_radova' => 'decimal:2',
        'datum_ponude' => 'date',
        'email_sent_at' => 'datetime',
        'prosledjeno_obradi_at' => 'datetime',
        'investitor_odgovorio_at' => 'datetime',
        'nabavka_zatrazena_at' => 'datetime',
        'poruceno_at' => 'datetime',
        'email_recipients' => 'array',
        // ostaje string u starijim redovima; cast date lomi nevalidne vrednosti
    ];

    public const EMAIL_STATUS_POSLATO = 'poslato';
    public const EMAIL_STATUS_NIJE_POSLATO = 'nije_poslato';
    public const EMAIL_STATUS_DELIMICNO = 'delimicno';
    public const EMAIL_STATUS_BEZ_MAILA = 'bez_maila';

    public const TIP_MATERIJAL = 'materijal';
    public const TIP_RAD_I_MATERIJAL = 'radimaterijal';
    public const TIP_RAD = 'rad';

    /**
     * @return array<string, string>
     */
    public static function tipAngazovanjaOptions(): array
    {
        return [
            self::TIP_MATERIJAL => 'Materijal',
            self::TIP_RAD_I_MATERIJAL => 'Rad i materijal',
            self::TIP_RAD => 'Rad',
        ];
    }

    public function tipAngazovanja(): string
    {
        if ($this->radimaterijal) {
            return self::TIP_RAD_I_MATERIJAL;
        }
        if ($this->materijal) {
            return self::TIP_MATERIJAL;
        }

        return self::TIP_RAD;
    }

    public function tipAngazovanjaLabel(): string
    {
        return self::tipAngazovanjaOptions()[$this->tipAngazovanja()] ?? 'Rad';
    }

    /**
     * @param  Builder<ListaPonuda>  $query
     * @return Builder<ListaPonuda>
     */
    public function scopeWhereTipAngazovanja(Builder $query, string $type): Builder
    {
        return match ($type) {
            self::TIP_MATERIJAL => $query
                ->where('materijal', true)
                ->where(function (Builder $q) {
                    $q->where('radimaterijal', false)->orWhereNull('radimaterijal');
                }),
            self::TIP_RAD_I_MATERIJAL => $query->where('radimaterijal', true),
            self::TIP_RAD => $query
                ->where(function (Builder $q) {
                    $q->where('materijal', false)->orWhereNull('materijal');
                })
                ->where(function (Builder $q) {
                    $q->where('radimaterijal', false)->orWhereNull('radimaterijal');
                }),
            default => $query,
        };
    }

    public function odustaliUser()
    {
        return $this->belongsTo(User::class, 'odustali_user_id');
    }

    public function revidovanjeCommentUser()
    {
        return $this->belongsTo(User::class, 'revidovanje_comment_user_id');
    }

    public function activities()
    {
        return $this->hasMany(ListaPonudaActivity::class, 'lista_ponuda_id')->orderByDesc('created_at');
    }

    public function emailStatusLabel(): string
    {
        return match ($this->email_status) {
            self::EMAIL_STATUS_POSLATO => 'Email poslat',
            self::EMAIL_STATUS_NIJE_POSLATO => 'Email nije poslat',
            self::EMAIL_STATUS_DELIMICNO => 'Email delimično poslat',
            self::EMAIL_STATUS_BEZ_MAILA => 'Bez maila (ručno / uvoz)',
            default => 'Nepoznato',
        };
    }

    public function emailStatusBadgeClass(): string
    {
        return match ($this->email_status) {
            self::EMAIL_STATUS_POSLATO => 'bg-success',
            self::EMAIL_STATUS_NIJE_POSLATO => 'bg-danger',
            self::EMAIL_STATUS_DELIMICNO => 'bg-warning text-dark',
            self::EMAIL_STATUS_BEZ_MAILA => 'bg-secondary',
            default => 'bg-light text-dark border',
        };
    }

    /**
     * Prikaz greške u UI — stari redovi imaju generičku „nepoznata greška” iako je uzrok nedostatak email adrese.
     */
    public function displayEmailError(): ?string
    {
        if (! filled($this->email_error)) {
            return null;
        }

        $error = trim((string) $this->email_error);
        $lower = mb_strtolower($error);
        $isLegacyGeneric = str_contains($lower, 'nepoznate greške')
            || str_contains($lower, 'validnih primalaca');

        if (! $isLegacyGeneric) {
            return $error;
        }

        $recipients = $this->emailDeliveryRecipients();
        if ($recipients !== []) {
            $parts = [];
            foreach ($recipients as $row) {
                if (($row['send_status'] ?? '') === 'sent') {
                    continue;
                }
                $label = $row['partner_naziv'];
                $bezAdrese = ($row['send_status_label'] ?? '') === 'Bez email adrese'
                    || (($row['planned_to'] ?? null) === null && ($row['actual_to'] ?? null) === null);
                $parts[] = $bezAdrese
                    ? "{$label} (nema email adrese ili nije označena na formi)"
                    : "{$label} (email nije poslat)";
            }

            if ($parts !== []) {
                return 'Nijedan email nije poslat. Proverite: '
                    .implode('; ', $parts)
                    .'. Dodajte email na kartici partnera i označite ga čekiranjem pri slanju.';
            }
        }

        return 'Nijedan email nije poslat — partner nema email adresu ili nije označena nijedna adresa na formi. Ovo nije Gmail greška.';
    }

    /**
     * Normalizovani prikaz primalaca iz email_recipients (plan + stvarno slanje).
     *
     * @return list<array{
     *     partner_id:int,
     *     partner_naziv:string,
     *     planned_to:?string,
     *     planned_cc:list<string>,
     *     actual_to:?string,
     *     actual_cc:list<string>,
     *     send_status:string,
     *     send_status_label:string,
     *     send_error:?string,
     *     sent_at:?string
     * }>
     */
    public function emailDeliveryRecipients(): array
    {
        $rows = is_array($this->email_recipients) ? $this->email_recipients : [];
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $selected = array_values(array_unique(array_filter(array_map(
                'strval',
                (array) ($row['selected_emails'] ?? $row['emails'] ?? [])
            ))));
            $primary = (string) ($row['primary'] ?? ($selected[0] ?? ''));
            $actualTo = trim((string) ($row['actual_to'] ?? ''));
            $actualCc = is_array($row['actual_cc'] ?? null) ? array_values(array_filter(array_map('strval', $row['actual_cc']))) : [];
            $sendStatus = trim((string) ($row['send_status'] ?? ''));

            $out[] = [
                'partner_id' => (int) ($row['id'] ?? 0),
                'partner_naziv' => (string) ($row['naziv'] ?? 'Partner'),
                'planned_to' => $primary !== '' ? $primary : null,
                'planned_cc' => array_values(array_filter($selected, fn ($email) => $email !== $primary)),
                'actual_to' => $actualTo !== '' ? $actualTo : null,
                'actual_cc' => $actualCc,
                'send_status' => $sendStatus,
                'send_status_label' => match ($sendStatus) {
                    'sent' => 'Poslato',
                    'failed' => 'Greška pri slanju',
                    default => $selected === [] ? 'Bez email adrese' : 'Nije poslato',
                },
                'send_error' => filled($row['send_error'] ?? null) ? trim((string) $row['send_error']) : null,
                'sent_at' => filled($row['sent_at'] ?? null) ? trim((string) $row['sent_at']) : null,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function emailDeliveryPayload(): array
    {
        return [
            'id' => $this->id,
            'partner_label' => (string) ($this->poslovniPartner?->naziv ?? $this->naziv_ponudjaca ?? '—'),
            'email_status' => (string) ($this->email_status ?? ''),
            'email_status_label' => $this->emailStatusLabel(),
            'email_error' => $this->displayEmailError(),
            'emails_sent_count' => (int) ($this->emails_sent_count ?? 0),
            'email_sent_at' => $this->email_sent_at?->format('d.m.Y H:i'),
            'email_subject' => filled($this->email_subject) ? (string) $this->email_subject : null,
            'has_body' => filled($this->email_body),
            'recipients' => $this->emailDeliveryRecipients(),
            'sender' => $this->user ? [
                'name' => (string) $this->user->name,
                'email' => (string) ($this->user->email ?? ''),
            ] : null,
        ];
    }

    public function hasEmailDeliveryDetails(): bool
    {
        return filled($this->email_status)
            || filled($this->email_error)
            || filled($this->email_subject)
            || filled($this->email_body)
            || $this->emailDeliveryRecipients() !== [];
    }

    public function setVrednostRadovaAttribute($value)
    {
        $this->attributes['vrednost_radova'] = $this->parseLocalizedNumber($value);
    }

    public function planUgovaranja()
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_ugovaranja_id');
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function odobrioUser()
    {
        return $this->belongsTo(User::class, 'odobrio_user_id');
    }

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function tender()
    {
        return $this->belongsTo(Tender::class, 'tender_id');
    }

    public function evoluacije()
    {
        return $this->hasMany(EvoluacijePonuda::class, 'lista_ponuda_id');
    }

    public function dinamikaIzvodjenja()
    {
        return $this->hasMany(DinamikaIzvodjenja::class, 'lista_ponuda_id');
    }

    public function documents()
    {
        return $this->hasMany(PonudaDokument::class, 'lista_ponuda_id');
    }

    public function userCanManageDocuments(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        return (int) ($this->user_id ?? 0) === (int) $user->id;
    }

    /**
     * Odbijanje jednog fajla ne odbija celu ponudu dok postoje drugi dokumenti bez odbijanja.
     */
    public function allDocumentsRejected(?int $treatingIdAsRejected = null): bool
    {
        $docs = $this->relationLoaded('documents')
            ? $this->documents
            : $this->documents()->get();

        if ($docs->isEmpty()) {
            return false;
        }

        return $docs->every(function (PonudaDokument $document) use ($treatingIdAsRejected) {
            return $document->hasOdbijena()
                || (int) $document->id === (int) $treatingIdAsRejected;
        });
    }

    public function applyOdbijenaFromDocument(PonudaDokument $document, string $razlog): void
    {
        $this->loadMissing('documents');

        if ($this->documents->count() <= 1 || $this->allDocumentsRejected((int) $document->id)) {
            $this->ponuda_odbijena = 'da';
            $this->razlog_odbijanja = $razlog;
            $this->save();
        }
    }

    public function refreshOdbijenaAfterDocumentChange(): void
    {
        $this->unsetRelation('documents');
        $docs = $this->documents()->get();
        if ($docs->isEmpty()) {
            return;
        }

        if ($docs->every(fn (PonudaDokument $document) => $document->hasOdbijena())) {
            $this->ponuda_odbijena = 'da';
        } else {
            $this->ponuda_odbijena = 'ne';
            $this->razlog_odbijanja = null;
        }

        $this->save();
    }

    public function grupaRadova()
    {
        return $this->belongsTo(GrupaRadova::class, 'grupa_radova_id');   
    }

    public function grupeRadova()
    {
        return $this->belongsToMany(
            GrupaRadova::class,
            'lista_ponuda_grupe_radova',
            'lista_ponuda_id',
            'grupa_radova_id'
        );
    }
    public function vrstaRadova()
    {
        return $this->belongsToMany(
            VrstaRadova::class, 
            'lista_ponuda_vrste_radova', 
            'lista_ponuda_id', 
            'vrsta_radova_id');   
    }
    public function pozicijaRadova()
    {
        return $this->belongsToMany(
            PozicijaRadova::class, 
            'lista_ponuda_pozicije_radova', 
            'lista_ponuda_id', 
            'pozicija_radova_id'); 
    }

    public function materijali()
    {
        return $this->hasMany(ListaPonudaMaterijal::class, 'lista_ponuda_id');
    }

    public function analizaFiles()
    {
        return $this->belongsToMany(AnalizaFile::class, 'analiza_file_ponuda', 'lista_ponuda_id', 'analiza_file_id');
    }
}
