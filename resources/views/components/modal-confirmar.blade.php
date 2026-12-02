{{--
    Modal de confirmación con el estilo del sistema (reemplaza el confirm() del navegador).
    Se usa dentro de un x-data que tenga la variable `confirmar`:
        confirmar = { action: '/ruta/a/eliminar', etiqueta: 'ORD-00012' }
    Mientras `confirmar` sea null el modal está oculto.
--}}
@props([
    'titulo',
    'mensaje',
    'botonConfirmar' => 'Sí, cancelar',
    'botonVolver' => 'No, volver',
])

<div x-show="confirmar !== null"
     x-cloak
     @keydown.escape.window="confirmar = null"
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4"
     x-transition:enter="transition ease-out duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     role="dialog" aria-modal="true">

    <div class="bg-white rounded-2xl p-6 w-full max-w-sm border border-gray-200 shadow-2xl text-center space-y-4"
         @click.away="confirmar = null"
         x-show="confirmar !== null"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-90"
         x-transition:enter-end="opacity-100 scale-100">

        <div class="w-16 h-16 bg-red-50 text-red-600 rounded-full flex items-center justify-center mx-auto border-2 border-red-200 shadow-md">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
            </svg>
        </div>

        <div class="space-y-1">
            <h4 class="text-md font-bold text-[#2c1d11]">{{ $titulo }}</h4>
            <span class="inline-block text-[10px] uppercase tracking-wider text-[#d4af37] font-bold" x-text="confirmar?.etiqueta"></span>
            <p class="text-xs text-gray-500 font-light leading-relaxed">{{ $mensaje }}</p>
        </div>

        <form method="POST" :action="confirmar?.action" class="pt-2 grid grid-cols-2 gap-2">
            @csrf
            @method('DELETE')
            <button type="button" @click="confirmar = null"
                    class="w-full py-2.5 bg-white hover:bg-gray-50 text-gray-600 font-bold rounded-xl text-xs uppercase tracking-wider transition border border-gray-200">
                {{ $botonVolver }}
            </button>
            <button type="submit"
                    class="w-full py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl text-xs uppercase tracking-wider transition shadow-sm">
                {{ $botonConfirmar }}
            </button>
        </form>
    </div>
</div>
