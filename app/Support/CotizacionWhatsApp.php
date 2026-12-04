<?php

namespace App\Support;

use App\Models\Reserva;
use Carbon\Carbon;

/**
 * Mensaje de WhatsApp con toda la cotización social, para el equipo de
 * logística. SKYED no maneja dinero: la cotización se guarda en la base de
 * datos (para el panel del administrador) y además se envía por WhatsApp.
 *
 * El número se configura con SKYED_WHATSAPP_LOGISTICA en el .env
 * (código de país + número, sin "+", espacios ni guiones).
 */
class CotizacionWhatsApp
{
    public const PRESUPUESTO_MINIMO = 5000000;

    public static function numero(): string
    {
        return preg_replace('/\D/', '', (string) config('services.whatsapp_logistica')) ?: '573177037517';
    }

    /**
     * @param  array{nombre?:string,apellido?:string,telefono?:string,correo?:string}  $contacto
     * @param  array<int,string>  $servicios
     */
    public static function mensaje(Reserva $reserva, array $contacto, array $servicios): string
    {
        $dinero = fn ($v) => '$' . number_format((float) $v, 0, ',', '.') . ' COP';
        $fecha = fn ($f) => $f ? Carbon::parse($f)->locale('es')->translatedFormat('j \d\e F \d\e Y') : null;

        $tipo = $reserva->tipoEvento?->nombre_tipo_eves ?? 'Evento';
        if ($reserva->tipo_evento_otro_rese) {
            $tipo = 'Otro: ' . $reserva->tipo_evento_otro_rese;
        }

        $cuando = $reserva->fecha_hasta_rese
            ? 'Entre el ' . $fecha($reserva->fecha_evento_rese) . ' y el ' . $fecha($reserva->fecha_hasta_rese) . ' (fecha flexible)'
            : $fecha($reserva->fecha_evento_rese);

        $nombre = trim(($contacto['nombre'] ?? '') . ' ' . ($contacto['apellido'] ?? ''));

        $lineas = [
            '*Nueva cotización · SKYED Social*',
            'Solicitud N.º ' . $reserva->id_rese,
            '━━━━━━━━━━━━━━━━━━',
            '*Cliente*',
            '• Nombre: ' . ($nombre !== '' ? $nombre : 'Sin nombre'),
            ! empty($contacto['telefono']) ? '• Teléfono / WhatsApp: ' . $contacto['telefono'] : null,
            ! empty($contacto['correo']) ? '• Correo: ' . $contacto['correo'] : null,
            '',
            '*Evento*',
            '• Tipo: ' . $tipo,
            '• Fecha: ' . $cuando,
            $reserva->hora_aprox_rese ? '• Hora aproximada: ' . substr((string) $reserva->hora_aprox_rese, 0, 5) : null,
            $reserva->duracion_horas_rese ? '• Duración: ' . $reserva->duracion_horas_rese . ' horas' : null,
            '• Invitados: ' . $reserva->invitados_rese,
            '• Ubicación: ' . $reserva->ubicacion_rese,
            '• Presupuesto aproximado: ' . $dinero($reserva->presupuesto_rese),
            $servicios ? '• Servicios de interés: ' . implode(', ', $servicios) : null,
        ];

        $vision = trim((string) $reserva->Observaciones_rese);
        if ($vision !== '') {
            $lineas[] = '';
            $lineas[] = '*Lo que imagina el cliente*';
            foreach (preg_split('/\r?\n/', $vision) as $linea) {
                $lineas[] = '> ' . $linea;
            }
        }

        $lineas[] = '';
        $lineas[] = '_Enviada el ' . now('America/Bogota')->locale('es')->translatedFormat('j \d\e F \d\e Y, g:i a') . '. También quedó guardada en el panel de administración de SKYED._';

        return implode("\n", array_filter($lineas, fn ($l) => $l !== null));
    }

    /** Enlace que abre WhatsApp con el mensaje listo (api.whatsapp.com conserva bien los emojis y tildes). */
    public static function enlace(string $mensaje): string
    {
        return 'https://api.whatsapp.com/send?phone=' . self::numero() . '&text=' . rawurlencode($mensaje);
    }
}
