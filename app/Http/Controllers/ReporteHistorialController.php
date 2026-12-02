<?php

namespace App\Http\Controllers;

use App\Models\ReporteDescarga;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Historial de reportes descargados, por panel.
 * Cada ruta ya está protegida por su role.context (adminSocial o adminDeportivo).
 */
class ReporteHistorialController extends Controller
{
    public function social(Request $request)
    {
        return $this->listar($request, 'social');
    }

    public function deportivo(Request $request)
    {
        return $this->listar($request, 'deportivo');
    }

    private function listar(Request $request, string $modulo)
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'reporte' => ['nullable', 'string', 'max:60'],
            'formato' => ['nullable', 'in:pdf,xlsx'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $consulta = ReporteDescarga::query()->where('modulo_rd', $modulo);

        if (!empty($datos['q'])) {
            $patron = '%' . mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $datos['q'])) . '%';
            $consulta->where(function ($w) use ($patron) {
                $w->whereRaw('LOWER(usuario_rd) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(COALESCE(correo_rd, \'\')) LIKE ?', [$patron]);
            });
        }
        if (!empty($datos['reporte'])) {
            $consulta->where('reporte_rd', $datos['reporte']);
        }
        if (!empty($datos['formato'])) {
            $consulta->where('formato_rd', $datos['formato']);
        }
        // Las fechas se interpretan en hora de Colombia, que es la que ve el usuario.
        if (!empty($datos['desde'])) {
            $consulta->where('created_at', '>=', CarbonImmutable::parse($datos['desde'], 'America/Bogota')->startOfDay()->utc());
        }
        if (!empty($datos['hasta'])) {
            $consulta->where('created_at', '<=', CarbonImmutable::parse($datos['hasta'], 'America/Bogota')->endOfDay()->utc());
        }

        $pagina = $consulta->orderByDesc('created_at')->orderByDesc('id_rd')->paginate($this->perPage($request));

        $pagina->getCollection()->transform(fn (ReporteDescarga $d) => [
            'id' => $d->id_rd,
            'fecha' => $d->created_at?->toIso8601String(),
            'usuario' => $d->usuario_rd,
            'correo' => $d->correo_rd,
            'reporte' => $d->reporte_rd,
            'titulo' => $d->titulo_rd,
            'formato' => $d->formato_rd,
            'filtros' => $d->filtros_rd ?? [],
            'registros' => $d->registros_rd,
            'tamano' => $d->tamano_rd,
        ]);

        return response()->json($pagina);
    }
}
