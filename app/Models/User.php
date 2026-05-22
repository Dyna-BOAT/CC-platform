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
    ];

    public function isActive(): bool
    {
        return (bool) ($this->is_active ?? true);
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

    public function canAccessUgovorInvestitor(): bool
    {
        return \App\Support\UgovorInvestitorAccess::canAccess($this);
    }

    public function partnerRatings()
    {
        return $this->hasMany(\App\Models\PartnerRating::class, 'user_id');
    }
}

