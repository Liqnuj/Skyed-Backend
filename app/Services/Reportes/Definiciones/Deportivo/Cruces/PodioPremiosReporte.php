<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\CategoriaCompetencia;
use App\Models\EventoDeportivo;
use App\Models\Premio;
use App\Models\Resultado;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Podio y premios": cada resultado con su evento, fecha, categoría, dorsal y premio.
 * Cruza resultado + inscripción + participante + evento + categoría + premio.
 */
class PodioPremiosReporte extends CruceDeportivo
{
    private const ESTADOS = ['oficial' => 'Oficial', 'en revision' => 'En revisión', 'descalificado' => 'Descalificado'];

    public function clave(): string { return 'podio-premios'; }
    public function titulo(): string { return 'Podio y premios por evento'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5, enPdf: false),
            new Columna('evento', 'Evento', Columna::TEXTO, 22),
            new Columna('fecha', 'Fecha', Columna::FECHA, 11),
            new Columna('posicion', 'Pos.', Columna::ENTERO, 6),
            new Columna('participante', 'Participante', Columna::TEXTO, 22),
            new Columna('dorsal', 'Dorsal', Columna::ENTERO, 7),
            new Columna('categoria', 'Categoría', Columna::TEXTO, 16),
            new Columna('pos_categoria', 'Pos. categoría', Columna::ENTERO, 9),
            new Columna('tiempo', 'Tiempo', Columna::TEXTO, 10),
            new Columna('estado', 'Estado', Columna::TEXTO, 12),
            new Columna('premio', 'Premio', Columna::TEXTO, 20),
            new Columna('valor', 'Valor del premio', Columna::MONEDA, 13),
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
            'categoria' => [
                'etiqueta' => 'Categoría',
                'regla' => ['nullable', 'integer', 'min:1'],
                'texto' => fn ($v) => CategoriaCompetencia::query()->whereKey($v)->value('nombre_cc') ?? ('#' . $v),
            ],
            'estado' => [
                'etiqueta' => 'Estado del resultado',
                'regla' => ['nullable', 'in:' . implode(',', array_keys(self::ESTADOS))],
                'valores' => self::ESTADOS,
            ],
            'solo_podio' => [
                'etiqueta' => 'Solo podio (top 3)',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
            'solo_premiados' => [
                'etiqueta' => 'Solo con premio',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $q = Resultado::query()
            ->select('resultado.*')
            ->join('inscripcion as i', 'i.id_i', '=', 'resultado.id_i')
            ->join('eventoDeportivo as e', 'e.id_e', '=', 'i.id_e')
            ->with([
                'inscripcion:id_i,id_u,id_e,numero_dorsal_i,id_cc',
                'inscripcion.usuario:id_u,nombre_u,apellido_u',
                'inscripcion.evento:id_e,nombre_e,fecha_e',
                'categoriaResultado.categoria:id_cc,nombre_cc',
                'premio',
            ])
            ->orderByDesc('e.fecha_e')
            ->orderBy('e.id_e')
            ->orderByRaw('resultado.posicion_general_r IS NULL')
            ->orderBy('resultado.posicion_general_r')
            ->orderBy('resultado.id_r');

        $this->buscar(
            $q,
            $filtros['q'] ?? null,
            fn (Builder $b) => [$b->getQuery()->getGrammar()->wrap('e.nombre_e')],
            [
                'inscripcion.usuario' => fn (Builder $b) => [
                    $this->unir($b, [$this->col($b, 'nombre_u'), $this->col($b, 'apellido_u')]),
                ],
                'premio' => fn (Builder $b) => [$this->col($b, 'nombre_premio')],
            ],
        );

        if (!empty($filtros['evento'])) {
            $q->where('i.id_e', (int) $filtros['evento']);
        }
        if (!empty($filtros['categoria'])) {
            $q->whereHas('categoriaResultado', fn (Builder $c) => $c->where('id_cc', (int) $filtros['categoria']));
        }
        if (!empty($filtros['estado'])) {
            $q->where('resultado.estado_r', $filtros['estado']);
        }
        if (!empty($filtros['solo_podio'])) {
            $q->where('resultado.posicion_general_r', '<=', 3);
        }
        if (!empty($filtros['solo_premiados'])) {
            $q->whereHas('premio');
        }
        $this->entreFechas($q, 'e.fecha_e', $filtros);

        return $q;
    }

    public function resumen(array $filtros): array
    {
        $ids = $this->consulta($filtros)->reorder()->select('resultado.id_r');

        return [
            'Premios entregados' => Formato::entero(Premio::query()->whereIn('id_r', $ids)->count()),
            'Valor total de premios' => Formato::moneda(Premio::query()->whereIn('id_r', $ids)->sum('valor_premio')),
        ];
    }

    protected function fila(Model $r, array $filtros): ?array
    {
        $insc = $r->inscripcion;
        $cat = $r->categoriaResultado;

        return [
            'id' => $r->id_r,
            'evento' => $insc?->evento?->nombre_e ?? '—',
            'fecha' => $insc?->evento?->fecha_e,
            'posicion' => $r->posicion_general_r,
            'participante' => $this->persona($insc?->usuario),
            'dorsal' => $insc?->numero_dorsal_i,
            'categoria' => $cat?->categoria?->nombre_cc ?? '—',
            'pos_categoria' => $cat?->posicion_categoria,
            'tiempo' => $r->tiempo_final_r,
            'estado' => self::ESTADOS[$r->estado_r] ?? Formato::humano($r->estado_r),
            'premio' => $r->premio?->nombre_premio ?? '—',
            'valor' => $r->premio?->valor_premio,
        ];
    }
}
