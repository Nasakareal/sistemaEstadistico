<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActividadFotoConsolidacion extends Model
{
    protected $table = 'actividad_foto_consolidaciones';

    protected $guarded = [];

    protected $casts = [
        'detalle' => 'array',
        'resuelto_at' => 'datetime',
    ];
}
