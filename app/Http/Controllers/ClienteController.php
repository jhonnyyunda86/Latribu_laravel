<?php

namespace App\Http\Controllers;

use App\Models\Factura;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Services\CancelacionService;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Mesa;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    public function dashboard()
    {
        // Obtener estadísticas reales del cliente actual
        $userId = auth()->id();

        $reservasActivasCount = Reserva::where('user_id', $userId)
            ->where('estado', 'Confirmada')
            ->count();

        $totalPedidosCount = Pedido::sinReservas()->where('user_id', $userId)->count();

        $reservas = Reserva::where('user_id', $userId)->with('mesa')->latest()->get();

        // Pedidos activos para seguimiento en tiempo real
        $pedidosActivos = Pedido::sinReservas()->where('user_id', $userId)
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera', 'En Preparación'])
            ->with(['mesa', 'detalles.producto', 'factura'])
            ->latest()
            ->get();

        // Último pedido para mostrar resumen en caso de no tener órdenes activas
        $ultimoPedido = Pedido::sinReservas()->where('user_id', $userId)
            ->with(['mesa', 'detalles.producto', 'factura'])
            ->latest()
            ->first();

        return view('clientes.dashboard', compact(
            'reservasActivasCount',
            'totalPedidosCount',
            'reservas',
            'pedidosActivos',
            'ultimoPedido'
        ));
    }

    /**
     * Endpoint para sondeo en vivo (auto-polling en tiempo real)
     * Permite al cliente visualizar el avance sin recargar la página ni consultar WhatsApp.
     */
    public function estadoEnVivo()
    {
        $userId = auth()->id();

        $pedidosActivos = Pedido::sinReservas()->where('user_id', $userId)
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'En Espera', 'En Preparación'])
            ->with(['mesa', 'detalles.producto', 'factura'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'timestamp' => now()->toIso8601String(),
            'total_activos' => $pedidosActivos->count(),
            'pedidos' => $pedidosActivos->map(function ($p) {
                return [
                    'id' => $p->id,
                    'codigo' => sprintf('ORD-%05d', $p->id),
                    'total' => number_format($p->total, 0, ',', '.'),
                    'tipo' => $p->tipo_pedido,
                    'estado' => $p->estado,
                    'observaciones' => $p->observaciones,
                    'factura_id' => $p->factura?->id,
                    'tracking' => $p->tracking,
                    'detalles' => $p->detalles->map(fn($d) => [
                        'producto' => $d->producto?->nombre ?? 'Producto',
                        'cantidad' => $d->cantidad,
                        'observaciones' => $d->observaciones,
                        'subtotal' => number_format($d->subtotal, 0, ',', '.'),
                    ]),
                    'fecha' => $p->created_at->format('d/m/Y H:i'),
                ];
            }),
        ]);
    }

    public function facturas()
    {
        // Obtener las facturas del cliente a través de sus pedidos
        $facturas = Factura::whereHas('pedido', function ($q) {
            $q->where('user_id', auth()->id());
        })
        ->with(['pedido.mesa', 'detalles'])
        ->latest()
        ->get();

        return view('clientes.facturas', compact('facturas'));
    }

    public function menu()
    {
        $categorias = Categoria::all();
        $productos = Producto::with('categoria')->get();
        return view('clientes.menu', compact('categorias', 'productos'));
    }

    public function storePedido(Request $request)
    {
        $request->validate([
            'modalidad' => 'required|in:domicilio,recoger,llevar',
            'metodo_pago' => 'required|in:transferencia,contraentrega,pago_fisico,efectivo,tarjeta',
            'telefono' => 'required|string|max:50',
            'direccion' => 'required_if:modalidad,domicilio|nullable|string|max:255',
            'barrio' => 'required_if:modalidad,domicilio|nullable|string|max:255',
            'observaciones' => 'nullable|string',
            'productos' => 'required|array|min:1',
            'productos.*.id' => 'required|exists:productos,id',
            'productos.*.cantidad' => 'required|integer|min:1',
            'productos.*.observaciones' => 'nullable|string|max:255',
        ]);

        $tipoPedido = ($request->modalidad === 'domicilio') ? 'domicilio' : 'llevar';

        $total = 0;
        $pedidoItems = [];

        foreach ($request->productos as $item) {
            $producto = Producto::findOrFail($item['id']);
            $cantidad = (int) $item['cantidad'];
            $precioUnitario = (float) $producto->precio;
            $subtotal = $precioUnitario * $cantidad;
            $total += $subtotal;
            
            $pedidoItems[] = [
                'producto_id' => $producto->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $precioUnitario,
                'subtotal' => $subtotal,
                'observaciones' => $item['observaciones'] ?? null,
            ];
        }

        $metodoTexto = match($request->metodo_pago) {
            'transferencia' => 'Transferencia Digital',
            'contraentrega' => 'Pago Contraentrega',
            'pago_fisico' => 'Pago Físico en Gastrobar',
            default => ucfirst($request->metodo_pago)
        };

        if ($tipoPedido === 'domicilio') {
            $comentarios = "Modalidad: Domicilio | Dirección: " . $request->direccion . " (Barrio/Ref: " . $request->barrio . ") | Tel: " . $request->telefono;
        } else {
            $comentarios = "Modalidad: Para recoger en gastrobar | Tel: " . $request->telefono;
        }

        $comentarios .= " | Medio de Pago: " . $metodoTexto;

        if ($request->observaciones) {
            $comentarios .= " | Nota: " . $request->observaciones;
        }

        // Crear el pedido
        $pedido = Pedido::create([
            'user_id' => auth()->id(),
            'mesa_id' => null, // No tiene mesa
            'mesero_id' => null,
            'total' => $total,
            'estado' => 'En Espera', // se mapea a 'pendiente' en la base de datos por nuestro mutador
            'tipo_pedido' => $tipoPedido,
            'observaciones' => $comentarios,
        ]);

        // Registrar los detalles del pedido
        foreach ($pedidoItems as $detalle) {
            $pedido->detalles()->create($detalle);

            // Reducir stock del producto
            $producto = Producto::find($detalle['producto_id']);
            if ($producto && $producto->stock >= $detalle['cantidad']) {
                $producto->decrement('stock', $detalle['cantidad']);
            }
        }

        // Mapear método de pago para la factura
        $facturaMetodo = match($request->metodo_pago) {
            'transferencia' => 'transferencia',
            'tarjeta' => 'tarjeta',
            default => 'efectivo',
        };

        // Crear la factura correspondiente al pedido automáticamente
        $factura = Factura::create([
            'pedido_id' => $pedido->id,
            'numero_factura' => 'FAC-' . strtoupper(uniqid()),
            'subtotal' => $total,
            'impuesto' => 0.00,
            'total' => $total,
            'metodo_pago' => $facturaMetodo,
            'estado_pago' => 'pendiente',
        ]);

        // Registrar los detalles de la factura
        foreach ($pedidoItems as $detalle) {
            $prodObj = Producto::find($detalle['producto_id']);
            $nombreProd = $prodObj ? $prodObj->nombre : 'Desconocido';
            if (!empty($detalle['observaciones'])) {
                $nombreProd .= ' (' . $detalle['observaciones'] . ')';
            }

            $factura->detalles()->create([
                'producto_id' => $detalle['producto_id'],
                'nombre_producto' => substr($nombreProd, 0, 150),
                'cantidad' => $detalle['cantidad'],
                'precio_unitario' => $detalle['precio_unitario'],
                'subtotal' => $detalle['subtotal'],
            ]);
        }

        // Redirigir de forma inmediata a la vista de confirmación con comprobante digital
        return redirect()->route('cliente.pedidos.confirmacion', $pedido->id)
            ->with('success', '¡Orden confirmada exitosamente! Tu comprobante digital y código de orden han sido generados.');
    }

    public function confirmacion($id)
    {
        $pedido = Pedido::with(['mesa', 'detalles.producto', 'factura.detalles'])
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        return view('clientes.confirmacion', compact('pedido'));
    }

    public function descargarPdf($id)
    {
        $factura = Factura::whereHas('pedido', function($q) {
            $q->where('user_id', auth()->id());
        })
        ->with(['pedido.mesa', 'detalles'])
        ->findOrFail($id);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('clientes.factura_pdf', compact('factura'));

        // Custom POS ticket size: 80mm width (~226pt) x 650pt height
        $pdf->setPaper([0, 0, 226, 650], 'portrait');

        return $pdf->download("Factura-{$factura->numero_factura}.pdf");
    }

    public function reservas()
    {
        $userId = auth()->id();
        $reservas = Reserva::where('user_id', $userId)
            ->with('mesa')
            ->latest()
            ->get();
            
        $mesas = Mesa::orderBy('numero')->get();

        return view('clientes.reservas', compact('reservas', 'mesas'));
    }

    public function storeReserva(Request $request)
    {
        $request->validate([
            'mesa_id' => 'required|exists:mesas,id',
            'fecha_reserva' => 'required|date|after_or_equal:today',
            'hora_reserva' => 'required',
            'cantidad_personas' => 'required|integer|min:1',
            'observaciones' => 'nullable|string',
        ]);

        $mesa = Mesa::findOrFail($request->mesa_id);

        // Crear la reserva
        $reserva = Reserva::create([
            'user_id' => auth()->id(),
            'mesa_id' => $mesa->id,
            'fecha_reserva' => $request->fecha_reserva,
            'hora_reserva' => $request->hora_reserva,
            'cantidad_personas' => $request->cantidad_personas,
            'estado' => 'Pendiente', // se guarda como 'pendiente' en DB por mutador
            'observaciones' => $request->observaciones,
        ]);

        // Crear el pedido correspondiente al cobro de reserva
        $pedido = Pedido::create([
            'user_id' => auth()->id(),
            'mesa_id' => $mesa->id,
            'mesero_id' => null,
            'total' => 0.00, // Costo de reserva de $0 por defecto
            'estado' => 'En Espera', // mapea a 'pendiente'
            'tipo_pedido' => 'mesa',
            'observaciones' => "Reserva Mesa #{$mesa->numero} para el {$reserva->fecha_reserva->format('d/m/Y')} a las {$reserva->hora_reserva}",
        ]);

        // Crear la factura de reserva de $0 automáticamente
        $factura = Factura::create([
            'pedido_id' => $pedido->id,
            'numero_factura' => 'FAC-RES-' . strtoupper(uniqid()),
            'subtotal' => 0.00,
            'impuesto' => 0.00,
            'total' => 0.00,
            'metodo_pago' => 'otros',
            'estado_pago' => 'pendiente',
        ]);

        return redirect()->route('cliente.reservas')->with('success', '¡Tu reserva ha sido solicitada con éxito! Su comprobante de reserva ha sido generado en facturas.');
    }

    public function pedidos()
    {
        $userId = auth()->id();
        $pedidos = Pedido::sinReservas()->where('user_id', $userId)
            ->with(['mesa', 'detalles.producto', 'factura'])
            ->latest()
            ->get();

        return view('clientes.pedidos', compact('pedidos'));
    }

    /**
     * El cliente cancela su pedido (solo si sigue "En Espera"). Se elimina junto con su factura,
     * igual que en la API.
     */
    public function cancelarPedido(int $id)
    {
        $pedido = Pedido::where('user_id', auth()->id())->findOrFail($id);

        if ($pedido->estado !== 'En Espera') {
            return redirect()->route('cliente.pedidos')
                ->with('error', 'Solo puedes cancelar pedidos que aún no han entrado a cocina.');
        }

        app(CancelacionService::class)->eliminarPedido($pedido);

        return redirect()->route('cliente.pedidos')
            ->with('success', 'Tu pedido ' . sprintf('ORD-%05d', $id) . ' fue cancelado.');
    }

    /**
     * El cliente cancela su reserva (solo si sigue "Pendiente"). Se elimina junto con su
     * comprobante de reserva, igual que en la API.
     */
    public function cancelarReserva(int $id)
    {
        $reserva = Reserva::where('user_id', auth()->id())->findOrFail($id);

        if ($reserva->estado !== 'Pendiente') {
            return redirect()->route('cliente.reservas')
                ->with('error', 'Solo puedes cancelar reservas que aún están pendientes.');
        }

        app(CancelacionService::class)->eliminarReserva($reserva);

        return redirect()->route('cliente.reservas')
            ->with('success', 'Tu reserva fue cancelada.')->with('cancelada', true);
    }
}
