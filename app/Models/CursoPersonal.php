<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CursoPersonal extends Model
{
    protected $table = 'cursos_personal';

    protected $guarded = ['id'];

    protected $casts = ['fecha_conclusion' => 'date'];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoPersonal::class, 'documento_personal_id');
    }
}