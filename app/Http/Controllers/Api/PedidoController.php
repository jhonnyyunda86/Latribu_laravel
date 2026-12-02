<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Factura;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Services\CancelacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PedidoController extends Controller
{
    /**
     * Listar pedidos según el rol del usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $query = Pedido::sinReservas()->with(['mesa', 'mesero', 'user', 'detalles.producto', 'factura'])
            ->latest();

        // Si es cliente, sólo puede ver sus propios pedidos
        if ($userRole === 'cliente') {
            $query->where('user_id', $user->id);
        } else {
            // Filtros opcionales para Mesero / Administrador
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }

            if ($request->filled('mesero_id')) {
                $query->where('mesero_id', $request->mesero_id);
            }

            if ($request->filled('mesa_id')) {
                $query->where('mesa_id', $request->mesa_id);
            }
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('tipo_pedido')) {
            $query->where('tipo_pedido', $request->tipo_pedido);
        }

        if ($request->filled('fecha')) {
            $query->whereDate('created_at', $request->fecha);
        }

        $pedidos = $request->boolean('paginate', false)
            ? $query->paginate($request->input('per_page', 15))
            : $query->get();

        return response()->json([
            'success' => true,
            'data' => $pedidos,
        ]);
    }

    /**
     * Mostrar detalle de un pedido específico.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $pedido = Pedido::with(['mesa', 'mesero', 'user', 'detalles.producto', 'factura.detalles'])
            ->findOrFail($id);

        if ($userRole === 'cliente' && $pedido->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para ver este pedido.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $pedido,
        ]);
    }

    /**
     * Crear un nuevo pedido (compatible con Cliente y Mesero desde la app móvil).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $validated = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'tipo_pedido' => 'required|string|in:mesa,domicilio,llevar,recoger',
            'mesa_id' => 'required_if:tipo_pedido,mesa|nullable|exists:mesas,id',
            'direccion' => 'required_if:tipo_pedido,domicilio|nullable|string|max:255',
            'barrio' => 'required_if:tipo_pedido,domicilio|nullable|string|max:255',
            'telefono' => 'required_if:tipo_pedido,domicilio,llevar,recoger|nullable|string|max:50',
            'observaciones' => 'nullable|string',
            'metodo_pago' => 'nullable|string|in:efectivo,tarjeta,transferencia,contraentrega,pago_fisico,otros',
            'productos' => 'required|array|min:1',
            'productos.*.id' => 'required|exists:productos,id',
            'productos.*.cantidad' => 'required|integer|min:1',
            'productos.*.observaciones' => 'nullable|string|max:255',
        ]);

        $tipoPedido = strtolower($validated['tipo_pedido']);
        if ($tipoPedido === 'recoger') {
            $tipoPedido = 'llevar';
        }
        $mesaId = $tipoPedido === 'mesa' ? $validated['mesa_id'] : null;

        // Determinar mesero asignado y cliente propietario
        $meseroId = null;
        $clienteUserId = $user->id;
        if (in_array($userRole, ['mesero', 'admin', 'administrador'])) {
            $meseroId = $user->id;
            if (!empty($validated['user_id'])) {
                $clienteUserId = (int) $validated['user_id'];
            }
        }

        $metodoRaw = $validated['metodo_pago'] ?? ($tipoPedido === 'domicilio' ? 'transferencia' : 'efectivo');
        $metodoTexto = match($metodoRaw) {
            'transferencia' => 'Transferencia Digital',
            'contraentrega' => 'Pago Contraentrega',
            'pago_fisico' => 'Pago Físico en Gastrobar',
            'tarjeta' => 'Tarjeta Débito / Crédito',
            'efectivo' => 'Efectivo',
            default => ucfirst($metodoRaw),
        };

        // Armar comentarios / notas
        $comentarios = '';
        if ($tipoPedido === 'domicilio') {
            $comentarios = 'Modalidad: Domicilio | Dirección: ' . ($validated['direccion'] ?? 'No especificada');
            if (!empty($validated['barrio'])) {
                $comentarios .= ' (Barrio/Ref: ' . $validated['barrio'] . ')';
            }
            if (!empty($validated['telefono'])) {
                $comentarios .= ' | Tel: ' . $validated['telefono'];
            }
            $comentarios .= ' | Medio de Pago: ' . $metodoTexto;
            if (!empty($validated['observaciones'])) {
                $comentarios .= ' | Nota: ' . $validated['observaciones'];
            }
        } elseif ($tipoPedido === 'llevar') {
            $comentarios = 'Modalidad: Para recoger en gastrobar';
            if (!empty($validated['telefono'])) {
                $comentarios .= ' | Tel: ' . $validated['telefono'];
            }
            $comentarios .= ' | Medio de Pago: ' . $metodoTexto;
            if (!empty($validated['observaciones'])) {
                $comentarios .= ' | Nota: ' . $validated['observaciones'];
            }
        } else {
            $comentarios = $validated['observaciones'] ?? null;
        }

        try {
            $pedidoCreado = DB::transaction(function () use ($validated, $clienteUserId, $tipoPedido, $mesaId, $meseroId, $comentarios, $metodoRaw) {
                $total = 0;
                $itemsToInsert = [];

                foreach ($validated['productos'] as $item) {
                    $producto = Producto::lockForUpdate()->findOrFail($item['id']);
                    $cantidad = (int) $item['cantidad'];
                    $precioUnitario = (float) $producto->precio;
                    $subtotal = $precioUnitario * $cantidad;
                    $total += $subtotal;

                    $itemsToInsert[] = [
                        'producto' => $producto,
                        'producto_id' => $producto->id,
                        'cantidad' => $cantidad,
                        'precio_unitario' => $precioUnitario,
                        'subtotal' => $subtotal,
                        'observaciones' => $item['observaciones'] ?? null,
                    ];
                }

                // 1. Crear el Pedido
                $pedido = Pedido::create([
                    'user_id' => $clienteUserId,
                    'mesa_id' => $mesaId,
                    'mesero_id' => $meseroId,
                    'total' => $total,
                    'estado' => 'En Espera',
                    'tipo_pedido' => $tipoPedido,
                    'observaciones' => $comentarios,
                ]);

                // 2. Crear los detalles del pedido y descontar stock
                foreach ($itemsToInsert as $item) {
                    $pedido->detalles()->create([
                        'producto_id' => $item['producto_id'],
                        'cantidad' => $item['cantidad'],
                        'precio_unitario' => $item['precio_unitario'],
                        'subtotal' => $item['subtotal'],
                        'observaciones' => $item['observaciones'],
                    ]);

                    // Reducir stock si hay existencia suficiente
                    $producto = $item['producto'];
                    if ($producto->stock >= $item['cantidad']) {
                        $producto->decrement('stock', $item['cantidad']);
                    }
                }

                // 3. Crear factura automática asociada (mapear método al enum de facturas)
                $metodoPago = match($metodoRaw) {
                    'transferencia' => 'transferencia',
                    'tarjeta' => 'tarjeta',
                    'otros' => 'otros',
                    default => 'efectivo',
                };

                $factura = Factura::create([
                    'pedido_id' => $pedido->id,
                    'numero_factura' => 'FAC-' . strtoupper(uniqid()),
                    'subtotal' => $total,
                    'impuesto' => 0.00,
                    'total' => $total,
                    'metodo_pago' => $metodoPago,
                    'estado_pago' => 'pendiente',
                ]);

                // 4. Crear detalles de factura
                foreach ($itemsToInsert as $item) {
                    $nombreProd = $item['producto']->nombre ?? 'Producto';
                    if (!empty($item['observaciones'])) {
                        $nombreProd .= ' (' . $item['observaciones'] . ')';
                    }

                    $factura->detalles()->create([
                        'producto_id' => $item['producto_id'],
                        'nombre_producto' => substr($nombreProd, 0, 150),
                        'cantidad' => $item['cantidad'],
                        'precio_unitario' => $item['precio_unitario'],
                        'subtotal' => $item['subtotal'],
                    ]);
                }

                // Si fue pedido a mesa y la mesa estaba disponible, marcar como ocupada
                if ($mesaId) {
                    $mesa = Mesa::find($mesaId);
                    if ($mesa && $mesa->estado === 'Disponible') {
                        $mesa->update(['estado' => 'Ocupada']);
                    }
                }

                return $pedido;
            });

            return response()->json([
                'success' => true,
                'message' => 'Pedido registrado exitosamente.',
                'codigo_orden' => '#ORD-' . str_pad($pedidoCreado->id, 5, '0', STR_PAD_LEFT),
                'comprobante_url' => url('/api/facturas/' . $pedidoCreado->factura?->id . '/pdf'),
                'data' => $pedidoCreado->load(['mesa', 'mesero', 'detalles.producto', 'factura']),
            ], 201);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el pedido: ' . $th->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtener pedidos actualmente activos (para panel en tiempo real).
     */
    public function activos(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $query = Pedido::sinReservas()->with(['mesa', 'mesero', 'detalles.producto', 'factura'])
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera', 'En Preparación'])
            ->latest();

        if ($userRole === 'cliente') {
            $query->where('user_id', $user->id);
        }

        $pedidos = $query->get();

        return response()->json([
            'success' => true,
            'count' => $pedidos->count(),
            'data' => $pedidos,
        ]);
    }

    /**
     * Seguimiento detallado del estado del pedido en tiempo real para Flutter.
     */
    public function seguimiento(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $pedido = Pedido::with(['mesa', 'mesero', 'user', 'detalles.producto', 'factura'])
            ->findOrFail($id);

        if ($userRole === 'cliente' && $pedido->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para consultar el seguimiento de este pedido.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $pedido->id,
                'codigo_orden' => sprintf('ORD-%05d', $pedido->id),
                'total' => (float) $pedido->total,
                'tipo_pedido' => $pedido->tipo_pedido,
                'estado' => $pedido->estado,
                'observaciones' => $pedido->observaciones,
                'tracking' => $pedido->tracking,
                'detalles' => $pedido->detalles->map(fn($d) => [
                    'producto_id' => $d->producto_id,
                    'nombre' => $d->producto?->nombre ?? 'Producto',
                    'cantidad' => $d->cantidad,
                    'precio_unitario' => (float) $d->precio_unitario,
                    'subtotal' => (float) $d->subtotal,
                    'observaciones' => $d->observaciones,
                ]),
                'factura_id' => $pedido->factura?->id,
                'created_at' => $pedido->created_at->toIso8601String(),
                'updated_at' => $pedido->updated_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * Actualizar estado del pedido (Mesero / Admin).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $pedido = Pedido::findOrFail($id);

        $request->validate([
            'estado' => 'required|string|in:En Espera,En Preparación,Entregado,Cancelado,pendiente,en_preparacion,entregado,cancelado',
        ]);

        $pedido->update(['estado' => $request->estado]);

        return response()->json([
            'success' => true,
            'message' => 'Estado del pedido actualizado exitosamente.',
            'data' => $pedido->fresh()->load(['mesa', 'mesero', 'detalles.producto', 'factura']),
        ]);
    }

    /**
     * Cancelar o eliminar un pedido.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $pedido = Pedido::findOrFail($id);

        // Cliente solo puede cancelar su propio pedido si está "En Espera"
        if ($userRole === 'cliente') {
            if ($pedido->user_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'No autorizado para eliminar este pedido.',
                ], 403);
            }
            if ($pedido->estado !== 'En Espera') {
                return response()->json([
                    'success' => false,
                    'message' => 'No puedes cancelar un pedido que ya ha sido entregado o procesado.',
                ], 422);
            }
        }

        app(CancelacionService::class)->eliminarPedido($pedido);

        return response()->json([
            'success' => true,
            'message' => 'Pedido y su factura asociada eliminados exitosamente.',
        ]);
    }
}

