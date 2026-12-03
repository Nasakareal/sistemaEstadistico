<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActividadSubcategoria extends Model
{
    protected $table = 'actividad_subcategorias';

    protected $fillable = [
        'actividad_categoria_id',
        'unidad_id',
        'nombre',
        'slug',
        'activo',
    ];

    protected $casts = [
        'unidad_id' => 'integer',
        'activo' => 'boolean',
    ];

    public function categoria()
    {
        return $this->belongsTo(ActividadCategoria::class, 'actividad_categoria_id');
    }

    public function unidad()
    {
        return $this->belongsTo(Unidad::class, 'unidad_id');
    }

    public function scopeVisiblesPara($query, $usuario)
    {
        if ($usuario && method_exists($usuario, 'isSuperadmin') && $usuario->isSuperadmin()) {
            return $query;
        }

        $unidadId = (int) ($usuario->unidad_id ?? 0);

        return $query->where(function ($inner) use ($unidadId) {
            $inner->whereNull('unidad_id');

            if ($unidadId > 0) {
                $inner->orWhere('unidad_id', $unidadId);
            }
        });
    }

    public function esVisiblePara($usuario): bool
    {
        if ($usuario && method_exists($usuario, 'isSuperadmin') && $usuario->isSuperadmin()) {
            return true;
        }

        return $this->unidad_id === null
            || (int) $this->unidad_id === (int) ($usuario->unidad_id ?? 0);
    }
}
