<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlaceniMaterijalImport extends Model
{
    protected $table = 'placeni_materijali_imports';

    protected $fillable = [
        'project_id',
        'source_filename',
        'row_count',
        'imported_by',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function stavke(): HasMany
    {
        return $this->hasMany(PlaceniMaterijalStavka::class, 'import_id');
    }
}
