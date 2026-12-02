<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Patrocinador tal como se ve dentro de un evento. Solo lleva lo que puede
 * ver cualquier visitante: sin teléfono ni correo, que son datos de contacto
 * internos del catálogo de patrocinadores.
 */
class PatrocinadorPublicoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_p,
            'nombre' => $this->nombre_p,
            'logo' => $this->logo_p,
            'pagina_web' => $this->pagina_web_p,
            'estado' => $this->estado_p,

            // Datos del patrocinio en este evento (tabla evento_patrocinador).
            // Solo existen cuando el patrocinador viene cargado desde un evento.
            'detalle' => $this->whenPivotLoaded('evento_patrocinador', function () {
                return $this->pivot->detalle;
            }),
            'nivel' => $this->whenPivotLoaded('evento_patrocinador', function () {
                return $this->pivot->nivel;
            }),
            // Se guarda como texto separado por comas (economico,especie);
            // al frontend le llega como lista.
            'tipos_aporte' => $this->whenPivotLoaded('evento_patrocinador', function () {
                $tipos = $this->pivot->tipos_aporte;

                if (is_array($tipos)) {
                    return array_values($tipos);
                }

                return array_values(array_filter(explode(',', (string) $tipos)));
            }),
        ];
    }
}