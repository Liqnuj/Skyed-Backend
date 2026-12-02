<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\EventoDeportivo;
use App\Models\Patrocinador;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Patrocinadores y su alcance": en qué eventos aparece cada patrocinador y cuánta
 * gente se inscribió en esos eventos.
 * Cruza patrocinador + evento_patrocinador + evento + inscripción.
 */
class PatrocinadoresEventosReporte extends CruceDeportivo
{
    public function clave(): string { return 'patrocinadores-eventos'; }
    public function titulo(): string { return 'Patrocinadores y su alcance'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('patrocinador', 'Patrocinador', Columna::TEXTO, 20),
            new Columna('estado', 'Estado', Columna::TEXTO, 10),
            new Columna('aporte', 'Aporte', Columna::TEXTO, 14),
            new Columna('eventos', 'Eventos', Columna::ENTERO, 8),
            new Columna('proximos', 'Próximos', Columna::ENTERO, 9),
            new Columna('alcance', 'Inscritos en sus eventos', Columna::ENTERO, 12),
            new Columna('lista', 'Eventos que apoya', Columna::TEXTO, 34),
            new Columna('ultimo', 'Último evento', Columna::FECHA, 11),
            new Columna('correo', 'Correo', Columna::TEXTO, 22, enPdf: false),
            new Columna('telefono', 'Teléfono', Columna::TEXTO, 12, enPdf: false),
            new Columna('web', 'Página web', Columna::TEXTO, 22, enPdf: false),
        ];
    }

    protected function filtros(): array
    {
        return [
            'evento' => [
                'etiqueta' => 'Evento',
                'regla' => ['nullable', 'integer', 'min:1'],
                'texto' => fn ($v) => EventoDeportivo::query()->whereKey($v)->value('nombre_e') ?? ('#' . $v),
            ],
            'con_eventos' => [
                'etiqueta' => 'Solo con eventos',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $hoy = Formato::ahora()->format('Y-m-d');

        $inscritos = $this->tabla('inscripcion')
            ->selectRaw('id_e, COUNT(*) AS n')
            ->whereRaw('estado_i IN ' . self::VIGENTE)
            ->groupBy('id_e');

        $alcance = $this->periodoSql(
            $this->tabla('evento_patrocinador as ep')
                ->join('eventoDeportivo as e', 'e.id_e', '=', 'ep.evento_id_e')
                ->leftJoinSub($inscritos, 'ins', 'ins.id_e', '=', 'e.id_e'),
            'e.fecha_e',
            $filtros
        )->selectRaw('ep.patrocinador_id_p AS id_p, COUNT(*) AS n_eventos,
                SUM(CASE WHEN e.fecha_e >= ? THEN 1 ELSE 0 END) AS proximos,
                SUM(COALESCE(ins.n, 0)) AS alcance, MAX(e.fecha_e) AS ultimo', [$hoy])
            ->groupBy('ep.patrocinador_id_p');

        $q = Patrocinador::query()
            ->select('patrocinador.*')
            ->selectRaw('COALESCE(x.n_eventos, 0) AS n_eventos, COALESCE(x.proximos, 0) AS n_proximos,
                COALESCE(x.alcance, 0) AS n_alcance, x.ultimo AS f_ultimo')
            ->leftJoinSub($alcance, 'x', 'x.id_p', '=', 'patrocinador.id_p')
            ->with(['eventos' => fn ($r) => $r->select('eventoDeportivo.id_e', 'eventoDeportivo.nombre_e', 'eventoDeportivo.fecha_e')
                ->orderByDesc('eventoDeportivo.fecha_e')])
            ->orderByRaw('COALESCE(x.n_eventos, 0) DESC')
            ->orderBy('patrocinador.id_p');

        $this->buscar(
            $q,
            $filtros['q'] ?? null,
            fn (Builder $b) => [$this->col($b, 'nombre_p'), $this->col($b, 'correo_p')],
        );

        if (!empty($filtros['evento'])) {
            $q->whereHas('eventos', fn (Builder $e) => $e->where('eventoDeportivo.id_e', (int) $filtros['evento']));
        }
        if (!empty($filtros['con_eventos']) || !empty($filtros['fecha_desde']) || !empty($filtros['fecha_hasta'])) {
            $q->whereRaw('COALESCE(x.n_eventos, 0) > 0');
        }

        return $q;
    }

    protected function fila(Model $p, array $filtros): ?array
    {
        // Solo los eventos que entran en el periodo elegido.
        $eventos = $p->eventos->filter(function ($e) use ($filtros) {
            $f = $e->fecha_e?->format('Y-m-d');

            return (empty($filtros['fecha_desde']) || $f >= $filtros['fecha_desde'])
                && (empty($filtros['fecha_hasta']) || $f <= $filtros['fecha_hasta']);
        });

        return [
            'id' => $p->id_p,
            'patrocinador' => $p->nombre_p,
            'estado' => Formato::humano($p->estado_p ?? 'activo'),
            'aporte' => $p->aporte_p ?: '—',
            'eventos' => (int) $p->n_eventos,
            'proximos' => (int) $p->n_proximos,
            'alcance' => (int) $p->n_alcance,
            'lista' => $eventos->isEmpty() ? '—' : $eventos->pluck('nombre_e')->implode(', '),
            'ultimo' => $p->f_ultimo,
            'correo' => $p->correo_p,
            'telefono' => $p->telefono_p,
            'web' => $p->pagina_web_p,
        ];
    }
}
