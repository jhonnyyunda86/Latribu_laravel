<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Fotos de productos subidas desde la app o la web.
 * En Wasmer se guardan en un volumen persistente (UPLOADS_PATH) y Laravel
 * las sirve en /uploads/{archivo}; aquí el volumen es una carpeta temporal.
 */
class InventarioImagenTest extends TestCase
{
    use RefreshDatabase;

    private string $volumen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->volumen = sys_get_temp_dir() . '/la_tribu_uploads_' . uniqid();
        config(['filesystems.uploads_path' => $this->volumen]);

        Role::create(['id' => 1, 'name' => 'Cliente', 'description' => 'Cliente']);
        Role::create(['id' => 2, 'name' => 'Admin', 'description' => 'Admin']);
        Role::create(['id' => 3, 'name' => 'Mesero', 'description' => 'Mesero']);
        $admin = User::create([
            'rol_id' => 2, 'name' => 'Ad', 'last_name' => 'Min',
            'email' => 'admin@example.com', 'password' => bcrypt('password'), 'active' => true,
        ]);
        Sanctum::actingAs($admin);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->volumen);
        parent::tearDown();
    }

    public function test_crear_producto_de_inventario_con_foto_y_verla(): void
    {
        $bodega = Inventario::create(['nombre' => 'Barra', 'activo' => true]);

        $this->post('/api/admin/inventario/productos', [
            'nombre' => 'Club Colombia',
            'precio' => 6000,
            'stock' => 10,
            'inventario_id' => $bodega->id,
            'imagen' => UploadedFile::fake()->image('club.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertCreated();

        $producto = Producto::where('nombre', 'Club Colombia')->firstOrFail();
        $this->assertStringStartsWith('/uploads/', $producto->imagen);
        $archivo = basename($producto->imagen);
        $this->assertFileExists($this->volumen . '/' . $archivo, 'se guarda en el volumen');
        $this->assertFileDoesNotExist(public_path('uploads/' . $archivo));

        $this->get($producto->imagen)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_cambiar_solo_la_foto_de_un_producto(): void
    {
        $cat = Categoria::create(['nombre' => 'Bebidas en botella', 'activo' => true]);
        $producto = Producto::create([
            'categoria_id' => $cat->id, 'nombre' => 'Corona', 'precio' => 8000,
            'stock' => 12, 'disponible' => true,
        ]);

        $res = $this->post("/api/admin/productos/{$producto->id}", [
            'imagen' => UploadedFile::fake()->image('corona.png', 200, 200),
        ], ['Accept' => 'application/json']);

        $res->assertOk();
        $producto->refresh();
        $this->assertSame('Corona', $producto->nombre);
        $this->assertSame(12, $producto->stock);
        $this->assertFileExists($this->volumen . '/' . basename($producto->imagen));
        $this->get($producto->imagen)->assertOk();
        $this->assertNotNull($res->json('data.imagen_url'));
    }

    public function test_al_cambiar_la_foto_se_borra_la_anterior_del_volumen(): void
    {
        $cat = Categoria::create(['nombre' => 'Bebidas en botella', 'activo' => true]);
        $producto = Producto::create([
            'categoria_id' => $cat->id, 'nombre' => 'Águila', 'precio' => 5000, 'disponible' => true,
        ]);
        $this->post("/api/admin/productos/{$producto->id}", [
            'imagen' => UploadedFile::fake()->image('a.png'),
        ], ['Accept' => 'application/json'])->assertOk();
        $vieja = $this->volumen . '/' . basename($producto->fresh()->imagen);

        $this->travel(2)->seconds();
        $this->post("/api/admin/productos/{$producto->id}", [
            'imagen' => UploadedFile::fake()->image('b.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertFileDoesNotExist($vieja);
        $this->assertFileExists($this->volumen . '/' . basename($producto->fresh()->imagen));
    }

    public function test_no_sirve_archivos_fuera_de_la_carpeta_ni_inexistentes(): void
    {
        $this->get('/uploads/no-existe.jpg')->assertNotFound();
        $this->get('/uploads/..%2F..%2F.env')->assertNotFound();
    }
}
