<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Reserva;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class DashboardController extends Controller
{
    /**
     * Resumen de dashboard adaptado al rol del usuario en la app móvil.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userRole = strtolower($user->role?->name ?? '');

        if ($userRole === 'cliente') {
            return $this->clienteDashboard($user);
        }

        if ($userRole === 'mesero') {
            return $this->meseroDashboard($user);
        }

        return $this->adminDashboard();
    }

    private function clienteDashboard($user): JsonResponse
    {
        $reservasActivasCount = Reserva::where('user_id', $user->id)
            ->whereIn('estado', ['pendiente', 'confirmada', 'Pendiente', 'Confirmada'])
            ->count();

        $pedidosActivos = Pedido::sinReservas()->where('user_id', $user->id)
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera', 'En Preparación'])
            ->with(['mesa', 'detalles.producto', 'factura'])
            ->latest()
            ->get();

        $pedidosActivosCount = $pedidosActivos->count();

        $totalPedidosCount = Pedido::sinReservas()->where('user_id', $user->id)->count();

        $ultimosPedidos = Pedido::sinReservas()->where('user_id', $user->id)
            ->with(['mesa', 'detalles.producto', 'factura'])
            ->latest()
            ->take(5)
            ->get();

        $ultimasReservas = Reserva::where('user_id', $user->id)
            ->with('mesa')
            ->latest()
            ->take(5)
            ->get();

        return response()->json([
            'success' => true,
            'role' => 'cliente',
            'data' => [
                'reservas_activas_count' => $reservasActivasCount,
                'pedidos_activos_count' => $pedidosActivosCount,
                'total_pedidos_count' => $totalPedidosCount,
                'pedidos_activos' => $pedidosActivos,
                'ultimos_pedidos' => $ultimosPedidos,
                'ultimas_reservas' => $ultimasReservas,
            ],
        ]);
    }

    private function meseroDashboard($user): JsonResponse
    {
        $mesas = Mesa::orderBy('numero')->get();
        $mesasDisponibles = $mesas->where('estado', 'Disponible')->count();
        $mesasOcupadas = $mesas->where('estado', 'Ocupada')->count();

        $pedidosActivos = Pedido::sinReservas()->where('mesero_id', $user->id)
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera', 'En Preparación'])
            ->count();

        $totalEntregasHoy = Pedido::sinReservas()->where('mesero_id', $user->id)
            ->whereIn('estado', ['entregado', 'Entregado'])
            ->whereDate('created_at', today())
            ->count();

        $pedidosPendientes = Pedido::sinReservas()->with(['mesa', 'detalles.producto', 'user'])
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera', 'En Preparación'])
            ->latest()
            ->take(10)
            ->get();

        return response()->json([
            'success' => true,
            'role' => 'mesero',
            'data' => [
                'mesas_totales' => $mesas->count(),
                'mesas_disponibles' => $mesasDisponibles,
                'mesas_ocupadas' => $mesasOcupadas,
                'pedidos_activos' => $pedidosActivos,
                'entregas_hoy' => $totalEntregasHoy,
                'pedidos_pendientes' => $pedidosPendientes,
            ],
        ]);
    }

    private function adminDashboard(): JsonResponse
    {
        $hoy = today()->toDateString();
        $inicioMes = now()->startOfMonth()->toDateString();
        $finMes = now()->endOfMonth()->toDateString();

        $ventasTotalesHoy = Pedido::whereIn('estado', ['entregado', 'Entregado'])
            ->whereDate('created_at', $hoy)
            ->sum('total');

        $ventasTotalesMes = Pedido::whereIn('estado', ['entregado', 'Entregado'])
            ->whereBetween('created_at', [$inicioMes . ' 00:00:00', $finMes . ' 23:59:59'])
            ->sum('total');

        $pedidosCountMes = Pedido::sinReservas()->whereBetween('created_at', [$inicioMes . ' 00:00:00', $finMes . ' 23:59:59'])->count();
        $reservasCountMes = Reserva::whereBetween('created_at', [$inicioMes . ' 00:00:00', $finMes . ' 23:59:59'])->count();
        $mesasCount = Mesa::count();

        $productosMasVendidos = DB::table('detalle_pedidos')
            ->join('productos', 'detalle_pedidos.producto_id', '=', 'productos.id')
            ->join('pedidos', 'detalle_pedidos.pedido_id', '=', 'pedidos.id')
            ->whereIn('pedidos.estado', ['entregado', 'Entregado'])
            ->whereBetween('pedidos.created_at', [$inicioMes . ' 00:00:00', $finMes . ' 23:59:59'])
            ->select('productos.id', 'productos.nombre', DB::raw('SUM(detalle_pedidos.cantidad) as cantidad'), DB::raw('SUM(detalle_pedidos.subtotal) as total'))
            ->groupBy('productos.id', 'productos.nombre')
            ->orderBy('cantidad', 'desc')
            ->limit(5)
            ->get();

        return response()->json([
            'success' => true,
            'role' => 'admin',
            'data' => [
                'ventas_totales_hoy' => (float) $ventasTotalesHoy,
                'ventas_totales_mes' => (float) $ventasTotalesMes,
                'pedidos_mes_count' => $pedidosCountMes,
                'reservas_mes_count' => $reservasCountMes,
                'mesas_count' => $mesasCount,
                'productos_mas_vendidos' => $productosMasVendidos,
            ],
        ]);
    }

    /**
     * Reporte estadístico avanzado con filtros de fecha (Admin).
     */
    public function reportes(Request $request): JsonResponse
    {
        $fechaInicio = $request->input('fecha_inicio', now()->startOfMonth()->format('Y-m-d'));
        $fechaFin = $request->input('fecha_fin', now()->endOfMonth()->format('Y-m-d'));

        $ventasTotales = Pedido::whereIn('estado', ['entregado', 'Entregado'])
            ->whereBetween('created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
            ->sum('total');

        $pedidosCount = Pedido::sinReservas()->whereBetween('created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])->count();
        $reservasCount = Reserva::whereBetween('created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])->count();

        $ventasPorCategoria = DB::table('detalle_pedidos')
            ->join('productos', 'detalle_pedidos.producto_id', '=', 'productos.id')
            ->join('categorias', 'productos.categoria_id', '=', 'categorias.id')
            ->join('pedidos', 'detalle_pedidos.pedido_id', '=', 'pedidos.id')
            ->whereIn('pedidos.estado', ['entregado', 'Entregado'])
            ->whereBetween('pedidos.created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
            ->select('categorias.nombre as categoria', DB::raw('SUM(detalle_pedidos.subtotal) as total'))
            ->groupBy('categorias.id', 'categorias.nombre')
            ->get();

        $productosMasVendidos = DB::table('detalle_pedidos')
            ->join('productos', 'detalle_pedidos.producto_id', '=', 'productos.id')
            ->join('pedidos', 'detalle_pedidos.pedido_id', '=', 'pedidos.id')
            ->whereIn('pedidos.estado', ['entregado', 'Entregado'])
            ->whereBetween('pedidos.created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
            ->select('productos.nombre', DB::raw('SUM(detalle_pedidos.cantidad) as cantidad'), DB::raw('SUM(detalle_pedidos.subtotal) as total'))
            ->groupBy('productos.id', 'productos.nombre')
            ->orderBy('cantidad', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => $fechaFin,
                'ventas_totales' => (float) $ventasTotales,
                'pedidos_count' => $pedidosCount,
                'reservas_count' => $reservasCount,
                'ventas_por_categoria' => $ventasPorCategoria,
                'productos_mas_vendidos' => $productosMasVendidos,
            ],
        ]);
    }

    /**
     * Exportar reporte estadístico en PDF (descarga directa o Base64 para Flutter).
     */
    public function reportesPdf(Request $request): Response
    {
        $fechaInicio = $request->input('fecha_inicio', now()->startOfMonth()->format('Y-m-d'));
        $fechaFin = $request->input('fecha_fin', now()->endOfMonth()->format('Y-m-d'));

        $ventasTotales = Pedido::whereIn('estado', ['entregado', 'Entregado'])
            ->whereBetween('created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
            ->sum('total');

        $pedidosCount = Pedido::sinReservas()->whereBetween('created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])->count();
        $reservasCount = Reserva::whereBetween('created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])->count();
        $mesasCount = Mesa::count();

        $ventasPorCategoria = DB::table('detalle_pedidos')
            ->join('productos', 'detalle_pedidos.producto_id', '=', 'productos.id')
            ->join('categorias', 'productos.categoria_id', '=', 'categorias.id')
            ->join('pedidos', 'detalle_pedidos.pedido_id', '=', 'pedidos.id')
            ->whereIn('pedidos.estado', ['entregado', 'Entregado'])
            ->whereBetween('pedidos.created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
            ->select('categorias.nombre as categoria', DB::raw('SUM(detalle_pedidos.subtotal) as total'))
            ->groupBy('categorias.id', 'categorias.nombre')
            ->get();

        $productosMasVendidos = DB::table('detalle_pedidos')
            ->join('productos', 'detalle_pedidos.producto_id', '=', 'productos.id')
            ->join('pedidos', 'detalle_pedidos.pedido_id', '=', 'pedidos.id')
            ->whereIn('pedidos.estado', ['entregado', 'Entregado'])
            ->whereBetween('pedidos.created_at', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
            ->select('productos.nombre', DB::raw('SUM(detalle_pedidos.cantidad) as cantidad'), DB::raw('SUM(detalle_pedidos.subtotal) as total'))
            ->groupBy('productos.id', 'productos.nombre')
            ->orderBy('cantidad', 'desc')
            ->limit(10)
            ->get();

        $pdf = Pdf::loadView('admin.reportes-pdf', compact(
            'ventasTotales',
            'pedidosCount',
            'reservasCount',
            'mesasCount',
            'ventasPorCategoria',
            'productosMasVendidos',
            'fechaInicio',
            'fechaFin'
        ));

        $filename = "reporte-tribu-{$fechaInicio}-a-{$fechaFin}.pdf";

        if ($request->boolean('base64', false)) {
            return response()->json([
                'success' => true,
                'filename' => $filename,
                'base64' => base64_encode($pdf->output()),
            ]);
        }

        return $pdf->download($filename);
    }
}

