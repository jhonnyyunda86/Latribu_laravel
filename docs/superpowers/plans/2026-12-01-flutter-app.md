# La Tribu App Flutter — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Una app Flutter única para Cliente, Mesero y Admin que replica la web de La Tribu y opera sobre la API REST desplegada, con refresco automático para que los cambios de la web se vean en la app y viceversa.

**Architecture:** Capas finas: `core/` (cliente HTTP `dio` con token Bearer, tema, formatos), `models/` (fromJson tolerantes), `services/` (un servicio por controlador de la API, sin estado), `state/` (`provider`: sesión y carrito), `screens/` por rol dentro de un `RoleShell` (AppBar + Drawer). Las pantallas operativas usan el mixin `AutoRefresh` (10 s, pausa en segundo plano). La API es la fuente de verdad: tras cada escritura se recarga desde la API.

**Tech Stack:** Flutter 3.51 (master) / Dart 3.15; `dio`, `provider`, `flutter_secure_storage`, `shared_preferences`, `intl`, `cached_network_image`, `printing` (mostrar/compartir PDF en todas las plataformas), `image_picker` (fotos de productos). Tests: `flutter_test` + fakes propios (sin paquetes de mocking).

**Spec:** `C:\laragon\www\la_tribu\docs\superpowers\specs\2026-12-01-flutter-app-design.md`

## Global Constraints

- Proyecto en `C:\laragon\www\la_tribu_app`, repo git propio (`git init`), paquete Dart `la_tribu_app`, org `com.latribu`.
- URL base por defecto `https://la-tribu.wasmer.app/api`; cambiable manteniendo pulsado el logo del login; se guarda en `shared_preferences` con la clave `api_base_url`.
- Token en `flutter_secure_storage` con la clave `auth_token`; header `Authorization: Bearer <token>`, `Accept: application/json`.
- Respuestas de la API: `{ success, message?, data }`. Errores: 401 → cerrar sesión e ir al login; 403 → mostrar `message`; 422 → `errors` por campo.
- Paleta: oscuro `#121619`, dorado `#d4af37`, contenido `#fdfbf7`, crema `#FAF4EB`, texto `#2c1d11`, naranja `#F53003`. Títulos serif cursiva (Google Fonts embebida: Cormorant Garamond, igual que la web); cuerpo Outfit.
- Roles: `user.role.name` ∈ {`Cliente`, `Mesero`, `Admin`, `Administrador`} (comparar en minúsculas; `administrador` ≡ admin).
- Estados que la app **envía**: pedido `En Espera|En Preparación|Entregado|Cancelado`; mesa `Disponible|Ocupada|Reservada|Mantenimiento`; reserva `Pendiente|Confirmada|Cancelada`; factura `estado_pago` `pagado|pendiente|anulado`, `metodo_pago` `efectivo|tarjeta|transferencia|otros`.
- Al **mostrar**, normalizar estados en minúscula/snake (`pendiente`, `en_preparacion`, `entregado`, `pagado`, `cancelado`, `disponible`…) a la forma con mayúscula.
- `tipo_pedido`: enviar `mesa|domicilio|llevar|recoger`; mostrar `llevar` como "Para llevar / recoger".
- Auto-refresco: 10 s en Dashboard (todos), Pedidos (todos), Seguimiento, Mesas (mesero/admin), Reservas (mesero/admin). Resto: carga al entrar + pull-to-refresh.
- Moneda COP sin decimales: `$21.000` (`NumberFormat.currency(locale: 'es_CO', symbol: '\$', decimalDigits: 0)`).
- La app **no** filtra pedidos de reserva ni calcula totales/estados por su cuenta.
- Cancelar del Cliente: pedido solo si `En Espera`; reserva solo si `Pendiente`; siempre con diálogo de confirmación. Borrar pedidos/reservas solo visible para Admin.
- Mesero toma pedidos sin `user_id`.
- Plataformas de verificación: Flutter **web** (Edge, CORS de la API es `*`) y build de **APK** Android. Windows desktop no está disponible (falta Visual Studio).

## Review Focus

