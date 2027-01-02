<?php

use App\Http\Controllers\Api\Admin\AlmacenAdminController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\CategoriaAdminController;
use App\Http\Controllers\Api\Admin\CompraAdminController;
use App\Http\Controllers\Api\Admin\InventarioAdminController;
use App\Http\Controllers\Api\Admin\KardexAdminController;
use App\Http\Controllers\Api\Admin\LocalAdminController;
use App\Http\Controllers\Api\Admin\MarcaAdminController;
use App\Http\Controllers\Api\Admin\PedidoAdminController;
use App\Http\Controllers\Api\Admin\ProductoAdminController;
use App\Http\Controllers\Api\Admin\ProveedorAdminController;
use App\Http\Controllers\Api\Admin\VendedorAdminController;
use App\Http\Controllers\Api\Admin\VentaAdminController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\MarcaController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\Admin\ClienteAdminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Catálogo público
|--------------------------------------------------------------------------
*/
Route::get('/categorias', [CategoriaController::class, 'index']);
Route::get('/marcas', [MarcaController::class, 'index']);
Route::get('/productos', [ProductoController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Pedidos públicos
|--------------------------------------------------------------------------
*/
Route::post('/pedidos', [PedidoController::class, 'store']);
Route::get('/pedidos/{pedido}', [PedidoController::class, 'show']);

/*
|--------------------------------------------------------------------------
| Autenticación administrativa
|--------------------------------------------------------------------------
*/
Route::post('/admin/login', [AuthController::class, 'login']);

/*
|--------------------------------------------------------------------------
| Administración protegida
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->prefix('admin')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Pedidos
    Route::prefix('pedidos')->group(function () {
        Route::get('/', [PedidoAdminController::class, 'index']);
        Route::get('/reservas', [PedidoAdminController::class, 'indexReserva'])
            ->name('admin.pedidos.reservas');
        Route::get('/{id}/disponibilidad', [PedidoAdminController::class, 'disponibilidad'])
            ->whereNumber('id');
        Route::post('/{id}/confirmar', [PedidoAdminController::class, 'confirmar'])
            ->whereNumber('id');
        Route::post('/{id}/cancelar', [PedidoAdminController::class, 'cancelar'])
            ->whereNumber('id');
        Route::post('/{id}/entregar', [PedidoAdminController::class, 'entregar'])
            ->whereNumber('id');
        Route::patch('/{pedido}/estado', [PedidoAdminController::class, 'actualizarEstado'])
            ->whereNumber('pedido');
        Route::get('/{pedido}', [PedidoAdminController::class, 'show'])
            ->whereNumber('pedido');
    });

    // Productos
    Route::get('/productos/buscar', [ProductoAdminController::class, 'buscar']);
    Route::patch('/productos/{id}/cambiar-estado', [ProductoAdminController::class, 'cambiarEstado'])
        ->whereNumber('id');
    Route::apiResource('productos', ProductoAdminController::class)->except(['destroy']);

    // Inventario
    Route::prefix('inventarios')->group(function () {
        Route::get('/', [InventarioAdminController::class, 'index']);
        Route::get('/buscar-productos', [InventarioAdminController::class, 'buscarProductos']);
        Route::get('/buscar', [InventarioAdminController::class, 'buscar']);
        Route::post('/ingreso', [InventarioAdminController::class, 'ingreso']);
        Route::post('/egreso', [InventarioAdminController::class, 'egreso']);
        Route::get('/kardex/{id}', [InventarioAdminController::class, 'kardex'])
            ->whereNumber('id');
        Route::post('/kardex/{id}/anular', [InventarioAdminController::class, 'anular'])
            ->whereNumber('id');
        Route::get('/{id}', [InventarioAdminController::class, 'show'])
            ->whereNumber('id');
    });

    // Kardex
    Route::get('/kardex', [KardexAdminController::class, 'index']);
    Route::get('/kardex/{kardex}', [KardexAdminController::class, 'show'])
        ->whereNumber('kardex');

    // Datos maestros
    Route::apiResource('locales', LocalAdminController::class);
    Route::apiResource('almacenes', AlmacenAdminController::class);
    Route::apiResource('vendedores', VendedorAdminController::class);

    Route::prefix('categorias')->group(function () {
        Route::get('/', [CategoriaAdminController::class, 'index']);
        Route::post('/', [CategoriaAdminController::class, 'store']);
        Route::get('/{id}', [CategoriaAdminController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [CategoriaAdminController::class, 'update'])->whereNumber('id');
        Route::patch('/{id}/cambiar-estado', [CategoriaAdminController::class, 'cambiarEstado'])
            ->whereNumber('id');
    });

    Route::prefix('proveedores')->group(function () {
        Route::get('/', [ProveedorAdminController::class, 'index']);
        Route::post('/', [ProveedorAdminController::class, 'store']);
        Route::get('/{id}', [ProveedorAdminController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [ProveedorAdminController::class, 'update'])->whereNumber('id');
        Route::patch('/{id}/cambiar-estado', [ProveedorAdminController::class, 'cambiarEstado'])
            ->whereNumber('id');
    });

    Route::prefix('marcas')->group(function () {
        Route::get('/', [MarcaAdminController::class, 'index']);
        Route::post('/', [MarcaAdminController::class, 'store']);
        Route::get('/{id}', [MarcaAdminController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [MarcaAdminController::class, 'update'])->whereNumber('id');
        Route::patch('/{id}/cambiar-estado', [MarcaAdminController::class, 'cambiarEstado'])
            ->whereNumber('id');
    });

    // Compras y ventas del sistema propio (sin integración POS)
    Route::apiResource('compras', CompraAdminController::class)
        ->only(['index', 'show', 'store']);
    Route::apiResource('ventas', VentaAdminController::class)
        ->only(['index', 'show', 'store']);

    // Ventas
    Route::prefix('ventas')->group(function () {
        Route::get('/', [VentaAdminController::class, 'index']);

        Route::post('/', [VentaAdminController::class, 'store']);

        Route::get('/{venta}/cuenta-cobrar', [
            VentaAdminController::class,
            'cuentaCobrar'
        ])->whereNumber('venta');

        Route::get('/{venta}/pagos', [
            VentaAdminController::class,
            'pagos'
        ])->whereNumber('venta');

        Route::post('/{venta}/anular', [
            VentaAdminController::class,
            'anular'
        ])->whereNumber('venta');

        Route::get('/{venta}', [
            VentaAdminController::class,
            'show'
        ])->whereNumber('venta');

        Route::put('/{venta}', [
            VentaAdminController::class,
            'update'
        ])->whereNumber('venta');
    });    

    Route::get('/clientes', [ClienteAdminController::class, 'index']);
    Route::get('/clientes/{id}', [ClienteAdminController::class, 'show']);
});
