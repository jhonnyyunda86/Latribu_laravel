<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MesaController extends Controller
{
    /**
     * Listar todas las mesas.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Mesa::query()->orderBy('numero');

        if ($request->boolean('solo_activas', true)) {
            $query->where('activo', true);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        return response()->json([
            'success' => true,
            'data' => $query->get(),
        ]);
    }

    /**
     * Mostrar información de una mesa.
     */
    public function show(int $id): JsonResponse
    {
        $mesa = Mesa::with(['pedidos' => function ($q) {
            $q->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera']);
        }])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $mesa,
        ]);
    }

    /**
     * Cambiar estado de la mesa (Disponible, Ocupada, Reservada, Mantenimiento).
     * Accesible por Meseros y Administradores.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $mesa = Mesa::findOrFail($id);

        $request->validate([
            'estado' => 'required|string|in:Disponible,Ocupada,Reservada,Mantenimiento',
        ]);

        $mesa->update(['estado' => $request->estado]);

        return response()->json([
            'success' => true,
            'message' => 'Estado de la mesa actualizado exitosamente.',
            'data' => $mesa,
        ]);
    }

    /**
     * Crear una nueva mesa (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'numero' => 'required|string|max:50|unique:mesas,numero',
            'capacidad' => 'required|integer|min:1',
            'estado' => 'required|string|in:Disponible,Ocupada,Reservada,Mantenimiento',
            'ubicacion' => 'nullable|string|max:100',
            'activo' => 'nullable|boolean',
        ]);

        $validated['activo'] = $request->input('activo', true);

        $mesa = Mesa::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Mesa creada exitosamente.',
            'data' => $mesa,
        ], 201);
    }

    /**
     * Actualizar una mesa (Admin).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $mesa = Mesa::findOrFail($id);

        $validated = $request->validate([
            'numero' => 'sometimes|required|string|max:50|unique:mesas,numero,' . $mesa->id,
            'capacidad' => 'sometimes|required|integer|min:1',
            'estado' => 'sometimes|required|string|in:Disponible,Ocupada,Reservada,Mantenimiento',
            'ubicacion' => 'nullable|string|max:100',
            'activo' => 'nullable|boolean',
        ]);

        $mesa->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Mesa actualizada exitosamente.',
            'data' => $mesa,
        ]);
    }

    /**
     * Eliminar una mesa (Admin).
     */
    public function destroy(int $id): JsonResponse
    {
        $mesa = Mesa::findOrFail($id);

        if ($mesa->pedidos()->exists() || $mesa->reservas()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'La mesa tiene pedidos o reservas asociadas. Puedes desactivarla en lugar de eliminarla.',
            ], 422);
        }

        $mesa->delete();

        return response()->json([
            'success' => true,
            'message' => 'Mesa eliminada exitosamente.',
        ]);
    }
}

