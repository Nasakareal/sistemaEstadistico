<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActividadFoto extends Model
{
    use HasFactory;

    protected $table = 'actividad_fotos';

    protected $fillable = [
        'actividad_id',
        'foto_path',
        'foto_blob_path',
        'foto_nombre_original',
        'foto_hash',
        'foto_thumbnail_path',
        'foto_thumbnail_blob_path',
        'foto_blob_copiada_at',
        'foto_blob_estado',
        'foto_blob_sha256',
        'foto_blob_size',
        'foto_blob_verificada_at',
        'foto_blob_intentos',
        'foto_blob_reintentar_at',
        'foto_blob_ultimo_error',
        'foto_local_estado',
        'foto_local_eliminada_at',
        'foto_thumbnail_blob_estado',
        'foto_thumbnail_blob_sha256',
        'foto_thumbnail_blob_size',
        'foto_thumbnail_blob_verificada_at',
        'foto_thumbnail_blob_intentos',
        'foto_thumbnail_blob_reintentar_at',
        'foto_thumbnail_blob_ultimo_error',
        'foto_thumbnail_local_estado',
        'foto_thumbnail_local_eliminada_at',
        'foto_zip_local_estado',
        'foto_zip_local_eliminada_at',
        'foto_archivo_zip_path',
        'foto_archivada_at',
        'foto_eliminada_at',
        'orden',
        'es_principal',
        'principal_actividad_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'es_principal' => 'boolean',
        'foto_blob_copiada_at' => 'datetime',
        'foto_blob_verificada_at' => 'datetime',
        'foto_blob_reintentar_at' => 'datetime',
        'foto_local_eliminada_at' => 'datetime',
        'foto_thumbnail_blob_verificada_at' => 'datetime',
        'foto_thumbnail_blob_reintentar_at' => 'datetime',
        'foto_thumbnail_local_eliminada_at' => 'datetime',
        'foto_zip_local_eliminada_at' => 'datetime',
        'foto_archivada_at' => 'datetime',
        'foto_eliminada_at' => 'datetime',
    ];

    public function actividad()
    {
        return $this->belongsTo(Actividad::class, 'actividad_id');
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function actualizador()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
