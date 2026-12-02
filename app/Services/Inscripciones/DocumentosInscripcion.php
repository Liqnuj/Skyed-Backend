<?php

namespace App\Services\Inscripciones;

use App\Models\Inscripcion;
use App\Models\Resultado;
use App\Services\Reportes\Formato;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use RuntimeException;

/**
 * Documentos en PDF de una inscripción del Deportivo:
 *  - Comprobante de inscripción (evento, participante, pago, kit, invitado y códigos QR).
 *  - Constancia de resultado (posición, tiempo, categoría y premio).
 */
class DocumentosInscripcion
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    private const MESES = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    private const ESTADOS_INSCRIPCION = [
        'confirmada' => ['Confirmada', 'ok'],
        'pendiente' => ['Pendiente de pago', 'aviso'],
        'cancelada' => ['Cancelada', 'mal'],
    ];
    private const ESTADOS_PAGO = [
        'confirmado' => ['Pago confirmado', 'ok'],
        'pendiente' => ['Pago pendiente de validar', 'aviso'],
        'rechazado' => ['Pago rechazado', 'mal'],
        'cancelado' => ['Pago cancelado', 'mal'],
    ];
    private const METODOS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta', 'pse' => 'PSE', 'nequi' => 'Nequi'];

    public function numero(Inscripcion $i): string
    {
        return sprintf('INS-%06d', $i->id_i);
    }

    // ------------------------------------------------------------------ Comprobante

    public function comprobantePdf(Inscripcion $i): string
    {
        $html = View::make('inscripciones.comprobante', ['d' => $this->datosComprobante($i)])->render();

        return $this->renderizar($html, 'SKYED · Skyed Deportivo · Comprobante de inscripción ' . $this->numero($i));
    }

    public function datosComprobante(Inscripcion $i): array
    {
        $i->loadMissing(['usuario', 'evento.kit', 'categoria', 'invitado', 'pago', 'qr']);

        $evento = $i->evento;
        $usuario = $i->usuario;
        $inv = $i->invitado;
        $pago = $i->pago;
        $qr = $i->qr;
        $kit = $evento?->kit;

        [$estadoTxt, $estadoTono] = self::ESTADOS_INSCRIPCION[$i->estado_i] ?? [Formato::humano($i->estado_i), 'neutro'];
        $anulada = $i->estado_i === 'cancelada';

        // Estado de entrega del kit (titular e invitado).
        $entregas = DB::table('entrega_kit')->where('id_i', $i->id_i)->get();
        $entrega = fn (bool $invitado) => $entregas->first(fn ($e) => $invitado ? $e->id_inv !== null : $e->id_inv === null);
        $textoEntrega = function ($e): string {
            if ($e && $e->estado_ek === 'entregado') {
                return 'Entregado' . ($e->fecha_entrega_real_ek ? ' el ' . Formato::fecha($e->fecha_entrega_real_ek) : '');
            }

            return $e && $e->estado_ek === 'devolucion' ? 'Devuelto' : 'Pendiente de entrega';
        };

        $desglose = $i->desglose_precios;
        $lineas = [];
        foreach (['inscripcion' => 'Inscripción', 'kit' => 'Kit del participante', 'invitado' => 'Inscripción del invitado', 'kit_invitado' => 'Kit del invitado'] as $k => $etiqueta) {
            if (($desglose[$k] ?? 0) > 0) {
                $lineas[] = ['etiqueta' => $etiqueta, 'valor' => Formato::moneda($desglose[$k])];
            }
        }

        [$pagoTxt, $pagoTono] = $pago
            ? (self::ESTADOS_PAGO[$pago->estado_p] ?? [Formato::humano($pago->estado_p), 'neutro'])
            : ['Sin pago registrado', 'aviso'];

        return [
            'numero' => $this->numero($i),
            'emitido' => $this->fechaHora(Formato::ahora()),
            'logo' => $this->logo(),
            'estado' => ['texto' => $estadoTxt, 'tono' => $estadoTono],
            'anulada' => $anulada,
            'evento' => [
                'nombre' => $evento?->nombre_e ?? '—',
                'fecha' => $this->fechaLarga($evento?->fecha_e),
                'hora' => $this->hora($evento?->hora_e),
                'lugar' => $evento?->ubicacion_e ?? '—',
                'tipo' => $evento?->categoria_e ? strtoupper($evento->categoria_e) : null,
                'distancia' => $evento?->distancia_e,
                'desnivel' => $evento?->desnivel_e,
            ],
            'categoria' => $i->categoria?->nombre_cc,
            'categoriaDistancia' => $i->categoria?->distancia_cc,
            'dorsal' => $i->numero_dorsal_i,
            'participante' => [
                'nombre' => trim(($usuario->nombre_u ?? '') . ' ' . ($usuario->apellido_u ?? '')) ?: '—',
                'documento' => trim(($usuario->tipo_documento_u ?? '') . ' ' . ($usuario->documento_u ?? '')) ?: '—',
                'correo' => $usuario->correo_u ?? '—',
                'telefono' => $usuario->telefono_u ?? '—',
                'ciudad' => $usuario->ciudad_u ?? null,
                'inscrito' => $this->fechaHora($i->fecha_i),
            ],
            'invitado' => $inv ? [
                'nombre' => trim($inv->nombre_inv . ' ' . $inv->apellido_inv),
                'documento' => trim(($inv->tipo_documento ?? '') . ' ' . ($inv->documento_inv ?? '')),
                'dorsal' => $inv->numero_dorsal_inv,
                'kit' => $inv->desea_kit_inv ? 'Talla ' . ($inv->talla_kit_inv ?: '—') . ' · ' . $textoEntrega($entrega(true)) : 'Sin kit',
            ] : null,
            'kit' => $i->desea_kit_i ? [
                'nombre' => $kit?->nombre_k,
                'talla' => $i->talla_camiseta_i ?: '—',
                'estado' => $textoEntrega($entrega(false)),
                'lugar' => $kit?->lugar_entrega_k,
                'fecha' => $kit?->fecha_entrega_k ? $this->fechaLarga($kit->fecha_entrega_k) : null,
                'contenido' => $kit?->contenido_k,
            ] : null,
            'pago' => [
                'estado' => ['texto' => $pagoTxt, 'tono' => $pagoTono],
                'metodo' => $pago?->metodo_pago_p ? (self::METODOS[strtolower($pago->metodo_pago_p)] ?? Formato::humano($pago->metodo_pago_p)) : null,
                'referencia' => $pago?->referencia_p,
                'fecha' => $pago?->fecha_p ? Formato::fechaHora($pago->fecha_p) : null,
                'lineas' => $lineas,
                'total' => Formato::moneda($i->precio_pagado_i ?? 0),
            ],
            // Una inscripción cancelada no muestra códigos: ya no sirven para entrar.
            'qr' => (!$anulada && $qr?->codigo_qr) ? [
                'entrada' => $this->qr($qr->codigo_qr),
                'codigoEntrada' => $qr->codigo_qr,
                'kit' => $qr->codigo_kit_qr ? $this->qr($qr->codigo_kit_qr) : null,
                'codigoKit' => $qr->codigo_kit_qr,
                'usos' => ((int) ($qr->usos_realizados_qr ?? 0)) . ' de ' . ((int) ($qr->usos_permitidos_qr ?: 1)),
            ] : null,
        ];
    }

    // ------------------------------------------------------------------ Constancia

    /** El resultado oficial de la inscripción, o null si todavía no hay. */
    public function resultadoOficial(Inscripcion $i): ?Resultado
    {
        return Resultado::query()
            ->where('id_i', $i->id_i)
            ->where('estado_r', 'oficial')
            ->first();
    }

    public function constanciaPdf(Inscripcion $i): string
    {
        $resultado = $this->resultadoOficial($i);
        if (!$resultado) {
            throw new RuntimeException('Esta inscripción todavía no tiene un resultado oficial.');
        }

        $html = View::make('inscripciones.constancia', ['d' => $this->datosConstancia($i, $resultado)])->render();

        return $this->renderizar($html, 'SKYED · Skyed Deportivo · Constancia de resultado ' . $this->numero($i));
    }

    public function datosConstancia(Inscripcion $i, Resultado $r): array
    {
        $i->loadMissing(['usuario', 'evento', 'categoria']);
        $r->loadMissing(['categoriaResultado.categoria', 'premio']);

        $total = Resultado::query()
            ->join('inscripcion as ins', 'ins.id_i', '=', 'resultado.id_i')
            ->where('ins.id_e', $i->id_e)
            ->where('resultado.estado_r', 'oficial')
            ->count();

        $usuario = $i->usuario;
        $cat = $r->categoriaResultado;

        return [
            'numero' => $this->numero($i),
            'emitido' => $this->fechaHora(Formato::ahora()),
            'logo' => $this->logo(),
            'participante' => trim(($usuario->nombre_u ?? '') . ' ' . ($usuario->apellido_u ?? '')) ?: '—',
            'documento' => trim(($usuario->tipo_documento_u ?? '') . ' ' . ($usuario->documento_u ?? '')),
            'evento' => $i->evento?->nombre_e ?? '—',
            'fecha' => $this->fechaLarga($i->evento?->fecha_e),
            'lugar' => $i->evento?->ubicacion_e,
            'dorsal' => $i->numero_dorsal_i,
            'posicion' => $r->posicion_general_r,
            'totalClasificados' => $total,
            'tiempo' => $this->tiempo($r->tiempo_final_r),
            'categoria' => $cat?->categoria?->nombre_cc ?? $i->categoria?->nombre_cc,
            'posicionCategoria' => $cat?->posicion_categoria,
            'premio' => $r->premio ? [
                'nombre' => $r->premio->nombre_premio,
                'descripcion' => $r->premio->descripcion_premio,
            ] : null,
            'podio' => $r->posicion_general_r !== null && $r->posicion_general_r <= 3,
        ];
    }

    // ------------------------------------------------------------------ Utilidades

    public function nombreArchivo(string $tipo, Inscripcion $i): string
    {
        return $tipo . '-' . $this->numero($i) . '.pdf';
    }

    /** QR como imagen SVG lista para incrustar en el PDF (no usa servicios externos). */
    private function qr(string $texto): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(260, 1), new SvgImageBackEnd())))->writeString($texto);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function renderizar(string $html, string $pie): string
    {
        $carpeta = function (string $relativa): string {
            $ruta = storage_path('app/' . $relativa);
            if (!is_dir($ruta)) {
                @mkdir($ruta, 0775, true);
            }

            return $ruta;
        };

        $opciones = new Options();
        $opciones->set('defaultFont', 'DejaVu Sans');
        $opciones->set('isRemoteEnabled', false);
        $opciones->set('isPhpEnabled', false);
        $opciones->set('isHtml5ParserEnabled', true);
        $opciones->set('tempDir', $carpeta('dompdf/tmp'));
        $opciones->set('fontCache', $carpeta('dompdf/fonts'));
        $opciones->set('chroot', base_path());

        $pdf = new Dompdf($opciones);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter', 'portrait');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $fuente = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(34, $canvas->get_height() - 22, $pie, $fuente, 6.8, [0.035, 0.114, 0.212]);

        return $pdf->output();
    }

    /** Logo del Deportivo (img/logo-deportivo.*), con el logo general como respaldo. */
    private function logo(): ?array
    {
        $candidatos = [];
        foreach (['png', 'jpg', 'jpeg'] as $ext) {
            $candidatos[] = public_path("img/logo-deportivo.{$ext}");
        }
        $candidatos[] = public_path('img/logoP.png');

        foreach ($candidatos as $ruta) {
            if (!is_file($ruta)) {
                continue;
            }
            $m = @getimagesize($ruta);
            if (!$m || !in_array($m[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                continue;
            }
            $escala = min(58 / $m[0], 40 / $m[1]);

            return [
                'src' => 'data:' . $m['mime'] . ';base64,' . base64_encode(file_get_contents($ruta)),
                'w' => max(1, (int) round($m[0] * $escala)),
                'h' => max(1, (int) round($m[1] * $escala)),
            ];
        }

        return null;
    }

    private function fechaLarga(mixed $valor): string
    {
        $f = Formato::aCarbon($valor, null);
        if (!$f) {
            return '—';
        }

        return self::DIAS[(int) $f->format('w')] . ', ' . (int) $f->format('j') . ' de ' . self::MESES[(int) $f->format('n')] . ' de ' . $f->format('Y');
    }

    private function fechaHora(mixed $valor): string
    {
        $f = Formato::aCarbon($valor);
        if (!$f) {
            return '—';
        }
        $f = $f->setTimezone(Formato::ZONA);

        return (int) $f->format('j') . ' de ' . self::MESES[(int) $f->format('n')] . ' de ' . $f->format('Y') . ', ' . $f->format('g:i a');
    }

    private function hora(?string $hora): ?string
    {
        if (!$hora) {
            return null;
        }
        $t = strtotime($hora);

        return $t ? date('g:i a', $t) : $hora;
    }

    /** "01:12:30" → "1 h 12 min 30 s". */
    private function tiempo(?string $t): string
    {
        if (!$t || !preg_match('/^(\d+):(\d{2}):(\d{2})/', $t, $m)) {
            return $t ?: '—';
        }

        return ((int) $m[1] > 0 ? (int) $m[1] . ' h ' : '') . (int) $m[2] . ' min ' . (int) $m[3] . ' s';
    }
}
