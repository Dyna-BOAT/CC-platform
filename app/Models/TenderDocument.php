<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenderDocument extends Model
{
    use HasFactory;
    protected $table = 'tender_documents';

    protected $fillable = [
        'tender_id',
        'tender_ponuda_id',
        'folder_id',
        'file_id',
        'name',
        'path', 
        'link',
    ];

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }
    public function tenderPonuda()
    {
        return $this->belongsTo(TenderPonuda::class);
    }
    // public function folder()
    // {
    //     return $this->belongsTo(TenderFolder::class);
    // }
    public function folder()
    {
        return $this->belongsTo(StructureFolder::class, 'folder_id');
    }

}
