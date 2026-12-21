<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarCompraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codigo' => ['nullable', 'integer'],
            'id_proveedor' => ['required', 'integer', 'exists:proveedores,id'],
            'id_responsable' => ['required', 'integer'],
            'usuario' => ['nullable', 'string', 'max:25'],
            'id_local' => ['required', 'integer'],
            'id_almacen' => ['required', 'integer'],
            'metodo_pago' => ['required', 'in:Efectivo,Credito'],
            'tiempo_credito' => ['required_if:metodo_pago,Credito', 'integer', 'min:0'],
            'neto' => ['nullable', 'numeric', 'gte:0'],
            'total' => ['required', 'numeric', 'gte:0'],
            'impuesto' => ['nullable', 'numeric'],
            'descuento' => ['nullable', 'numeric', 'gte:0'],
            'desc_porc' => ['nullable', 'numeric', 'gte:0'],
            'glosa' => ['nullable', 'string'],
            'fecharemi' => ['nullable', 'date'],
            'notaremi' => ['nullable', 'integer'],

            'productos_detalle' => ['required', 'array', 'min:1'],
            'productos_detalle.*.id' => ['required', 'integer'],
            'productos_detalle.*.codigo' => ['nullable', 'string'],
            'productos_detalle.*.descripcion' => ['required', 'string'],
            'productos_detalle.*.cantidad' => ['required', 'integer', 'min:1'],
            'productos_detalle.*.precio_compra' => ['nullable', 'numeric', 'gte:0'],
            'productos_detalle.*.precio_venta' => ['nullable', 'numeric', 'gte:0'],
            'productos_detalle.*.precio' => ['nullable', 'numeric', 'gte:0'],
            'productos_detalle.*.descuento' => ['nullable', 'numeric', 'gte:0'],
            'productos_detalle.*.importe' => ['required', 'numeric', 'gte:0'],
            'productos_detalle.*.total' => ['required', 'numeric', 'gte:0'],
            'productos_detalle.*.totalDesc' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'productos_detalle.required' => 'La compra no se puede guardar sin productos.',
            'productos_detalle.min' => 'La compra no se puede guardar sin productos.',
        ];
    }
}