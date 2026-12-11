<?php

namespace App\Support;

use App\Models\AyudaArticulo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Respuestas de SKAI cuando ningún servicio de IA está disponible (sin clave
 * configurada, clave revocada, cuota agotada o sin internet).
 *
 * En lugar de mostrar un error, SKAI responde con lo que ya sabe SKYED:
 * los artículos del Centro de Ayuda que mejor coinciden con la pregunta y
 * los próximos eventos reales. Así el asistente nunca queda "muerto".
 */
class SkaiSinConexion
{
    private const SALUDOS = '/^(?:hola|holi|buenas|buenos dias|buenas tardes|buenas noches|hey|que tal|saludos)\b/u';
    private const GRACIAS = '/\b(?:gracias|muchas gracias|te agradezco|listo gracias)\b/u';
    private const DESPEDIDAS = '/^(?:chao|adios|hasta luego|nos vemos|bye)\b/u';
    private const EVENTOS = '/\b(?:evento|eventos|carrera|carreras|competencia|competencias|rodada|rodadas|proximo|proximos|fecha|fechas)\b/u';

    /**
     * @param  array{deportivos: \Illuminate\Support\Collection, sociales: \Illuminate\Support\Collection}  $eventos
     */
    public static function responder(string $mensaje, string $contexto, ?User $usuario, array $eventos): string
    {
        $texto = BuscadorAyuda::normalizar($mensaje);
        $nombre = $usuario?->nombre_u ? ' ' . trim((string) $usuario->nombre_u) : '';

        if (preg_match(self::GRACIAS, $texto)) {
            return "¡Con gusto{$nombre}! Si necesitas algo más de SKYED, aquí estoy.";
        }

        if (preg_match(self::DESPEDIDAS, $texto)) {
            return "¡Hasta pronto{$nombre}! Que disfrutes SKYED.";
        }

        // Un saludo solo ("hola", "buenas tardes"): presentación corta.
        if (preg_match(self::SALUDOS, $texto) && count(BuscadorAyuda::raices($mensaje)) <= 1) {
            return "¡Hola{$nombre}! Soy SKAI, el asistente de SKYED. Puedo guiarte para inscribirte a un evento, reservar, "
                . "usar tu perfil o tu panel. Cuéntame qué necesitas.\n"
                . self::botonesDelModulo($contexto);
        }

        // Las preguntas más frecuentes tienen una respuesta guiada (pasos de la
        // guía de SKAI en SkaiConocimiento::guiasPublicas()).
        $guiada = self::respuestaGuiada($texto);
        if ($guiada !== null) {
            return $guiada;
        }

        $partes = [];

        // "¿Qué eventos hay?" -> primero los eventos; "¿cómo...?" -> primero la guía.
        $preguntaPorEventos = preg_match(self::EVENTOS, $texto) === 1;
        $eventosPrimero = $preguntaPorEventos && preg_match('/\b(?:proximo|proximos|cuando|cuales|que eventos|hay eventos|fechas?)\b/u', $texto) === 1;

        if ($eventosPrimero) {
            $partes[] = self::listaEventos($contexto, $eventos);
        }

        $articulos = self::articulos($mensaje, $contexto, $usuario);
        if ($articulos !== '') {
            $partes[] = $articulos;
        }

        if ($preguntaPorEventos && !$eventosPrimero) {
            $partes[] = self::listaEventos($contexto, $eventos);
        }

        if ($partes === []) {
            return 'No encontré una respuesta exacta para eso. Prueba con otras palabras (por ejemplo "cómo me inscribo" '
                . "o \"cómo reservo\") o revisa el Centro de Ayuda, donde están todas las guías de SKYED.\n"
                . self::botonAyuda($contexto, 'Ir al Centro de Ayuda') . "\n"
                . self::botonesDelModulo($contexto, 1);
        }

        return implode("\n\n", $partes);
    }

    /** Hasta 2 artículos del Centro de Ayuda con su resumen y un botón para leerlos. */
    private static function articulos(string $mensaje, string $contexto, ?User $usuario): string
    {
        try {
            $candidatos = AyudaArticulo::query()
                ->visiblesPara($usuario)
                ->deModulo($contexto === 'general' ? null : $contexto)
                ->ordenados()
                ->get(['id_aya', 'id_ayc', 'titulo_aya', 'slug_aya', 'resumen_aya', 'contenido_aya', 'palabras_clave_aya', 'modulo_aya']);
        } catch (Throwable) {
            return '';
        }

        $encontrados = BuscadorAyuda::buscar($candidatos, $mensaje, 2);
        if ($encontrados->isEmpty()) {
            return '';
        }

        $bloques = $encontrados->map(function (AyudaArticulo $a) use ($contexto) {
            $resumen = trim((string) $a->resumen_aya);

            return "**{$a->titulo_aya}**" . ($resumen !== '' ? "\n{$resumen}" : '') . "\n"
                . "[[Leer la guía|" . self::rutaAyuda($contexto) . "/articulo/{$a->slug_aya}]]";
        });

        return "Esto te puede servir, del Centro de Ayuda de SKYED:\n\n" . $bloques->implode("\n\n");
    }

