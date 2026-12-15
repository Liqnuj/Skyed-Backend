<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * El servidor (Linux) distingue mayúsculas y minúsculas en los nombres de
 * archivo; Windows no. Si un archivo se llama "Notificacionservice.php" pero
 * su clase es "NotificacionService", en local todo funciona y en producción
 * sale "Class not found" (error 500). Esta prueba lo detecta antes de desplegar.
 */
class NombresDeArchivoTest extends TestCase
{
    public function test_cada_archivo_de_app_se_llama_igual_que_su_clase(): void
    {
        $raiz = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app';
        $errores = [];

        $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz));
        foreach ($archivos as $archivo) {
            if ($archivo->getExtension() !== 'php') {
                continue;
            }
            $codigo = file_get_contents($archivo->getPathname());
            if (!preg_match('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum)\s+(\w+)/m', $codigo, $clase)) {
                continue;
            }

            $relativo = substr($archivo->getPathname(), strlen($raiz) + 1);
            $carpetas = array_slice(explode(DIRECTORY_SEPARATOR, $relativo), 0, -1);
            $esperado = implode('\\', array_merge(['App'], $carpetas));
            preg_match('/^namespace\s+([^;]+);/m', $codigo, $espacio);

            if ($archivo->getBasename('.php') !== $clase[1]) {
                $errores[] = "{$relativo}: el archivo debe llamarse {$clase[1]}.php";
            }
            if (($espacio[1] ?? '') !== $esperado) {
                $errores[] = "{$relativo}: el namespace debe ser {$esperado}";
            }
        }

        $this->assertSame([], $errores, "Nombres que fallarían en el servidor Linux:\n" . implode("\n", $errores));
    }
}
