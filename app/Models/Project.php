<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use Notifiable, HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'zavodni_broj',
        'tender_id',
        'drzava',
        'grad',
        'adresa',
        'investitor',
        'projektant',
        'izvodjac_radova',
        'status',
        'email',
        'password',
        'google_client_id',
        'google_client_secret',
        'google_refresh_token',
        'google_folder_id',
        'situacija_obracun_drive_path',
    ];

    public function folders()
    {
        // return $this->hasMany(StructureFolder::class);
        return $this->hasMany(ProjectFolder::class);
    }
    public function communicationPlan()
    {
        return $this->hasMany(CommunicationPlan::class, 'project_id');
    }
    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }
    public function ugovorInvestitora()
    {
        return $this->hasMany(UgovorInvestitor::class);
    }

    public function rekapitulacijaRedovi()
    {
        return $this->hasMany(ProjectRekapitulacijaRed::class)->orderBy('sort_order')->orderBy('id');
    }

    public function dinamikaIzvodjenja()
    {
        return $this->hasMany(DinamikaIzvodjenja::class);
    }
    
}
