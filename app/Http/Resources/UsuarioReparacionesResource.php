<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioReparacionesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $nombre = implode(' ', array_filter(array_map(
            fn ($parte) => trim((string) $parte),
            [$this->nombre, $this->apellido_paterno, $this->apellido_materno]
        ), fn ($parte) => $parte !== ''));

        // La lista explícita impide exponer nuevos atributos del modelo por accidente.
        return [
            'id' => $this->id,
            'nombre' => $nombre,
            'rol' => ['id' => $this->rol->id, 'nombre' => $this->rol->nombre],
            'fraccionamiento' => [
                'id' => $this->fraccionamiento->id,
                'nombre' => $this->fraccionamiento->nombre,
            ],
        ];
    }
}
