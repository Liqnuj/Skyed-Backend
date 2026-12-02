<?php

namespace App\Services\Reservas;

use App\Models\Reserva;
use App\Services\Reportes\Formato;
use App\Services\ReservaFlujo;
use App\Support\CamposEvento;
use App\Support\ReservaFechas;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\View;

/**
 * Comprobante de una reserva (PDF de una sola reserva, con todo lo que incluye:
 * evento, ambiente, servicios, detalles del tipo de evento, valores e historial).
 *
 * Solo muestra lo que el cliente puede ver. NUNCA incluye: notas internas, responsable,
 * compromisos, seguimiento de contactos ni la etapa interna de planificación.
 */
class ComprobanteReserva
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    private const MESES = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];

    private const ESTADOS = [
        'nueva' => ['Recibida', 'info'],
        'en_planificacion' => ['En planificación', 'aviso'],
        'reprogramada' => ['Reprogramada', 'aviso'],
        'confirmada' => ['Confirmada', 'ok'],
        'finalizada' => ['Finalizada', 'neutro'],
        'cancelada' => ['Cancelada', 'mal'],
    ];

    /** Opciones de los campos "selección" con su tilde y mayúsculas correctas. */
    private const OPCIONES = [
        'civil' => 'Civil', 'religiosa' => 'Religiosa', 'simbolica' => 'Simbólica', 'sin_ceremonia' => 'Sin ceremonia',
        'revelacion' => 'Revelación', 'nina' => 'Niña', 'nino' => 'Niño', 'sorpresa' => 'Sorpresa',
        'capacitacion' => 'Capacitación', 'reunion' => 'Reunión', 'fiesta_fin_de_ano' => 'Fiesta de fin de año',
        'lanzamiento' => 'Lanzamiento', 'otro' => 'Otro',
    ];

    private const ESTADOS_SERVICIO = [
        'pendiente' => ['Por confirmar', 'aviso'],
        'confirmado' => ['Confirmado', 'ok'],
        'no_disponible' => ['No disponible', 'mal'],
    ];

    /** Relaciones que se cargan (una sola consulta por relación, sin N+1). */
    public static function relaciones(): array
    {
        return [
            'usuario:id_u,nombre_u,apellido_u,correo_u,telefono_u,ciudad_u,tipo_documento_u,documento_u',
            'evento:id_er,nombre_er',
            'tipoEvento',
            'gestion.ambiente:id_a,nombre_a,descripcion_a,capacidad_a',
            'servicios.servicio:id_s,nombre_s',
            'seguimientos' => fn ($q) => $q->visiblesParaUsuario()
                ->select(['id_seguimiento', 'id_rese', 'fecha_actualizacion', 'comentario'])
                ->orderBy('fecha_actualizacion')->orderBy('id_seguimiento'),
        ];
    }

    public function generar(Reserva $reserva, string $generadoPor): string
    {
        $limite = (int) ini_get('memory_limit');
        if ($limite !== -1 && $limite < 256) {
            ini_set('memory_limit', '256M');
        }
        set_time_limit(60);

        $datos = $this->datos($reserva);

        $html = View::make('reservas.comprobante', [
            'd' => $datos,
            'tema' => self::TEMA,
            'logo' => $this->logo(),
            'generadoPor' => $generadoPor,
            'ahora' => Formato::ahora(),
        ])->render();

        $opciones = new Options();
        $opciones->set('defaultFont', 'DejaVu Sans');
        $opciones->set('isRemoteEnabled', false);
        $opciones->set('isPhpEnabled', false);
        $opciones->set('chroot', base_path());
        $opciones->set('fontCache', $this->carpeta('dompdf/fonts'));

        $pdf = new Dompdf($opciones);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter', 'portrait');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $fuente = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $tinta = [45 / 255, 20 / 255, 84 / 255];
        $alto = $canvas->get_height();
        $canvas->page_text(26, $alto - 17, 'SKYED · Skyed Social · Comprobante ' . $datos['codigo'], $fuente, 7, $tinta);
        $canvas->page_text($canvas->get_width() - 98, $alto - 17, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, $tinta);

        return $pdf->output();
    }

    /** Nombre del archivo: "comprobante-reserva-RES-000123.pdf". */
    public static function nombreArchivo(Reserva $reserva): string
    {
        return 'comprobante-reserva-' . self::codigo($reserva) . '.pdf';
    }

    public static function codigo(Reserva $reserva): string
    {
        return 'RES-' . str_pad((string) $reserva->id_rese, 6, '0', STR_PAD_LEFT);
    }

    /** Paleta de Skyed Social (la misma de los reportes). */
    public const TEMA = [
        'primario' => '#2d1454', 'acento' => '#9c02ae', 'linea' => '#c9a84c', 'suave' => '#f5e6ef',
        'zebra' => '#fbf5f9', 'trazo' => '#ece1ea', 'marca' => '#e8c97a',
    ];

    private function datos(Reserva $r): array
    {
        $g = $r->gestion;
        $usuario = $r->usuario;
        $tipo = $r->tipoEvento?->nombre_tipo_eves;
        $fecha = ReservaFechas::efectiva($r);
        $horas = ReservaFechas::horas($r);

        $etiquetaFecha = match ($fecha['tipo']) {
            'confirmada' => 'Fecha confirmada',
            'propuesta' => 'Fecha propuesta',
            default => 'Fecha solicitada',
        };

        $fechaTexto = $fecha['aproximada']
            ? 'Entre el ' . $this->fechaLarga($fecha['inicio']) . ' y el ' . $this->fechaLarga($fecha['fin'])
            : $this->fechaLarga($fecha['inicio']);

        $horario = null;
        if ($horas['hora_inicio']) {
            $horario = $this->hora12($horas['hora_inicio']) . ($horas['hora_fin'] ? ' a ' . $this->hora12($horas['hora_fin']) : '');
        }

        $estadoClave = ReservaFlujo::estadoVisual($r);
        [$estadoTexto, $estadoTono] = self::ESTADOS[$estadoClave] ?? [Formato::humano($estadoClave), 'neutro'];

        $total = (float) $r->total_rese;

        return [
            'codigo' => self::codigo($r),
            'estado' => ['texto' => $estadoTexto, 'tono' => $estadoTono],
            'nombre' => trim((string) $r->nombre_rese) !== '' ? trim((string) $r->nombre_rese) : ($r->evento?->nombre_er ?: 'Reserva #' . $r->id_rese),
            'tipo' => $tipo ?: 'Evento',
            'creada' => $r->creado_en_rese ? Formato::fechaHora($r->creado_en_rese) : null,
            'fecha_etiqueta' => $etiquetaFecha,
            'fecha_texto' => $fechaTexto,
            'horario' => $horario,
            'duracion' => $r->duracion_horas_rese ? $r->duracion_horas_rese . ($r->duracion_horas_rese === 1 ? ' hora' : ' horas') : null,
            'invitados' => $g?->asistentes_final ?: $r->invitados_rese,
            'ubicacion' => $r->ubicacion_rese ?: null,
            'evento_asociado' => $r->evento?->nombre_er,
            'ambiente' => $g?->ambiente ? [
                'nombre' => $g->ambiente->nombre_a,
                'capacidad' => $g->ambiente->capacidad_a,
                'descripcion' => $g->ambiente->descripcion_a,
            ] : null,
            'cliente' => [
                'nombre' => trim($usuario?->nombre_u . ' ' . $usuario?->apellido_u),
                'documento' => $usuario?->documento_u ? trim(($usuario->tipo_documento_u ? $usuario->tipo_documento_u . ' ' : '') . $usuario->documento_u) : null,
                'correo' => $usuario?->correo_u,
                'telefono' => $usuario?->telefono_u,
                'ciudad' => $usuario?->ciudad_u,
            ],
            'servicios' => $r->servicios->map(function ($s) {
                [$txt, $tono] = self::ESTADOS_SERVICIO[$s->estado] ?? [Formato::humano($s->estado), 'neutro'];

                return [
                    'nombre' => $s->nombre_servicio ?: ($s->servicio?->nombre_s ?? 'Servicio'),
                    'cantidad' => $s->cantidad,
                    'estado' => $txt,
                    'tono' => $tono,
                ];
            })->all(),
            'detalles' => $this->detallesTipo($tipo, (array) ($g?->datos_tipo ?? [])),
            'decoracion' => $this->decoracion((array) ($g?->decoracion ?? [])),
            'requerimientos' => array_filter([
                'Necesidades especiales' => $g?->necesidades_especiales,
                'Requerimientos adicionales' => $g?->requerimientos_adicionales,
            ], fn ($v) => trim((string) $v) !== ''),
            'observaciones' => trim((string) $r->Observaciones_rese) ?: null,
            'presupuesto' => (float) $r->presupuesto_rese > 0 ? Formato::moneda($r->presupuesto_rese) : null,
            'total' => $total > 0 ? Formato::moneda($total) : null,
            'historial' => $r->seguimientos->map(fn ($s) => [
                'fecha' => Formato::fechaHora($s->fecha_actualizacion),
                'texto' => $this->textoHistorial((string) $s->comentario),
            ])->take(-8)->values()->all(),
        ];
    }

    /** Campos propios del tipo de evento (novios, edad, torta…), con las mismas etiquetas del panel. */
    private function detallesTipo(?string $tipo, array $valores): array
    {
        $salida = [];
        foreach (CamposEvento::definicion(CamposEvento::grupoPara($tipo)) as $campo) {
            $v = $valores[$campo['clave']] ?? null;
            if ($v === null || $v === '' || $v === false && $campo['tipo'] !== 'booleano') {
                continue;
            }
            $salida[$campo['etiqueta']] = match ($campo['tipo']) {
                'booleano' => $v ? 'Sí' : 'No',
                'seleccion' => self::OPCIONES[(string) $v] ?? Formato::humano((string) $v),
                default => (string) $v,
            };
        }

        return $salida;
    }

    private function decoracion(array $d): array
    {
        if (empty($d['requiere'])) {
            return [];
        }

        return array_filter([
            'Tipo' => $d['tipo'] ?? null,
            'Temática' => $d['tematica'] ?? null,
            'Colores' => $d['colores'] ?? null,
            'Elementos' => $d['elementos'] ?? null,
            'Montaje' => $d['montaje'] ?? null,
        ], fn ($v) => trim((string) $v) !== '');
    }

    /** "Estado cambiado a: confirmada" → "Estado cambiado a: Confirmada". */
    private function textoHistorial(string $comentario): string
    {
        if (preg_match('/^Estado cambiado a:\s*(\w+)/iu', $comentario, $m)) {
            return 'Estado cambiado a: ' . Formato::humano(mb_strtolower($m[1]));
        }

        return $comentario;
    }

    private function fechaLarga(string $ymd): string
    {
        $f = Formato::aCarbon($ymd);
        if (! $f) {
            return '—';
        }

        return self::DIAS[(int) $f->format('w')] . ', ' . $f->format('j') . ' de '
            . self::MESES[(int) $f->format('n')] . ' de ' . $f->format('Y');
    }

    private function hora12(string $hhmm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return sprintf('%d:%02d %s', $h % 12 === 0 ? 12 : $h % 12, $m, $h < 12 ? 'a. m.' : 'p. m.');
    }

    /**
     * Logo de Skyed Social: public/img/logo-social.(png|jpg|jpeg); si no existe, logoP.png.
     * @return array{src: string, w: int, h: int}|null
     */
    private function logo(): ?array
    {
        $candidatos = [];
        foreach (['png', 'jpg', 'jpeg'] as $ext) {
            $candidatos[] = public_path("img/logo-social.{$ext}");
        }
        $candidatos[] = public_path('img/logoP.png');

        foreach ($candidatos as $ruta) {
            if (! is_file($ruta)) {
                continue;
            }
            $m = @getimagesize($ruta);
            if (! $m || ! in_array($m[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                continue;
            }
            $escala = min(40 / $m[0], 26 / $m[1]);

            return [
                'src' => 'data:' . $m['mime'] . ';base64,' . base64_encode(file_get_contents($ruta)),
                'w' => max(1, (int) round($m[0] * $escala)),
                'h' => max(1, (int) round($m[1] * $escala)),
            ];
        }

        return null;
    }

    private function carpeta(string $relativa): string
    {
        $ruta = storage_path('app/' . $relativa);
        if (! is_dir($ruta)) {
            mkdir($ruta, 0775, true);
        }

        return $ruta;
    }
}