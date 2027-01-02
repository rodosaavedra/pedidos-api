<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

            'id_proveedor' => [
                'required',
                'integer',
                'exists:proveedores,id',
            ],

            'id_responsable' => [
                'required',
                'integer',
                'exists:usuarios,id',
            ],

            'usuario' => ['nullable', 'string', 'max:25'],

            'id_local' => [
                'required',
                'integer',
                'exists:local,id',
            ],

            'id_almacen' => [
                'required',
                'integer',
                Rule::exists('almacenes', 'id')
                    ->where('id_local', $this->input('id_local'))
                    ->where('estado', 1),
            ],

            'fecha' => ['required', 'date'],

            'metodo_pago' => [
                'required',
                Rule::in(['Efectivo', 'Credito', 'Mixto']),
            ],

            'monto_efectivo' => [
                'required',
                'numeric',
                'min:0',
            ],

            'monto_credito' => [
                'required',
                'numeric',
                'min:0',
            ],

            'tiempo_credito' => [
                'required_if:metodo_pago,Credito,Mixto',
                'nullable',
                'integer',
                'min:1',
            ],

            'neto' => ['required', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
            'impuesto' => ['nullable', 'numeric', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0'],
            'desc_porc' => ['nullable', 'numeric', 'min:0', 'max:100'],

            'glosa' => ['nullable', 'string'],
            'fecharemi' => ['nullable', 'date'],
            'notaremi' => ['nullable', 'integer', 'min:0'],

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

            'productos_detalle.*.precio_compra' => [
                'required',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.precio_venta' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.precio' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.descuento' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.importe' => [
                'required',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.total' => [
                'required',
                'numeric',
                'min:0',
            ],

            'productos_detalle.*.totalDesc' => [
                'required',
                'numeric',
                'min:0',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $metodo = $this->input('metodo_pago');
            $total = (float) $this->input('total', 0);
            $efectivo = (float) $this->input('monto_efectivo', 0);
            $credito = (float) $this->input('monto_credito', 0);

            if ($metodo === 'Efectivo') {
                if (abs($efectivo - $total) >= 0.01 || $credito > 0) {
                    $validator->errors()->add(
                        'monto_efectivo',
                        'En efectivo debe pagarse el total de la compra.'
                    );
                }
            }

            if ($metodo === 'Credito') {
                if ($efectivo > 0 || abs($credito - $total) >= 0.01) {
                    $validator->errors()->add(
                        'monto_credito',
                        'En crédito, el total debe quedar pendiente de pago.'
                    );
                }
            }

            if ($metodo === 'Mixto') {
                if ($efectivo <= 0 || $credito <= 0) {
                    $validator->errors()->add(
                        'monto_efectivo',
                        'El pago mixto requiere un anticipo y un saldo pendiente.'
                    );
                }

                if (abs(($efectivo + $credito) - $total) >= 0.01) {
                    $validator->errors()->add(
                        'monto_credito',
                        'El efectivo más el crédito debe coincidir con el total.'
                    );
                }
            }

            if ($total <= 0) {
                $validator->errors()->add(
                    'total',
                    'El total de la compra debe ser mayor que cero.'
                );
            }

            foreach ($this->input('productos_detalle', []) as $index => $line) {
                $cantidad = (int) ($line['cantidad'] ?? 0);
                $precio = (float) ($line['precio_compra'] ?? 0);
                $importe = (float) ($line['importe'] ?? 0);
                $totalLinea = (float) ($line['total'] ?? 0);
                $descuento = (float) ($line['totalDesc'] ?? 0);

                if ($cantidad > 0 && abs(($cantidad * $precio) - $importe) >= 0.02) {
                    $validator->errors()->add(
                        "productos_detalle.$index.importe",
                        'El importe no coincide con la cantidad y el precio.'
                    );
                }

                if ($descuento > $importe || abs(($importe - $descuento) - $totalLinea) >= 0.02) {
                    $validator->errors()->add(
                        "productos_detalle.$index.total",
                        'El total de la línea no coincide con su descuento.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'id_proveedor.required' => 'Debe seleccionar un proveedor.',
            'id_responsable.required' => 'No se identificó al responsable de la compra.',
            'id_local.required' => 'Debe seleccionar un local.',
            'id_almacen.required' => 'Debe seleccionar un almacén.',
            'id_almacen.exists' => 'El almacén no pertenece al local o está inactivo.',
            'fecha.required' => 'Debe indicar la fecha de compra.',
            'metodo_pago.required' => 'Debe seleccionar la forma de pago.',
            'total.required' => 'Debe indicar el total de la compra.',
            'productos_detalle.required' => 'Debe agregar productos a la compra.',
            'productos_detalle.min' => 'La compra debe contener al menos un producto.',
            'productos_detalle.*.cantidad.min' => 'La cantidad debe ser mayor que cero.',
        ];
    }
}
