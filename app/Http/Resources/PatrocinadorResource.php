<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatrocinadorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_p,
            'nombre' => $this->nombre_p,
            'logo' => $this->logo_p,
            'telefono' => $this->telefono_p,
            'correo' => $this->correo_p,
            'pagina_web' => $this->pagina_web_p,
            'aporte' => $this->aporte_p,
            'estado' => $this->estado_p,

            // Los datos del pivot solo existen cuando el patrocinador viene
            // cargado a través de la relación belongsToMany de un evento
            // (->withPivot('detalle', 'nivel', 'tipos_aporte')).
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