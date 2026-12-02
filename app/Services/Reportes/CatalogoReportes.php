<?php

namespace App\Services\Reportes;

use App\Services\Reportes\Definiciones\Administracion\UsuariosRolesReporte;
use App\Services\Reportes\Definiciones\Deportivo\EventosReporte as EventosDeportivosReporte;
use App\Services\Reportes\Definiciones\Deportivo\EntregasKitsReporte;
use App\Services\Reportes\Definiciones\Deportivo\Cruces\DemandaKitsReporte;
use App\Services\Reportes\Definiciones\Deportivo\Cruces\InscripcionesCompletoReporte;
use App\Services\Reportes\Definiciones\Deportivo\Cruces\ParticipantesTrayectoriaReporte;
use App\Services\Reportes\Definiciones\Deportivo\Cruces\PatrocinadoresEventosReporte;
use App\Services\Reportes\Definiciones\Deportivo\Cruces\PodioPremiosReporte;
use App\Services\Reportes\Definiciones\Deportivo\Cruces\ResumenEventosReporte;

use App\Services\Reportes\Definiciones\Deportivo\EstacionesReporte;
use App\Services\Reportes\Definiciones\Deportivo\InscripcionesPagosReporte;
use App\Services\Reportes\Definiciones\Deportivo\KitsReporte;
use App\Services\Reportes\Definiciones\Deportivo\PatrocinadoresReporte;
use App\Services\Reportes\Definiciones\Deportivo\ResultadosReporte;
use App\Services\Reportes\Definiciones\Deportivo\RutasReporte;
use App\Services\Reportes\Definiciones\Deportivo\UsuariosReporte as UsuariosDeportivoReporte;
use App\Services\Reportes\Definiciones\Social\AmbientesReporte;
use App\Services\Reportes\Definiciones\Social\EventosReporte as EventosSocialesReporte;
use App\Services\Reportes\Definiciones\Social\PqrsReporte;
use App\Services\Reportes\Definiciones\Social\ReservasReporte;
use App\Services\Reportes\Definiciones\Social\ServiciosReporte;
use App\Services\Reportes\Definiciones\Social\UsuariosReporte as UsuariosSocialReporte;
use App\Services\Reportes\Definiciones\Social\Cruces\ClientesActividadReporte;
use App\Services\Reportes\Definiciones\Social\Cruces\DemandaServiciosReporte;
use App\Services\Reportes\Definiciones\Social\Cruces\EventosReservasReporte;
use App\Services\Reportes\Definiciones\Social\Cruces\OcupacionAmbientesReporte;
use App\Services\Reportes\Definiciones\Social\Cruces\ReservasCompletoReporte;
use App\Services\Reportes\Definiciones\Social\Cruces\TiposEventoReporte;

/**
 * Lista de reportes disponibles, agrupados por módulo. Cada módulo se
 * expone en rutas distintas protegidas por el rol correspondiente, así que
 * un reporte de Social nunca se puede pedir por la ruta de Deportivo.
 */
final class CatalogoReportes
{
    private const MAPA = [
        'social' => [
            'ambientes' => AmbientesReporte::class,
            'servicios' => ServiciosReporte::class,
            'eventos' => EventosSocialesReporte::class,
            'reservas' => ReservasReporte::class,
            'pqrs' => PqrsReporte::class,
            'usuarios' => UsuariosSocialReporte::class,

                        // Reportes personalizados: juntan información de varias tablas.
            'reservas-completo' => ReservasCompletoReporte::class,
            'uso-ambientes' => OcupacionAmbientesReporte::class,
            'demanda-servicios' => DemandaServiciosReporte::class,
            'clientes-actividad' => ClientesActividadReporte::class,
            'tipos-evento' => TiposEventoReporte::class,
            'eventos-reservas' => EventosReservasReporte::class,
        ],
        'deportivo' => [
            'eventos' => EventosDeportivosReporte::class,
            'inscripciones-pagos' => InscripcionesPagosReporte::class,
            'resultados' => ResultadosReporte::class,
            'kits' => KitsReporte::class,
            'entregas-kits' => EntregasKitsReporte::class,
            'patrocinadores' => PatrocinadoresReporte::class,
            'rutas' => RutasReporte::class,
            'estaciones' => EstacionesReporte::class,
            'usuarios' => UsuariosDeportivoReporte::class,
            // Reportes personalizados: juntan información de varias tablas.
            'inscripciones-completo' => InscripcionesCompletoReporte::class,
            'resumen-eventos' => ResumenEventosReporte::class,
            'demanda-kits' => DemandaKitsReporte::class,
            'participantes-trayectoria' => ParticipantesTrayectoriaReporte::class,
            'podio-premios' => PodioPremiosReporte::class,
            'patrocinadores-eventos' => PatrocinadoresEventosReporte::class,
        ],

        'administracion' => [
            'usuarios-roles' => UsuariosRolesReporte::class,
        ],
    ];

    public static function buscar(string $modulo, string $clave): ?Reporte
    {
        $clase = self::MAPA[$modulo][$clave] ?? null;

        return $clase ? new $clase() : null;
    }
}