1. **Token vencido o usuario desactivado desde la web mientras la app está abierta** → el siguiente request devuelve 401/403; la app debe volver al login con el mensaje, no quedarse en un spinner ni mostrar listas vacías. (Test en Task 2.)
2. **Sin red / API caída durante el auto-refresco** → se conserva la última lista y se muestra un aviso discreto; no se borra la pantalla ni se apilan diálogos cada 10 s. (Test en Task 3.)
3. **Campos nulos o con tipos distintos en el JSON** (`precio` llega como `"21000.00"` string, `imagen_url` null, `mesa` null en pedidos a domicilio, `factura` null) → los modelos no lanzan excepción. (Tests en Task 4.)
4. **Doble toque en "Confirmar pedido"/"Cambiar estado"** → un solo request; el botón se deshabilita mientras hay uno en curso. (Test en Task 5.)
5. **Cambio de URL base a una inválida** → el login muestra error de conexión legible y permite volver a la URL por defecto. (Test en Task 2.)

---

### Task 1: Proyecto y núcleo (config, cliente HTTP, tema, formatos)

**Files:**
- Create: `la_tribu_app/` vía `flutter create --org com.latribu --project-name la_tribu_app --platforms android,web la_tribu_app` (en `C:\laragon\www`)
- Create: `lib/core/config.dart`, `lib/core/api_client.dart`, `lib/core/api_exception.dart`, `lib/core/theme.dart`, `lib/core/formatters.dart`
- Test: `test/core/api_client_test.dart`, `test/core/formatters_test.dart`, `test/support/fake_adapter.dart`

**Interfaces:**
- Produces:
  - `class AppConfig { static const defaultBaseUrl = 'https://la-tribu.wasmer.app/api'; static Future<String> loadBaseUrl(); static Future<void> saveBaseUrl(String url); }`
  - `abstract class TokenStore { Future<String?> read(); Future<void> write(String token); Future<void> clear(); }` + `SecureTokenStore implements TokenStore`
  - `class ApiClient { ApiClient({required String baseUrl, required TokenStore tokens, HttpClientAdapter? adapter}); set baseUrl(String v); Future<dynamic> get(String path, {Map<String, dynamic>? query}); Future<dynamic> post(String path, {Object? data}); Future<dynamic> put(String path, {Object? data}); Future<dynamic> patch(String path, {Object? data}); Future<dynamic> delete(String path); Stream<void> get onUnauthorized; }` — devuelve el campo `data` del sobre (o el cuerpo completo si no hay `data`); lanza `ApiException`.
  - `class ApiException implements Exception { final int? status; final String message; final Map<String, List<String>> fieldErrors; bool get isUnauthorized; bool get isNetwork; }`
  - `ThemeData buildTheme()`; `class TribuColors { static const dark, gold, background, cream, text, orange; }`
  - `String formatCop(num v)`, `num parseNum(Object? v)`, `String formatFecha(DateTime d)` (`dd/MM/yyyy`), `String formatHora(String hhmmss)` (`h:mm a`).

- [ ] **Step 1:** Crear el proyecto, `git init`, agregar dependencias del Tech Stack con `flutter pub add`, copiar las fuentes Cormorant Garamond y Outfit (Google Fonts, OFL) a `assets/fonts/` y declararlas en `pubspec.yaml`. Verificar: `flutter analyze` sin errores.
- [ ] **Step 2: Tests que fallan** — `test/core/api_client_test.dart` con un `FakeAdapter` (implementa `HttpClientAdapter`, responde según método+ruta y registra los requests):
  - `get devuelve data del sobre`: respuesta `{"success":true,"data":[1,2]}` → `[1,2]`.
  - `envía Bearer cuando hay token`: tokens con `'abc'` → header `Authorization == 'Bearer abc'` y `Accept == 'application/json'`.
  - `422 expone errores por campo`: `{"message":"x","errors":{"email":["Requerido"]}}` → `ApiException.status == 422`, `fieldErrors['email'] == ['Requerido']`.
  - `401 emite onUnauthorized y borra token`.
  - `error de red → isNetwork == true` con mensaje `'No se pudo conectar con el servidor'`.
  - `formatters_test.dart`: `formatCop(21000) == '\$21.000'`; `parseNum('21000.00') == 21000`; `parseNum(null) == 0`; `formatHora('19:00:00') == '7:00 p. m.'` (aceptar el formato que dé `intl` para `es_CO`; fijarlo en el test tras la primera corrida).
