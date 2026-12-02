<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['id' => 1, 'name' => 'Admin', 'description' => 'Administrador']);
        Role::create(['id' => 2, 'name' => 'Mesero', 'description' => 'Mesero']);
        Role::create(['id' => 3, 'name' => 'Cliente', 'description' => 'Cliente']);
    }

    public function test_public_menu_endpoints_respond_with_json(): void
    {
        $categoria = Categoria::create(['nombre' => 'Entradas', 'descripcion' => 'Para empezar', 'activo' => true]);
        Producto::create([
            'categoria_id' => $categoria->id,
            'nombre' => 'Nachos con Queso',
            'descripcion' => 'Deliciosos nachos',
            'precio' => 15000,
            'disponible' => true,
            'stock' => 10,
        ]);

        $responseCategorias = $this->getJson('/api/categorias');
        $responseCategorias->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');

        $responseProductos = $this->getJson('/api/productos');
        $responseProductos->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');
    }

    public function test_user_can_register_and_receive_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Juan',
            'last_name' => 'Perez',
            'email' => 'juan@example.com',
            'phone' => '3001234567',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'rol_id'],
                    'token',
                    'token_type',
                ],
            ]);

        $this->assertDatabaseHas('users', ['email' => 'juan@example.com']);
    }

    public function test_user_can_login_and_access_protected_routes(): void
    {
        $user = User::create([
            'rol_id' => 3,
            'name' => 'Maria',
            'last_name' => 'Gomez',
            'email' => 'maria@example.com',
            'password' => bcrypt('secret123'),
            'active' => true,
        ]);

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'maria@example.com',
            'password' => 'secret123',
        ]);

        $loginResponse->assertStatus(200);
        $token = $loginResponse->json('data.token');

        // Acceder a ruta protegida con token
        $meResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/auth/me');

        $meResponse->assertStatus(200)
            ->assertJsonPath('data.user.email', 'maria@example.com');
    }

    public function test_unauthenticated_request_to_protected_route_is_blocked(): void
    {
        $response = $this->getJson('/api/pedidos');
        $response->assertStatus(401);
    }

    public function test_health_and_new_order_tracking_endpoints(): void
    {
        $this->getJson('/api/health')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'online');

        $categoria = Categoria::create(['nombre' => 'Hamburguesas', 'descripcion' => 'Artesanales', 'activo' => true]);
        $producto = Producto::create([
            'categoria_id' => $categoria->id,
            'nombre' => 'La Ancestral',
            'descripcion' => 'Doble carne',
            'precio' => 21000,
            'disponible' => true,
            'stock' => 15,
        ]);

        $cliente = User::create([
            'rol_id' => 3,
            'name' => 'Carlos',
            'last_name' => 'Ruiz',
            'email' => 'carlos@example.com',
            'password' => bcrypt('secret123'),
            'active' => true,
        ]);

        $token = $cliente->createToken('flutter')->plainTextToken;

        // Crear pedido a domicilio con contraentrega y observaciones por item
        $pedidoResp = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/pedidos', [
                'tipo_pedido' => 'domicilio',
                'direccion' => 'Calle 10 # 5-20',
                'barrio' => 'Centro',
                'telefono' => '3105551234',
                'metodo_pago' => 'contraentrega',
                'productos' => [
                    [
                        'id' => $producto->id,
                        'cantidad' => 2,
                        'observaciones' => 'Sin cebolla',
                    ],
                ],
            ]);

        $pedidoResp->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', '42000.00');

        $pedidoId = $pedidoResp->json('data.id');

        // Consultar activos y seguimiento en tiempo real
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/pedidos/activos')
            ->assertStatus(200)
            ->assertJsonPath('count', 1);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson("/api/pedidos/{$pedidoId}/seguimiento")
            ->assertStatus(200)
            ->assertJsonPath('data.tracking.paso_actual', 1)
            ->assertJsonPath('data.tracking.porcentaje', 25);
    }

    public function test_admin_inventory_and_password_endpoints(): void
    {
        $admin = User::create([
            'rol_id' => 1,
            'name' => 'Admin',
            'last_name' => 'Tribu',
            'email' => 'admin@example.com',
            'password' => bcrypt('admin1234'),
            'active' => true,
        ]);

        $token = $admin->createToken('flutter_admin')->plainTextToken;

        // Crear bodega
        $bodegaResp = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/admin/inventario/bodegas', [
                'nombre' => 'Bodega Norte',
                'descripcion' => 'Cava principal',
            ]);
        $bodegaResp->assertStatus(201)->assertJsonPath('success', true);
        $bodegaId = $bodegaResp->json('data.id');

        // Actualizar bodega
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson("/api/admin/inventario/bodegas/{$bodegaId}", [
                'nombre' => 'Bodega Norte Actualizada',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.nombre', 'Bodega Norte Actualizada');

        // Registrar producto directamente en inventario
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/admin/inventario/productos', [
                'nombre' => 'Cerveza Artesanal',
                'precio' => 12000,
                'stock' => 24,
                'inventario_id' => $bodegaId,
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        // Cambiar contraseña y cerrar todas las sesiones
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/auth/password', [
                'current_password' => 'admin1234',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/auth/logout-all')
            ->assertStatus(200);
    }
}

