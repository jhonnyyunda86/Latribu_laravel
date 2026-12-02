<x-cliente-layout>
    <x-slot name="header">
        {{ __('Confirmación de Orden & Comprobante Digital') }}
    </x-slot>

    <div class="max-w-3xl mx-auto space-y-6 pb-12">

        <!-- Banner de Éxito -->
        <div class="bg-[#121619] rounded-3xl p-6 md:p-8 text-white shadow-2xl relative overflow-hidden border border-[#d4af37]/30 text-center">
            <div class="absolute right-0 top-0 translate-x-12 -translate-y-12 w-64 h-64 bg-[#d4af37]/10 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute left-0 bottom-0 -translate-x-12 translate-y-12 w-64 h-64 bg-[#d4af37]/5 rounded-full blur-3xl pointer-events-none"></div>

            <div class="relative z-10 flex flex-col items-center space-y-3">
                <div class="w-16 h-16 rounded-full bg-gradient-to-tr from-[#d4af37] to-yellow-300 text-[#121619] flex items-center justify-center shadow-lg shadow-[#d4af37]/20 animate-bounce">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </div>

                <span class="text-[10px] tracking-[0.35em] text-[#d4af37] font-bold uppercase block">• ORDEN RECIBIDA CON ÉXITO •</span>
                <h2 class="text-2xl md:text-3xl font-serif tracking-wide italic font-bold">¡Gracias por tu pedido!</h2>
                <p class="text-xs text-gray-400 max-w-md font-light leading-relaxed">
                    Tu orden ya ha sido registrada en el sistema de cocina de <span class="text-[#d4af37] font-medium">La Tribu Gastrobar</span>. Aquí tienes tu comprobante digital oficial:
                </p>
            </div>
        </div>

        <!-- Tarjeta de Comprobante Digital (Voucher Ticket) -->
        <div class="bg-white rounded-3xl shadow-xl border border-gray-200 overflow-hidden relative">
            
            <!-- Franja Superior Vintage -->
            <div class="bg-[#1a2024] p-5 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-[#d4af37]/20">
                <div>
                    <span class="text-[9px] uppercase tracking-widest text-[#d4af37] font-bold block">Código Único de Orden</span>
                    <span class="text-xl font-mono font-extrabold tracking-wider text-white">#ORD-{{ str_pad($pedido->id, 5, '0', STR_PAD_LEFT) }}</span>
                </div>
                <div class="sm:text-right">
                    <span class="text-[9px] uppercase tracking-widest text-gray-400 font-semibold block">Factura Asociada</span>
                    <span class="text-xs font-mono font-bold text-gray-200">{{ $pedido->factura?->numero_factura ?? 'FAC-' . $pedido->id }}</span>
                </div>
            </div>

            <!-- Contenido del Comprobante -->
            <div class="p-6 md:p-8 space-y-6">

                <!-- Bloque de Metadatos de la Orden -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 bg-gray-50/70 p-4 rounded-2xl border border-gray-100">
                    <div>
                        <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Fecha & Hora</span>
                        <span class="text-xs font-semibold text-[#2c1d11]">{{ $pedido->created_at->format('d/m/Y h:i A') }}</span>
                    </div>

                    <div>
                        <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Modalidad</span>
                        <span class="inline-flex items-center gap-1 text-xs font-bold px-2 py-0.5 rounded-full {{ $pedido->tipo_pedido === 'domicilio' ? 'bg-blue-50 text-blue-800' : 'bg-purple-50 text-purple-800' }}">
                            {{ $pedido->tipo_pedido === 'domicilio' ? '🛵 A Domicilio' : '🛍️ En Gastrobar' }}
                        </span>
                    </div>

                    <div>
                        <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Medio de Pago</span>
                        <span class="inline-flex items-center gap-1 text-xs font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-800">
                            @if($pedido->factura?->metodo_pago === 'transferencia')
                                💳 Transferencia Digital
                            @elseif($pedido->tipo_pedido === 'domicilio')
                                💵 Pago Contraentrega
                            @else
                                🏪 Pago Físico
                            @endif
                        </span>
                    </div>
                </div>

                <!-- Si el medio de pago es transferencia digital, mostrar instrucciones -->
                @if($pedido->factura?->metodo_pago === 'transferencia')
                    <div class="bg-gradient-to-r from-amber-50 to-yellow-50/40 border border-amber-200/80 rounded-2xl p-4 text-xs space-y-2 text-[#2c1d11]">
                        <div class="flex items-center gap-2 font-bold text-amber-900">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            Instrucciones para Transferencia Digital:
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px] font-mono">
                            <div class="bg-white/80 p-2 rounded-xl border border-amber-100">
                                <span class="text-gray-500 font-sans block text-[9px] uppercase font-bold">Nequi / Daviplata</span>
                                <span class="font-bold text-sm text-[#121619]">300 123 4567</span>
                            </div>
                            <div class="bg-white/80 p-2 rounded-xl border border-amber-100">
                                <span class="text-gray-500 font-sans block text-[9px] uppercase font-bold">Bancolombia Ahorros</span>
                                <span class="font-bold text-sm text-[#121619]">123-456789-01</span>
                            </div>
                        </div>
                        <p class="text-[10px] text-gray-500 font-light italic">
                            * Titular: Gastrobar La Tribu SAS (NIT: 901.234.567-8). Envía el soporte al WhatsApp o muéstralo al recibir/retirar.
                        </p>
                    </div>
                @endif

                <!-- Detalles de Entrega / Notas del Cliente -->
                @if($pedido->observaciones)
                    <div class="bg-gray-50 p-4 rounded-2xl border border-gray-100 text-xs space-y-1">
                        <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Detalles de Entrega & Observaciones</span>
                        <p class="text-[#2c1d11] font-medium leading-relaxed">{{ $pedido->observaciones }}</p>
                    </div>
                @endif

                <!-- Desglose de Productos Seleccionados -->
                <div>
                    <h4 class="text-xs uppercase tracking-wider font-extrabold text-gray-500 mb-3 flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                        Artículos del Pedido
                    </h4>

                    <div class="divide-y divide-gray-100 border-t border-b border-gray-100">
                        @foreach($pedido->detalles as $detalle)
                            <div class="py-3 flex items-start justify-between gap-3 text-xs">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold font-mono text-gray-500">{{ $detalle->cantidad }}x</span>
                                        <h5 class="font-bold text-[#2c1d11]">{{ $detalle->producto?->nombre ?? 'Producto' }}</h5>
                                    </div>

                                    <!-- Personalización de observaciones del ítem -->
                                    @if(!empty($detalle->observaciones))
                                        <div class="mt-1">
                                            <span class="inline-flex items-center gap-1 text-[10px] text-amber-800 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200/60 font-medium">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                                Nota: {{ $detalle->observaciones }}
                                            </span>
                                        </div>
                                    @endif

                                    <span class="text-[10px] text-gray-400 font-mono block mt-0.5">
                                        Unitario: ${{ number_format($detalle->precio_unitario, 0, ',', '.') }}
                                    </span>
                                </div>

                                <div class="text-right">
                                    <span class="font-mono font-bold text-gray-800 text-sm">
                                        ${{ number_format($detalle->subtotal, 0, ',', '.') }}
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Resumen de Totales -->
                <div class="bg-gray-50/80 p-5 rounded-2xl border border-gray-100 space-y-2 text-xs">
                    <div class="flex justify-between text-gray-500">
                        <span>Subtotal:</span>
                        <span class="font-mono font-bold text-gray-700">${{ number_format($pedido->total, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-gray-500">
                        <span>Impuesto / IVA (0%):</span>
                        <span class="font-mono font-bold text-gray-700">$0</span>
                    </div>
                    <div class="border-t border-gray-200 pt-2 flex justify-between items-center text-sm">
                        <span class="font-extrabold uppercase tracking-wider text-[#2c1d11]">Total Pagado / A Cobrar:</span>
                        <span class="font-mono font-extrabold text-lg text-[#d4af37]">
                            ${{ number_format($pedido->total, 0, ',', '.') }} COP
                        </span>
                    </div>
                </div>

                <!-- Botones de Acción Inmediata -->
                <div class="pt-4 flex flex-col sm:flex-row items-center gap-3">
                    @if($pedido->factura)
                        <a href="{{ route('cliente.facturas.pdf', $pedido->factura->id) }}" 
                           class="w-full sm:w-1/2 py-3.5 bg-[#d4af37] hover:bg-yellow-600 text-[#121619] font-bold rounded-2xl text-xs uppercase tracking-wider transition shadow-md flex items-center justify-center gap-2 text-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            Descargar Comprobante POS (PDF)
                        </a>
                    @endif

                    <a href="{{ route('cliente.pedidos') }}" 
                       class="w-full sm:w-1/2 py-3.5 bg-[#121619] hover:bg-black text-white hover:text-[#d4af37] font-bold rounded-2xl text-xs uppercase tracking-wider transition shadow-sm border border-[#d4af37]/30 flex items-center justify-center gap-2 text-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                        Ver Mis Pedidos
                    </a>
                </div>

                <div class="text-center pt-2">
                    <a href="{{ route('cliente.menu') }}" class="text-xs text-gray-400 hover:text-[#d4af37] transition font-medium underline underline-offset-4">
                        ← Volver a la Carta Digital
                    </a>
                </div>

            </div>
        </div>

    </div>
</x-cliente-layout>

