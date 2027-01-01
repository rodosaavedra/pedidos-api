<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'descripcion' => $this->descripcion,
            'precio' => (float) ($this->precio_venta ?? 0),
            'precio_venta' => (float) ($this->precio_venta ?? 0),
            'imagen' => $this->imagen,
            'stock' => (int) ($this->stock_total ?? 0),
            'categoria' => $this->id_categoria ? [
                'id' => $this->id_categoria,
                'nombre' => $this->categoria_nombre,
            ] : null,
            'marca' => $this->id_marca ? [
                'id' => $this->id_marca,
                'nombre' => $this->marca_nombre,
            ] : null,
        ];
    }
}
