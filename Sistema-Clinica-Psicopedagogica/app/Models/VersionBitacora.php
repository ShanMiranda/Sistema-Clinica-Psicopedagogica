<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VersionBitacora extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'versiones_bitacora';

    protected $guarded = ['id'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'editada_por');
    }
}