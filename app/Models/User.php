<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $unreadNotifications
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    /**
     * Loopia schema renamed the legacy primary_key column to id.
     */
    protected $primaryKey = 'id';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'prepared_text',
        'email_signature',
        'email_greeting',
        'signature_phone',
        'signature_titula',
        'signature_address',
        'faksimil_path',
        'pecat_path',
        'signature_width',
        'signature_default_position',
        'signature_show_signed',
        'signature_show_date',
        'signature_show_name',
        'sektor',
        'password',
        'google_client_id',
        'google_access_token',
        'google_client_password',
        'google_refresh_token',
        'google_token_expires_at',
        'office_srbija',
        'office_hrvatska',
        'office_makedonija',
        'office_crna_gora',
        'office_sm_net',
        'is_active',
        'menu_template_code',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_access_token',
        'google_client_password',
        'google_refresh_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'google_token_expires_at' => 'datetime',
        'password' => 'hashed',
        'office_srbija' => 'boolean',
        'office_hrvatska' => 'boolean',
        'office_makedonija' => 'boolean',
        'office_crna_gora' => 'boolean',
        'office_sm_net' => 'boolean',
        'is_active' => 'boolean',
        'signature_show_signed' => 'boolean',
        'signature_show_date' => 'boolean',
        'signature_show_name' => 'boolean',
        'signature_width' => 'integer',
    ];

    public function isActive(): bool
    {
        return (bool) ($this->is_active ?? true);
    }

    public function hasGmailConnected(): bool
    {
        return filled($this->google_refresh_token);
    }

    public function gmailTokenLength(): int
    {
        return strlen(trim((string) ($this->google_refresh_token ?? '')));
    }

    /**
     * Da li je access token istekao (informativno). Slanje i dalje može raditi preko refresh tokena.
     */
    public function isGmailAccessTokenExpired(): ?bool
    {
        if (! $this->hasGmailConnected()) {
            return null;
        }

        if ($this->google_token_expires_at === null) {
            return null;
        }

        return $this->google_token_expires_at->isPast();
    }

    /**
     * @return array{label: string, badge: string, badge_classes: string, detail: ?string}
     */
    public function gmailAccessTokenStatus(): array
    {
        if (! $this->hasGmailConnected()) {
            return [
                'label' => 'Nije povezan',
                'badge' => 'danger',
                'badge_classes' => 'bg-danger',
                'detail' => 'Nema refresh tokena',
            ];
        }

        if ($this->google_token_expires_at === null) {
            return [
                'label' => 'Nepoznato',
                'badge' => 'secondary',
                'badge_classes' => 'bg-secondary',
                'detail' => 'Refresh token postoji, datum access tokena nije sačuvan',
            ];
        }

        if ($this->google_token_expires_at->isPast()) {
            return [
                'label' => 'Istekao',
                'badge' => 'warning',
                'badge_classes' => 'bg-warning text-dark',
                'detail' => 'Access token istekao '.$this->google_token_expires_at->format('d.m.Y H:i').' — slanje obično i dalje radi preko refresh tokena',
            ];
        }

        return [
            'label' => 'Važeći',
            'badge' => 'success',
            'badge_classes' => 'bg-success',
            'detail' => 'Access token važi do '.$this->google_token_expires_at->format('d.m.Y H:i'),
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Finansijski osetljivi prikazi: Gantt (iznosi), ugovori kooperanta na kartici partnera, itd.
     */
    public function canSeeFinanceSensitiveValues(): bool
    {
        $roles = config('finance_sensitive_roles.roles', []);

        return is_array($roles) && $roles !== [] && $this->hasAnyRole($roles);
    }

    /**
     * Pretraga finansija po kontu. Uloga Direktor je vidi; Direktor razvoja ne.
     */
    public function canSearchFinanceByAccount(): bool
    {
        return $this->hasAnyRole(['admin', 'superadmin', 'Direktor', 'direktor']);
    }

    /**
     * Unos količina iz građevinske knjige na Gantt-u (klik na kooperanta).
     * Finansijske uloge, rukovodioci radova, menadžer dokumentacije i sve uloge Koordinator*.
     */
    public function canEnterGkKolicine(): bool
    {
        if ($this->canSeeFinanceSensitiveValues()) {
            return true;
        }

        if (\App\Support\UserRoleAccess::hasRolePrefix($this, 'koordinator')) {
            return true;
        }

        if ($this->hasAnyRole(\App\Support\UserRoleAccess::RESEARCH_DIRECTOR_ROLES)) {
            return true;
        }

        return $this->hasAnyRole([
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
        ]);
    }

    public function canAccessUgovorInvestitor(): bool
    {
        return \App\Support\UgovorInvestitorAccess::canAccess($this);
    }

    public function partnerRatings()
    {
        return $this->hasMany(\App\Models\PartnerRating::class, 'user_id');
    }

    public function hasFaksimil(): bool
    {
        $path = trim((string) ($this->faksimil_path ?? ''));

        return $path !== '' && \Illuminate\Support\Facades\Storage::disk('public')->exists($path);
    }

    public function faksimilUrl(): ?string
    {
        if (! $this->hasFaksimil()) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->url($this->faksimil_path);
    }

    public function faksimilAbsolutePath(): ?string
    {
        if (! $this->hasFaksimil()) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->path($this->faksimil_path);
    }

    public function hasPecat(): bool
    {
        $path = trim((string) ($this->pecat_path ?? ''));

        return $path !== '' && \Illuminate\Support\Facades\Storage::disk('public')->exists($path);
    }

    public function pecatUrl(): ?string
    {
        if (! $this->hasPecat()) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->url($this->pecat_path);
    }

    public function pecatAbsolutePath(): ?string
    {
        if (! $this->hasPecat()) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->path($this->pecat_path);
    }

    /**
     * Podešavanja digitalnog potpisa za anotaciju PDF/Excel dokumenata.
     *
     * @return array{
     *     can: bool,
     *     hasPotpis: bool,
     *     hasPecat: bool,
     *     potpisUrl: ?string,
     *     pecatUrl: ?string,
     *     width: int,
     *     position: string,
     *     showSigned: bool,
     *     showDate: bool,
     *     showName: bool,
     *     name: string,
     *     titula: string,
     *     profileUrl: string
     * }
     */
    public function digitalSignatureConfig(): array
    {
        $width = (int) ($this->signature_width ?: 180);
        $width = max(80, min(420, $width));
        $position = (string) ($this->signature_default_position ?: 'start_end');
        $allowed = ['start_end', 'bottom_right', 'bottom_left', 'top_right', 'top_left'];
        if (! in_array($position, $allowed, true)) {
            $position = 'start_end';
        }

        return [
            'can' => \App\Support\UserRoleAccess::canUseDocumentFaksimil($this),
            'hasPotpis' => $this->hasFaksimil(),
            'hasPecat' => $this->hasPecat(),
            'potpisUrl' => $this->hasFaksimil() ? '/storage/'.ltrim((string) $this->faksimil_path, '/') : null,
            'pecatUrl' => $this->hasPecat() ? '/storage/'.ltrim((string) $this->pecat_path, '/') : null,
            'width' => $width,
            'position' => $position,
            'showSigned' => $this->signature_show_signed !== false,
            'showDate' => $this->signature_show_date !== false,
            'showName' => $this->signature_show_name !== false,
            'name' => (string) $this->name,
            'titula' => trim((string) ($this->signature_titula ?? '')),
            'profileUrl' => route('profile.edit'),
        ];
    }
}

