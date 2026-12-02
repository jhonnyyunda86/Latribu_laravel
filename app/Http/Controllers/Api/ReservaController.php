<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Factura;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Services\CancelacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReservaController extends Controller
{
    /**
     * Listar reservas según el rol.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $query = Reserva::with(['mesa', 'user'])->latest();

        if ($userRole === 'cliente') {
            $query->where('user_id', $user->id);
        } else {
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }
            if ($request->filled('mesa_id')) {
                $query->where('mesa_id', $request->mesa_id);
            }
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('fecha')) {
            $query->whereDate('fecha_reserva', $request->fecha);
        }

        $reservas = $request->boolean('paginate', false)
            ? $query->paginate($request->input('per_page', 15))
            : $query->get();

        return response()->json([
            'success' => true,
            'data' => $reservas,
        ]);
    }

    /**
     * Ver detalle de una reserva.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $reserva = Reserva::with(['mesa', 'user'])->findOrFail($id);

        if ($userRole === 'cliente' && $reserva->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para ver esta reserva.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $reserva,
        ]);
    }

    /**
     * Crear una nueva reserva (Cliente o Mesero).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'mesa_id' => 'required|exists:mesas,id',
            'fecha_reserva' => 'required|date|after_or_equal:today',
            'hora_reserva' => 'required|string',
            'cantidad_personas' => 'required|integer|min:1',
            'observaciones' => 'nullable|string|max:500',
        ]);

        $mesa = Mesa::findOrFail($validated['mesa_id']);

        try {
            $reserva = DB::transaction(function () use ($validated, $mesa, $user) {
                // Crear la reserva
                $reserva = Reserva::create([
                    'user_id' => $user->id,
                    'mesa_id' => $mesa->id,
                    'fecha_reserva' => $validated['fecha_reserva'],
                    'hora_reserva' => $validated['hora_reserva'],
                    'cantidad_personas' => $validated['cantidad_personas'],
                    'estado' => 'Pendiente',
                    'observaciones' => $validated['observaciones'] ?? null,
                ]);

                // Generar pedido de reserva asociado
                $pedido = Pedido::create([
                    'user_id' => $user->id,
                    'mesa_id' => $mesa->id,
                    'mesero_id' => null,
                    'total' => 0.00,
                    'estado' => 'En Espera',
                    'tipo_pedido' => 'mesa',
                    'observaciones' => "Reserva Mesa #{$mesa->numero} para el " . date('d/m/Y', strtotime($validated['fecha_reserva'])) . " a las {$validated['hora_reserva']}",
                ]);

                // Generar comprobante de factura de reserva
                Factura::create([
                    'pedido_id' => $pedido->id,
                    'numero_factura' => 'FAC-RES-' . strtoupper(uniqid()),
                    'subtotal' => 0.00,
                    'impuesto' => 0.00,
                    'total' => 0.00,
                    'metodo_pago' => 'otros',
                    'estado_pago' => 'pendiente',
                ]);

                return $reserva;
            });

            return response()->json([
                'success' => true,
                'message' => 'Reserva creada exitosamente y comprobante generado.',
                'data' => $reserva->load(['mesa', 'user']),
            ], 201);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'message' => 'Error al crear la reserva: ' . $th->getMessage(),
            ], 500);
        }
    }

    /**
     * Actualizar estado de la reserva (Mesero / Admin).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $reserva = Reserva::findOrFail($id);

        $request->validate([
            'estado' => 'required|string|in:Pendiente,Confirmada,Cancelada,pendiente,confirmada,cancelada',
        ]);

        $reserva->update([
            'estado' => $request->estado,
        ]);

        // Si se confirma, podemos opcionalmente marcar la mesa como reservada
        if (strtolower($request->estado) === 'confirmada') {
            $reserva->mesa?->update(['estado' => 'Reservada']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Estado de la reserva actualizado exitosamente.',
            'data' => $reserva->fresh()->load(['mesa', 'user']),
        ]);
    }

    /**
     * Eliminar o cancelar reserva.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $reserva = Reserva::findOrFail($id);

        if ($userRole === 'cliente') {
            if ($reserva->user_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'No autorizado para eliminar esta reserva.',
                ], 403);
            }
            if ($reserva->estado !== 'Pendiente') {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo puedes cancelar reservas que aún están pendientes.',
                ], 422);
            }
        }

        app(CancelacionService::class)->eliminarReserva($reserva);

        return response()->json([
            'success' => true,
            'message' => 'Reserva eliminada exitosamente.',
        ]);
    }
}

