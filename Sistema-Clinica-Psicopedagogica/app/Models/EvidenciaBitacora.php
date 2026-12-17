<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EvidenciaBitacora extends Model
{
    use SoftDeletes;

    protected $table = 'evidencias_bitacora';

    protected $guarded = ['id'];

    public function bitacora(): BelongsTo
    {
        return $this->belongsTo(BitacoraClinica::class, 'bitacora_clinica_id');
    }
}