- [ ] **Step 3:** Correr `flutter test test/core` → FAIL (no existen las clases).
- [ ] **Step 4:** Implementar los archivos de `core/` con las firmas de arriba. Interceptor de `dio` para el token y el mapeo de errores. Mensaje por defecto si la API no trae `message`: `'Ocurrió un error inesperado'`.
- [ ] **Step 5:** `flutter test test/core` → PASS.
- [ ] **Step 6:** Commit `feat: núcleo (config, cliente HTTP, tema, formatos)`.

### Task 2: Sesión, login/registro y shell por rol

**Files:**
- Create: `lib/models/user.dart`, `lib/services/auth_service.dart`, `lib/state/auth_provider.dart`, `lib/app.dart`, `lib/main.dart` (reemplaza el del template), `lib/screens/auth/splash_screen.dart`, `login_screen.dart`, `register_screen.dart`, `api_url_dialog.dart`, `lib/widgets/role_shell.dart`, `lib/screens/comun/perfil_screen.dart`
- Test: `test/state/auth_provider_test.dart`, `test/widgets/login_screen_test.dart`

**Interfaces:**
- Consumes: `ApiClient`, `TokenStore`, `ApiException`, `AppConfig` (Task 1).
- Produces:
  - `enum AppRole { cliente, mesero, admin }`; `AppRole roleFromName(String? name)` (desconocido → `cliente`).
  - `class User { int id; String name, lastName, email; String? phone; bool active; String roleName; AppRole get role; String get fullName; factory User.fromJson(Map<String, dynamic>); }`
  - `class AuthService { AuthService(ApiClient); Future<(User, String)> login(String email, String password); Future<(User, String)> register({required String name, required String lastName, required String email, String? phone, required String password, required String passwordConfirmation}); Future<User> me(); Future<void> logout(); Future<User> updateProfile(Map<String, dynamic>); Future<void> updatePassword({required String current, required String password, required String confirmation}); Future<void> deleteProfile(); }` — `device_name: 'flutter_app'`.
  - `class AuthProvider extends ChangeNotifier { AuthStatus status /* unknown, authenticated, unauthenticated */; User? user; String? lastError; Future<void> restore(); Future<bool> login(String email, String password); Future<bool> register(...); Future<void> logout(); }` — escucha `ApiClient.onUnauthorized` y pasa a `unauthenticated` con `lastError = 'Tu sesión expiró. Inicia sesión de nuevo.'` (o el `message` del 403).
  - `class RoleShell extends StatelessWidget { RoleShell({required AppRole role}); }` — AppBar oscura con "La Tribu" en dorado serif y chip del rol; Drawer con las secciones del rol; cuerpo = sección seleccionada. Secciones (nombre → pantalla, se completan en tasks posteriores; usar `Placeholder` hasta entonces):
    - Cliente: Inicio, Menú, Mis Pedidos, Reservas, Facturas, Perfil
    - Mesero: Inicio, Tomar Pedido, Mesas, Pedidos, Reservas, Perfil
    - Admin: Inicio, Productos, Categorías, Mesas, Pedidos, Reservas, Usuarios, Inventario, Reportes, Perfil
- [ ] **Step 1: Tests que fallan** — `auth_provider_test.dart` con un `FakeAuthService` y un `MemoryTokenStore`:
  - `restore sin token → unauthenticated`.
  - `restore con token y me() ok → authenticated con user.role == AppRole.mesero` (roleName `'Mesero'`).
  - `restore con token y me() lanza 401 → unauthenticated y token borrado`.
  - `login guarda token y notifica`.
  - `login con 422 → false y lastError = message`.
  - `onUnauthorized durante la sesión → unauthenticated con lastError de sesión expirada` (Review Focus 1).
  - `roleFromName('Administrador') == AppRole.admin`, `roleFromName('ADMIN') == AppRole.admin`, `roleFromName(null) == AppRole.cliente`.
  - `login_screen_test.dart`: `URL inválida muestra error de conexión y botón "Restablecer URL"` — con un AuthProvider cuyo login lanza `ApiException` de red, al pulsar "Ingresar" aparece `'No se pudo conectar con el servidor'`; el diálogo de URL tiene acción "Restablecer" que guarda `AppConfig.defaultBaseUrl` (Review Focus 5).
