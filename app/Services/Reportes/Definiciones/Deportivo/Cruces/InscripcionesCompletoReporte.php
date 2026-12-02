<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\CategoriaCompetencia;
use App\Models\EventoDeportivo;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Inscripciones completas": una fila por inscripción con todo lo que la rodea:
 * participante, evento, categoría, invitado, pago, kit, código QR y resultado.
 * Cruza inscripción + usuario + evento + categoría + invitado + pago + QR + entrega de kit + resultado.
 */
class InscripcionesCompletoReporte extends CruceDeportivo
{
    private const ESTADOS = ['pendiente' => 'Pendiente', 'confirmada' => 'Confirmada', 'cancelada' => 'Cancelada'];
    private const PAGOS = ['pendiente' => 'Pendiente', 'confirmado' => 'Confirmado', 'rechazado' => 'Rechazado', 'cancelado' => 'Cancelado'];
    private const KITS = ['entregado' => 'Entregado', 'pendiente' => 'Pendiente de entrega', 'sin_kit' => 'No pidió kit'];

    public function clave(): string { return 'inscripciones-completo'; }
    public function titulo(): string { return 'Reporte completo de inscripciones'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('participante', 'Participante', Columna::TEXTO, 18),
            new Columna('documento', 'Documento', Columna::TEXTO, 12, enPdf: false),
            new Columna('correo', 'Correo', Columna::TEXTO, 22, enPdf: false),
            new Columna('telefono', 'Teléfono', Columna::TEXTO, 12, enPdf: false),
            new Columna('evento', 'Evento', Columna::TEXTO, 20),
            new Columna('fecha_evento', 'Fecha del evento', Columna::FECHA, 11),
            new Columna('categoria', 'Categoría', Columna::TEXTO, 14),
            new Columna('dorsal', 'Dorsal', Columna::ENTERO, 7),
            new Columna('talla', 'Talla', Columna::TEXTO, 6, enPdf: false),
            new Columna('invitado', 'Invitado', Columna::TEXTO, 16),
            new Columna('entrega', 'Kit', Columna::TEXTO, 12),
            new Columna('pago', 'Pago', Columna::TEXTO, 11),
            new Columna('monto', 'Monto pagado', Columna::MONEDA, 12),
            new Columna('metodo', 'Método de pago', Columna::TEXTO, 14, enPdf: false),
            new Columna('referencia', 'Referencia', Columna::TEXTO, 18, enPdf: false),
            new Columna('inscripcion', 'Inscripción', Columna::TEXTO, 12),
            new Columna('qr', 'Código QR', Columna::TEXTO, 10, enPdf: false),
            new Columna('resultado', 'Resultado', Columna::TEXTO, 14),
            new Columna('fecha', 'Fecha de inscripción', Columna::FECHA_HORA, 15, enPdf: false),
        ];
    }

    protected function filtros(): array
    {
        return [
            'estado' => [
                'etiqueta' => 'Estado de la inscripción',
                'regla' => ['nullable', 'in:' . implode(',', array_keys(self::ESTADOS))],
                'valores' => self::ESTADOS,
            ],
            'pago' => [
                'etiqueta' => 'Estado del pago',
                'regla' => ['nullable', 'in:' . implode(',', array_keys(self::PAGOS))],
                'valores' => self::PAGOS,
            ],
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
            'kit' => [
                'etiqueta' => 'Kit',
                'regla' => ['nullable', 'in:' . implode(',', array_keys(self::KITS))],
                'valores' => self::KITS,
            ],
            'invitado' => [
                'etiqueta' => 'Con invitado',
                'regla' => ['nullable', 'in:1'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $entrega = fn (bool $invitado) => $this->tabla('entrega_kit')
            ->select('estado_ek')
            ->whereColumn('entrega_kit.id_i', 'inscripcion.id_i')
            ->when($invitado, fn ($q) => $q->whereNotNull('entrega_kit.id_inv'), fn ($q) => $q->whereNull('entrega_kit.id_inv'))
            ->limit(1);

        $q = Inscripcion::query()
            ->select('inscripcion.*')
            ->addSelect(['kit_titular' => $entrega(false), 'kit_invitado' => $entrega(true)])
            ->with([
                'usuario:id_u,nombre_u,apellido_u,correo_u,documento_u,telefono_u',
                'evento:id_e,nombre_e,fecha_e',
                'categoria:id_cc,nombre_cc',
                'invitado',
                'pago',
                'qr:id_qr,id_i,estado_qr',
                'resultado:id_r,id_i,posicion_general_r,tiempo_final_r',
            ])
            ->orderByDesc('inscripcion.fecha_i')
            ->orderByDesc('inscripcion.id_i');

        $this->buscar(
            $q,
            $filtros['q'] ?? null,
            fn (Builder $b) => [$this->textoDe($b, 'id_i')],
            [
                'usuario' => fn (Builder $b) => [
                    $this->unir($b, [
                        $this->col($b, 'nombre_u'),
                        $this->col($b, 'apellido_u'),
                        $this->col($b, 'correo_u'),
                        $this->textoDe($b, 'documento_u'),
                    ]),
                ],
                'evento' => fn (Builder $b) => [$this->col($b, 'nombre_e')],
                'invitado' => fn (Builder $b) => [
                    $this->unir($b, [$this->col($b, 'nombre_inv'), $this->col($b, 'apellido_inv')]),
                ],
            ],
        );

        if (!empty($filtros['estado'])) {
            $q->where('inscripcion.estado_i', $filtros['estado']);
        }
        if (!empty($filtros['pago'])) {
            $q->whereHas('pago', fn (Builder $p) => $p->where('estado_p', $filtros['pago']));
        }
        if (!empty($filtros['evento'])) {
            $q->where('inscripcion.id_e', (int) $filtros['evento']);
        }
        if (!empty($filtros['categoria'])) {
            $q->where('inscripcion.id_cc', (int) $filtros['categoria']);
        }
        if (!empty($filtros['invitado'])) {
            $q->whereNotNull('inscripcion.id_inv');
        }

        if (!empty($filtros['kit'])) {
            $entregado = fn ($sub) => $sub->selectRaw("1")
                ->from('entrega_kit')
                ->whereColumn('entrega_kit.id_i', 'inscripcion.id_i')
                ->whereNull('entrega_kit.id_inv')
                ->where('entrega_kit.estado_ek', 'entregado');

            match ($filtros['kit']) {
                'entregado' => $q->whereExists($entregado),
                'pendiente' => $q->where('inscripcion.desea_kit_i', true)->whereNotExists($entregado),
                default => $q->where(fn (Builder $w) => $w->where('inscripcion.desea_kit_i', false)->orWhereNull('inscripcion.desea_kit_i')),
            };
        }

        if (!empty($filtros['fecha_desde']) || !empty($filtros['fecha_hasta'])) {
            $q->whereHas('evento', fn (Builder $e) => $this->entreFechas($e, 'fecha_e', $filtros));
        }

        return $q;
    }

    public function resumen(array $filtros): array
    {
        $ids = $this->consulta($filtros)->reorder()->select('inscripcion.id_i');
        $suma = Pago::query()->whereIn('id_i', $ids)->where('estado_p', 'confirmado')->sum('monto_p');

        return ['Total de pagos confirmados' => Formato::moneda($suma)];
    }

    protected function fila(Model $i, array $filtros): ?array
    {
        $titular = $i->kit_titular;
        $kit = $titular === 'entregado' ? 'Entregado'
            : ($titular === 'devolucion' ? 'Devolución'
            : ($i->desea_kit_i ? 'Pendiente' : 'Sin kit'));

        if ($i->invitado && $i->invitado->desea_kit_inv) {
            $kit .= ' · Inv.: ' . ($i->kit_invitado === 'entregado' ? 'entregado' : 'pendiente');
        }

        $r = $i->resultado;
        $inv = $i->invitado;

        return [
            'id' => $i->id_i,
            'participante' => $this->persona($i->usuario),
            'documento' => $i->usuario?->documento_u,
            'correo' => $i->usuario?->correo_u,
            'telefono' => $i->usuario?->telefono_u,
            'evento' => $i->evento?->nombre_e ?? '—',
            'fecha_evento' => $i->evento?->fecha_e,
            'categoria' => $i->categoria?->nombre_cc ?? '—',
            'dorsal' => $i->numero_dorsal_i,
            'talla' => $i->desea_kit_i ? $i->talla_camiseta_i : null,
            'invitado' => $inv ? trim($inv->nombre_inv . ' ' . $inv->apellido_inv) : '—',
            'entrega' => $kit,
            'pago' => $i->pago ? (self::PAGOS[$i->pago->estado_p] ?? Formato::humano($i->pago->estado_p)) : 'Sin pago',
            'monto' => $i->precio_pagado_i,
            'metodo' => $i->pago?->metodo_pago_p ? Formato::humano($i->pago->metodo_pago_p) : null,
            'referencia' => $i->pago?->referencia_p,
            'inscripcion' => self::ESTADOS[$i->estado_i] ?? Formato::humano($i->estado_i),
            'qr' => $i->qr ? Formato::humano($i->qr->estado_qr) : null,
            'resultado' => $r ? trim($this->posicion($r->posicion_general_r) . ' · ' . ($r->tiempo_final_r ?: 'sin tiempo'), ' ·') : '—',
            'fecha' => $i->fecha_i,
        ];
    }
}
