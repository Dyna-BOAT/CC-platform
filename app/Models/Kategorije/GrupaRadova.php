<?php
namespace App\Models\Kategorije;

use Illuminate\Database\Eloquent\Model;

class GrupaRadova extends Model
{
    protected $table = 'grupa_radovas';

    protected $fillable = ['sifra', 'naziv', 'opis'];

    public function vrsteRadova()
    {
        return $this->hasMany(VrstaRadova::class);
    }
    public function pozicijeRadova()
    {
        return $this->hasManyThrough(PozicijaRadova::class, VrstaRadova::class);
    }
}
