# La Tribu — App móvil Flutter (diseño)

Fecha: 2026-12-01

## Intención y por qué

La Tribu ya funciona como web Laravel desplegada en `https://la-tribu.wasmer.app`, con tres roles
(Cliente, Mesero, Admin). Se quiere una app Flutter con la **misma interfaz** (identidad visual y
secciones por rol) que hable con el backend por la API REST, de forma que lo que se haga en la app
se vea en la web y viceversa.

La sincronización se apoya en que web y API comparten **la misma base de datos**: no hay datos
duplicados, solo dos clientes del mismo backend. Lo que hay que resolver es que la app *muestre*
los cambios ajenos sin que el usuario tenga que hacer nada.

## Objetivos

- Una sola app Flutter para los tres roles; tras el login se muestra el panel del rol.
- Paridad funcional con la web por rol (ver "Pantallas").
- Cambios hechos en la web visibles en la app en ≤ 10 s en pantallas operativas, y al revés
  (la app escribe directo en la API, así que la web lo ve al recargar o en su propio polling).
- Mismo lenguaje visual que la web.

## No objetivos

- Tiempo real instantáneo (WebSockets/Pusher). Queda como mejora futura (enfoque B), que se puede
  montar encima sin rehacer la app.
- Notificaciones push.
- Modo offline / caché persistente de datos (solo el token y la URL base se guardan).
- Publicar en Play Store / App Store en esta fase (objetivo: APK de Android funcionando; Flutter
  web/Windows como forma de probar en desarrollo).
- Recuperación de contraseña y verificación de email (la API no las expone).

## Anti-objetivos (sería un fracaso aunque "funcione")

- Que la app muestre datos viejos sin forma de enterarse (pantallas operativas sin refresco).
- Que la app tenga reglas de negocio propias que contradigan la web (calcular totales, cambiar
  estados de mesa a mano tras crear un pedido, etc.). La API es la fuente de verdad: la app envía
  y vuelve a leer.
- Que un Cliente vea o pueda llamar opciones de Mesero/Admin.
- Que parezca otra marca (Material por defecto azul/morado).

## Restricciones

- Backend existente en Laravel 11 + Sanctum, rutas en `routes/api.php` (ya desplegadas; las
  respuestas tienen forma `{ success, message?, data }`).
- Autenticación: `POST /api/auth/login` devuelve `data.user` (con `role.name`) y `data.token`
  (Bearer). Middleware `api.active` bloquea usuarios desactivados.
- Roles en BD: `Cliente` (id 1), `Admin` (id 2), `Mesero` (id 3). El middleware acepta
  `Admin` o `Administrador`.
- Estados que la API acepta:
  - Pedido: `En Espera`, `En Preparación`, `Entregado`, `Cancelado` (también acepta las
    variantes en minúscula `pendiente`, `en_preparacion`…; la app **envía** las de mayúscula y
    **muestra** normalizando ambas).
  - Mesa: `Disponible`, `Ocupada`, `Reservada`, `Mantenimiento`.
  - Reserva: `Pendiente` (al crear), `Confirmada`, `Cancelada`. Confirmar pone la mesa en
    `Reservada` (lo hace la API).
  - Tipo de pedido: `mesa`, `domicilio`, `llevar`, `recoger`. La API guarda `recoger` como
    `llevar`, así que la app muestra `llevar` como "Para llevar / recoger". Método de pago:
    `efectivo`, `tarjeta`, `transferencia`, `contraentrega`, `pago_fisico`, `otros`.
  - Factura: `PATCH /facturas/{id}/pago` con `estado_pago` = `pagado|pendiente|anulado` y
    `metodo_pago` opcional = `efectivo|tarjeta|transferencia|otros`. Marcar `pagado` también pone
    el pedido en `Entregado`: tras la llamada se recarga pedido y factura.
- El dashboard devuelve `role: cliente|mesero|admin`; se usa junto con `user.role.name`.
- Imágenes: los productos traen `imagen_url` absoluta. El campo de subida es `imagen` (máx. 2 MB).
- PDF: `GET /facturas/{id}/pdf?base64=1` devuelve el PDF en base64 dentro de JSON (forma sencilla
  de descargarlo con token).
- `POST /reservas` crea también un pedido de $0 en `En Espera` y su comprobante `FAC-RES-*`
  (aparece en Facturas).

### Decisiones del usuario (2026-12-01) — ya aplicadas en el backend y desplegadas

