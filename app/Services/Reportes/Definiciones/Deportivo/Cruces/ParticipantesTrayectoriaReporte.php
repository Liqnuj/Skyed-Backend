<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\User;
use App\Services\Reportes\Columna;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Participantes y su trayectoria": por persona, en cuántos eventos se inscribió,
 * cuánto ha pagado, qué resultados y premios tiene y cuántos kits recibió.
 * Cruza usuario + inscripción + evento + pago + resultado + premio + entrega de kit.
 */
class ParticipantesTrayectoriaReporte extends CruceDeportivo
{
    public function clave(): string { return 'participantes-trayectoria'; }
    public function titulo(): string { return 'Participantes y su trayectoria'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('participante', 'Participante', Columna::TEXTO, 20),
            new Columna('documento', 'Documento', Columna::TEXTO, 12),
            new Columna('correo', 'Correo', Columna::TEXTO, 22, enPdf: false),
            new Columna('telefono', 'Teléfono', Columna::TEXTO, 12, enPdf: false),
            new Columna('ciudad', 'Ciudad', Columna::TEXTO, 12, enPdf: false),
            new Columna('inscripciones', 'Inscripciones', Columna::ENTERO, 11),
            new Columna('canceladas', 'Canceladas', Columna::ENTERO, 10, enPdf: false),
            new Columna('pagado', 'Total pagado', Columna::MONEDA, 13),
            new Columna('resultados', 'Resultados', Columna::ENTERO, 10),
            new Columna('mejor', 'Mejor posición', Columna::TEXTO, 10),
            new Columna('podios', 'Podios', Columna::ENTERO, 8),
            new Columna('premios', 'Premios', Columna::ENTERO, 8),
            new Columna('kits', 'Kits recibidos', Columna::ENTERO, 10),
            new Columna('ultima', 'Última inscripción', Columna::FECHA_HORA, 15),
        ];
    }

    protected function filtros(): array
    {
        return [
            'con_resultados' => [
                'etiqueta' => 'Solo con resultados',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
            'con_premios' => [
                'etiqueta' => 'Solo con premios',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $v = self::VIGENTE;
        $periodo = fn ($q) => $this->periodoSql($q, 'e.fecha_e', $filtros);

        // Inscripciones y dinero confirmado por persona.
        $inscripciones = $periodo(
            $this->tabla('inscripcion as i')
                ->join('eventoDeportivo as e', 'e.id_e', '=', 'i.id_e')
                ->leftJoin('pago as p', 'p.id_i', '=', 'i.id_i')
        )->selectRaw("i.id_u,
                SUM(CASE WHEN i.estado_i IN $v THEN 1 ELSE 0 END) AS vigentes,
                SUM(CASE WHEN i.estado_i = 'cancelada' THEN 1 ELSE 0 END) AS canceladas,
                MAX(i.fecha_i) AS ultima,
                SUM(CASE WHEN p.estado_p = 'confirmado' THEN p.monto_p ELSE 0 END) AS pagado")
            ->groupBy('i.id_u');

        // Resultados oficiales.
        $resultados = $periodo(
            $this->tabla('resultado as r')
                ->join('inscripcion as i', 'i.id_i', '=', 'r.id_i')
                ->join('eventoDeportivo as e', 'e.id_e', '=', 'i.id_e')
                ->where('r.estado_r', 'oficial')
        )->selectRaw('i.id_u, COUNT(*) AS n, MIN(r.posicion_general_r) AS mejor,
                SUM(CASE WHEN r.posicion_general_r <= 3 THEN 1 ELSE 0 END) AS podios')
            ->groupBy('i.id_u');

        // Premios de esos resultados (aparte, para no multiplicar los otros conteos).
        $premios = $periodo(
            $this->tabla('premio as pr')
                ->join('resultado as r', 'r.id_r', '=', 'pr.id_r')
                ->join('inscripcion as i', 'i.id_i', '=', 'r.id_i')
                ->join('eventoDeportivo as e', 'e.id_e', '=', 'i.id_e')
        )->selectRaw('i.id_u, COUNT(*) AS n')->groupBy('i.id_u');

        $kits = $periodo(
            $this->tabla('entrega_kit as ek')
                ->join('eventoDeportivo as e', 'e.id_e', '=', 'ek.id_e')
                ->where('ek.estado_ek', 'entregado')
        )->selectRaw('ek.id_u, COUNT(*) AS n')->groupBy('ek.id_u');

        $q = User::query()
            ->select('usuario.id_u', 'usuario.nombre_u', 'usuario.apellido_u', 'usuario.correo_u',
                'usuario.documento_u', 'usuario.telefono_u', 'usuario.ciudad_u')
            ->selectRaw('COALESCE(a.vigentes, 0) AS n_vigentes, COALESCE(a.canceladas, 0) AS n_canceladas,
                a.ultima AS f_ultima, COALESCE(a.pagado, 0) AS n_pagado, COALESCE(b.n, 0) AS n_resultados,
                b.mejor AS n_mejor, COALESCE(b.podios, 0) AS n_podios, COALESCE(c.n, 0) AS n_premios,
                COALESCE(d.n, 0) AS n_kits')
            ->joinSub($inscripciones, 'a', 'a.id_u', '=', 'usuario.id_u')   // solo quien tiene inscripciones
            ->leftJoinSub($resultados, 'b', 'b.id_u', '=', 'usuario.id_u')
            ->leftJoinSub($premios, 'c', 'c.id_u', '=', 'usuario.id_u')
            ->leftJoinSub($kits, 'd', 'd.id_u', '=', 'usuario.id_u')
            ->orderByRaw('COALESCE(a.vigentes, 0) DESC')
            ->orderBy('usuario.id_u');

        $this->buscar(
            $q,
            $filtros['q'] ?? null,
            fn (Builder $b) => [
                $this->unir($b, [
                    $this->col($b, 'nombre_u'),
                    $this->col($b, 'apellido_u'),
                    $this->col($b, 'correo_u'),
                    $this->textoDe($b, 'documento_u'),
                ]),
            ],
        );

        if (!empty($filtros['con_resultados'])) {
            $q->whereRaw('COALESCE(b.n, 0) > 0');
        }
        if (!empty($filtros['con_premios'])) {
            $q->whereRaw('COALESCE(c.n, 0) > 0');
        }

        return $q;
    }

    protected function fila(Model $u, array $filtros): ?array
    {
        return [
            'id' => $u->id_u,
            'participante' => $this->persona($u),
            'documento' => $u->documento_u,
            'correo' => $u->correo_u,
            'telefono' => $u->telefono_u,
            'ciudad' => $u->ciudad_u,
            'inscripciones' => (int) $u->n_vigentes,
            'canceladas' => (int) $u->n_canceladas,
            'pagado' => $u->n_pagado,
            'resultados' => (int) $u->n_resultados,
            'mejor' => $this->posicion($u->n_mejor !== null ? (int) $u->n_mejor : null),
            'podios' => (int) $u->n_podios,
            'premios' => (int) $u->n_premios,
            'kits' => (int) $u->n_kits,
            'ultima' => $u->f_ultima,
        ];
    }
}
