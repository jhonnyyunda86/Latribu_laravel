<x-cliente-layout>
    <x-slot name="header">
        {{ __('Mi Portal de Cliente') }}
    </x-slot>

    <div class="space-y-6">
        <!-- Tarjeta de Bienvenida Estilo Vintage La Tribu -->
        <div class="bg-[#121619] rounded-2xl p-6 text-white shadow-xl relative overflow-hidden border border-[#d4af37]/20">
            <div class="absolute right-0 top-0 translate-x-12 -translate-y-12 w-64 h-64 bg-[#d4af37]/5 rounded-full blur-3xl pointer-events-none"></div>
            
            <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                <div>
                    <span class="text-[9px] tracking-[0.3em] text-[#d4af37] font-bold uppercase block mb-1.5">• LA RECETA ORIGINAL •</span>
                    <h3 class="text-3xl font-serif tracking-wide italic text-white mb-2">¡Bienvenido a La Tribu, {{ Auth::user()->name }}!</h3>
                    <p class="text-xs text-gray-400 max-w-xl font-light leading-relaxed">Disfruta de la mejor experiencia gastronómica familiar en nuestro salón. Reserva tu mesa favorita de forma fácil, mantente al día con tus beneficios y realiza tus pedidos favoritos.</p>
                </div>
                
                <div class="flex items-center gap-4 bg-white/5 backdrop-blur-sm p-4 rounded-xl border border-white/10 shrink-0">
                    <div class="text-right">
                        <span class="text-[9px] text-[#d4af37] uppercase tracking-widest block font-bold leading-none mb-1">Mis Puntos La Tribu</span>
                        <span class="text-lg font-bold text-white font-mono">1,250 Pts</span>
                    </div>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div x-data="{ successModalOpen: true }" x-show="successModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" x-cloak>
                <div class="bg-white rounded-2xl p-6 w-full max-w-sm border border-gray-200 shadow-2xl text-center space-y-4"
                     x-show="successModalOpen" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 scale-90" x-transition:enter-end="opacity-100 scale-100">
                    
                    <div class="w-16 h-16 bg-green-50 text-green-600 rounded-full flex items-center justify-center mx-auto border-2 border-green-200 shadow-md">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>

                    <div class="space-y-1">
                        <h4 class="text-md font-bold text-[#2c1d11]">¡Acción Completada!</h4>
                        <p class="text-xs text-gray-500 font-light leading-relaxed">{{ session('success') }}</p>
                    </div>

                    <div class="pt-2">
                        <button @click="successModalOpen = false" class="w-full py-2.5 bg-[#d4af37] hover:bg-yellow-600 text-[#121619] font-bold rounded-xl text-xs uppercase tracking-wider transition shadow-sm">
                            Aceptar
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <!-- SEGUIMIENTO DEL ESTADO DEL PEDIDO EN TIEMPO REAL (ACTUALIZACIÓN EN VIVO) -->
        <div x-data="{
                pedidos: {{ $pedidosActivos->map(fn($p) => [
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
                ])->toJson() }},
                selectedIndex: 0,
                lastChecked: 'En vivo',
                get activePedido() {
                    return this.pedidos.length > 0 ? this.pedidos[this.selectedIndex] : null;
                },
                fetchLiveStatus() {
                    fetch('{{ route('cliente.pedidos.estado-en-vivo') }}')
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                this.pedidos = data.pedidos;
                                this.lastChecked = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                                if (this.selectedIndex >= this.pedidos.length) {
                                    this.selectedIndex = 0;
                                }
                            }
                        })
                        .catch(err => console.error('Error al actualizar estado en vivo:', err));
                },
                init() {
                    // Consulta automática cada 5 segundos sin recargar la página
                    setInterval(() => {
                        this.fetchLiveStatus();
                    }, 5000);
                }
             }"
             class="space-y-4">
            
            <!-- CASO 1: CUANDO HAY PEDIDOS EN CURSO / PREPARACIÓN -->
            <template x-if="pedidos.length > 0">
                <div class="bg-gradient-to-br from-[#121619] via-[#1a1f24] to-[#121619] rounded-2xl p-6 text-white shadow-2xl border-2 border-[#d4af37]/40 relative overflow-hidden">
                    <div class="absolute -right-16 -top-16 w-56 h-56 bg-[#d4af37]/10 rounded-full blur-2xl pointer-events-none"></div>

                    <!-- Cabecera de Seguimiento -->
                    <div class="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-white/10 pb-4">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="relative flex h-3 w-3">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                                </span>
                                <span class="text-[10px] tracking-[0.25em] text-[#d4af37] font-extrabold uppercase">
                                    SEGUIMIENTO EN TIEMPO REAL
                                </span>
                                <span class="text-[10px] bg-white/10 px-2 py-0.5 rounded text-gray-300 font-mono" x-text="'Actualizado: ' + lastChecked"></span>
                            </div>
                            <h3 class="text-xl font-serif tracking-wide text-white flex items-center gap-2">
                                <span>Orden Activa</span>
                                <span class="text-[#d4af37] font-mono font-bold" x-text="activePedido ? activePedido.codigo : ''"></span>
                                <span class="text-[10px] uppercase px-2.5 py-0.5 rounded-full font-sans font-bold bg-[#d4af37]/20 text-[#d4af37] border border-[#d4af37]/40" x-text="activePedido ? activePedido.tipo : ''"></span>
                            </h3>
                            <p class="text-xs text-gray-300 font-light">Visualiza en tiempo real cada fase de preparación sin necesidad de consultar por WhatsApp ni realizar llamadas.</p>
                        </div>

                        <!-- Selector si hay más de 1 pedido activo -->
                        <template x-if="pedidos.length > 1">
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="text-xs text-gray-400">Ver orden:</span>
                                <template x-for="(ped, idx) in pedidos" :key="ped.id">
                                    <button @click="selectedIndex = idx"
                                            :class="selectedIndex === idx ? 'bg-[#d4af37] text-[#121619] font-bold' : 'bg-white/10 text-white hover:bg-white/20'"
                                            class="px-2.5 py-1 rounded-lg text-xs transition font-mono"
                                            x-text="'#' + ped.id">
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- STEPPER DE PROGRESO EN VIVO (4 PASOS) -->
                    <div class="relative z-10 py-6">
                        <div class="relative max-w-3xl mx-auto">
                            <!-- Línea de fondo del stepper -->
                            <div class="absolute top-5 left-8 right-8 h-1 bg-gray-700/60 -z-0 rounded-full"></div>
                            <!-- Línea de progreso activa con transición suave -->
                            <div class="absolute top-5 left-8 h-1 bg-gradient-to-r from-[#d4af37] via-yellow-400 to-emerald-400 -z-0 rounded-full transition-all duration-700 ease-out"
                                 :style="'width: ' + ((activePedido ? (activePedido.tracking.porcentaje - 15) : 10)) + '%'"></div>

                            <div class="grid grid-cols-4 gap-2 relative z-10">
                                <template x-for="paso in activePedido?.tracking.pasos" :key="paso.numero">
                                    <div class="flex flex-col items-center text-center">
                                        <!-- Círculo del Paso -->
                                        <div :class="{
                                                'bg-emerald-500 text-white ring-4 ring-emerald-500/20 shadow-lg shadow-emerald-500/30': paso.completado && !paso.activo,
                                                'bg-[#d4af37] text-[#121619] ring-4 ring-[#d4af37]/30 scale-110 shadow-xl shadow-[#d4af37]/40': paso.activo,
                                                'bg-gray-800 text-gray-500 border border-gray-700': !paso.completado && !paso.activo
                                             }"
                                             class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-xs transition-all duration-500 relative">
                                            
                                            <!-- Indicador pulsante en el paso activo -->
                                            <template x-if="paso.activo">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#d4af37] opacity-60 pointer-events-none"></span>
                                            </template>

                                            <!-- Íconos de cada fase -->
                                            <template x-if="paso.numero === 1">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                </svg>
                                            </template>
                                            <template x-if="paso.numero === 2">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z" />
                                                </svg>
                                            </template>
                                            <template x-if="paso.numero === 3">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" />
                                                </svg>
                                            </template>
                                            <template x-if="paso.numero === 4">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                </svg>
                                            </template>
                                        </div>

                                        <!-- Textos del paso -->
                                        <div class="mt-2 space-y-0.5">
                                            <span :class="paso.activo ? 'text-[#d4af37] font-bold' : (paso.completado ? 'text-white font-medium' : 'text-gray-500 font-light')"
                                                  class="text-xs block" x-text="paso.nombre"></span>
                                            <span class="text-[9px] text-gray-400 block hidden sm:block" x-text="paso.subtitulo"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- TARJETA DEL ESTADO ACTUAL Y MENSAJE DE COCINA -->
                    <div class="relative z-10 bg-white/5 backdrop-blur-md rounded-xl p-4 border border-white/10 space-y-3">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                                     :class="{
                                        'bg-blue-500/20 text-blue-400': activePedido?.tracking.paso_actual === 1,
                                        'bg-amber-500/20 text-[#d4af37]': activePedido?.tracking.paso_actual === 2,
                                        'bg-purple-500/20 text-purple-300': activePedido?.tracking.paso_actual === 3,
                                        'bg-emerald-500/20 text-emerald-400': activePedido?.tracking.paso_actual === 4
                                     }">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-white tracking-wide" x-text="activePedido ? activePedido.tracking.titulo : ''"></h4>
                                    <p class="text-xs text-gray-300 font-light" x-text="activePedido ? activePedido.tracking.descripcion : ''"></p>
                                </div>
                            </div>

                            <div class="flex items-center gap-3 bg-black/30 px-3.5 py-2 rounded-xl border border-white/10 shrink-0">
                                <div class="text-right">
                                    <span class="text-[9px] uppercase tracking-wider text-gray-400 block">Tiempo Estimado</span>
                                    <span class="text-xs font-mono font-bold text-[#d4af37]" x-text="activePedido ? activePedido.tracking.tiempo_estimado : ''"></span>
                                </div>
                                <div class="w-[1px] h-6 bg-white/10"></div>
                                <div class="text-right">
                                    <span class="text-[9px] uppercase tracking-wider text-gray-400 block">Total a Pagar</span>
                                    <span class="text-xs font-mono font-bold text-white" x-text="'$' + (activePedido ? activePedido.total : '0')"></span>
                                </div>
                            </div>
                        </div>

                        <!-- LISTA DE PRODUCTOS Y PERSONALIZACIONES -->
                        <div class="border-t border-white/10 pt-3 grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div>
                                <span class="text-[10px] text-[#d4af37] uppercase font-bold tracking-wider block mb-1">Items en Preparación:</span>
                                <div class="max-h-24 overflow-y-auto space-y-1 pr-1 text-gray-300">
                                    <template x-for="item in activePedido?.detalles">
                                        <div class="flex items-start justify-between bg-black/20 px-2.5 py-1 rounded-lg">
                                            <div>
                                                <span class="font-medium text-white" x-text="item.cantidad + 'x ' + item.producto"></span>
                                                <template x-if="item.observaciones">
                                                    <span class="text-[10px] text-amber-300 italic block font-light" x-text="'Nota: ' + item.observaciones"></span>
                                                </template>
                                            </div>
                                            <span class="font-mono text-gray-400 text-[11px]" x-text="'$' + item.subtotal"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="flex flex-col justify-between space-y-2">
                                <div>
                                    <span class="text-[10px] text-[#d4af37] uppercase font-bold tracking-wider block mb-1">Destino & Entrega:</span>
                                    <p class="text-xs text-gray-300 font-light bg-black/20 p-2 rounded-lg line-clamp-2" x-text="activePedido ? activePedido.observaciones : ''"></p>
                                </div>
                                <div class="flex items-center justify-end gap-2 pt-1">
                                    <a :href="'/cliente/pedidos/' + activePedido?.id + '/confirmacion'"
                                       class="px-3 py-1.5 bg-[#d4af37] hover:bg-yellow-500 text-[#121619] font-bold rounded-lg text-[10px] uppercase tracking-wider transition flex items-center gap-1 shadow-sm">
                                        <span>Comprobante Digital</span>
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                        </svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- CASO 2: SIN PEDIDOS ACTIVOS EN ESTE MOMENTO -->
            <template x-if="pedidos.length === 0">
                <div class="bg-white rounded-2xl p-5 border border-gray-200 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 bg-[#FAF4EB] text-[#d4af37] rounded-xl flex items-center justify-center shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-[9px] uppercase tracking-wider bg-gray-100 text-gray-600 px-2 py-0.5 rounded font-bold">Estado de Cuenta</span>
                                <span class="text-[10px] text-gray-400">Sin órdenes en preparación</span>
                            </div>
                            <h4 class="text-sm font-bold text-[#2c1d11] mt-0.5">¿Listo para saborear lo mejor de La Tribu?</h4>
                            <p class="text-xs text-gray-500 font-light">Realiza tu pedido a domicilio o para retirar en nuestro gastrobar y dale seguimiento paso a paso en tiempo real.</p>
                        </div>
                    </div>

                    <div class="shrink-0 w-full sm:w-auto">
                        <a href="{{ route('cliente.menu') }}" 
                           class="w-full sm:w-auto px-5 py-2.5 bg-[#d4af37] hover:bg-yellow-600 text-[#121619] font-bold rounded-xl text-xs uppercase tracking-wider transition shadow-sm inline-flex items-center justify-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                            Explorar Menú & Ordenar
                        </a>
                    </div>
                </div>
            </template>
        </div>

        <!-- Grid de Información en Colores Crema y Marrón Vintage -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <!-- Reservas Activas -->
            <div class="bg-white p-5 rounded-2xl border border-gray-200 flex items-center justify-between hover:shadow-md transition">
                <div class="space-y-1">
                    <span class="text-[10px] text-gray-500 font-bold uppercase tracking-widest block">Reservas Activas</span>
                    <h4 class="text-2xl font-bold tracking-tight text-[#2c1d11]">{{ $reservasActivasCount }} Activas</h4>
                    <span class="text-[10px] text-[#d4af37] font-semibold">Vigentes en agenda</span>
                </div>
                <div class="w-12 h-12 bg-[#FAF4EB] text-[#d4af37] rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
            </div>

            <!-- Pedidos Realizados -->
            <div class="bg-white p-5 rounded-2xl border border-gray-200 flex items-center justify-between hover:shadow-md transition">
                <div class="space-y-1">
                    <span class="text-[10px] text-gray-500 font-bold uppercase tracking-widest block">Pedidos Totales</span>
                    <h4 class="text-2xl font-bold tracking-tight text-[#2c1d11]">{{ $totalPedidosCount }} Realizados</h4>
                    <span class="text-[10px] text-gray-400 block">Historial de órdenes</span>
                </div>
                <div class="w-12 h-12 bg-[#FAF4EB] text-orange-600 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                </div>
            </div>

            <!-- Cupón Especial -->
            <div class="bg-white p-5 rounded-2xl border border-gray-200 flex items-center justify-between hover:shadow-md transition">
                <div class="space-y-1">
                    <span class="text-[10px] text-gray-500 font-bold uppercase tracking-widest block">Cupón Activo</span>
                    <h4 class="text-2xl font-bold tracking-tight text-green-700">15% OFF</h4>
                    <span class="text-[10px] text-green-600 font-medium">Cód: TRIBUCLUB</span>
                </div>
                <div class="w-12 h-12 bg-green-50 text-green-600 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>

            <!-- Club de Fidelidad -->
            <div class="bg-white p-5 rounded-2xl border border-gray-200 flex items-center justify-between hover:shadow-md transition">
                <div class="space-y-1">
                    <span class="text-[10px] text-gray-500 font-bold uppercase tracking-widest block">Categoría</span>
                    <h4 class="text-2xl font-bold tracking-tight text-[#d4af37]">Socio Gold</h4>
                    <span class="text-[10px] text-gray-400">La Tribu Privilege</span>
                </div>
                <div class="w-12 h-12 bg-[#FAF4EB] text-[#d4af37] rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                    </svg>
                </div>
            </div>
        </div>

        <!-- Secciones de Contenido -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Historial de Reservas -->
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-200 lg:col-span-2 space-y-4">
                <h4 class="text-lg font-serif italic text-[#2c1d11] font-semibold border-b border-gray-100 pb-3">Mi Historial de Reservas</h4>
                
                <div class="space-y-3">
                    @forelse($reservas as $reserva)
                        <div class="flex items-center justify-between p-4 bg-[#fdfbf7] rounded-xl border border-gray-100">
                            <div>
                                <h5 class="text-sm font-semibold text-[#2c1d11]">Reserva de Mesa</h5>
                                <p class="text-[11px] text-gray-500">{{ $reserva->fecha_reserva->format('d/m/Y') }} a las {{ \Carbon\Carbon::parse($reserva->hora_reserva)->format('h:i A') }} • Mesa {{ $reserva->mesa?->numero ?? 'Sin asignar' }} • {{ $reserva->cantidad_personas }} Personas</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-[9px] font-bold uppercase tracking-wider
                                @if($reserva->estado === 'Confirmada') bg-green-50 text-green-800
                                @elseif($reserva->estado === 'Pendiente') bg-[#FAF4EB] text-[#d4af37]
                                @else bg-red-50 text-red-800 @endif">{{ $reserva->estado }}</span>
                        </div>
                    @empty
                        <div class="text-center py-8 text-xs text-gray-400 font-light">
                            No tienes reservaciones registradas en el sistema.
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Reservas Rápidas -->
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-200 space-y-4 flex flex-col justify-between">
                <div class="space-y-3">
                    <h4 class="text-lg font-serif italic text-[#2c1d11] font-semibold border-b border-gray-100 pb-3">Reserva una Mesa</h4>
                    <p class="text-xs text-gray-500 font-light leading-relaxed">¿Planeas una cena romántica o una comida especial? Asegura tu mesa favorita de forma rápida con confirmación instantánea.</p>
                </div>
                <div class="pt-4">
                    <button class="w-full py-3 bg-[#d4af37] hover:bg-yellow-600 text-[#121619] font-bold rounded-xl text-xs uppercase tracking-wider transition shadow-sm">
                        Reservar Mesa Ahora
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-cliente-layout>
