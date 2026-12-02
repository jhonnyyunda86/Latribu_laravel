<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    /**
     * Listar todos los usuarios (Admin).
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with('role');

        if ($request->filled('rol_id')) {
            $query->where('rol_id', $request->rol_id);
        }

        if ($request->has('active')) {
            $query->where('active', $request->boolean('active'));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $usuarios = $request->boolean('paginate', false)
            ? $query->paginate($request->input('per_page', 15))
            : $query->get();

        return response()->json([
            'success' => true,
            'data' => $usuarios,
        ]);
    }

    /**
     * Obtener detalle de un usuario (Admin).
     */
    public function show(int $id): JsonResponse
    {
        $usuario = User::with('role')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $usuario,
        ]);
    }

    /**
     * Crear un nuevo usuario (Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rol_id' => 'required|exists:roles,id',
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:50',
            'password' => ['required', Password::defaults()],
            'active' => 'nullable|boolean',
        ]);

        $validated['password'] = Hash::make($validated['password']);
        $validated['active'] = $request->input('active', true);

        $usuario = User::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Usuario registrado exitosamente.',
            'data' => $usuario->load('role'),
        ], 201);
    }

    /**
     * Actualizar datos de un usuario (Admin).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $usuario = User::findOrFail($id);

        $validated = $request->validate([
            'rol_id' => 'sometimes|required|exists:roles,id',
            'name' => 'sometimes|required|string|max:255',
            'last_name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $usuario->id,
            'phone' => 'nullable|string|max:50',
            'password' => ['nullable', Password::defaults()],
            'active' => 'nullable|boolean',
        ]);

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $usuario->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Usuario actualizado exitosamente.',
            'data' => $usuario->fresh()->load('role'),
        ]);
    }

    /**
     * Alternar estado activo / inactivo de un usuario (Admin).
     */
    public function toggleActive(Request $request, int $id): JsonResponse
    {
        $usuario = User::findOrFail($id);

        if ($request->user()->id === $usuario->id) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes desactivar tu propia cuenta de administrador.',
            ], 422);
        }

        $usuario->update([
            'active' => !$usuario->active,
        ]);

        // Si se desactiva, revocar sus tokens de sesión
        if (!$usuario->active) {
            $usuario->tokens()->delete();
        }

        $statusText = $usuario->active ? 'activado' : 'desactivado';

        return response()->json([
            'success' => true,
            'message' => "Usuario {$statusText} exitosamente.",
            'data' => $usuario,
        ]);
    }

    /**
     * Eliminar un usuario (Admin).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $usuario = User::findOrFail($id);

        if ($request->user()->id === $usuario->id) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes eliminar tu propia cuenta de administrador.',
            ], 422);
        }

        $usuario->tokens()->delete();
        $usuario->delete();

        return response()->json([
            'success' => true,
            'message' => 'Usuario eliminado exitosamente.',
        ]);
    }

    /**
     * Listar los roles disponibles en el sistema.
     */
    public function roles(): JsonResponse
    {
        $roles = Role::all();

        return response()->json([
            'success' => true,
            'data' => $roles,
        ]);
    }
}