1. **Cancelar = eliminar** (opción B), igual en web y app:
   - El Cliente puede cancelar su **pedido** mientras esté `En Espera` (`DELETE /pedidos/{id}`):
     se borran pedido, detalles y factura; si la mesa quedó `Ocupada` solo por ese pedido, vuelve
     a `Disponible`.
   - El Cliente puede cancelar su **reserva** mientras esté `Pendiente` (`DELETE /reservas/{id}`;
     si no está pendiente responde 422): se borran la reserva, su pedido de $0 y su comprobante
     `FAC-RES-*`; si la mesa estaba `Reservada` sin otras reservas confirmadas, vuelve a
     `Disponible`.
   - Admin puede borrar pedidos y reservas con la misma limpieza. La API no restringe al Mesero en
     `DELETE /pedidos`; la app solo muestra borrar a Admin.
   - La web del cliente ya tiene botones "Cancelar Pedido" / "Cancelar Reserva".
   - Lógica única en `app/Services/CancelacionService.php`.
2. **Los pedidos de $0 de reservas no se muestran como pedidos.** El backend los excluye
   (`Pedido::sinReservas()`, identifica el comprobante `FAC-RES-*`) en: listas y "activos" de la
   API, dashboards de los tres roles (API y web), listas web de cliente/mesero/admin y conteos de
   reportes. Su comprobante sigue en Facturas. **La app no filtra nada por su cuenta.**
- Flutter instalado en `C:\src\flutter`.
- Hosting en Wasmer: no se asume soporte de WebSockets.

## Enfoques considerados

| Enfoque | Qué es | Contra |
|---|---|---|
| **A. Una app, navegación por rol, refresco periódico** ✅ elegido | Un solo binario; tras login carga el shell del rol. Pantallas operativas se refrescan solas cada 10 s; el resto al entrar y con "deslizar para recargar". | Latencia de hasta 10 s. |
| B. Una app + tiempo real (Pusher) | Laravel emite eventos, app y web los reciben al instante. | Requiere eventos en backend, cuenta externa, llaves en Wasmer, JS en la web. Se puede añadir después sobre A. |
| C. Tres apps separadas | Una por rol. | Triplica mantenimiento sin beneficio. Descartado. |

El usuario eligió **A**.

## Decisiones tomadas (las de "cómo", marcadas como propuestas del asistente, aceptadas)

- **Ubicación:** proyecto nuevo en `C:\laragon\www\la_tribu_app`, repositorio git propio,
  separado del repo Laravel.
- **Paquetes:** `dio` (HTTP + interceptor de token), `flutter_secure_storage` (token),
  `shared_preferences` (URL base elegida), `provider` (estado), `intl` (moneda COP y fechas
  en español), `cached_network_image` (fotos del menú), `url_launcher` (abrir PDF de factura y
  reportes en el navegador con el token… ver nota PDF).
- **URL de la API configurable:** por defecto `https://la-tribu.wasmer.app/api`; en la pantalla de
  login un ajuste oculto (mantener pulsado el logo) permite cambiarla, p. ej. a la de Laragon local.
- **Refresco ("sincronización"):**
  - Pantallas operativas con auto-refresco cada **10 s** mientras están visibles y la app está en
    primer plano: Pedidos (todos los roles), Seguimiento de pedido, Mesas (mesero/admin), Reservas
    (mesero/admin), Dashboard de cada rol.
  - Resto (menú, facturas, usuarios, inventario, reportes, categorías): carga al entrar + pull to
    refresh.
  - Tras cualquier acción de escritura (crear, cambiar estado, borrar) se vuelve a pedir la lista
    a la API en lugar de editar el estado local a mano.
  - El temporizador se pausa en segundo plano (`AppLifecycleState.paused`) y al salir de la
    pantalla.
- **Manejo de sesión:** al abrir, si hay token se llama `GET /auth/me`; si responde 401/403 se
  borra el token y se va al login. Cualquier 401 posterior hace lo mismo (interceptor). 403 de
  cuenta desactivada muestra el mensaje de la API.
- **Errores:** se muestra `message` de la API; para 422 se muestran los errores de validación por
  campo.

## Interfaz

Paleta tomada de `resources/views/layouts/*.blade.php`:

- Fondo oscuro (barra superior, drawer, login): `#121619`
- Dorado (acento, títulos, iconos activos): `#d4af37`
- Fondo de contenido: `#fdfbf7`; crema `#FAF4EB` para tarjetas
- Texto principal: `#2c1d11`
- Naranja de acción/alerta: `#F53003`
- Títulos en serif cursiva (como "La Tribu" en la web) — fuente serif embebida a elección del
  constructor; texto en sans-serif. Etiquetas pequeñas en MAYÚSCULAS con espaciado.

Estructura: `AppBar` oscura con logo/título dorado y chip del rol; `Drawer` lateral oscuro que
replica `sidebar-cliente`, `sidebar-mesero` y `sidebar-admin`; contenido en tarjetas redondeadas
claras. Estados con chips de color (Disponible verde, Ocupada naranja, Reservada dorado,
Mantenimiento gris; pedidos En Espera dorado, En Preparación naranja, Entregado verde, Cancelado
gris/rojo).

## Pantallas por rol (paridad con la web)

