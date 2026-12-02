<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Factura;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FacturaController extends Controller
{
    /**
     * Listar facturas según el rol del usuario.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $query = Factura::with(['pedido.mesa', 'pedido.user', 'detalles'])->latest();

        if ($userRole === 'cliente') {
            $query->whereHas('pedido', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            });
        } else {
            if ($request->filled('estado_pago')) {
                $query->where('estado_pago', $request->estado_pago);
            }
            if ($request->filled('metodo_pago')) {
                $query->where('metodo_pago', $request->metodo_pago);
            }
            if ($request->filled('numero_factura')) {
                $query->where('numero_factura', 'like', "%{$request->numero_factura}%");
            }
        }

        $facturas = $request->boolean('paginate', false)
            ? $query->paginate($request->input('per_page', 15))
            : $query->get();

        return response()->json([
            'success' => true,
            'data' => $facturas,
        ]);
    }

    /**
     * Mostrar una factura específica.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $factura = Factura::with(['pedido.mesa', 'pedido.user', 'detalles'])->findOrFail($id);

        if ($userRole === 'cliente' && $factura->pedido?->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para ver esta factura.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $factura,
        ]);
    }

    /**
     * Descargar o visualizar el PDF del comprobante/factura en la app móvil.
     */
    public function pdf(Request $request, int $id): Response
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        $factura = Factura::with(['pedido.mesa', 'detalles'])->findOrFail($id);

        if ($userRole === 'cliente' && $factura->pedido?->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para descargar este comprobante.',
            ], 403);
        }

        $pdf = Pdf::loadView('clientes.factura_pdf', compact('factura'));
        $pdf->setPaper([0, 0, 226, 650], 'portrait');

        if ($request->boolean('base64', false)) {
            $output = $pdf->output();
            return response()->json([
                'success' => true,
                'numero_factura' => $factura->numero_factura,
                'filename' => "Factura-{$factura->numero_factura}.pdf",
                'base64' => base64_encode($output),
            ]);
        }

        return $pdf->download("Factura-{$factura->numero_factura}.pdf");
    }

    /**
     * Actualizar estado de pago y método de pago (Mesero / Admin).
     */
    public function updatePaymentStatus(Request $request, int $id): JsonResponse
    {
        $factura = Factura::with('pedido')->findOrFail($id);

        $validated = $request->validate([
            'estado_pago' => 'required|string|in:pagado,pendiente,anulado',
            'metodo_pago' => 'nullable|string|in:efectivo,tarjeta,transferencia,otros',
        ]);

        $factura->estado_pago = $validated['estado_pago'];
        if (!empty($validated['metodo_pago'])) {
            $factura->metodo_pago = $validated['metodo_pago'];
        }
        $factura->save();

        // Si se marca como pagado, actualizar el pedido correspondiente
        if ($validated['estado_pago'] === 'pagado' && $factura->pedido) {
            $factura->pedido->update(['estado' => 'Entregado']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Estado de pago actualizado exitosamente.',
            'data' => $factura->fresh()->load(['pedido.mesa', 'detalles']),
        ]);
    }
}

