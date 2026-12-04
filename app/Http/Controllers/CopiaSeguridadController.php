<?php

namespace App\Http\Controllers;

use App\Models\CopiaSeguridad;
use App\Support\CatalogoCopias;
use App\Support\GestorCopias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Copias de seguridad del panel de administración.
 *
 * Las copias son GENERALES: siempre guardan todos los datos de SKYED (los dos
 * módulos y el sistema). Cualquier administrador puede crearlas y descargarlas;
 * restaurarlas o eliminarlas solo lo puede hacer el super administrador, porque
 * la restauración reemplaza los datos de los dos módulos a la vez.
 */
class CopiaSeguridadController extends Controller
{
    /** Las copias guardadas y lo que incluye una copia general. */
    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();
        if (!CatalogoCopias::puedeVer($usuario)) {
            return $this->sinPermiso();
        }

        $copias = CopiaSeguridad::with('autor:id_u,nombre_u,apellido_u')
            ->orderByDesc('fecha_cs')
            ->orderByDesc('id_cs')
            ->limit(200)
            ->get()
            ->map(fn (CopiaSeguridad $c) => $this->presentar($c));

        return response()->json([
            'grupos' => CatalogoCopias::paraMostrar($usuario),
            'copias' => $copias,
            'es_super' => $usuario->esSuperAdmin(),
            'puede_restaurar' => CatalogoCopias::puedeRestaurar($usuario),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $copia = $this->copiaAccesible($request, $id);
        if ($copia instanceof JsonResponse) {
            return $copia;
        }

        return response()->json(['copia' => $this->presentar($copia->load('autor:id_u,nombre_u,apellido_u'))]);
    }

    /** Crea una copia general de todos los datos. */
    public function store(Request $request): JsonResponse
    {
        if (!CatalogoCopias::puedeVer($request->user())) {
            return $this->sinPermiso();
        }

        try {
            $copia = GestorCopias::crear(null, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }

        return response()->json([
            'message' => 'Copia de seguridad general creada correctamente',
            'copia' => $this->presentar($copia->load('autor:id_u,nombre_u,apellido_u')),
        ], 201);
    }

    /** Descarga el archivo. Solo por aquí: la carpeta no es accesible por URL. */
    public function descargar(Request $request, $id): Response
    {
        $copia = $this->copiaAccesible($request, $id);
        if ($copia instanceof JsonResponse) {
            return $copia;
        }

        if (!GestorCopias::archivoDisponible($copia)) {
            return response()->json(['message' => 'El archivo de esta copia ya no está en el servidor.'], 404);
        }

        Log::info('Copia de seguridad descargada', ['copia' => $copia->id_cs, 'usuario' => $request->user()->id_u]);

        return Storage::disk('local')->download($copia->archivo_cs, basename($copia->archivo_cs));
    }

    /**
     * Restaura una copia general: TODOS los datos actuales se borran y se
     * reemplazan por los de la copia. Pide escribir RESTAURAR para evitar accidentes.
     */
    public function restaurar(Request $request, $id): JsonResponse
    {
        $copia = $this->copiaAccesible($request, $id);
        if ($copia instanceof JsonResponse) {
            return $copia;
        }

        if (!CatalogoCopias::puedeRestaurar($request->user())) {
            return response()->json([
                'message' => 'Solo el super administrador puede restaurar una copia, porque reemplaza los datos de los dos módulos.',
            ], 403);
        }

        $request->validate(['confirmacion' => 'required|string|in:RESTAURAR'], [
            'confirmacion.required' => 'Escribe RESTAURAR para confirmar.',
            'confirmacion.in' => 'Escribe RESTAURAR para confirmar.',
        ]);

        try {
            $resultado = GestorCopias::restaurar($copia, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "Copia restaurada: los datos actuales se reemplazaron por los {$resultado['registros']} registros de la copia.",
            'registros' => $resultado['registros'],
            'tablas' => $resultado['tablas'],
            'copia_previa' => $this->presentar($resultado['copia_previa']->load('autor:id_u,nombre_u,apellido_u')),
        ]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $copia = $this->copiaAccesible($request, $id);
        if ($copia instanceof JsonResponse) {
            return $copia;
        }

        if (!CatalogoCopias::puedeRestaurar($request->user())) {
            return response()->json(['message' => 'Solo el super administrador puede eliminar copias de seguridad.'], 403);
        }

        GestorCopias::eliminar($copia);
        Log::info('Copia de seguridad eliminada', ['copia' => $id, 'usuario' => $request->user()->id_u]);

        return response()->json(['message' => 'Copia de seguridad eliminada']);
    }

    private function copiaAccesible(Request $request, $id): CopiaSeguridad|JsonResponse
    {
        if (!CatalogoCopias::puedeVer($request->user())) {
            return $this->sinPermiso();
        }

        $copia = CopiaSeguridad::find($id);

        return $copia ?: response()->json(['message' => 'Copia de seguridad no encontrada'], 404);
    }

    private function sinPermiso(): JsonResponse
    {
        return response()->json(['message' => 'Solo los administradores pueden manejar las copias de seguridad.'], 403);
    }

    private function presentar(CopiaSeguridad $c): array
    {
        return [
            'id' => $c->id_cs,
            'fecha' => $c->fecha_cs?->toIso8601String(),
            'alcance' => $c->alcance_cs,
            // Las copias por módulo son del formato anterior: se pueden descargar, no restaurar.
            'restaurable' => $c->alcance_cs === 'general',
            'conjuntos' => CatalogoCopias::nombres($c->conjuntos_cs ?? []),
            'tamano' => $c->tamano_cs,
            'registros' => $c->registros_cs,
            'origen' => $c->origen_cs,
            'autor' => $c->autor ? trim("{$c->autor->nombre_u} {$c->autor->apellido_u}") : 'Sistema',
            'archivo' => $c->archivo_cs ? basename($c->archivo_cs) : null,
            'disponible' => GestorCopias::archivoDisponible($c),
        ];
    }
}
