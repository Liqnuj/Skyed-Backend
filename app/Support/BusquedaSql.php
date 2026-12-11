<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Búsqueda de texto en la base de datos sin distinguir mayúsculas ni tildes,
 * palabra por palabra ("sofia ramirez" encuentra a "Sofía Ramírez León").
 *
 * En PostgreSQL se quitan las tildes con translate() (no necesita la
 * extensión unaccent). En SQLite (pruebas) solo se comparan en minúsculas.
 */
class BusquedaSql
{
    private const CON_TILDE = 'áéíóúüñàèìòùäëïö';
    private const SIN_TILDE = 'aeiouunaeiouaeio';

    /** @return string[] palabras de la búsqueda, en minúsculas y sin tildes (máximo 6) */
    public static function palabras(string $texto): array
    {
        $limpio = Str::ascii(mb_strtolower(trim($texto)));
        $palabras = preg_split('/\s+/', $limpio, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($palabras)), 0, 6);
    }

    /** Expresión SQL de una columna en minúsculas y sin tildes. */
    public static function columna(string $expresion): string
    {
        return DB::getDriverName() === 'pgsql'
            ? "translate(lower({$expresion}), '" . self::CON_TILDE . "', '" . self::SIN_TILDE . "')"
            : "lower({$expresion})";
    }

    /** Patrón LIKE "%palabra%" con los comodines escapados (se usa con ESCAPE '!'). */
    public static function patron(string $palabra): string
    {
        return '%' . strtr($palabra, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
