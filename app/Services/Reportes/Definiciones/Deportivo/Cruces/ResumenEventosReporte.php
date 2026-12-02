<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\EventoDeportivo;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Resumen por evento": un tablero por evento con inscritos, cupos, dinero,
 * kits, resultados, rutas, estaciones y patrocinadores.
 * Cruza evento + inscripción + invitado + pago + entrega de kit + resultado + categoría + ruta + estación + patrocinador.
 */
class ResumenEventosReporte extends CruceDeportivo
{
    private const ESTADOS = ['activo' => 'Activo', 'inactivo' => 'Inactivo', 'inhabilitado' => 'Inhabilitado', 'finalizado' => 'Finalizado'];
    private const CATEGORIAS = ['ruta' => 'Ruta', 'mtb' => 'MTB', 'gravel' => 'Gravel', 'pista' => 'Pista', 'bmx' => 'BMX'];

    public function clave(): string { return 'resumen-eventos'; }
    public function titulo(): string { return 'Resumen por evento'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('evento', 'Evento', Columna::TEXTO, 24),
            new Columna('fecha', 'Fecha', Columna::FECHA, 11),
            new Columna('tipo', 'Tipo', Columna::TEXTO, 9, enPdf: false),
            new Columna('estado', 'Estado', Columna::TEXTO, 11),
            new Columna('inscritos', 'Inscritos', Columna::ENTERO, 9),
            new Columna('confirmadas', 'Confirmadas', Columna::ENTERO, 11),
            new Columna('pendientes', 'Pendientes', Columna::ENTERO, 10, enPdf: false),
            new Columna('canceladas', 'Canceladas', Columna::ENTERO, 10, enPdf: false),
            new Columna('invitados', 'Con invitado', Columna::ENTERO, 10, enPdf: false),
            new Columna('cupos', 'Cupos libres', Columna::ENTERO, 9),
            new Columna('ocupacion', 'Ocupación', Columna::TEXTO, 10),
            new Columna('recaudado', 'Recaudado', Columna::MONEDA, 13),
            new Columna('por_validar', 'Por validar', Columna::MONEDA, 13, enPdf: false),
            new Columna('kits', 'Kits entregados', Columna::TEXTO, 11, enExcel: false),
            new Columna('kits_pedidos', 'Kits pedidos', Columna::ENTERO, 10, enPdf: false),
            new Columna('kits_entregados', 'Kits entregados', Columna::ENTERO, 11, enPdf: false),
            new Columna('resultados', 'Resultados', Columna::ENTERO, 10),
            new Columna('categorias', 'Categorías', Columna::ENTERO, 10, enPdf: false),
            new Columna('rutas', 'Rutas', Columna::ENTERO, 7, enPdf: false),
            new Columna('estaciones', 'Estaciones', Columna::ENTERO, 10, enPdf: false),
            new Columna('patrocinadores', 'Patrocinadores', Columna::ENTERO, 12, enPdf: false),
        ];
    }

    protected function filtros(): array
    {
        return [
            'estado' => [
                'etiqueta' => 'Estado del evento',
                'regla' => ['nullable', 'in:' . implode(',', array_keys(self::ESTADOS))],
                'valores' => self::ESTADOS,
            ],
            'tipo' => [
                'etiqueta' => 'Tipo de evento',
                'regla' => ['nullable', 'in:' . implode(',', array_keys(self::CATEGORIAS))],
                'valores' => self::CATEGORIAS,
            ],
            'con_inscritos' => [
                'etiqueta' => 'Solo eventos con inscritos',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    private function cuenta(string $tabla, string $columnaEvento): \Illuminate\Database\Query\Builder
    {
        return $this->tabla($tabla)->selectRaw("$columnaEvento AS id_e, COUNT(*) AS n")->groupBy($columnaEvento);
    }

    protected function consulta(array $filtros): Builder
    {
        $v = self::VIGENTE;

        // Inscripciones (y kits pedidos: el del titular + el del invitado).
        $inscripciones = $this->tabla('inscripcion as i')
            ->leftJoin('invitados as inv', 'inv.id_inv', '=', 'i.id_inv')
            ->selectRaw("i.id_e,
                SUM(CASE WHEN i.estado_i IN $v THEN 1 ELSE 0 END) AS vigentes,
                SUM(CASE WHEN i.estado_i = 'confirmada' THEN 1 ELSE 0 END) AS confirmadas,
                SUM(CASE WHEN i.estado_i = 'pendiente' THEN 1 ELSE 0 END) AS pendientes,
                SUM(CASE WHEN i.estado_i = 'cancelada' THEN 1 ELSE 0 END) AS canceladas,
                SUM(CASE WHEN i.estado_i IN $v AND i.id_inv IS NOT NULL THEN 1 ELSE 0 END) AS con_invitado,
                SUM(CASE WHEN i.estado_i IN $v AND i.desea_kit_i THEN 1 ELSE 0 END)
                  + SUM(CASE WHEN i.estado_i IN $v AND i.id_inv IS NOT NULL AND inv.desea_kit_inv THEN 1 ELSE 0 END) AS kits_pedidos")
            ->groupBy('i.id_e');

        $pagos = $this->tabla('pago as p')
            ->join('inscripcion as ip', 'ip.id_i', '=', 'p.id_i')
            ->selectRaw("ip.id_e,
                SUM(CASE WHEN p.estado_p = 'confirmado' THEN p.monto_p ELSE 0 END) AS recaudado,
                SUM(CASE WHEN p.estado_p = 'pendiente' THEN p.monto_p ELSE 0 END) AS por_validar")
            ->groupBy('ip.id_e');

        $entregas = $this->tabla('entrega_kit')
            ->selectRaw("id_e, SUM(CASE WHEN estado_ek = 'entregado' THEN 1 ELSE 0 END) AS entregados")
            ->groupBy('id_e');

        $resultados = $this->tabla('resultado as r')
            ->join('inscripcion as ir', 'ir.id_i', '=', 'r.id_i')
            ->selectRaw('ir.id_e, COUNT(*) AS n')
            ->groupBy('ir.id_e');

        $q = EventoDeportivo::query()
            ->select('eventoDeportivo.*')
            ->selectRaw('COALESCE(i.vigentes, 0) AS n_vigentes, COALESCE(i.confirmadas, 0) AS n_confirmadas,
                COALESCE(i.pendientes, 0) AS n_pendientes, COALESCE(i.canceladas, 0) AS n_canceladas,
                COALESCE(i.con_invitado, 0) AS n_invitados, COALESCE(i.kits_pedidos, 0) AS n_kits_pedidos,
                COALESCE(p.recaudado, 0) AS n_recaudado, COALESCE(p.por_validar, 0) AS n_por_validar,
                COALESCE(en.entregados, 0) AS n_kits_entregados, COALESCE(r.n, 0) AS n_resultados,
                COALESCE(c.n, 0) AS n_categorias, COALESCE(ru.n, 0) AS n_rutas,
                COALESCE(es.n, 0) AS n_estaciones, COALESCE(pa.n, 0) AS n_patrocinadores')
            ->leftJoinSub($inscripciones, 'i', 'i.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($pagos, 'p', 'p.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($entregas, 'en', 'en.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($resultados, 'r', 'r.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($this->cuenta('categoria_competencia', 'id_e'), 'c', 'c.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($this->cuenta('ruta_evento', 'id_e'), 'ru', 'ru.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($this->cuenta('estacion', 'id_e'), 'es', 'es.id_e', '=', 'eventoDeportivo.id_e')
            ->leftJoinSub($this->cuenta('evento_patrocinador', 'evento_id_e'), 'pa', 'pa.id_e', '=', 'eventoDeportivo.id_e')
            ->orderByDesc('eventoDeportivo.fecha_e')
            ->orderByDesc('eventoDeportivo.id_e');

        $this->buscar(
            $q,
            $filtros['q'] ?? null,
            fn (Builder $b) => [$this->col($b, 'nombre_e'), $this->col($b, 'ubicacion_e')],
        );

        if (!empty($filtros['estado'])) {
            $q->where('eventoDeportivo.estado_e', $filtros['estado']);
        }
        if (!empty($filtros['tipo'])) {
            $q->where('eventoDeportivo.categoria_e', $filtros['tipo']);
        }
        if (!empty($filtros['con_inscritos'])) {
            $q->whereRaw('COALESCE(i.vigentes, 0) > 0');
        }
        $this->entreFechas($q, 'eventoDeportivo.fecha_e', $filtros);

        return $q;
    }

    public function resumen(array $filtros): array
    {
        $q = $this->consulta($filtros)->reorder();

        return [
            'Total recaudado' => Formato::moneda((clone $q)->sum('p.recaudado')),
            'Total de inscritos' => Formato::entero((clone $q)->sum('i.vigentes')),
        ];
    }

    protected function fila(Model $e, array $filtros): ?array
    {
        $vigentes = (int) $e->n_vigentes;
        $cupos = $e->cupos_disponibles_e;
        $pedidos = (int) $e->n_kits_pedidos;
        $entregados = (int) $e->n_kits_entregados;

        return [
            'id' => $e->id_e,
            'evento' => $e->nombre_e,
            'fecha' => $e->fecha_e,
            'tipo' => $e->categoria_e ? Formato::humano($e->categoria_e) : null,
            'estado' => self::ESTADOS[$e->estado_e] ?? Formato::humano($e->estado_e),
            'inscritos' => $vigentes,
            'confirmadas' => (int) $e->n_confirmadas,
            'pendientes' => (int) $e->n_pendientes,
            'canceladas' => (int) $e->n_canceladas,
            'invitados' => (int) $e->n_invitados,
            'cupos' => $cupos,
            // Cupos totales = inscritos vigentes + cupos libres (así se descuentan al inscribirse).
            'ocupacion' => $cupos === null ? '—' : $this->porcentaje($vigentes, $vigentes + (int) $cupos),
            'recaudado' => $e->n_recaudado,
            'por_validar' => $e->n_por_validar,
            'kits' => $pedidos > 0 ? "$entregados de $pedidos" : '—',
            'kits_pedidos' => $pedidos,
            'kits_entregados' => $entregados,
            'resultados' => (int) $e->n_resultados,
            'categorias' => (int) $e->n_categorias,
            'rutas' => (int) $e->n_rutas,
            'estaciones' => (int) $e->n_estaciones,
            'patrocinadores' => (int) $e->n_patrocinadores,
        ];
    }
}
