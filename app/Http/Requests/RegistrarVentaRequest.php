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
            'codigo' => ['nullable', 'integer', 'min:1'],
            'id_cliente' => ['required', 'integer', 'exists:clientes,id'],
            'id_vendedor' => ['required', 'integer', 'exists:vendedores,id'],
            'id_usuario' => ['required', 'integer', 'exists:usuarios,id'],
            'id_local' => ['required', 'integer', 'exists:local,id'],
            'id_almacen' => ['required', 'integer', 'exists:almacenes,id'],
            'metodo_pago' => ['required', 'in:Efectivo,Credito'],
            'tiempo_credito' => ['required_if:metodo_pago,Credito', 'nullable', 'integer', 'min:0'],
            'neto' => ['required', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
            'impuesto' => ['nullable', 'numeric', 'min:0'],
            'forma_descuento' => ['nullable', 'in:Valor,Porcentaje'],
            'valor_descuento' => ['nullable', 'numeric', 'min:0'],
            'lista' => ['nullable', 'integer'],
            'glosa' => ['nullable', 'string'],
            'productos_detalle' => ['required', 'array', 'min:1'],
            'productos_detalle.*.id' => ['required', 'integer', 'exists:productos,id'],
            'productos_detalle.*.codigo' => ['nullable', 'string', 'max:50'],
            'productos_detalle.*.descripcion' => ['required', 'string'],
            'productos_detalle.*.cantidad' => ['required', 'integer', 'min:1'],
            'productos_detalle.*.precio' => ['required', 'numeric', 'min:0'],
            'productos_detalle.*.descuento' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.importe' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.total' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.totalDesc' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
