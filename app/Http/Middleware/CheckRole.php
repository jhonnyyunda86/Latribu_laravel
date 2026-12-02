<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado.',
            ], 401);
        }

        $userRole = strtolower($user->role?->name ?? '');

        // Normalizar nombres de roles aceptados
        $normalizedRoles = array_map('strtolower', $roles);

        $hasAccess = false;
        foreach ($normalizedRoles as $role) {
            if ($userRole === $role || 
               ($role === 'admin' && in_array($userRole, ['admin', 'administrador'])) ||
               ($role === 'administrador' && in_array($userRole, ['admin', 'administrador']))) {
                $hasAccess = true;
                break;
            }
        }

        if (!$hasAccess) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso no autorizado para tu rol de usuario.',
            ], 403);
        }

        return $next($request);
    }
}

