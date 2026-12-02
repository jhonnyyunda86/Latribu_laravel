<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\CancelacionService;
use Illuminate\Http\Request;

class PedidoController extends Controller
{
    public function index()
    {
        $pedidos = Pedido::sinReservas()->with(['user', 'mesa', 'mesero', 'detalles.producto'])->get();
        return view('admin.pedidos', compact('pedidos'));
    }

    public function updateStatus(Request $request, $id)
    {
        $pedido = Pedido::findOrFail($id);

        $request->validate([
            'estado' => 'required|string|in:En Espera,En Preparación,Entregado,Cancelado,pendiente,en_preparacion,entregado,cancelado',
        ]);

        $pedido->update([
            'estado' => $request->estado
        ]);

        return redirect()->back()->with('success', 'Estado del pedido actualizado exitosamente.');
    }

    public function destroy($id)
    {
        $pedido = Pedido::findOrFail($id);

        // Elimina detalles, factura y pedido; libera la mesa si queda sin pedidos activos
        app(CancelacionService::class)->eliminarPedido($pedido);

        return redirect()->back()->with('success', 'Pedido y su factura asociada eliminados exitosamente.');
    }
}
