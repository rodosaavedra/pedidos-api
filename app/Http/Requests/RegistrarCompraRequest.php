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
            'codigo' => ['nullable', 'integer', 'min:1'],
            'id_proveedor' => ['required', 'integer', 'exists:proveedores,id'],
            'id_responsable' => ['required', 'integer', 'exists:usuarios,id'],
            'usuario' => ['nullable', 'string', 'max:25'],
            'id_local' => ['required', 'integer', 'exists:local,id'],
            'id_almacen' => ['required', 'integer', 'exists:almacenes,id'],
            'metodo_pago' => ['required', 'in:Efectivo,Credito'],
            'tiempo_credito' => ['required_if:metodo_pago,Credito', 'nullable', 'integer', 'min:0'],
            'neto' => ['nullable', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
            'impuesto' => ['nullable', 'numeric', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0'],
            'desc_porc' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'glosa' => ['nullable', 'string'],
            'fecharemi' => ['nullable', 'date'],
            'notaremi' => ['required', 'integer', 'min:0'],
            'contacto' => ['required', 'integer', 'min:0'],
            'productos_detalle' => ['required', 'array', 'min:1'],
            'productos_detalle.*.id' => ['required', 'integer', 'exists:productos,id'],
            'productos_detalle.*.codigo' => ['nullable', 'string', 'max:50'],
            'productos_detalle.*.descripcion' => ['required', 'string'],
            'productos_detalle.*.cantidad' => ['required', 'integer', 'min:1'],
            'productos_detalle.*.precio_compra' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.precio_venta' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.precio' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.descuento' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.importe' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.total' => ['nullable', 'numeric', 'min:0'],
            'productos_detalle.*.totalDesc' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