- [ ] **Step 2:** `flutter test test/state test/widgets` → FAIL.
- [ ] **Step 3:** Implementar modelos, servicio, provider, pantallas y `RoleShell`. `app.dart`: `MultiProvider` + `MaterialApp(theme: buildTheme(), locale: es_CO)`; home según `AuthStatus` (Splash / Login / `RoleShell(role: user.role)`). Login con el estilo de `resources/views/auth/login.blade.php` (fondo oscuro, tarjeta crema, botón dorado). Perfil: editar nombre/apellido/teléfono, cambiar contraseña, cerrar sesión, eliminar cuenta (con confirmación).
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat: sesión, login, registro y navegación por rol`.

### Task 3: Auto-refresco y widgets compartidos

**Files:**
- Create: `lib/widgets/auto_refresh.dart`, `lib/widgets/status_chip.dart`, `lib/widgets/async_list.dart`, `lib/widgets/confirm_dialog.dart`
- Test: `test/widgets/auto_refresh_test.dart`, `test/widgets/status_chip_test.dart`

**Interfaces:**
- Produces:
  - `mixin AutoRefresh<T extends StatefulWidget> on State<T>, WidgetsBindingObserver` con `Duration get refreshInterval => const Duration(seconds: 10); Future<void> refresh();` — llama `refresh()` en `initState`, cada intervalo mientras la app esté `resumed`, pausa en `paused/inactive/hidden`, refresca al volver a `resumed`, cancela en `dispose`; no lanza un refresh si el anterior sigue en curso.
  - `class AsyncList<T> extends StatelessWidget { AsyncList({required List<T>? items, required Object? error, required bool loading, required Future<void> Function() onRefresh, required Widget Function(BuildContext, T) itemBuilder, String emptyText}); }` — con datos previos + error muestra los datos y una franja naranja `'Sin conexión — mostrando últimos datos'`; sin datos + error muestra el error con botón "Reintentar"; incluye `RefreshIndicator`.
  - `String normalizeEstado(String raw)` y `class StatusChip { StatusChip(String estado); }` — colores: Disponible verde, Ocupada `#F53003`, Reservada dorado, Mantenimiento gris; En Espera dorado, En Preparación naranja, Entregado verde, Cancelado/Cancelada rojo; Pendiente ámbar, Confirmada verde; pagado verde, pendiente ámbar, anulado gris.
  - `Future<bool> confirmDialog(BuildContext, {required String title, required String message, String confirmText = 'Sí, continuar'})`.
- [ ] **Step 1: Tests que fallan:**
  - `auto_refresh_test`: con `tester.pump(Duration(seconds: 10))` el contador de `refresh()` pasa de 1 a 2; tras `handleAppLifecycleStateChanged(AppLifecycleState.paused)` y 30 s no aumenta; al `resumed` aumenta inmediatamente; un `refresh()` lento (Completer sin completar) no provoca un segundo llamado concurrente.
  - `AsyncList con items previos y error muestra items y 'Sin conexión — mostrando últimos datos'` (Review Focus 2).
  - `status_chip_test`: `normalizeEstado('en_preparacion') == 'En Preparación'`, `normalizeEstado('pagado') == 'Entregado'` **solo para pedidos** → exponer `normalizeEstadoPedido` separado de `normalizeEstado` genérico (`'disponible' → 'Disponible'`, `'confirmada' → 'Confirmada'`).
