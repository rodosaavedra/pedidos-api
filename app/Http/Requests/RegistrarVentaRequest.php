<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codigo' => ['nullable', 'integer'],
            'id_cliente' => ['required', 'integer', 'exists:clientes,id'],
            'id_vendedor' => ['required', 'integer'],
            'id_usuario' => ['required', 'integer'],
            'usuario' => ['nullable', 'string', 'max:25'],
            'id_local' => ['required', 'integer'],
            'id_almacen' => ['required', 'integer'],
            'metodo_pago' => ['required', 'in:Efectivo,Credito'],
            'tiempo_credito' => ['required_if:metodo_pago,Credito', 'integer', 'min:0'],
            'neto' => ['required', 'numeric', 'gte:0'],
            'total' => ['required', 'numeric', 'gte:0'],
            'impuesto' => ['nullable', 'numeric'],
            'forma_descuento' => ['required', 'in:Valor,Porcentaje'],
            'valor_descuento' => ['required', 'numeric', 'gte:0'],
            'lista' => ['nullable', 'integer'],
            'glosa' => ['nullable', 'string'],

            'productos_detalle' => ['required', 'array', 'min:1'],
            'productos_detalle.*.id' => ['required', 'integer'],
            'productos_detalle.*.codigo' => ['nullable', 'string'],
            'productos_detalle.*.descripcion' => ['required', 'string'],
            'productos_detalle.*.cantidad' => ['required', 'integer', 'min:1'],
            'productos_detalle.*.precio' => ['required', 'numeric', 'gte:0'],
            'productos_detalle.*.descuento' => ['required', 'numeric', 'gte:0'],
            'productos_detalle.*.importe' => ['required', 'numeric', 'gte:0'],
            'productos_detalle.*.total' => ['required', 'numeric', 'gte:0'],
            'productos_detalle.*.totalDesc' => ['required', 'numeric', 'gte:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'productos_detalle.required' => 'La venta no se ejecuta si no hay productos.',
            'productos_detalle.min' => 'La venta no se ejecuta si no hay productos.',
        ];
    }
}