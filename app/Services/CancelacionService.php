<?php

namespace App\Services;

use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Reserva;
use Illuminate\Support\Facades\DB;

/**
 * Lógica única para cancelar (eliminar) pedidos y reservas.
 * La usan la web y la API para que ambas se comporten igual.
 */
class CancelacionService
{
    /** Estados de pedido que mantienen una mesa ocupada. */
    private const ESTADOS_ACTIVOS = ['pendiente', 'en_preparacion'];

    /**
     * Elimina un pedido con sus detalles y su factura.
     * Si la mesa quedó ocupada solo por este pedido, la libera.
     */
    public function eliminarPedido(Pedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $mesaId = $pedido->mesa_id;

            $this->borrarPedido($pedido);

            if ($mesaId) {
                $this->liberarMesaSiQuedaLibre($mesaId);
            }
        });
    }

    /**
     * Elimina una reserva junto con el pedido de $0 y el comprobante (FAC-RES-*)
     * que se generaron al crearla. Si la mesa estaba "Reservada" y ya no tiene
     * otras reservas confirmadas, vuelve a "Disponible".
     */
    public function eliminarReserva(Reserva $reserva): void
    {
        DB::transaction(function () use ($reserva) {
            $pedidoReserva = $this->pedidoDeReserva($reserva);
            if ($pedidoReserva) {
                $this->borrarPedido($pedidoReserva);
            }

            $mesaId = $reserva->mesa_id;
            $reserva->delete();

            $mesa = Mesa::find($mesaId);
            if ($mesa && strtolower($mesa->estado) === 'reservada') {
                $otrasConfirmadas = Reserva::where('mesa_id', $mesaId)
                    ->where('estado', 'confirmada')
                    ->exists();
                if (!$otrasConfirmadas) {
                    $mesa->update(['estado' => 'disponible']);
                }
            }
        });
    }

    /**
     * Busca el pedido de $0 creado junto con la reserva (mismo usuario y mesa,
     * comprobante FAC-RES-* y creado en el mismo instante que la reserva).
     */
    public function pedidoDeReserva(Reserva $reserva): ?Pedido
    {
        $creada = $reserva->created_at;

        return Pedido::soloReservas()
            ->where('user_id', $reserva->user_id)
            ->where('mesa_id', $reserva->mesa_id)
            ->when($creada, fn ($q) => $q->whereBetween('created_at', [
                $creada->copy()->subSeconds(10),
                $creada->copy()->addSeconds(10),
            ]))
            ->orderBy('id')
            ->first();
    }

    private function borrarPedido(Pedido $pedido): void
    {
        if ($pedido->factura) {
            $pedido->factura->detalles()->delete();
            $pedido->factura->delete();
        }
        $pedido->detalles()->delete();
        $pedido->delete();
    }

    private function liberarMesaSiQuedaLibre(int $mesaId): void
    {
        $mesa = Mesa::find($mesaId);
        if (!$mesa || strtolower($mesa->estado) !== 'ocupada') {
            return;
        }

        $sigueOcupada = Pedido::sinReservas()
            ->where('mesa_id', $mesaId)
            ->whereIn('estado', self::ESTADOS_ACTIVOS)
            ->exists();

        if (!$sigueOcupada) {
            $mesa->update(['estado' => 'disponible']);
        }
    }
}
