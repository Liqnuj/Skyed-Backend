<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\EventoDeportivo;
use App\Services\Reportes\Columna;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Kits por evento y talla": cuántos kits hay, cuántos pidieron (titular + invitado),
 * cuántos ya se entregaron y si alcanza el stock de cada talla.
 * Cruza evento + kit + tallas del kit + inscripción + invitado + entrega de kit.
 */
class DemandaKitsReporte extends CruceDeportivo
{
    public function clave(): string { return 'demanda-kits'; }
    public function titulo(): string { return 'Kits por evento y talla'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5, enPdf: false),
            new Columna('evento', 'Evento', Columna::TEXTO, 24),
            new Columna('fecha', 'Fecha', Columna::FECHA, 11),
            new Columna('kit', 'Kit', Columna::TEXTO, 18),
            new Columna('talla', 'Talla', Columna::TEXTO, 8),
            new Columna('stock', 'Stock', Columna::ENTERO, 8),
            new Columna('solicitados', 'Solicitados', Columna::ENTERO, 10),
            new Columna('entregados', 'Entregados', Columna::ENTERO, 10),
            new Columna('por_entregar', 'Por entregar', Columna::ENTERO, 10),
            new Columna('disponibles', 'Disponibles', Columna::ENTERO, 10),
            new Columna('faltantes', 'Faltantes', Columna::ENTERO, 9),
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
            'talla' => [
                'etiqueta' => 'Talla',
                'regla' => ['nullable', 'string', 'max:10'],
            ],
            'solo_faltantes' => [
                'etiqueta' => 'Solo tallas con faltante',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    /** Un kit pedido por talla: el del titular y el del invitado, cada uno con su estado de entrega. */
    private function pedidos()
    {
        $v = self::VIGENTE;

        $titulares = $this->tabla('inscripcion as i')
            ->whereRaw("i.estado_i IN $v")
            ->whereRaw('i.desea_kit_i')
            ->whereNotNull('i.talla_camiseta_i')
            ->selectRaw("i.id_e, UPPER(TRIM(i.talla_camiseta_i)) AS talla,
                CASE WHEN EXISTS (SELECT 1 FROM entrega_kit ek WHERE ek.id_i = i.id_i AND ek.id_inv IS NULL AND ek.estado_ek = 'entregado')
                     THEN 1 ELSE 0 END AS entregado");

        $invitados = $this->tabla('inscripcion as i')
            ->join('invitados as inv', 'inv.id_inv', '=', 'i.id_inv')
            ->whereRaw("i.estado_i IN $v")
            ->whereRaw('inv.desea_kit_inv')
            ->whereNotNull('inv.talla_kit_inv')
            ->selectRaw("i.id_e, UPPER(TRIM(inv.talla_kit_inv)) AS talla,
                CASE WHEN EXISTS (SELECT 1 FROM entrega_kit ek WHERE ek.id_i = i.id_i AND ek.id_inv IS NOT NULL AND ek.estado_ek = 'entregado')
                     THEN 1 ELSE 0 END AS entregado");

        return $this->tabla('x')
            ->fromSub($titulares->unionAll($invitados), 'u')
            ->selectRaw('u.id_e, u.talla, COUNT(*) AS solicitados, SUM(u.entregado) AS entregados')
            ->groupBy('u.id_e', 'u.talla');
    }

    protected function consulta(array $filtros): Builder
    {
        $q = EventoDeportivo::query()
            ->select('eventoDeportivo.id_e', 'eventoDeportivo.nombre_e', 'eventoDeportivo.fecha_e')
            ->selectRaw('kt.id_kt, kt.talla_kt, kt.cantidad_kt, k.nombre_k,
                COALESCE(d.solicitados, 0) AS n_solicitados, COALESCE(d.entregados, 0) AS n_entregados')
            ->join('kit as k', 'k.id_k', '=', 'eventoDeportivo.id_k')
            ->join('kit_talla as kt', 'kt.id_k', '=', 'k.id_k')
            ->leftJoinSub($this->pedidos(), 'd', function ($j) {
                $j->on('d.id_e', '=', 'eventoDeportivo.id_e')->whereRaw('d.talla = UPPER(TRIM(kt.talla_kt))');
            })
            ->orderByDesc('eventoDeportivo.fecha_e')
            ->orderBy('eventoDeportivo.id_e')
            ->orderBy('kt.id_kt');

        $this->buscar(
            $q,
            $filtros['q'] ?? null,
            fn (Builder $b) => [$this->col($b, 'nombre_e'), $b->getQuery()->getGrammar()->wrap('k.nombre_k')],
        );

        if (!empty($filtros['evento'])) {
            $q->where('eventoDeportivo.id_e', (int) $filtros['evento']);
        }
        if (!empty($filtros['talla'])) {
            $q->whereRaw('UPPER(TRIM(kt.talla_kt)) = ?', [mb_strtoupper(trim($filtros['talla']))]);
        }
        if (!empty($filtros['solo_faltantes'])) {
            $q->whereRaw('COALESCE(d.solicitados, 0) > kt.cantidad_kt');
        }
        $this->entreFechas($q, 'eventoDeportivo.fecha_e', $filtros);

        return $q;
    }

    public function resumen(array $filtros): array
    {
        $q = $this->consulta($filtros)->reorder();

        return [
            'Kits solicitados' => number_format((int) (clone $q)->sum('d.solicitados'), 0, ',', '.'),
            'Kits entregados' => number_format((int) (clone $q)->sum('d.entregados'), 0, ',', '.'),
        ];
    }

    protected function fila(Model $e, array $filtros): ?array
    {
        $stock = (int) $e->cantidad_kt;
        $pedidos = (int) $e->n_solicitados;
        $entregados = (int) $e->n_entregados;

        return [
            'id' => $e->id_kt,
            'evento' => $e->nombre_e,
            'fecha' => $e->fecha_e,
            'kit' => $e->nombre_k,
            'talla' => $e->talla_kt,
            'stock' => $stock,
            'solicitados' => $pedidos,
            'entregados' => $entregados,
            'por_entregar' => max(0, $pedidos - $entregados),
            // Stock que queda para nuevas inscripciones (el stock de la talla no se descuenta al inscribirse).
            'disponibles' => max(0, $stock - $pedidos),
            'faltantes' => max(0, $pedidos - $stock),
        ];
    }
}