**Comunes:** Splash (chequeo de sesión) · Login · Registro (crea Cliente) · Perfil (editar datos,
cambiar contraseña, cerrar sesión, eliminar cuenta).

**Cliente** (`/cliente/*` en la web)
- Dashboard (`GET /dashboard`) con pedido activo y su estado en vivo.
- Menú: categorías + productos, carrito local, checkout con tipo de pedido
  (mesa/domicilio/llevar/recoger), dirección/barrio/teléfono si domicilio, método de pago,
  observaciones → `POST /pedidos`. Pantalla de confirmación.
- Mis pedidos (`GET /pedidos`) + detalle + seguimiento (`/pedidos/{id}/seguimiento`); cancelar si
  está `En Espera` (`DELETE /pedidos/{id}`, con confirmación).
- Reservas: listar, crear (mesa, fecha, hora, personas, observaciones), cancelar si está
  `Pendiente` (con confirmación).
- Facturas: listar, ver detalle, abrir PDF.

**Mesero** (`/mesero/*`)
- Dashboard.
- Menú: tomar pedido para una mesa (mismo flujo de carrito, `tipo_pedido=mesa`). *Decisión del
  asistente:* no se envía `user_id`; el pedido queda a nombre del mesero, igual que en la web (el
  mesero no tiene endpoint para buscar clientes).
- Mesas: grilla con estado; cambiar estado.
- Pedidos: lista con filtro por estado; avanzar estado.
- Reservas: lista; cambiar estado.
- Marcar factura pagada (`PATCH /facturas/{id}/pago`) desde el detalle del pedido/factura.
  *Decisión del asistente:* el mesero elige el método de pago (por defecto `efectivo`). Esto va
  más allá de la web, pero la API lo permite.

**Admin** (`/admin/*`)
- Dashboard.
- Menú/Productos: CRUD con foto (multipart, `POST /admin/productos/{id}` para update con imagen);
  Categorías: CRUD.
- Mesas: CRUD + cambio de estado.
- Pedidos y Reservas: como el mesero, más borrar.
- Usuarios: lista, crear, editar (incluido rol), activar/desactivar, borrar.
- Inventario: productos de inventario, movimientos (entrada/salida), bodegas. Borrar un producto
  de inventario existe en la web pero **no en la API**: queda fuera de la app (se agregaría el
  endpoint después si se necesita).

**Paridad:** "misma interfaz" se toma como las secciones de la web por rol. Donde la API permite
algo que la web no muestra (CRUD de categorías, mesero marca factura pagada), la app lo incluye.
*Decisión del asistente.*
- Reportes: vista de `GET /admin/reportes` (cifras/tablas) y abrir el PDF.

**Nota PDF:** las rutas de PDF exigen el token Bearer, así que no se pueden abrir con un enlace
plano en el navegador. La app descarga el PDF con `dio` (con token) a un archivo temporal y lo
abre con el visor del sistema (`open_filex`) o lo muestra con un visor en la app — a elección del
constructor.

## Arquitectura de código (guía, no rígida)

```
lib/
  main.dart, app.dart (tema + rutas)
  core/        api_client.dart (dio + interceptores), config.dart, theme.dart, formatters.dart
  models/      user, producto, categoria, mesa, pedido, reserva, factura, ...
  services/    auth_service, menu_service, pedido_service, ... (1 por controlador API)
  state/       auth_provider, cart_provider
  widgets/     role_shell (AppBar + Drawer por rol), status_chip, auto_refresh mixin, ...
  screens/     auth/, cliente/, mesero/, admin/, comun/
```

Un mixin/widget `AutoRefresh` encapsula el temporizador de 10 s + pausa por ciclo de vida, y
todas las pantallas operativas lo usan.

## Riesgos / hallazgos a vigilar

- `routes/api.php`, `app/Http/Controllers/Api/*` y el middleware aún **no están en git** en el
  repo Laravel, aunque ya están desplegados. Conviene commitearlos (fuera del alcance de la app).
- `AuthController@register`: si no encuentra el rol "Cliente" usa `rol_id = 3`, que es **Mesero**.
  Con los datos actuales no ocurre (el rol existe), pero es un bug latente del backend.
- Estados de pedido mezclados en BD (mayúscula y minúscula): la app normaliza al mostrar.
- CORS: solo afecta si se prueba como Flutter **web**; Android/Windows no usan CORS.
  `config/cors.php` existe; el constructor verifica que permita el origen de prueba.

## Lo que queda a criterio del constructor

- Forma exacta de los modelos y nombres de archivos.
- Fuente serif concreta, iconos, animaciones.
- Cómo se ven tablas de reportes e inventario en pantalla chica.
- Orden de implementación (sugerido: núcleo + auth → cliente → mesero → admin), y pruebas.
- Si la respuesta real de algún endpoint difiere de lo descrito, adaptarse a la API (no al revés).
