<?php

namespace Tests\Feature;

use App\Models\Factura;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CancelacionTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;
    private Mesa $mesa;

    protected function setUp(): void
    {
        parent::setUp();
        Role::create(['id' => 1, 'name' => 'Cliente', 'description' => 'Cliente']);
        Role::create(['id' => 2, 'name' => 'Admin', 'description' => 'Admin']);
        Role::create(['id' => 3, 'name' => 'Mesero', 'description' => 'Mesero']);

        $this->cliente = User::create([
            'rol_id' => 1, 'name' => 'Ana', 'last_name' => 'Ruiz',
            'email' => 'ana@example.com', 'password' => bcrypt('password'), 'active' => true,
        ]);
        $this->mesa = Mesa::create(['numero' => '5', 'capacidad' => 4, 'estado' => 'disponible']);
    }

    private function crearReservaApi(): Reserva
    {
        Sanctum::actingAs($this->cliente);
        $this->postJson('/api/reservas', [
            'mesa_id' => $this->mesa->id,
            'fecha_reserva' => now()->addDay()->toDateString(),
            'hora_reserva' => '19:00',
            'cantidad_personas' => 2,
        ])->assertStatus(201);

        return Reserva::latest('id')->first();
    }

    private function crearPedido(string $estado = 'En Espera'): Pedido
    {
        $pedido = Pedido::create([
            'user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id,
            'total' => 21000, 'estado' => $estado, 'tipo_pedido' => 'mesa',
        ]);
        Factura::create([
            'pedido_id' => $pedido->id, 'numero_factura' => 'FAC-' . $pedido->id,
            'subtotal' => 21000, 'impuesto' => 0, 'total' => 21000,
            'metodo_pago' => 'efectivo', 'estado_pago' => 'pendiente',
        ]);
        return $pedido;
    }

    public function test_pedidos_de_reserva_no_aparecen_en_lista_de_pedidos(): void
    {
        $this->crearReservaApi();
        $real = $this->crearPedido();

        $this->assertSame(2, Pedido::count());
        $this->assertSame([$real->id], Pedido::sinReservas()->pluck('id')->all());

        Sanctum::actingAs($this->cliente);
        $this->getJson('/api/pedidos')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/pedidos/activos')->assertOk()->assertJsonCount(1, 'data');

        // El comprobante de la reserva sigue visible en facturas
        $this->getJson('/api/facturas')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_api_cancelar_reserva_elimina_su_pedido_y_comprobante(): void
    {
        $reserva = $this->crearReservaApi();
        $otro = $this->crearPedido();

        $this->deleteJson("/api/reservas/{$reserva->id}")->assertOk();

        $this->assertDatabaseMissing('reservas', ['id' => $reserva->id]);
        $this->assertSame([$otro->id], Pedido::pluck('id')->all());
        $this->assertSame(0, Factura::where('numero_factura', 'like', 'FAC-RES-%')->count());
    }

    public function test_cliente_no_puede_cancelar_reserva_confirmada(): void
    {
        $reserva = $this->crearReservaApi();
        $reserva->update(['estado' => 'Confirmada']);

        $this->deleteJson("/api/reservas/{$reserva->id}")->assertStatus(422);
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id]);
    }

    public function test_web_cliente_cancela_pedido_en_espera_y_libera_mesa(): void
    {
        $this->mesa->update(['estado' => 'ocupada']);
        $pedido = $this->crearPedido();

        $this->actingAs($this->cliente)
            ->delete("/cliente/pedidos/{$pedido->id}")
            ->assertRedirect('/cliente/pedidos');

        $this->assertDatabaseMissing('pedidos', ['id' => $pedido->id]);
        $this->assertDatabaseMissing('facturas', ['pedido_id' => $pedido->id]);
        $this->assertSame('disponible', strtolower($this->mesa->fresh()->estado));
    }

    public function test_web_cliente_no_cancela_pedido_en_preparacion(): void
    {
        $pedido = $this->crearPedido('En Preparación');

        $this->actingAs($this->cliente)
            ->delete("/cliente/pedidos/{$pedido->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('pedidos', ['id' => $pedido->id]);
    }

    public function test_web_cliente_cancela_reserva_pendiente(): void
    {
        $reserva = $this->crearReservaApi();

        $this->actingAs($this->cliente)
            ->delete("/cliente/reservas/{$reserva->id}")
            ->assertRedirect('/cliente/reservas');

        $this->assertDatabaseMissing('reservas', ['id' => $reserva->id]);
        $this->assertSame(0, Pedido::count());
    }

    public function test_vistas_cliente_muestran_boton_cancelar(): void
    {
        $this->crearReservaApi();
        $this->crearPedido();

        $this->actingAs($this->cliente)->get('/cliente/pedidos')
            ->assertOk()->assertSee('Cancelar Pedido');
        $this->actingAs($this->cliente)->get('/cliente/reservas')
            ->assertOk()->assertSee('Cancelar Reserva');
    }

    public function test_web_cliente_no_cancela_reserva_ajena(): void
    {
        $reserva = $this->crearReservaApi();
        $otro = User::create([
            'rol_id' => 1, 'name' => 'Luis', 'last_name' => 'Gil',
            'email' => 'luis@example.com', 'password' => bcrypt('password'), 'active' => true,
        ]);

        $this->actingAs($otro)->delete("/cliente/reservas/{$reserva->id}")->assertNotFound();
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id]);
    }
}
