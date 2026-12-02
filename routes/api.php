<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FacturaController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\MesaController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ReservaController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - LA TRIBU RESTAURANTE
|--------------------------------------------------------------------------
| Rutas API RESTful preparadas para consumir desde la aplicación móvil
| desarrollada en Flutter y Dart.
*/

// =========================================================================
// RUTAS PÚBLICAS
// =========================================================================

// Verificación de estado del servidor para la app Flutter
Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'app' => config('app.name', 'La Tribu'),
        'status' => 'online',
        'timestamp' => now()->toIso8601String(),
    ]);
});

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Catálogo público del Menú
Route::get('/categorias', [CategoriaController::class, 'index']);
Route::get('/categorias/{id}', [CategoriaController::class, 'show']);

Route::get('/productos', [ProductoController::class, 'index']);
Route::get('/productos/destacados', [ProductoController::class, 'destacados']);
Route::get('/productos/{id}', [ProductoController::class, 'show']);

// Mesas disponibles (para reservas o información del restaurante)
Route::get('/mesas', [MesaController::class, 'index']);

// =========================================================================
// RUTAS AUTENTICADAS (CLIENTE / MESERO / ADMIN)
// =========================================================================

Route::middleware(['auth:sanctum', 'api.active'])->group(function () {

    // --- Autenticación y Perfil ---
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::put('/password', [AuthController::class, 'updatePassword']);
    });
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::delete('/profile', [AuthController::class, 'deleteProfile']);

    // --- Dashboard Adaptativo (Cliente / Mesero / Admin) ---
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // --- Mesas ---
    Route::get('/mesas/{id}', [MesaController::class, 'show']);

    // --- Pedidos ---
    Route::get('/pedidos', [PedidoController::class, 'index']);
    Route::get('/pedidos/activos', [PedidoController::class, 'activos']);
    Route::post('/pedidos', [PedidoController::class, 'store']);
    Route::get('/pedidos/{id}', [PedidoController::class, 'show']);
    Route::get('/pedidos/{id}/seguimiento', [PedidoController::class, 'seguimiento']);
    Route::delete('/pedidos/{id}', [PedidoController::class, 'destroy']);

    // --- Reservas ---
    Route::get('/reservas', [ReservaController::class, 'index']);
    Route::post('/reservas', [ReservaController::class, 'store']);
    Route::get('/reservas/{id}', [ReservaController::class, 'show']);
    Route::delete('/reservas/{id}', [ReservaController::class, 'destroy']);

    // --- Facturas y Comprobantes ---
    Route::get('/facturas', [FacturaController::class, 'index']);
    Route::get('/facturas/{id}', [FacturaController::class, 'show']);
    Route::get('/facturas/{id}/pdf', [FacturaController::class, 'pdf']);

    // =====================================================================
    // RUTAS OPERATIVAS (MESEROS Y ADMINISTRADORES)
    // =====================================================================
    Route::middleware('role:Mesero,Admin,Administrador')->group(function () {
        Route::patch('/mesas/{id}/status', [MesaController::class, 'updateStatus']);
        Route::patch('/pedidos/{id}/status', [PedidoController::class, 'updateStatus']);
        Route::patch('/reservas/{id}/status', [ReservaController::class, 'updateStatus']);
        Route::patch('/facturas/{id}/pago', [FacturaController::class, 'updatePaymentStatus']);
    });

    // =====================================================================
    // RUTAS EXCLUSIVAS DE ADMINISTRACIÓN
    // =====================================================================
    Route::middleware('role:Admin,Administrador')->prefix('admin')->group(function () {
        
        // Reportes y Analíticas
        Route::get('/reportes', [DashboardController::class, 'reportes']);
        Route::get('/reportes/pdf', [DashboardController::class, 'reportesPdf']);

        // Gestión de Productos
        Route::post('/productos', [ProductoController::class, 'store']);
        Route::match(['put', 'patch', 'post'], '/productos/{id}', [ProductoController::class, 'update']);
        Route::delete('/productos/{id}', [ProductoController::class, 'destroy']);

        // Gestión de Categorías
        Route::post('/categorias', [CategoriaController::class, 'store']);
        Route::put('/categorias/{id}', [CategoriaController::class, 'update']);
        Route::delete('/categorias/{id}', [CategoriaController::class, 'destroy']);

        // Gestión de Mesas
        Route::post('/mesas', [MesaController::class, 'store']);
        Route::put('/mesas/{id}', [MesaController::class, 'update']);
        Route::delete('/mesas/{id}', [MesaController::class, 'destroy']);

        // Gestión de Inventario
        Route::get('/inventario', [InventarioController::class, 'index']);
        Route::post('/inventario/productos', [InventarioController::class, 'storeProducto']);
        Route::get('/inventario/movimientos', [InventarioController::class, 'movimientos']);
        Route::post('/inventario/movimientos', [InventarioController::class, 'storeMovimiento']);
        Route::post('/inventario/bodegas', [InventarioController::class, 'storeBodega']);
        Route::put('/inventario/bodegas/{id}', [InventarioController::class, 'updateBodega']);
        Route::delete('/inventario/bodegas/{id}', [InventarioController::class, 'destroyBodega']);

        // Gestión de Usuarios y Roles
        Route::get('/roles', [UserController::class, 'roles']);
        Route::get('/usuarios', [UserController::class, 'index']);
        Route::get('/usuarios/{id}', [UserController::class, 'show']);
        Route::post('/usuarios', [UserController::class, 'store']);
        Route::put('/usuarios/{id}', [UserController::class, 'update']);
        Route::patch('/usuarios/{id}/toggle', [UserController::class, 'toggleActive']);
        Route::delete('/usuarios/{id}', [UserController::class, 'destroy']);
    });
});
