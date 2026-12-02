@php
    // Las categorías y productos son provistos por el controlador
@endphp

<x-cliente-layout>
    <x-slot name="header">
        {{ __('Carta Digital & Pedido a Domicilio') }}
    </x-slot>

    <!-- Envoltorio Alpine.js para gestionar búsqueda, filtros, personalización y carrito de compras interactivo -->
    <div x-data="{ 
            searchQuery: '', 
            selectedCategory: '',
            cart: [],
            modalidad: 'domicilio',
            metodoPago: 'transferencia',
            direccion: '',
            barrio: '',
            telefono: '{{ auth()->user()->phone ?? '' }}',
            observaciones: '',
            mobileCartOpen: false,

            // Estado del modal de personalización
            customizeModalOpen: false,
            productToCustomize: null,
            customizeQty: 1,
            customizeNotes: '',

            products: {{ $productos->map(fn($p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'descripcion' => $p->descripcion ?? 'Sin descripción disponible.',
                'precio' => (float)$p->precio,
                'precio_formateado' => number_format($p->precio, 0, ',', '.'),
                'imagen' => $p->imagen ?? '',
                'disponible' => (bool)$p->disponible,
                'stock' => $p->stock ?? 0,
                'categoria_id' => $p->categoria_id,
                'categoria_nombre' => $p->categoria?->nombre ?? 'Sin Categoría'
            ])->toJson() }},

            getFilteredProducts() {
                return this.products.filter(p => {
                    const matchesSearch = this.searchQuery === '' || 
                        p.nombre.toLowerCase().includes(this.searchQuery.toLowerCase()) ||
                        p.descripcion.toLowerCase().includes(this.searchQuery.toLowerCase());
                    const matchesCategory = this.selectedCategory === '' || p.categoria_id.toString() === this.selectedCategory.toString();
                    return matchesSearch && matchesCategory;
                });
            },

            // Abrir modal para personalizar observaciones
            openCustomizeModal(product) {
                if (!product.disponible) return;
                this.productToCustomize = product;
                this.customizeQty = 1;
                this.customizeNotes = '';
                this.customizeModalOpen = true;
            },

            // Añadir chip rápido a las observaciones
            appendQuickTag(tag) {
                if (this.customizeNotes && this.customizeNotes.trim().length > 0) {
                    this.customizeNotes += ', ' + tag;
                } else {
                    this.customizeNotes = tag;
                }
            },

            // Agregar producto personalizado al carrito
            addCustomizedToCart() {
                if (!this.productToCustomize) return;
                const product = this.productToCustomize;
                const notes = (this.customizeNotes || '').trim();
                const qty = parseInt(this.customizeQty) || 1;

                // Verificar stock total acumulado de este producto en el carrito
                const totalInCart = this.cart.filter(i => i.id === product.id).reduce((s, c) => s + c.qty, 0);
                if (product.stock > 0 && (totalInCart + qty) > product.stock) {
                    alert('No hay suficiente stock disponible. Stock máximo restante: ' + (product.stock - totalInCart));
                    return;
                }

                // Si ya existe un ítem idéntico con las mismas notas, sumamos la cantidad
                const existing = this.cart.find(i => i.id === product.id && (i.observaciones || '').trim() === notes);
                if (existing) {
                    existing.qty += qty;
                } else {
                    this.cart.push({
                        cart_id: Date.now() + '_' + Math.random().toString(36).substr(2, 9),
                        id: product.id,
                        nombre: product.nombre,
                        precio: parseFloat(product.precio),
                        precio_formateado: product.precio_formateado,
                        qty: qty,
                        stock: product.stock,
                        observaciones: notes
                    });
                }

                this.customizeModalOpen = false;
                this.productToCustomize = null;
            },

            // Añadir rápido con 1 clic (sin notas iniciales, editable en carrito)
            addToCart(product) {
                if (!product.disponible) return;

                // Verificar stock total acumulado de este producto en el carrito
                const totalInCart = this.cart.filter(i => i.id === product.id).reduce((s, c) => s + c.qty, 0);
                if (product.stock > 0 && totalInCart >= product.stock) {
                    return;
                }

                // Buscar si ya existe un ítem sin notas
                const existing = this.cart.find(item => item.id === product.id && (!item.observaciones || item.observaciones.trim() === ''));
                if (existing) {
                    existing.qty++;
                } else {
                    this.cart.push({
                        cart_id: Date.now() + '_' + Math.random().toString(36).substr(2, 9),
                        id: product.id,
                        nombre: product.nombre,
                        precio: parseFloat(product.precio),
                        precio_formateado: product.precio_formateado,
                        qty: 1,
                        stock: product.stock,
                        observaciones: ''
                    });
                }
            },

            removeFromCart(cartId) {
                this.cart = this.cart.filter(item => item.cart_id !== cartId);
            },

            updateQty(cartId, delta) {
                const item = this.cart.find(i => i.cart_id === cartId);
                if (!item) return;
                const newQty = item.qty + delta;
                if (newQty <= 0) {
                    this.removeFromCart(cartId);
                } else {
                    const totalOther = this.cart.filter(i => i.id === item.id && i.cart_id !== cartId).reduce((s, c) => s + c.qty, 0);
                    if (item.stock > 0 && (totalOther + newQty) > item.stock) {
                        return;
                    }
                    item.qty = newQty;
                }
            },

            getCartTotal() {
                const total = this.cart.reduce((sum, item) => sum + (item.precio * item.qty), 0);
                return new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', minimumFractionDigits: 0 }).format(total);
            },

            getCartItemCount() {
                return this.cart.reduce((sum, item) => sum + item.qty, 0);
            }
         }"
         class="space-y-6 relative pb-20 lg:pb-0">

        <!-- Banner Informativo Vintage -->
        <div class="bg-[#121619] rounded-2xl p-6 text-white shadow-xl relative overflow-hidden border border-[#d4af37]/20">
            <div class="absolute right-0 top-0 translate-x-12 -translate-y-12 w-64 h-64 bg-[#d4af37]/5 rounded-full blur-3xl pointer-events-none"></div>
            
            <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <span class="text-[9px] tracking-[0.3em] text-[#d4af37] font-bold uppercase block mb-1.5">• DIRECTO A TU HOGAR •</span>
                    <h3 class="text-2xl font-serif tracking-wide italic mb-1">Pide tu comida favorita</h3>
                    <p class="text-xs text-gray-400 max-w-xl font-light">Explora nuestra variada carta de platos familiares, personaliza tus observaciones de preparación (ej. sin cebolla o término de carne) y acumula múltiples ítems en tu carrito interactivo.</p>
                </div>
            </div>
        </div>

        <!-- Grid de dos columnas: Carta y Pedido -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            
            <!-- CARTA DE PRODUCTOS (2/3 de ancho) -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Filtros y Búsqueda -->
                <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-200 space-y-4">
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                            <svg class="h-5 w-5 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </span>
                        <input x-model="searchQuery" 
                               type="text" 
                               placeholder="¿Qué se te antoja hoy? Busca por nombre o ingredientes..." 
                               class="w-full pl-10 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#d4af37]/40 focus:border-[#d4af37] transition-all">
                    </div>

                    <!-- Filtro Categorías -->
                    <div class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-thin scrollbar-thumb-gray-200 scrollbar-track-transparent">
                        <button @click="selectedCategory = ''"
                                :class="selectedCategory === '' ? 'bg-[#121619] text-white border-[#121619]' : 'bg-gray-50 text-gray-600 hover:bg-gray-100 border-gray-200'"
                                class="px-4 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider border transition-all duration-200 shrink-0">
                            Todos
                        </button>
                        @foreach($categorias as $cat)
                            <button @click="selectedCategory = '{{ $cat->id }}'"
                                    :class="selectedCategory === '{{ $cat->id }}' ? 'bg-[#121619] text-white border-[#121619]' : 'bg-gray-50 text-gray-600 hover:bg-gray-100 border-gray-200'"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider border transition-all duration-200 shrink-0">
                                {{ $cat->nombre }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Grid de Productos -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <template x-for="product in getFilteredProducts()" :key="product.id">
                        <div class="bg-white rounded-2xl overflow-hidden border border-gray-200 shadow-sm flex flex-col justify-between hover:shadow-md transition duration-300 relative group">
                            
                            <!-- Estatus Disponibilidad -->
                            <div class="absolute top-3 right-3 z-10">
                                <template x-if="product.disponible">
                                    <span class="text-[9px] uppercase tracking-wider font-extrabold px-2.5 py-1 rounded-full bg-green-100 text-green-800 shadow-sm">
                                        Disponible
                                    </span>
                                </template>
                                <template x-if="!product.disponible">
                                    <span class="text-[9px] uppercase tracking-wider font-extrabold px-2.5 py-1 rounded-full bg-red-100 text-red-800 shadow-sm">
                                        Agotado
                                    </span>
                                </template>
                            </div>

                            <div>
                                <!-- Imagen del producto -->
                                <div class="h-44 bg-gray-100 relative overflow-hidden flex items-center justify-center border-b border-gray-100">
                                    <template x-if="product.imagen">
                                        <img :src="product.imagen" :alt="product.nombre" class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                                    </template>
                                    <template x-if="!product.imagen">
                                        <div class="flex flex-col items-center justify-center text-gray-400 p-4">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-[#d4af37]/40 mb-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                            </svg>
                                            <span class="text-[10px] uppercase font-bold tracking-widest text-[#2c1d11]/40">La Tribu</span>
                                        </div>
                                    </template>
                                </div>

                                <!-- Detalles del producto -->
                                <div class="p-5 space-y-2">
                                    <span class="text-[9px] uppercase tracking-widest text-[#d4af37] font-bold block" x-text="product.categoria_nombre"></span>
                                    <h4 class="text-base font-bold text-[#2c1d11] tracking-tight line-clamp-1" x-text="product.nombre"></h4>
                                    <p class="text-xs text-gray-500 font-light leading-relaxed line-clamp-2" x-text="product.descripcion"></p>
                                </div>
                            </div>

                            <!-- Footer y Botones de Acción -->
                            <div class="px-5 pb-5 pt-3 border-t border-gray-100 flex flex-col gap-3 bg-gray-50/50 rounded-b-2xl">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <span class="text-[9px] text-gray-400 block uppercase tracking-wider font-semibold">Precio</span>
                                        <span class="text-sm font-bold font-mono text-[#2c1d11]">$<span x-text="product.precio_formateado"></span></span>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-[9px] text-gray-400 block uppercase tracking-wider font-semibold">Stock</span>
                                        <span class="text-xs font-bold font-mono text-gray-700" x-text="product.stock + ' uds'"></span>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <!-- Botón Personalizar Observaciones -->
                                    <button type="button"
                                            @click="openCustomizeModal(product)"
                                            :disabled="!product.disponible"
                                            :class="product.disponible ? 'bg-amber-50 hover:bg-amber-100 text-[#b38f2b] border-amber-200' : 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed'"
                                            class="w-1/2 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold transition flex items-center justify-center gap-1.5 border shadow-sm">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                                        </svg>
                                        Personalizar
                                    </button>

                                    <!-- Botón Añadir Rápido -->
                                    <button type="button"
                                            @click="addToCart(product)"
                                            :disabled="!product.disponible || (product.stock > 0 && (cart.filter(i => i.id === product.id).reduce((s, c) => s + c.qty, 0) >= product.stock))"
                                            :class="product.disponible ? 'bg-[#121619] hover:bg-black text-white hover:text-[#d4af37]' : 'bg-gray-200 text-gray-400 cursor-not-allowed'"
                                            class="w-1/2 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold transition flex items-center justify-center gap-1.5 border border-transparent hover:border-[#d4af37]/20 shadow-sm">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                                        </svg>
                                        Añadir
                                    </button>
                                </div>
                            </div>

                        </div>
                    </template>
                </div>
            </div>

            <!-- DETALLE DEL PEDIDO Y CARRITO INTERACTIVO (Columna derecha Desktop) -->
            <div class="hidden lg:block lg:sticky lg:top-20">
                <div class="bg-white rounded-2xl p-6 shadow-md border border-gray-200 space-y-4">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <h4 class="text-md font-serif italic text-[#2c1d11] font-bold flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                            Carrito de Compras
                        </h4>
                        <span class="text-xs font-mono font-bold bg-[#FAF4EB] text-[#d4af37] px-2.5 py-1 rounded-full" x-text="getCartItemCount() + ' ítems'"></span>
                    </div>

                    <!-- Carrito Vacío -->
                    <template x-if="cart.length === 0">
                        <div class="py-8 text-center text-gray-400 space-y-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 mx-auto text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                            <p class="text-xs font-light">Tu carrito está vacío. Agrega platos desde cualquier categoría del catálogo y personaliza tus observaciones.</p>
                        </div>
                    </template>

                    <!-- Carrito con items acumulados -->
                    <template x-if="cart.length > 0">
                        <div class="space-y-4">
                            <!-- Items en carrito con personalización interactiva -->
                            <div class="max-h-72 overflow-y-auto divide-y divide-gray-100 pr-1 space-y-2">
                                <template x-for="item in cart" :key="item.cart_id">
                                    <div class="pt-2 pb-2.5 space-y-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex-1 min-w-0">
                                                <h5 class="text-xs font-bold text-[#2c1d11] truncate" x-text="item.nombre"></h5>
                                                <span class="text-[10px] text-gray-400 font-mono">$<span x-text="item.precio_formateado"></span> c/u</span>
                                            </div>
                                            
                                            <!-- Controles de Cantidad -->
                                            <div class="flex items-center gap-1.5 bg-gray-100 rounded-lg p-1 shrink-0">
                                                <button type="button" @click="updateQty(item.cart_id, -1)" class="w-5 h-5 bg-white text-[#2c1d11] rounded shadow-sm hover:bg-gray-200 transition font-bold flex items-center justify-center text-xs">-</button>
                                                <span class="text-xs font-mono font-bold w-5 text-center" x-text="item.qty"></span>
                                                <button type="button" @click="updateQty(item.cart_id, 1)" class="w-5 h-5 bg-white text-[#2c1d11] rounded shadow-sm hover:bg-gray-200 transition font-bold flex items-center justify-center text-xs">+</button>
                                            </div>

                                            <button type="button" @click="removeFromCart(item.cart_id)" class="text-red-500 hover:text-red-700 p-1">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>

                                        <!-- Campo de Observaciones Interactivas del Ítem -->
                                        <div class="flex items-center gap-1.5">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 text-[#d4af37] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            <input type="text"
                                                   x-model="item.observaciones"
                                                   placeholder="Observaciones (ej. sin cebolla o término de carne)"
                                                   class="w-full text-[11px] py-1 px-2.5 bg-gray-50 border border-gray-200 rounded-lg focus:ring-1 focus:ring-[#d4af37] focus:border-[#d4af37] placeholder-gray-400 font-light">
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- Total -->
                            <div class="border-t border-gray-100 pt-3 flex justify-between items-center bg-gray-50 p-3 rounded-xl">
                                <span class="text-xs uppercase tracking-wider font-bold text-gray-500">Total Pedido</span>
                                <span class="text-md font-bold font-mono text-[#2c1d11]" x-text="getCartTotal()"></span>
                            </div>

                            <!-- Formulario de Pedido con Modalidad Dinámica -->
                            <form action="{{ route('cliente.pedidos.store') }}" method="POST" class="space-y-4">
                                @csrf
                                
                                <!-- Selector de Modalidad: Domicilio vs Para Recoger -->
                                <div class="space-y-1.5">
                                    <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest">Modalidad de Entrega *</label>
                                    <div class="grid grid-cols-2 gap-2 bg-gray-100 p-1 rounded-xl">
                                        <button type="button" 
                                                @click="modalidad = 'domicilio'"
                                                :class="modalidad === 'domicilio' ? 'bg-[#121619] text-white shadow-sm' : 'text-gray-600 hover:text-black'"
                                                class="py-2 px-2.5 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" />
                                            </svg>
                                            A Domicilio
                                        </button>
                                        <button type="button" 
                                                @click="modalidad = 'recoger'"
                                                :class="modalidad === 'recoger' ? 'bg-[#121619] text-white shadow-sm' : 'text-gray-600 hover:text-black'"
                                                class="py-2 px-2.5 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                            </svg>
                                            En Gastrobar
                                        </button>
                                    </div>
                                    <input type="hidden" name="modalidad" :value="modalidad">
                                </div>

                                <!-- Campos condicionales si es DOMICILIO -->
                                <template x-if="modalidad === 'domicilio'">
                                    <div class="space-y-3">
                                        <!-- Dirección de entrega -->
                                        <div>
                                            <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1">Dirección de Entrega *</label>
                                            <input type="text" name="direccion" x-model="direccion" :required="modalidad === 'domicilio'" placeholder="Ej: Calle 45 # 12-34, Apto 302" class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-[#d4af37] focus:border-[#d4af37]">
                                        </div>

                                        <!-- Barrio o Punto de Referencia -->
                                        <div>
                                            <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1">Barrio o Punto de Referencia *</label>
                                            <input type="text" name="barrio" x-model="barrio" :required="modalidad === 'domicilio'" placeholder="Ej: Barrio Laureles, frente al parque" class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-[#d4af37] focus:border-[#d4af37]">
                                        </div>
                                    </div>
                                </template>

                                <!-- Información si es PARA RECOGER EN EL GASTROBAR -->
                                <template x-if="modalidad === 'recoger'">
                                    <div class="bg-amber-50/70 border border-amber-200/80 rounded-xl p-3 text-xs space-y-1">
                                        <div class="flex items-center gap-1.5 font-bold text-amber-900">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                            Punto de Recogida: Gastrobar La Tribu
                                        </div>
                                        <p class="text-[11px] text-amber-800 font-light">Av. Principal No. 12-34 • Prepararemos tu orden en cocina para entrega rápida en barra.</p>
                                    </div>
                                </template>

                                <!-- Teléfono de contacto activo -->
                                <div>
                                    <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1">Número Telefónico Activo *</label>
                                    <input type="tel" name="telefono" x-model="telefono" required placeholder="Ej: 3001234567" class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-[#d4af37] focus:border-[#d4af37]">
                                </div>

                                <!-- Dynamic hidden inputs del carrito con observaciones individuales -->
                                <template x-for="(item, index) in cart" :key="item.cart_id">
                                    <div>
                                        <input type="hidden" :name="'productos[' + index + '][id]'" :value="item.id">
                                        <input type="hidden" :name="'productos[' + index + '][cantidad]'" :value="item.qty">
                                        <input type="hidden" :name="'productos[' + index + '][observaciones]'" :value="item.observaciones || ''">
                                    </div>
                                </template>

                                <!-- Observaciones generales -->
                                <div>
                                    <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1" x-text="modalidad === 'domicilio' ? 'Indicaciones de Entrega' : 'Indicaciones para la Recogida'"></label>
                                    <textarea name="observaciones" x-model="observaciones" :placeholder="modalidad === 'domicilio' ? 'Ej: Portería, reja blanca, timbre dañado...' : 'Ej: Pasaré a recoger en 25 minutos, empacar para viaje...'" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-xl text-xs h-16 focus:ring-[#d4af37] focus:border-[#d4af37] font-light leading-relaxed"></textarea>
                                </div>

                                <!-- Selector de Medio de Pago Preferido -->
                                <div class="space-y-2 pt-2 border-t border-gray-100">
                                    <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest">Medio de Pago Preferido *</label>
                                    <div class="space-y-2">
                                        <!-- 1. Transferencia Digital -->
                                        <label class="flex items-start gap-2.5 p-2.5 rounded-xl border cursor-pointer transition select-none"
                                               :class="metodoPago === 'transferencia' ? 'border-[#d4af37] bg-amber-50/50 ring-1 ring-[#d4af37]' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'">
                                            <input type="radio" name="metodo_pago" value="transferencia" x-model="metodoPago" class="mt-0.5 text-[#d4af37] focus:ring-[#d4af37]">
                                            <div class="flex-1 text-xs">
                                                <div class="font-bold text-[#2c1d11] flex items-center justify-between">
                                                    <span>Transferencia Digital</span>
                                                    <span class="text-[9px] bg-green-100 text-green-800 font-extrabold px-1.5 py-0.5 rounded">Nequi / Bancolombia</span>
                                                </div>
                                                <p class="text-[10px] text-gray-500 font-light mt-0.5">Transferencia a Nequi, Daviplata o Bancolombia</p>
                                            </div>
                                        </label>

                                        <!-- 2. Pago Contraentrega (Domicilio) -->
                                        <template x-if="modalidad === 'domicilio'">
                                            <label class="flex items-start gap-2.5 p-2.5 rounded-xl border cursor-pointer transition select-none"
                                                   :class="metodoPago === 'contraentrega' ? 'border-[#d4af37] bg-amber-50/50 ring-1 ring-[#d4af37]' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'">
                                                <input type="radio" name="metodo_pago" value="contraentrega" x-model="metodoPago" class="mt-0.5 text-[#d4af37] focus:ring-[#d4af37]">
                                                <div class="flex-1 text-xs">
                                                    <div class="font-bold text-[#2c1d11] flex items-center justify-between">
                                                        <span>Pago Contraentrega</span>
                                                        <span class="text-[9px] bg-blue-100 text-blue-800 font-extrabold px-1.5 py-0.5 rounded">Al Recibir</span>
                                                    </div>
                                                    <p class="text-[10px] text-gray-500 font-light mt-0.5">Paga en efectivo o datáfono al domiciliario al entregarte</p>
                                                </div>
                                            </label>
                                        </template>

                                        <!-- 3. Pago Físico (Recoger en Gastrobar) -->
                                        <template x-if="modalidad === 'recoger'">
                                            <label class="flex items-start gap-2.5 p-2.5 rounded-xl border cursor-pointer transition select-none"
                                                   :class="metodoPago === 'pago_fisico' ? 'border-[#d4af37] bg-amber-50/50 ring-1 ring-[#d4af37]' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'">
                                                <input type="radio" name="metodo_pago" value="pago_fisico" x-model="metodoPago" class="mt-0.5 text-[#d4af37] focus:ring-[#d4af37]">
                                                <div class="flex-1 text-xs">
                                                    <div class="font-bold text-[#2c1d11] flex items-center justify-between">
                                                        <span>Pago Físico en Gastrobar</span>
                                                        <span class="text-[9px] bg-purple-100 text-purple-800 font-extrabold px-1.5 py-0.5 rounded">En Caja</span>
                                                    </div>
                                                    <p class="text-[10px] text-gray-500 font-light mt-0.5">Paga en efectivo o tarjeta directamente al retirar tu orden</p>
                                                </div>
                                            </label>
                                        </template>
                                    </div>
                                </div>

                                <button type="submit" 
                                        :disabled="cart.length === 0 || !telefono || (modalidad === 'domicilio' && (!direccion || !barrio))"
                                        class="w-full py-3 bg-[#d4af37] disabled:bg-gray-200 disabled:text-gray-400 hover:bg-yellow-600 text-[#121619] font-bold rounded-xl text-xs uppercase tracking-wider transition shadow-sm flex items-center justify-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>
                                    <span x-text="modalidad === 'domicilio' ? 'Realizar Pedido a Domicilio' : 'Confirmar Pedido para Recoger'"></span>
                                </button>
                            </form>
                        </div>
                    </template>
                </div>
            </div>

        </div>

        <!-- BOTÓN FLOTANTE MÓVIL (Carrito) -->
        <div class="fixed bottom-6 right-6 lg:hidden z-40" x-show="cart.length > 0" x-transition x-cloak>
            <button @click="mobileCartOpen = true" class="bg-[#d4af37] text-[#121619] p-4 rounded-full shadow-2xl flex items-center gap-2 font-bold animate-pulse">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                </svg>
                <span class="text-xs uppercase tracking-wider font-extrabold" x-text="'Pedido (' + getCartItemCount() + ')'"></span>
            </button>
        </div>

        <!-- DETALLE DE CARRITO MÓVIL (MODAL BOTTOM-SHEET) -->
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-end justify-center lg:hidden"
             x-show="mobileCartOpen"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             x-cloak>
            
            <div class="bg-white w-full rounded-t-3xl max-h-[85vh] p-6 overflow-y-auto space-y-4 shadow-2xl"
                 @click.away="mobileCartOpen = false"
                 x-show="mobileCartOpen"
                 x-transition:enter="transition ease-out duration-300 transform translate-y-full"
                 x-transition:enter-start="translate-y-full"
                 x-transition:enter-end="translate-y-0"
                 x-transition:leave="transition ease-in duration-200 transform translate-y-0"
                 x-transition:leave-start="translate-y-0"
                 x-transition:leave-end="translate-y-full">
                
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h4 class="text-md font-serif italic text-[#2c1d11] font-bold flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                        Confirmar Pedido
                    </h4>
                    <button @click="mobileCartOpen = false" class="text-gray-400 hover:text-gray-600 p-1">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Lista de items móvil con personalización interactiva -->
                <div class="divide-y divide-gray-100 max-h-[35vh] overflow-y-auto space-y-2">
                    <template x-for="item in cart" :key="item.cart_id">
                        <div class="py-2.5 space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex-1 min-w-0">
                                    <h5 class="text-xs font-bold text-[#2c1d11] truncate" x-text="item.nombre"></h5>
                                    <span class="text-[10px] text-gray-400 font-mono">$<span x-text="item.precio_formateado"></span> c/u</span>
                                </div>
                                
                                <div class="flex items-center gap-1.5 bg-gray-100 rounded-lg p-1 shrink-0">
                                    <button type="button" @click="updateQty(item.cart_id, -1)" class="w-6 h-6 bg-white text-[#2c1d11] rounded shadow-sm hover:bg-gray-200 transition font-bold flex items-center justify-center text-xs">-</button>
                                    <span class="text-xs font-mono font-bold w-6 text-center" x-text="item.qty"></span>
                                    <button type="button" @click="updateQty(item.cart_id, 1)" class="w-6 h-6 bg-white text-[#2c1d11] rounded shadow-sm hover:bg-gray-200 transition font-bold flex items-center justify-center text-xs">+</button>
                                </div>

                                <button type="button" @click="removeFromCart(item.cart_id)" class="text-red-500 hover:text-red-700 p-1">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                            </div>

                            <!-- Campo de Observaciones Interactivas Móvil -->
                            <div class="flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 text-[#d4af37] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                                <input type="text"
                                       x-model="item.observaciones"
                                       placeholder="Personalizar: ej. sin cebolla, término..."
                                       class="w-full text-[11px] py-1 px-2.5 bg-gray-50 border border-gray-200 rounded-lg focus:ring-1 focus:ring-[#d4af37] focus:border-[#d4af37] placeholder-gray-400 font-light">
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex justify-between items-center bg-gray-50 p-3 rounded-xl border border-gray-100">
                    <span class="text-xs uppercase tracking-wider font-bold text-gray-500">Total Pedido</span>
                    <span class="text-md font-bold font-mono text-[#2c1d11]" x-text="getCartTotal()"></span>
                </div>

                <!-- Formulario móvil con Modalidad Dinámica -->
                <form action="{{ route('cliente.pedidos.store') }}" method="POST" class="space-y-4">
                    @csrf
                    
                    <!-- Selector de Modalidad Móvil -->
                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest">Modalidad de Entrega *</label>
                        <div class="grid grid-cols-2 gap-2 bg-gray-100 p-1 rounded-xl">
                            <button type="button" 
                                    @click="modalidad = 'domicilio'"
                                    :class="modalidad === 'domicilio' ? 'bg-[#121619] text-white shadow-sm' : 'text-gray-600 hover:text-black'"
                                    class="py-2 px-2.5 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" />
                                </svg>
                                A Domicilio
                            </button>
                            <button type="button" 
                                    @click="modalidad = 'recoger'"
                                    :class="modalidad === 'recoger' ? 'bg-[#121619] text-white shadow-sm' : 'text-gray-600 hover:text-black'"
                                    class="py-2 px-2.5 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                                En Gastrobar
                            </button>
                        </div>
                        <input type="hidden" name="modalidad" :value="modalidad">
                    </div>

                    <!-- Campos condicionales móvil si es DOMICILIO -->
                    <template x-if="modalidad === 'domicilio'">
                        <div class="space-y-3">
                            <div>
                                <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1">Dirección de Entrega *</label>
                                <input type="text" name="direccion" x-model="direccion" :required="modalidad === 'domicilio'" placeholder="Ej: Calle 45 # 12-34, Apto 302" class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-[#d4af37] focus:border-[#d4af37]">
                            </div>

                            <div>
                                <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1">Barrio o Punto de Referencia *</label>
                                <input type="text" name="barrio" x-model="barrio" :required="modalidad === 'domicilio'" placeholder="Ej: Barrio Laureles, frente al parque" class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-[#d4af37] focus:border-[#d4af37]">
                            </div>
                        </div>
                    </template>

                    <!-- Info móvil si es PARA RECOGER -->
                    <template x-if="modalidad === 'recoger'">
                        <div class="bg-amber-50/70 border border-amber-200/80 rounded-xl p-3 text-xs space-y-1">
                            <div class="flex items-center gap-1.5 font-bold text-amber-900">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                Punto de Recogida: Gastrobar La Tribu
                            </div>
                            <p class="text-[11px] text-amber-800 font-light">Av. Principal No. 12-34 • Prepararemos tu orden en cocina para entrega rápida en barra.</p>
                        </div>
                    </template>

                    <div>
                        <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1">Número Telefónico Activo *</label>
                        <input type="tel" name="telefono" x-model="telefono" required placeholder="Ej: 3001234567" class="w-full py-2.5 px-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:ring-[#d4af37] focus:border-[#d4af37]">
                    </div>

                    <!-- Hidden inputs del carrito para móvil -->
                    <template x-for="(item, index) in cart" :key="item.cart_id">
                        <div>
                            <input type="hidden" :name="'productos[' + index + '][id]'" :value="item.id">
                            <input type="hidden" :name="'productos[' + index + '][cantidad]'" :value="item.qty">
                            <input type="hidden" :name="'productos[' + index + '][observaciones]'" :value="item.observaciones || ''">
                        </div>
                    </template>

                    <div>
                        <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest mb-1" x-text="modalidad === 'domicilio' ? 'Indicaciones de Entrega' : 'Indicaciones para la Recogida'"></label>
                        <textarea name="observaciones" x-model="observaciones" :placeholder="modalidad === 'domicilio' ? 'Ej: Portería, reja blanca, timbre dañado...' : 'Ej: Pasaré a recoger en 25 minutos, empacar para viaje...'" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-xl text-xs h-16 focus:ring-[#d4af37] focus:border-[#d4af37] font-light leading-relaxed"></textarea>
                    </div>

                    <!-- Selector de Medio de Pago Móvil -->
                    <div class="space-y-2 pt-2 border-t border-gray-100">
                        <label class="text-[10px] font-bold text-gray-500 block uppercase tracking-widest">Medio de Pago Preferido *</label>
                        <div class="space-y-2">
                            <!-- 1. Transferencia Digital -->
                            <label class="flex items-start gap-2.5 p-2.5 rounded-xl border cursor-pointer transition select-none"
                                   :class="metodoPago === 'transferencia' ? 'border-[#d4af37] bg-amber-50/50 ring-1 ring-[#d4af37]' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'">
                                <input type="radio" name="metodo_pago" value="transferencia" x-model="metodoPago" class="mt-0.5 text-[#d4af37] focus:ring-[#d4af37]">
                                <div class="flex-1 text-xs">
                                    <div class="font-bold text-[#2c1d11] flex items-center justify-between">
                                        <span>Transferencia Digital</span>
                                        <span class="text-[9px] bg-green-100 text-green-800 font-extrabold px-1.5 py-0.5 rounded">Nequi / Bancolombia</span>
                                    </div>
                                    <p class="text-[10px] text-gray-500 font-light mt-0.5">Transferencia a Nequi, Daviplata o Bancolombia</p>
                                </div>
                            </label>

                            <!-- 2. Pago Contraentrega (Domicilio) -->
                            <template x-if="modalidad === 'domicilio'">
                                <label class="flex items-start gap-2.5 p-2.5 rounded-xl border cursor-pointer transition select-none"
                                       :class="metodoPago === 'contraentrega' ? 'border-[#d4af37] bg-amber-50/50 ring-1 ring-[#d4af37]' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'">
                                    <input type="radio" name="metodo_pago" value="contraentrega" x-model="metodoPago" class="mt-0.5 text-[#d4af37] focus:ring-[#d4af37]">
                                    <div class="flex-1 text-xs">
                                        <div class="font-bold text-[#2c1d11] flex items-center justify-between">
                                            <span>Pago Contraentrega</span>
                                            <span class="text-[9px] bg-blue-100 text-blue-800 font-extrabold px-1.5 py-0.5 rounded">Al Recibir</span>
                                        </div>
                                        <p class="text-[10px] text-gray-500 font-light mt-0.5">Paga en efectivo o datáfono al domiciliario al entregarte</p>
                                    </div>
                                </label>
                            </template>

                            <!-- 3. Pago Físico (Recoger en Gastrobar) -->
                            <template x-if="modalidad === 'recoger'">
                                <label class="flex items-start gap-2.5 p-2.5 rounded-xl border cursor-pointer transition select-none"
                                       :class="metodoPago === 'pago_fisico' ? 'border-[#d4af37] bg-amber-50/50 ring-1 ring-[#d4af37]' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'">
                                    <input type="radio" name="metodo_pago" value="pago_fisico" x-model="metodoPago" class="mt-0.5 text-[#d4af37] focus:ring-[#d4af37]">
                                    <div class="flex-1 text-xs">
                                        <div class="font-bold text-[#2c1d11] flex items-center justify-between">
                                            <span>Pago Físico en Gastrobar</span>
                                            <span class="text-[9px] bg-purple-100 text-purple-800 font-extrabold px-1.5 py-0.5 rounded">En Caja</span>
                                        </div>
                                        <p class="text-[10px] text-gray-500 font-light mt-0.5">Paga en efectivo o tarjeta directamente al retirar tu orden</p>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>

                    <button type="submit" 
                            :disabled="cart.length === 0 || !telefono || (modalidad === 'domicilio' && (!direccion || !barrio))"
                            class="w-full py-3 bg-[#d4af37] disabled:bg-gray-200 disabled:text-gray-400 hover:bg-yellow-600 text-[#121619] font-bold rounded-xl text-xs uppercase tracking-wider transition shadow-sm flex items-center justify-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                        <span x-text="modalidad === 'domicilio' ? 'Realizar Pedido a Domicilio' : 'Confirmar Pedido para Recoger'"></span>
                    </button>
                </form>

            </div>
        </div>

        <!-- MODAL DE PERSONALIZACIÓN INTERACTIVA DE PRODUCTO -->
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4"
             x-show="customizeModalOpen"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             x-cloak>
            
            <div class="bg-white rounded-3xl w-full max-w-lg p-6 space-y-5 shadow-2xl relative border border-gray-100"
                 @click.away="customizeModalOpen = false"
                 x-show="customizeModalOpen"
                 x-transition:enter="transition ease-out duration-300 transform scale-95"
                 x-transition:enter-start="scale-95"
                 x-transition:enter-end="scale-100"
                 x-transition:leave="transition ease-in duration-200 transform scale-100"
                 x-transition:leave-start="scale-100"
                 x-transition:leave-end="scale-95">
                
                <!-- Botón Cerrar -->
                <button type="button" @click="customizeModalOpen = false" class="absolute top-5 right-5 text-gray-400 hover:text-gray-600 p-1 rounded-full hover:bg-gray-100 transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>

                <!-- Encabezado Modal -->
                <div class="flex items-start gap-4">
                    <template x-if="productToCustomize?.imagen">
                        <img :src="productToCustomize.imagen" :alt="productToCustomize.nombre" class="w-16 h-16 rounded-2xl object-cover border border-gray-200 shrink-0">
                    </template>
                    <div class="flex-1 min-w-0 pr-6">
                        <span class="text-[9px] uppercase tracking-widest text-[#d4af37] font-bold block" x-text="productToCustomize?.categoria_nombre"></span>
                        <h3 class="text-lg font-bold text-[#2c1d11] truncate" x-text="productToCustomize?.nombre"></h3>
                        <span class="text-sm font-bold font-mono text-[#d4af37]">$<span x-text="productToCustomize?.precio_formateado"></span></span>
                    </div>
                </div>

                <p class="text-xs text-gray-500 font-light" x-text="productToCustomize?.descripcion"></p>

                <!-- Selector de Cantidad -->
                <div class="flex items-center justify-between bg-gray-50 p-3.5 rounded-2xl border border-gray-100">
                    <span class="text-xs font-bold text-gray-700 uppercase tracking-wider">Cantidad</span>
                    <div class="flex items-center gap-3 bg-white p-1 rounded-xl shadow-sm border border-gray-200">
                        <button type="button" 
                                @click="if (customizeQty > 1) customizeQty--" 
                                class="w-7 h-7 rounded-lg bg-gray-100 text-[#2c1d11] hover:bg-gray-200 font-bold flex items-center justify-center text-sm transition">
                            -
                        </button>
                        <span class="font-mono font-bold text-sm w-8 text-center" x-text="customizeQty"></span>
                        <button type="button" 
                                @click="if (productToCustomize?.stock === 0 || customizeQty < productToCustomize?.stock) customizeQty++" 
                                class="w-7 h-7 rounded-lg bg-gray-100 text-[#2c1d11] hover:bg-gray-200 font-bold flex items-center justify-center text-sm transition">
                            +
                        </button>
                    </div>
                </div>

                <!-- Campo de Personalización de Observaciones -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-[11px] font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-[#d4af37]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                            Observaciones Especiales
                        </label>
                        <span class="text-[10px] text-gray-400">Opcional</span>
                    </div>

                    <!-- Chips de sugerencias rápidas -->
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        <button type="button" @click="appendQuickTag('Sin cebolla')" class="text-[10px] px-2.5 py-1 bg-gray-100 hover:bg-amber-100 text-gray-600 hover:text-amber-800 rounded-lg transition font-medium border border-gray-200/60">+ Sin cebolla</button>
                        <button type="button" @click="appendQuickTag('Término medio')" class="text-[10px] px-2.5 py-1 bg-gray-100 hover:bg-amber-100 text-gray-600 hover:text-amber-800 rounded-lg transition font-medium border border-gray-200/60">+ Término medio</button>
                        <button type="button" @click="appendQuickTag('Término 3/4')" class="text-[10px] px-2.5 py-1 bg-gray-100 hover:bg-amber-100 text-gray-600 hover:text-amber-800 rounded-lg transition font-medium border border-gray-200/60">+ Término 3/4</button>
                        <button type="button" @click="appendQuickTag('Bien cocido')" class="text-[10px] px-2.5 py-1 bg-gray-100 hover:bg-amber-100 text-gray-600 hover:text-amber-800 rounded-lg transition font-medium border border-gray-200/60">+ Bien cocido</button>
                        <button type="button" @click="appendQuickTag('Salsa aparte')" class="text-[10px] px-2.5 py-1 bg-gray-100 hover:bg-amber-100 text-gray-600 hover:text-amber-800 rounded-lg transition font-medium border border-gray-200/60">+ Salsa aparte</button>
                        <button type="button" @click="appendQuickTag('Sin picante')" class="text-[10px] px-2.5 py-1 bg-gray-100 hover:bg-amber-100 text-gray-600 hover:text-amber-800 rounded-lg transition font-medium border border-gray-200/60">+ Sin picante</button>
                    </div>

                    <textarea x-model="customizeNotes" 
                              rows="3" 
                              placeholder="Ej: Término de la carne 3/4, sin cebolla en la ensalada, salsa de la casa por separado..."
                              class="w-full p-3 bg-gray-50 border border-gray-200 rounded-2xl text-xs focus:ring-2 focus:ring-[#d4af37]/40 focus:border-[#d4af37] font-light leading-relaxed"></textarea>
                </div>

                <!-- Botón de Confirmación -->
                <div class="pt-2">
                    <button type="button"
                            @click="addCustomizedToCart()"
                            class="w-full py-3 bg-[#d4af37] hover:bg-yellow-600 text-[#121619] font-bold rounded-2xl text-xs uppercase tracking-wider transition shadow-md flex items-center justify-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                        <span x-text="'Añadir ' + customizeQty + ' al Carrito • ' + new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', minimumFractionDigits: 0 }).format((productToCustomize?.precio || 0) * customizeQty)"></span>
                    </button>
                </div>

            </div>
        </div>

    </div>
</x-cliente-layout>
