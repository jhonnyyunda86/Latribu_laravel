<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventarioController extends Controller
{
    /**
     * Listar bodegas y productos de inventario.
     */
    public function index(): JsonResponse
    {
        $bodegas = Inventario::where('activo', true)->get();

        $categoriaBebidas = Categoria::where('nombre', 'like', '%Bebidas%')->first();
        $productosQuery = Producto::query();

        if ($categoriaBebidas) {
            $productosQuery->where('categoria_id', $categoriaBebidas->id);
        }

        $productos = $productosQuery->with('categoria')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'bodegas' => $bodegas,
                'productos' => $productos,
            ],
        ]);
    }

    /**
     * Bitácora de movimientos de inventario.
     */
    public function movimientos(Request $request): JsonResponse
    {
        $query = MovimientoInventario::with(['producto', 'user', 'inventario'])
            ->latest();

        if ($request->filled('inventario_id')) {
            $query->where('inventario_id', $request->inventario_id);
        }

        if ($request->filled('producto_id')) {
            $query->where('producto_id', $request->producto_id);
        }

        if ($request->filled('tipo_movimiento')) {
            $query->where('tipo_movimiento', $request->tipo_movimiento);
        }

        $movimientos = $request->boolean('paginate', true)
            ? $query->paginate($request->input('per_page', 20))
            : $query->limit(50)->get();

        return response()->json([
            'success' => true,
            'data' => $movimientos,
        ]);
    }

    /**
     * Registrar entrada o salida de inventario.
     */
    public function storeMovimiento(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'producto_id' => 'required|exists:productos,id',
            'inventario_id' => 'required|exists:inventarios,id',
            'tipo_movimiento' => 'required|in:entrada,salida',
            'cantidad' => 'required|integer|min:1',
            'observaciones' => 'nullable|string|max:255',
        ]);

        $producto = Producto::findOrFail($validated['producto_id']);

        try {
            $movimiento = DB::transaction(function () use ($validated, $producto, $request) {
                if ($validated['tipo_movimiento'] === 'entrada') {
                    $producto->increment('stock', $validated['cantidad']);
                } else {
                    if ($producto->stock < $validated['cantidad']) {
                        throw new \Exception('No hay suficiente stock disponible para realizar esta salida. Stock actual: ' . $producto->stock);
                    }
                    $producto->decrement('stock', $validated['cantidad']);
                }

                return MovimientoInventario::create([
                    'inventario_id' => $validated['inventario_id'],
                    'producto_id' => $producto->id,
                    'user_id' => $request->user()->id,
                    'tipo_movimiento' => $validated['tipo_movimiento'],
                    'cantidad' => $validated['cantidad'],
                    'observaciones' => $validated['observaciones'] ?? 'Ajuste desde app móvil',
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Movimiento de inventario registrado correctamente.',
                'data' => [
                    'movimiento' => $movimiento->load(['producto', 'user', 'inventario']),
                    'stock_actual' => $producto->fresh()->stock,
                ],
            ], 201);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'message' => $th->getMessage(),
            ], 422);
        }
    }

    /**
     * Crear una nueva bodega / almacén (Admin).
     */
    public function storeBodega(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:100|unique:inventarios,nombre',
            'descripcion' => 'nullable|string|max:255',
            'activo' => 'nullable|boolean',
        ]);

        $validated['activo'] = $request->input('activo', true);

        $bodega = Inventario::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Bodega creada exitosamente.',
            'data' => $bodega,
        ], 201);
    }

    /**
     * Registrar un nuevo producto/bebida directamente en inventario con movimiento inicial (Admin).
     */
    public function storeProducto(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:100',
            'descripcion' => 'nullable|string',
            'precio' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'inventario_id' => 'required|exists:inventarios,id',
            'categoria_id' => 'nullable|exists:categorias,id',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        if (empty($validated['categoria_id'])) {
            $categoria = Categoria::firstOrCreate(
                ['nombre' => 'Bebidas en botella'],
                ['descripcion' => 'Inventario de bebidas en botella y enlatadas', 'activo' => true]
            );
            $validated['categoria_id'] = $categoria->id;
        }

        $validated['disponible'] = true;

        if ($request->hasFile('imagen')) {
            $file = $request->file('imagen');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('uploads'), $filename);
            $validated['imagen'] = '/uploads/' . $filename;
        }

        $producto = DB::transaction(function () use ($validated, $request) {
            $producto = Producto::create($validated);

            MovimientoInventario::create([
                'inventario_id' => $validated['inventario_id'],
                'producto_id' => $producto->id,
                'user_id' => $request->user()->id,
                'tipo_movimiento' => 'entrada',
                'cantidad' => $producto->stock,
                'observaciones' => 'Inventario inicial registrado desde app móvil',
            ]);

            return $producto;
        });

        return response()->json([
            'success' => true,
            'message' => 'Producto registrado en inventario correctamente.',
            'data' => $producto->load('categoria'),
        ], 201);
    }

    /**
     * Actualizar una bodega existente (Admin).
     */
    public function updateBodega(Request $request, int $id): JsonResponse
    {
        $bodega = Inventario::findOrFail($id);

        $validated = $request->validate([
            'nombre' => 'sometimes|required|string|max:100|unique:inventarios,nombre,' . $bodega->id,
            'descripcion' => 'nullable|string|max:255',
            'activo' => 'nullable|boolean',
        ]);

        $bodega->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Bodega actualizada exitosamente.',
            'data' => $bodega,
        ]);
    }

    /**
     * Eliminar o desactivar una bodega (Admin).
     */
    public function destroyBodega(int $id): JsonResponse
    {
        $bodega = Inventario::findOrFail($id);

        if ($bodega->movimientos()->exists()) {
            $bodega->update(['activo' => false]);

            return response()->json([
                'success' => true,
                'message' => 'La bodega tiene movimientos históricos. Fue desactivada en lugar de eliminarse.',
                'data' => $bodega,
            ]);
        }

        $bodega->delete();

        return response()->json([
            'success' => true,
            'message' => 'Bodega eliminada exitosamente.',
        ]);
    }
}