    /** Próximos eventos reales del módulo (o de ambos en la página principal). */
    private static function listaEventos(string $contexto, array $eventos): string
    {
        $lineas = [];

        if ($contexto !== 'social') {
            foreach ($eventos['deportivos']->take(3) as $e) {
                $fecha = $e->fecha_e ? Carbon::parse($e->fecha_e)->locale('es')->translatedFormat('j \d\e F') : 'fecha por confirmar';
                $lineas[] = "**{$e->nombre_e}** · {$fecha}\n[[Ver evento|/deportivo/eventos/{$e->id_e}]]";
            }
        }

        if ($contexto !== 'deportivo') {
            foreach ($eventos['sociales']->take(3) as $e) {
                $lineas[] = "**{$e->nombre_er}**";
            }
            if ($eventos['sociales']->isNotEmpty()) {
                $lineas[] = '[[Ver eventos sociales|/social/eventos]]';
            }
        }

        if ($lineas === []) {
            return $contexto === 'social'
                ? "Por ahora no hay eventos sociales publicados.\n[[Reservar mi evento|/social/reservar]]"
                : "Por ahora no hay eventos próximos publicados.\n[[Ver eventos|/deportivo/eventos]]";
        }

        return "Estos son los próximos eventos:\n\n" . implode("\n\n", $lineas);
    }

    private static function rutaAyuda(string $contexto): string
    {
        return match ($contexto) {
            'social' => '/social/ayuda',
            'deportivo' => '/deportivo/ayuda',
            default => '/ayuda',
        };
    }

    private static function botonAyuda(string $contexto, string $texto): string
    {
        return "[[{$texto}|" . self::rutaAyuda($contexto) . ']]';
    }

    private static function botonesDelModulo(string $contexto, int $maximo = 2): string
    {
        $botones = match ($contexto) {
            'social' => ['[[Ver eventos sociales|/social/eventos]]', '[[Reservar mi evento|/social/reservar]]'],
            'deportivo' => ['[[Ver eventos|/deportivo/eventos]]', '[[Ver resultados|/deportivo/resultados]]'],
            default => ['[[SKYED Deportivo|/deportivo]]', '[[SKYED Social|/social]]'],
        };

        return implode("\n", array_slice($botones, 0, $maximo));
    }

    /** Pasos para las preguntas más comunes, o null si no es una de ellas. */
    private static function respuestaGuiada(string $texto): ?string
    {
        $consultaOCancela = preg_match('/\b(?:mis|ver|consultar|cancelar|cancelo|estado|seguimiento)\b/u', $texto);

        if (preg_match('/\b(?:olvide|recuperar|recupero|restablecer|cambiar|cambio)\b.*\bcontrasena\b|\bcontrasena\b.*\b(?:olvide|olvidada)\b/u', $texto)) {
            return "Para recuperar tu contraseña:\n"
                . "1. En el inicio de sesión pulsa **¿Olvidaste tu contraseña?**\n"
                . "2. Escribe el correo con el que te registraste y pulsa **Enviar código**.\n"
                . "3. Escribe el código de 6 dígitos que llega a tu correo.\n"
                . "4. Crea tu contraseña nueva (mayúscula, minúscula, número y 8 caracteres) y guárdala.\n"
                . "[[Recuperar contraseña|/recuperar]]";
        }

        if (preg_match('/\b(?:crear|crea|creo|abrir|hacer)\b.*\bcuenta\b|\bregistrarme\b|\bregistro\b/u', $texto)) {
            return "Para crear tu cuenta gratis:\n"
                . "1. Pulsa **Regístrate gratis** en el inicio de sesión.\n"
                . "2. Llena tu documento, nombre, correo, teléfono, fecha de nacimiento y una contraseña segura.\n"
                . "3. Acepta los términos y escribe los caracteres de **No soy un robot**.\n"
                . "4. Pulsa **Crear cuenta** y ya puedes inscribirte o reservar.\n"
                . "[[Crear cuenta|/registro]]";
        }

        if (!$consultaOCancela && preg_match('/\b(?:reserv\w*|cotiz\w*)\b/u', $texto)) {
            return "Para solicitar tu reserva o cotización:\n"
                . "1. Inicia sesión.\n"
                . "2. Pulsa **Reservar ahora** (o **Cotizar** en un evento).\n"
                . "3. Llena tus datos, el **Tipo de evento**, la **Fecha estimada**, el **N° de invitados**, la **Ubicación** y el **Presupuesto aprox.**\n"
                . "4. Pulsa **Enviar solicitud**: queda pendiente mientras el equipo la revisa y te confirma.\n"
                . "Luego puedes ver el seguimiento en tu perfil, pestaña **Reservas**.\n"
                . "[[Reservar mi evento|/social/reservar]]";
        }

        if (!$consultaOCancela && preg_match('/\binscrib\w*|\binscripcion\w*/u', $texto)) {
            return "Para inscribirte a un evento deportivo:\n"
                . "1. Inicia sesión.\n"
                . "2. Ve a **Eventos**, abre el evento y pulsa **Inscribirme**.\n"
                . "3. Revisa tus datos, el contacto de emergencia, la **categoría** y si quieres el kit (con su talla).\n"
                . "4. Elige el pago (**Transferencia**, **Nequi / Daviplata** o **Efectivo**) y sube el comprobante si aplica.\n"
                . "5. Confirma: recibes tu código QR en **Ver mi entrada** y en tu correo.\n"
                . "[[Ver eventos|/deportivo/eventos]]";
        }

        if (preg_match('/\b(?:pqr|pqrs|queja|reclamo|peticion|sugerencia)\b/u', $texto) && !$consultaOCancela) {
            return "Para radicar una PQRS:\n"
                . "1. Entra a **PQRS** en el menú de SkyedSocial.\n"
                . "2. Elige el tipo: **Petición**, **Queja**, **Reclamo** o **Sugerencia**.\n"
                . "3. Escribe el **Asunto** y la **Descripción detallada**.\n"
                . "4. Pulsa **Radicar solicitud** y guarda tu número de radicado.\n"
                . "La respuesta la ves en tu perfil, pestaña **PQRS**.\n"
                . "[[Radicar PQRS|/social/pqr]]";
        }

        return null;
    }
}
