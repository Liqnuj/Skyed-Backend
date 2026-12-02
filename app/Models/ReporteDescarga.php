<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una descarga de reporte (PDF/Excel): quién, cuándo, qué y con qué filtros. */
class ReporteDescarga extends Model
{
    protected $table = 'reporte_descarga';

    protected $primaryKey = 'id_rd';

    protected $fillable = [
        'id_u', 'usuario_rd', 'correo_rd', 'modulo_rd', 'reporte_rd', 'titulo_rd',
        'formato_rd', 'filtros_rd', 'registros_rd', 'tamano_rd', 'ip_rd',
    ];

    protected $casts = [
        'filtros_rd' => 'array',
        'registros_rd' => 'integer',
        'tamano_rd' => 'integer',
    ];
}