<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoriaController extends Controller
{
    /**
     * Listar todas las categorías disponibles.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Categoria::query();

        if ($request->boolean('solo_activas', true)) {
            $query->where('activo', true);
        }

        $categorias = $query->withCount(['productos' => function ($q) {
            $q->where('disponible', true);
        }])->get();

        return response()->json([
            'success' => true,
            'data' => $categorias,
        ]);
    }

    /**
     * Mostrar una categoría y sus productos asociados.
     */
    public function show(int $id): JsonResponse
    {
        $categoria = Categoria::with(['productos' => function ($q) {
            $q->where('disponible', true);
        }])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $categoria,
        ]);
    }

    /**
     * Crear una nueva categoría (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:100|unique:categorias,nombre',
            'descripcion' => 'nullable|string|max:255',
            'activo' => 'nullable|boolean',
        ]);

        $validated['activo'] = $request->input('activo', true);

        $categoria = Categoria::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Categoría creada exitosamente.',
            'data' => $categoria,
        ], 201);
    }

    /**
     * Actualizar una categoría existente (Admin).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $categoria = Categoria::findOrFail($id);

        $validated = $request->validate([
            'nombre' => 'sometimes|required|string|max:100|unique:categorias,nombre,' . $categoria->id,
            'descripcion' => 'nullable|string|max:255',
            'activo' => 'nullable|boolean',
        ]);

        $categoria->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Categoría actualizada exitosamente.',
            'data' => $categoria,
        ]);
    }

    /**
     * Eliminar una categoría (Admin).
     */
    public function destroy(int $id): JsonResponse
    {
        $categoria = Categoria::findOrFail($id);

        if ($categoria->productos()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar la categoría porque tiene productos asociados. Desactívala en su lugar.',
            ], 422);
        }

        $categoria->delete();

        return response()->json([
            'success' => true,
            'message' => 'Categoría eliminada exitosamente.',
        ]);
    }
}

