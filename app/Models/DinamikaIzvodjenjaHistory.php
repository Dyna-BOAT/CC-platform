<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DinamikaIzvodjenjaHistory extends Model
{
    protected $table = 'dinamika_izvodjenja_history';
    
    protected $fillable = [
        'plan_ugovaranja_id',
        'verzija_br',
        'pocetak_ir_old',
        'kraj_ir_old',
        'opis_radova_old',
        'vrednost_radova_old',
        'napomene_old',
        'pocetak_ir_new',
        'kraj_ir_new',
        'opis_radova_new',
        'vrednost_radova_new',
        'napomene_new',
        'change_type',
        'user_id',
    ];

    protected $casts = [
        'pocetak_ir_old' => 'date',
        'kraj_ir_old' => 'date',
        'pocetak_ir_new' => 'date',
        'kraj_ir_new' => 'date',
        'vrednost_radova_old' => 'decimal:2',
        'vrednost_radova_new' => 'decimal:2',
    ];

    /**
     * Relacija ka plan_ugovaranja
     */
    public function planUgovaranja()
    {
        return $this->belongsTo(PlanUgovaranja::class);
    }

    /**
     * Relacija ka user
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Provera da li se polje promenilo
     */
    public function hasFieldChanges()
    {
        return $this->pocetak_ir_old !== $this->pocetak_ir_new ||
               $this->kraj_ir_old !== $this->kraj_ir_new ||
               $this->opis_radova_old !== $this->opis_radova_new ||
               $this->vrednost_radova_old !== $this->vrednost_radova_new ||
               $this->napomene_old !== $this->napomene_new;
    }

    /**
     * Vrati samo promenjena polja
     */
    public function getChangedFields()
    {
        $changes = [];
        
        if ($this->pocetak_ir_old !== $this->pocetak_ir_new) {
            $changes['pocetak_ir'] = [
                'old' => $this->pocetak_ir_old,
                'new' => $this->pocetak_ir_new,
            ];
        }
        
        if ($this->kraj_ir_old !== $this->kraj_ir_new) {
            $changes['kraj_ir'] = [
                'old' => $this->kraj_ir_old,
                'new' => $this->kraj_ir_new,
            ];
        }
        
        if ($this->opis_radova_old !== $this->opis_radova_new) {
            $changes['opis_radova'] = [
                'old' => $this->opis_radova_old,
                'new' => $this->opis_radova_new,
            ];
        }
        
        if ($this->vrednost_radova_old !== $this->vrednost_radova_new) {
            $changes['vrednost_radova'] = [
                'old' => $this->vrednost_radova_old,
                'new' => $this->vrednost_radova_new,
            ];
        }
        
        if ($this->napomene_old !== $this->napomene_new) {
            $changes['napomene'] = [
                'old' => $this->napomene_old,
                'new' => $this->napomene_new,
            ];
        }
        
        return $changes;
    }
}