- [ ] **Step 2:** `flutter test test/widgets` → FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat: auto-refresco y widgets compartidos`.

### Task 4: Modelos y servicios de dominio

**Files:**
- Create: `lib/models/{categoria,producto,mesa,pedido,reserva,factura,inventario}.dart`, `lib/services/{menu_service,mesa_service,pedido_service,reserva_service,factura_service,dashboard_service,admin_service,inventario_service}.dart`
- Test: `test/models/models_test.dart`, `test/fixtures/*.json`, `test/services/pedido_service_test.dart`

**Interfaces:**
- Consumes: `ApiClient`, `parseNum` (Task 1); `normalizeEstadoPedido`, `normalizeEstado` (Task 3).
- Produces (todos con `factory X.fromJson(Map<String, dynamic>)`; campos opcionales nullable):
  - `Categoria { id, nombre, descripcion?, activo }`
  - `Producto { id, categoriaId, nombre, descripcion?, precio (num), imagenUrl?, disponible, stock, Categoria? categoria }`
  - `Mesa { id, numero (String), capacidad, estado (normalizado), ubicacion?, activo }`
  - `DetallePedido { productoNombre, cantidad, precioUnitario, subtotal, observaciones? }`
  - `Tracking { pasoActual, porcentaje, titulo, descripcion, codigoOrden, tiempoTranscurrido, tiempoEstimado, List<TrackingPaso> pasos }` (de `pedido.tracking` / `/seguimiento`)
  - `Pedido { id, estado (normalizado), tipoPedido, total, observaciones?, createdAt, Mesa? mesa, User? user, User? mesero, List<DetallePedido> detalles, Factura? factura, Tracking? tracking; String get codigo => 'ORD-' + id con 5 dígitos; String get tipoLabel; bool get cancelablePorCliente => estado == 'En Espera'; }`
  - `Reserva { id, fecha (DateTime), hora (String), personas, estado, observaciones?, Mesa? mesa, User? user; bool get cancelablePorCliente => estado == 'Pendiente'; }`
  - `Factura { id, pedidoId, numero, subtotal, impuesto, total, metodoPago, estadoPago, createdAt, Pedido? pedido; bool get esReserva => numero.startsWith('FAC-RES-'); }`
  - Servicios (cada método mapea 1:1 a `routes/api.php`):
    - `MenuService`: `categorias()`, `productos({int? categoriaId})`, `destacados()`.
    - `PedidoService`: `listar({String? estado})`, `activos()`, `detalle(int id)`, `seguimiento(int id)`, `crear(NuevoPedido p)`, `cambiarEstado(int id, String estado)`, `eliminar(int id)`.
    - `NuevoPedido { String tipo; int? mesaId; String? direccion, barrio, telefono, observaciones, metodoPago; List<({int productoId, int cantidad, String? observaciones})> items; Map<String, dynamic> toJson(); }` — claves: `tipo_pedido`, `mesa_id`, `direccion`, `barrio`, `telefono`, `observaciones`, `metodo_pago`, `productos: [{producto_id, cantidad, observaciones}]`.
    - `ReservaService`: `listar()`, `crear({mesaId, fecha, hora, personas, observaciones})` (`fecha_reserva` `yyyy-MM-dd`, `hora_reserva` `HH:mm`), `cambiarEstado(id, estado)`, `eliminar(id)`.
    - `MesaService`: `listar({bool soloActivas = true})`, `cambiarEstado(id, estado)`, `crear/actualizar/eliminar` (admin).
    - `FacturaService`: `listar()`, `detalle(id)`, `pdfBytes(id)` (usa `?base64=1` y decodifica), `marcarPago(id, {required String estadoPago, String? metodoPago})`.
    - `DashboardService`: `get()` → `({String role, Map<String, dynamic> data})`; `reportes({DateTime? inicio, DateTime? fin})`; `reportePdfBytes(...)`.
    - `AdminService`: productos (crear/actualizar con `FormData` multipart y `imagen` opcional, eliminar), categorías CRUD, usuarios (listar, crear, actualizar, toggle, eliminar), `roles()`.
    - `InventarioService`: `resumen()`, `movimientos()`, `crearMovimiento(...)`, `crearProducto(...)`, bodegas CRUD.
- [ ] **Step 1:** Guardar fixtures reales: `curl https://la-tribu.wasmer.app/api/productos`, `/api/categorias`, `/api/mesas?solo_activas=0` en `test/fixtures/`. Escribir a mano `pedido.json` (con `mesa: null`, `factura: null`, `estado: "en_preparacion"`, `total: "45000.00"`, `tipo_pedido: "Llevar"`), `reserva.json` (`hora_reserva: "19:00:00"`, `estado: "Pendiente"`), `factura.json` (`numero_factura: "FAC-RES-ABC"`).
- [ ] **Step 2: Tests que fallan** (`models_test.dart`, Review Focus 3):
  - todos los productos del fixture parsean; `precio` del primero es `num` 21000; `imagenUrl` empieza por `https://`.
  - `Producto.fromJson` con `imagen_url: null` no lanza.
  - pedido del fixture: `estado == 'En Preparación'`, `total == 45000`, `mesa == null`, `codigo == 'ORD-000XX'` con 5 dígitos, `tipoLabel == 'Para llevar / recoger'`, `cancelablePorCliente == false`.
  - `Factura.esReserva == true` para `FAC-RES-ABC`.
  - `pedido_service_test.dart`: `NuevoPedido(tipo: 'domicilio', ...).toJson()` produce exactamente las claves de arriba y omite `mesa_id` cuando es null; `crear` hace `POST /pedidos`.
- [ ] **Step 3:** `flutter test test/models test/services` → FAIL.
- [ ] **Step 4:** Implementar modelos y servicios.
- [ ] **Step 5:** `flutter test` → PASS.
- [ ] **Step 6:** Commit `feat: modelos y servicios de la API`.

### Task 5: Cliente — Menú, carrito y checkout

**Files:**
- Create: `lib/state/cart_provider.dart`, `lib/screens/cliente/menu_screen.dart`, `checkout_screen.dart`, `confirmacion_screen.dart`, `lib/widgets/producto_card.dart`
- Test: `test/state/cart_provider_test.dart`, `test/screens/checkout_screen_test.dart`

**Interfaces:**
- Consumes: `MenuService`, `PedidoService`, `NuevoPedido`, `Producto`, `Mesa`, `MesaService` (Task 4).
- Produces:
  - `class CartProvider extends ChangeNotifier { List<CartItem> items; void add(Producto p); void decrement(int productoId); void setNota(int productoId, String? nota); void clear(); int get count; num get total; List<({int productoId, int cantidad, String? observaciones})> toPedidoItems(); }`
  - `class MenuScreen { MenuScreen({required bool modoMesero}); }` — reutilizada por el Mesero (Task 7) con `modoMesero: true` (checkout fuerza `tipo = 'mesa'` y no envía `user_id`).
- [ ] **Step 1: Tests que fallan:**
  - carrito: agregar el mismo producto dos veces → `count == 2`, un `CartItem` con cantidad 2; `total` = suma de `precio × cantidad`; `decrement` hasta 0 lo quita.
  - checkout (widget): tipo `domicilio` exige dirección y teléfono antes de habilitar "Confirmar Pedido"; tipo `mesa` exige elegir mesa.
  - checkout: **doble toque** en "Confirmar Pedido" con un `crear` lento → `crear` se llama una sola vez y el botón muestra progreso (Review Focus 4).
  - tras éxito: carrito vacío y navega a `ConfirmacionScreen` con el `codigo` del pedido devuelto.
- [ ] **Step 2:** `flutter test` → FAIL.
- [ ] **Step 3:** Implementar. Menú: chips de categorías en dorado, tarjetas con foto (`cached_network_image`), nombre, precio COP, botón "Agregar"; badge del carrito en el AppBar. Productos `disponible == false` se muestran atenuados sin botón. Checkout: tipo (Mesa/Domicilio/Para llevar/Recoger), campos condicionales, método de pago (Efectivo, Tarjeta, Transferencia, Contraentrega), observaciones, resumen y total. Errores 422 se muestran bajo cada campo.
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat(cliente): menú, carrito y checkout`.

### Task 6: Cliente — Inicio, Mis Pedidos, Reservas, Facturas

**Files:**
- Create: `lib/screens/cliente/{inicio_screen,pedidos_screen,pedido_detalle_screen,reservas_screen,facturas_screen}.dart`, `lib/widgets/tracking_view.dart`, `lib/core/pdf_viewer.dart`
- Test: `test/screens/cliente_pedidos_test.dart`, `test/screens/cliente_reservas_test.dart`

**Interfaces:**
- Consumes: `AutoRefresh`, `AsyncList`, `StatusChip`, `confirmDialog` (Task 3); `PedidoService`, `ReservaService`, `FacturaService`, `DashboardService`, `MesaService` (Task 4).
- Produces: `Future<void> showPdf(BuildContext, Uint8List bytes, String filename)` en `pdf_viewer.dart` (usa `Printing.sharePdf`/`layoutPdf`), reutilizada por Mesero/Admin.
- [ ] **Step 1: Tests que fallan:**
  - pedidos: pedido `En Espera` muestra "Cancelar Pedido"; `En Preparación` no. Al confirmar → `eliminar(id)` y luego `listar()` de nuevo (no se edita la lista a mano).
  - pedidos: con auto-refresco, si el fake de `listar()` cambia el estado de un pedido a `Entregado`, tras `pump(10 s)` el chip muestra `Entregado` (simula cambio hecho en la web).
  - reservas: `Pendiente` muestra "Cancelar Reserva"; `Confirmada` no. Crear reserva exige mesa, fecha ≥ hoy, hora y personas ≥ 1.
- [ ] **Step 2:** `flutter test` → FAIL.
- [ ] **Step 3:** Implementar. Inicio: banner oscuro de bienvenida, tarjetas de conteo (`reservas_activas_count`, `pedidos_activos_count`, `total_pedidos_count`), pedido activo con `TrackingView` (barra de 4 pasos con `paso_actual`/`porcentaje`) y últimas reservas; AutoRefresh. Mis Pedidos: filtros Todos/En Espera/En Preparación/Entregado, búsqueda por código, tarjeta → detalle con seguimiento (AutoRefresh) y "Ticket" (PDF). Reservas: lista + formulario (mesa de `MesaService.listar()`). Facturas: lista con número, total y estado de pago; los `FAC-RES-*` con etiqueta "Comprobante de reserva"; botón PDF.
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat(cliente): inicio, pedidos, reservas y facturas`.

### Task 7: Mesero

**Files:**
- Create: `lib/screens/mesero/{inicio_screen,mesas_screen,pedidos_screen,reservas_screen}.dart`, `lib/widgets/cambiar_estado_sheet.dart`, `lib/widgets/marcar_pago_sheet.dart`
- Modify: `lib/widgets/role_shell.dart` (conectar secciones del Mesero)
- Test: `test/screens/mesero_test.dart`

**Interfaces:**
- Consumes: `MenuScreen(modoMesero: true)` (Task 5); servicios (Task 4); widgets (Task 3); `showPdf` (Task 6).
- Produces:
  - `Future<String?> showCambiarEstadoSheet(BuildContext, {required List<String> opciones, required String actual})` — usado también por Admin.
  - `Future<({String estadoPago, String metodoPago})?> showMarcarPagoSheet(BuildContext)` — método por defecto `efectivo`.
  - `class PedidosOperativosScreen { PedidosOperativosScreen({required bool puedeEliminar}); }` y `class ReservasOperativasScreen { ReservasOperativasScreen({required bool puedeEliminar}); }` — Mesero con `false`, Admin con `true` (Task 9).
- [ ] **Step 1: Tests que fallan:**
  - mesas: grilla con `StatusChip`; tocar mesa → sheet con los 4 estados → `MesaService.cambiarEstado(id, 'Mantenimiento')` y recarga.
  - pedidos operativos con `puedeEliminar: false` no muestran borrar; con `true` sí y piden confirmación.
  - marcar pago: llama `marcarPago(facturaId, estadoPago: 'pagado', metodoPago: 'efectivo')` y luego recarga el **pedido** (pasa a Entregado en la API).
- [ ] **Step 2:** `flutter test` → FAIL.
- [ ] **Step 3:** Implementar. Inicio mesero: `mesas_totales`, `mesas_disponibles`, `mesas_ocupadas`, `pedidos_activos`, `entregas_hoy` y lista `pedidos_pendientes`; AutoRefresh. Pedidos: filtros por estado, tarjeta con mesa/cliente/detalles, botón "Cambiar estado" (En Espera → En Preparación → Entregado / Cancelado) y "Marcar pagada" si la factura está `pendiente`. Reservas: lista con fecha/hora/mesa/personas y cambio de estado (Pendiente/Confirmada/Cancelada). Mesas, Pedidos, Reservas e Inicio con AutoRefresh.
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat(mesero): mesas, pedidos, reservas y tomar pedido`.

### Task 8: Admin — Productos, Categorías, Mesas, Usuarios

**Files:**
- Create: `lib/screens/admin/{inicio_screen,productos_screen,producto_form_screen,categorias_screen,mesas_admin_screen,usuarios_screen,usuario_form_screen}.dart`
- Modify: `lib/widgets/role_shell.dart`
- Test: `test/screens/admin_crud_test.dart`

**Interfaces:**
- Consumes: `AdminService`, `MesaService`, `MenuService`, `DashboardService` (Task 4); widgets (Task 3); `showCambiarEstadoSheet` (Task 7).
- [ ] **Step 1: Tests que fallan:**
  - formulario de producto: nombre, categoría y precio requeridos; al guardar sin imagen se envía sin campo `imagen`; con imagen se envía `FormData` con `imagen`; edición usa `POST /admin/productos/{id}`.
  - usuarios: toggle llama `PATCH /admin/usuarios/{id}/toggle` y recarga; el selector de rol se llena desde `roles()`.
  - error 422 de email duplicado se muestra bajo el campo email.
- [ ] **Step 2:** `flutter test` → FAIL.
- [ ] **Step 3:** Implementar. Inicio admin: `ventas_totales_hoy`, `ventas_totales_mes` (COP), `pedidos_mes_count`, `reservas_mes_count`, `mesas_count`, `productos_mas_vendidos`; AutoRefresh. Productos: lista con foto, precio, disponible (switch), stock; formulario con `image_picker`. Categorías: lista + diálogo crear/editar + borrar. Mesas: lista (incluye inactivas, `soloActivas: false`), crear/editar (número, capacidad, estado, ubicación, activo), borrar, cambiar estado; AutoRefresh. Usuarios: lista con rol y activo, crear/editar (con contraseña solo al crear o si se escribe), toggle, borrar.
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat(admin): productos, categorías, mesas y usuarios`.

### Task 9: Admin — Pedidos, Reservas, Inventario, Reportes

**Files:**
- Create: `lib/screens/admin/{inventario_screen,reportes_screen}.dart`
- Modify: `lib/widgets/role_shell.dart` (Admin usa `PedidosOperativosScreen(puedeEliminar: true)` y `ReservasOperativasScreen(puedeEliminar: true)`)
- Test: `test/screens/admin_inventario_reportes_test.dart`

**Interfaces:**
- Consumes: `InventarioService`, `DashboardService`, `showPdf`, pantallas operativas (Task 7).
- [ ] **Step 1: Tests que fallan:**
  - movimiento de inventario: `tipo_movimiento` solo `entrada|salida`, `cantidad ≥ 1`; tras guardar recarga resumen y movimientos.
  - reportes: elegir rango de fechas llama `reportes(inicio, fin)` con `yyyy-MM-dd` y muestra `ventas_totales` en COP; "Exportar PDF" llama `reportePdfBytes` y `showPdf`.
- [ ] **Step 2:** `flutter test` → FAIL.
- [ ] **Step 3:** Implementar. Inventario con pestañas Productos / Movimientos / Bodegas (bodegas: crear, editar, borrar; productos de inventario: crear; **sin** borrar producto de inventario — la API no lo expone). Reportes: selector de rango, tarjetas de totales, `ventas_por_categoria` y `productos_mas_vendidos` como listas con barras simples.
- [ ] **Step 4:** `flutter test` → PASS.
- [ ] **Step 5:** Commit `feat(admin): inventario y reportes`.

### Task 10: Verificación en vivo y build

**Files:**
- Create: `la_tribu_app/README.md` (cómo correr, cambiar URL, generar APK)

- [ ] **Step 1:** `flutter analyze` → `No issues found!`; `flutter test` → todo PASS.
- [ ] **Step 2:** `flutter run -d web-server --web-port 5173` y abrir `http://localhost:5173` en el navegador integrado. Con una cuenta Cliente de prueba creada desde el registro de la app: ver menú con fotos reales, crear un pedido a domicilio, verlo en `https://la-tribu.wasmer.app/cliente/pedidos` (web), cancelarlo desde la web y confirmar que desaparece en la app en ≤ 10 s sin tocar nada. Crear una reserva en la app y verla en la web.
- [ ] **Step 3:** Con cuentas Mesero/Admin que el usuario proporcione (la app no crea cuentas de personal en producción por su cuenta): cambiar el estado de un pedido en la web y verlo en la app; cambiarlo en la app y verlo en la web.
- [ ] **Step 4:** `flutter build apk --release` → genera `build/app/outputs/flutter-apk/app-release.apk`.
- [ ] **Step 5:** Commit `docs: README y verificación`.
