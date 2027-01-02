<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegistrarVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codigo' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'id_cliente' => [
                'required',
                'integer',
                'exists:clientes,id',
            ],

            'id_usuario' => [
                'required',
                'integer',
                'exists:usuarios,id',
            ],
            'id_vendedor' => [
                'required',
                'integer',
                'min:1',
                'same:id_usuario',
            ],
            'id_local' => [
                'required',
                'integer',
                'exists:local,id',
            ],

            'id_almacen' => [
                'required',
                'integer',
                'exists:almacenes,id',
            ],

            'metodo_pago' => [
                'required',
                'in:Efectivo,Credito,Mixto',
            ],

            'anticipo' => [
                'nullable',
                'numeric',
                'min:0',
                'required_if:metodo_pago,Mixto',
            ],

            'tiempo_credito' => [
                'required_if:metodo_pago,Credito,Mixto',
                'nullable',
                'integer',
                'min:1'
            ],

            'neto' => [
                'required',
                'numeric',
                'min:0',
            ],

            'total' => [
                'required',
                'numeric',
                'gt:0',
            ],

            'impuesto' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'forma_descuento' => [
                'nullable',
                'in:Valor,Porcentaje',
            ],

            'valor_descuento' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'lista' => [
                'nullable',
                'integer',
            ],

            'glosa' => [
                'nullable',
                'string',
            ],

            'productos_detalle' => [
                'required',
                'array',
                'min:1',
            ],

            'productos_detalle.*.id' => [
                'required',
                'integer',
                'exists:productos,id',
            ],

            'productos_detalle.*.codigo' => [
                'nullable',
                'string',
                'max:50',
            ],

            'productos_detalle.*.descripcion' => [
                'required',
                'string',
            ],

            'productos_detalle.*.cantidad' => [
                'required',
                'integer',
                'min:1',
            ],

            'productos_detalle.*.precio' => [
                'required',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.descuento' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.importe' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.total' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.totalDesc' => [
                'nullable',
                'numeric',
                'min:0',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $metodo = $this->input('metodo_pago');
            $total = round((float) $this->input('total', 0), 2);
            $anticipo = round((float) $this->input('anticipo', 0), 2);

            if ($metodo === 'Efectivo' && $anticipo > 0) {
                $validator->errors()->add(
                    'anticipo',
                    'En una venta en efectivo, el anticipo se calcula automáticamente.'
                );
            }

            if ($metodo === 'Credito' && $anticipo > 0) {
                $validator->errors()->add(
                    'anticipo',
                    'Una venta a crédito no puede tener anticipo.'
                );
            }

            if ($metodo === 'Mixto') {
                if ($anticipo <= 0) {
                    $validator->errors()->add(
                        'anticipo',
                        'El anticipo de una venta mixta debe ser mayor que cero.'
                    );
                }

                if ($total > 0 && $anticipo >= $total) {
                    $validator->errors()->add(
                        'anticipo',
                        'El anticipo debe ser menor que el total de la venta.'
                    );
                }
            }

            if ($total <= 0) {
                $validator->errors()->add(
                    'total',
                    'El total de la venta debe ser mayor que cero.'
                );
            }
        });
    }
}
