<?php

namespace App\Http\Controllers\Admin;

use App\Support\ImagenesProducto;
use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index()
    {
        $categorias = Categoria::all();
        $productos = Producto::with('categoria')->get();
        return view('admin.menu', compact('categorias', 'productos'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'categoria_id' => 'required|exists:categorias,id',
            'nombre' => 'required|string|max:255',
            'descripcion' => 'nullable|string',
            'precio' => 'required|numeric|min:0',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'disponible' => 'boolean'
        ]);

        $validated['disponible'] = $request->has('disponible');

        if ($request->hasFile('imagen')) {
            $validated['imagen'] = ImagenesProducto::guardar($request->file('imagen'));
        }

        Producto::create($validated);

        return redirect()->back()->with('success', 'Producto creado exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $producto = Producto::findOrFail($id);

        $validated = $request->validate([
            'categoria_id' => 'required|exists:categorias,id',
            'nombre' => 'required|string|max:255',
            'descripcion' => 'nullable|string',
            'precio' => 'required|numeric|min:0',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'disponible' => 'boolean'
        ]);

        $validated['disponible'] = $request->has('disponible');

        if ($request->hasFile('imagen')) {
            // Eliminar imagen anterior local si existe y no es una URL externa
            ImagenesProducto::eliminar($producto->imagen);
            
            $validated['imagen'] = ImagenesProducto::guardar($request->file('imagen'));
        } else {
            // Si no se sube una nueva imagen, conservamos la actual
            unset($validated['imagen']);
        }

        $producto->update($validated);

        return redirect()->back()->with('success', 'Producto actualizado exitosamente.');
    }

    public function destroy($id)
    {
        $producto = Producto::findOrFail($id);
        
        // Verificar si existen relaciones que impidan el borrado físico (por ej. pedidos, facturas o movimientos)
        $hasRelations = $producto->detallesPedido()->exists() || 
                        $producto->detallesFactura()->exists() || 
                        \App\Models\MovimientoInventario::where('producto_id', $producto->id)->exists();

        if ($hasRelations) {
            // En vez de eliminar físicamente, marcamos como no disponible
            $producto->update([
                'disponible' => false,
                'stock' => 0
            ]);

            return redirect()->back()->with('success', 'El producto tiene historial de ventas o movimientos de inventario. Se ha marcado como NO disponible en el menú en lugar de eliminarse.');
        }

        // Eliminar imagen local física si existe
        ImagenesProducto::eliminar($producto->imagen);

        $producto->delete();

        return redirect()->back()->with('success', 'Producto eliminado exitosamente.');
    }
}
