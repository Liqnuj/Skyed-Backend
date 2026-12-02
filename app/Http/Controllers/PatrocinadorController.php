<?php

namespace App\Http\Controllers;

use App\Models\Patrocinador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Http\Requests\StorePatrocinadorRequest;
use App\Http\Requests\UpdatePatrocinadorRequest;

class PatrocinadorController extends Controller
{
    private const NIVELES = ['oro', 'plata', 'bronce', 'aliado'];

    private const TIPOS_APORTE = ['economico', 'especie', 'logistico'];

    /**
     * Listar patrocinadores.
     */
    public function index(Request $request)
    {
        $patrocinadores = Patrocinador::with('eventos')
            ->paginate($this->perPage($request));

        return response()->json($patrocinadores);
    }

    /**
     * Mostrar un patrocinador.
     */
    public function show($id)
    {
        $patrocinador = Patrocinador::with('eventos')->find($id);

        if (!$patrocinador) {
            return response()->json([
                'message' => 'Patrocinador no encontrado'
            ], 404);
        }

        return response()->json([
            'patrocinador' => $patrocinador
        ]);
    }

    /**
     * Crear un patrocinador (con los eventos que recibe, cada uno con su nivel y tipos de aporte).
     */
    public function store(StorePatrocinadorRequest $request)
    {
        $validated = $request->validated();
        $validated['estado_p'] ??= 'activo';

        $eventos = $this->validarEventos($request, false);

        $patrocinador = DB::transaction(function () use ($validated, $eventos) {
            $patrocinador = Patrocinador::create($validated);
            $this->sincronizarEventos($patrocinador, $eventos);

            return $patrocinador;
        });

        return response()->json([
            'message' => 'Patrocinador creado correctamente',
            'patrocinador' => $patrocinador->load('eventos')
        ], 201);
    }

    /**
     * Actualizar un patrocinador.
     */
    public function update(UpdatePatrocinadorRequest $request, $id)
    {
        $patrocinador = Patrocinador::find($id);

        if (!$patrocinador) {
            return response()->json([
                'message' => 'Patrocinador no encontrado'
            ], 404);
        }

        $eventos = $this->validarEventos($request, true);

        DB::transaction(function () use ($request, $patrocinador, $eventos) {
            $patrocinador->update($request->validated());
            $this->sincronizarEventos($patrocinador, $eventos);
        });

        return response()->json([
            'message' => 'Patrocinador actualizado correctamente',
            'patrocinador' => $patrocinador->fresh()->load('eventos')
        ]);
    }

    /**
     * Eliminar un patrocinador.
     */
    public function destroy($id)
    {
        $patrocinador = Patrocinador::find($id);

        if (!$patrocinador) {
            return response()->json([
                'message' => 'Patrocinador no encontrado'
            ], 404);
        }

        $patrocinador->delete();

        return response()->json([
            'message' => 'Patrocinador eliminado correctamente'
        ]);
    }

    /**
     * Asignar un patrocinador a un evento deportivo.
     */
    public function asignarEvento(Request $request, $id)
    {
        $patrocinador = Patrocinador::find($id);

        if (!$patrocinador) {
            return response()->json([
                'message' => 'Patrocinador no encontrado'
            ], 404);
        }

        $validated = $request->validate([
            'evento_id_e' => 'required|exists:eventoDeportivo,id_e',
            'detalle' => 'nullable|string|max:255',
            'nivel' => ['nullable', Rule::in(self::NIVELES)],
            'tipos_aporte' => ['nullable', 'array'],
            'tipos_aporte.*' => ['string', 'distinct', Rule::in(self::TIPOS_APORTE)],
        ]);

        $eventoId = (int) $validated['evento_id_e'];
        $relacion = $patrocinador->eventos();
        $relacion->syncWithoutDetaching([
            $eventoId => [
                'detalle' => $validated['detalle'] ?? null,
                'nivel' => $validated['nivel'] ?? null,
                'tipos_aporte' => $this->tiposComoTexto($validated['tipos_aporte'] ?? null),
            ],
        ]);

        return response()->json([
            'message' => 'Patrocinador asignado al evento correctamente',
            'patrocinador' => $patrocinador->load('eventos')
        ]);
    }

    /**
     * Desvincular un patrocinador de uno de sus eventos sin eliminar ninguno.
     */
    public function quitarEvento($id, $eventoId)
    {
        $patrocinador = Patrocinador::find($id);

        if (!$patrocinador) {
            return response()->json([
                'message' => 'Patrocinador no encontrado'
            ], 404);
        }

        if ($patrocinador->eventos()->detach($eventoId) === 0) {
            return response()->json([
                'message' => 'El patrocinador no está asignado a ese evento'
            ], 404);
        }

        return response()->json([
            'message' => 'Patrocinador desvinculado del evento correctamente',
            'patrocinador' => $patrocinador->load('eventos')
        ]);
    }

    /**
     * Valida los eventos del patrocinio: cada uno con su nivel, sus tipos de aporte y un detalle.
     * Con $parcial (actualización) si no llega la lista no se toca nada.
     */
    private function validarEventos(Request $request, bool $parcial): ?array
    {
        $opcional = $parcial ? ['sometimes'] : [];

        $validated = $request->validate([
            'eventos' => [...$opcional, 'nullable', 'array'],
            'eventos.*.evento_id_e' => ['required', 'integer', 'distinct', 'exists:eventoDeportivo,id_e'],
            'eventos.*.nivel' => ['required', Rule::in(self::NIVELES)],
            'eventos.*.tipos_aporte' => ['required', 'array', 'min:1'],
            'eventos.*.tipos_aporte.*' => ['string', 'distinct', Rule::in(self::TIPOS_APORTE)],
            'eventos.*.detalle' => ['nullable', 'string', 'max:255'],
        ]);

        return $validated['eventos'] ?? null;
    }

    /**
     * Deja asignados exactamente los eventos recibidos (agrega, actualiza y quita).
     * Si no llega la lista, no se toca nada.
     */
    private function sincronizarEventos(Patrocinador $patrocinador, ?array $eventos): void
    {
        if ($eventos === null) {
            return;
        }

        $sincronizar = [];
        foreach ($eventos as $evento) {
            $sincronizar[(int) $evento['evento_id_e']] = [
                'detalle' => $evento['detalle'] ?? null,
                'nivel' => $evento['nivel'],
                'tipos_aporte' => $this->tiposComoTexto($evento['tipos_aporte']),
            ];
        }

        $patrocinador->eventos()->sync($sincronizar);
    }

    /** ["economico", "especie"] -> "economico,especie" */
    private function tiposComoTexto(?array $tipos): ?string
    {
        return $tipos ? implode(',', array_values(array_unique($tipos))) : null;
    }
}