<?php

namespace App\Services\Reportes;

use App\Models\ReporteDescarga;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Guarda en la base de datos cada reporte que se descarga. */
final class HistorialDescargas
{
    /**
     * Nunca interrumpe la descarga: si no se puede guardar, solo queda en el log.
     */
    public static function registrar(
        Request $request,
        string $modulo,
        Reporte $reporte,
        string $formato,
        array $filtros,
        int $registros,
        ?int $tamano
    ): void {
        try {
            $usuario = $request->user();

            ReporteDescarga::create([
                'id_u' => $usuario?->id_u,
                'usuario_rd' => mb_substr(trim(($usuario->nombre_u ?? '') . ' ' . ($usuario->apellido_u ?? '')), 0, 150),
                'correo_rd' => $usuario->correo_u ?? null,
                'modulo_rd' => $modulo,
                'reporte_rd' => $reporte->clave(),
                'titulo_rd' => $reporte->titulo(),
                'formato_rd' => $formato,
                // Ya viene legible: ["Estado" => "Confirmada", "Fecha del evento, desde" => "01/11/2026"].
                'filtros_rd' => $reporte->filtrosAplicados($filtros),
                'registros_rd' => $registros,
                'tamano_rd' => $tamano,
                'ip_rd' => $request->ip(),
            ]);
        } catch (Throwable $e) {
            Log::warning('No se pudo guardar el historial de descargas', ['error' => $e->getMessage()]);
        }
    }
}