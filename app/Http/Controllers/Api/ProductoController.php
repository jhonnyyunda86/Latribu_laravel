<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductoController extends Controller
{
    /**
     * Listar productos con filtros para Flutter (por categoría, búsqueda, etc.).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Producto::with('categoria');

        // Filtro por disponibilidad (por defecto sólo disponibles a menos que se especifique lo contrario)
        if ($request->has('disponible')) {
            $query->where('disponible', $request->boolean('disponible'));
        } elseif (!$request->boolean('todos', false)) {
            $query->where('disponible', true);
        }

        // Filtro por categoría
        if ($request->filled('categoria_id')) {
            $query->where('categoria_id', $request->categoria_id);
        }

        // Búsqueda por nombre o descripción
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('descripcion', 'like', "%{$search}%");
            });
        }

        // Paginación o lista completa
        if ($request->boolean('paginate', false)) {
            $perPage = $request->input('per_page', 15);
            $productos = $query->paginate($perPage);
        } else {
            $productos = $query->get();
        }

        return response()->json([
            'success' => true,
            'data' => $productos,
        ]);
    }

    /**
     * Obtener productos destacados para la pantalla principal de Flutter.
     */
    public function destacados(): JsonResponse
    {
        $productos = Producto::with('categoria')
            ->where('disponible', true)
            ->latest()
            ->take(6)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $productos,
        ]);
    }

    /**
     * Mostrar detalle de un producto.
     */
    public function show(int $id): JsonResponse
    {
        $producto = Producto::with('categoria')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $producto,
        ]);
    }

    /**
     * Crear un nuevo producto (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'categoria_id' => 'required|exists:categorias,id',
            'nombre' => 'required|string|max:255',
            'descripcion' => 'nullable|string',
            'precio' => 'required|numeric|min:0',
            'stock' => 'nullable|integer|min:0',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'disponible' => 'nullable|boolean',
        ]);

        $validated['disponible'] = $request->input('disponible', true);
        $validated['stock'] = $request->input('stock', 0);

        if ($request->hasFile('imagen')) {
            $file = $request->file('imagen');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('uploads'), $filename);
            $validated['imagen'] = '/uploads/' . $filename;
        }

        $producto = Producto::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Producto creado exitosamente.',
            'data' => $producto->load('categoria'),
        ], 201);
    }

    /**
     * Actualizar un producto existente (Admin).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $producto = Producto::findOrFail($id);

        $validated = $request->validate([
            'categoria_id' => 'sometimes|required|exists:categorias,id',
            'nombre' => 'sometimes|required|string|max:255',
            'descripcion' => 'nullable|string',
            'precio' => 'sometimes|required|numeric|min:0',
            'stock' => 'nullable|integer|min:0',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'disponible' => 'nullable|boolean',
        ]);

        if ($request->hasFile('imagen')) {
            if ($producto->imagen && !str_starts_with($producto->imagen, 'http') && file_exists(public_path($producto->imagen))) {
                @unlink(public_path($producto->imagen));
            }
            $file = $request->file('imagen');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('uploads'), $filename);
            $validated['imagen'] = '/uploads/' . $filename;
        }

        $producto->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Producto actualizado exitosamente.',
            'data' => $producto->fresh()->load('categoria'),
        ]);
    }

    /**
     * Eliminar o desactivar un producto (Admin).
     */
    public function destroy(int $id): JsonResponse
    {
        $producto = Producto::findOrFail($id);

        $hasRelations = $producto->detallesPedido()->exists() ||
                        $producto->detallesFactura()->exists() ||
                        MovimientoInventario::where('producto_id', $producto->id)->exists();

        if ($hasRelations) {
            $producto->update([
                'disponible' => false,
                'stock' => 0,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'El producto tiene historial registrado. Ha sido marcado como no disponible en lugar de eliminarse físicamente.',
                'data' => $producto,
            ]);
        }

        if ($producto->imagen && !str_starts_with($producto->imagen, 'http') && file_exists(public_path($producto->imagen))) {
            @unlink(public_path($producto->imagen));
        }

        $producto->delete();

        return response()->json([
            'success' => true,
            'message' => 'Producto eliminado exitosamente.',
        ]);
    }
}

