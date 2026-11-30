# Construblock — Tienda en línea de materiales

Proyecto final de la materia PPI. Es la página de **Construblock**, planta de blocks, tabicones, concreto y piedra en Ayotlán, Jalisco (empresa del grupo URBA). Los clientes ven el catálogo, arman su pedido con o sin cuenta y eligen recogerlo en la planta o recibirlo en su obra. El administrador gestiona el catálogo y los pedidos desde un panel.

## Funcionalidades

| Módulo | Descripción |
|---|---|
| Inicio | Portada del negocio, zona de entrega, horario, dirección y teléfono de la planta. |
| Catálogo | Productos por categoría, con foto, precio por unidad (pieza, m² o tonelada) y etiquetas. |
| Carrito | Guardado en la sesión. Funciona sin cuenta, con un máximo de 5000 por producto. |
| Checkout | Datos del cliente, tipo de entrega y pago en efectivo con cálculo de cambio. |
| Entrega en obra | Ubicación en un mapa (Leaflet + OpenStreetMap). Solo se acepta hasta 30 km de la planta (fórmula de Haversine) y en pedidos desde $1,500. El flete se cobra por rangos de distancia. |
| Cuentas de cliente | Registro opcional. Con cuenta, el checkout se llena solo, el pedido queda en **Mis pedidos**, llega un correo de confirmación y se puede bajar el ticket en PDF. |
| Panel admin | CRUD de categorías y productos (con imagen y etiquetas), pedidos pendientes y realizados con cambio de estado, y lista de clientes con su historial. |
| Correos | Aviso al admin por cada pedido nuevo, confirmación al cliente con cuenta y resumen diario de ventas. Todos se envían en cola. |

## Tecnologías

- Laravel 13 y PHP 8.3 o mayor
- Blade + Bootstrap 5 para la tienda y el panel
- Starter kit de Vue (Inertia + Tailwind + Fortify) para login, registro y "Mi cuenta"
- SQLite
- Pest 4 para las pruebas
- Leaflet + OpenStreetMap para el mapa de entrega
- barryvdh/laravel-dompdf para el ticket en PDF
- Laravel Debugbar en desarrollo

## Requisitos

- PHP 8.3 o mayor con las extensiones `gd`, `pdo_sqlite`, `mbstring` y `fileinfo`. Sin `gd` fallan las pruebas de imágenes.
- Composer 2
- Node.js 20 o mayor y npm
- Opcional: [Laravel Herd](https://herd.laravel.com), que ya trae todo lo anterior.

## Instalación

```bash
git clone <url-del-repositorio> construblock
cd construblock

composer install
npm install

cp .env.example .env
php artisan key:generate

# Crea database/database.sqlite, las tablas y los datos de prueba
php artisan migrate --seed

# Enlace public/storage para mostrar las imágenes de los productos
php artisan storage:link

npm run build
```

El seeder crea:

- La planta Construblock con su dirección, teléfono, coordenadas y radio de 30 km.
- 3 categorías, 23 productos con foto y 4 etiquetas.
- El administrador **admin@tienda.test** con la contraseña **password**.

Los clientes crean su cuenta desde "Registrarse".

### Correo

Con `MAIL_MAILER=log`, que es el valor de `.env.example`, los correos no se envían: se guardan en `storage/logs/laravel.log`. Para verlos de verdad se puede usar [Mailtrap](https://mailtrap.io) en modo sandbox:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=<usuario de Mailtrap>
MAIL_PASSWORD=<contraseña de Mailtrap>
MAIL_FROM_ADDRESS="pedidos@construblock.test"
```

## Cómo correrlo

```bash
composer run dev
```

Levanta en paralelo el servidor (`php artisan serve`), el worker de la cola (`queue:listen`) y Vite. La tienda queda en http://localhost:8000.

Con Herd, el sitio ya está servido en `http://<carpeta>.test` y solo hace falta correr la cola y Vite:

```bash
php artisan queue:work
npm run dev
```

**La cola es necesaria para los correos.** Se guardan en la tabla `jobs` y se mandan hasta que un worker los procesa. Cada correo se intenta 3 veces, con esperas de 10 y 30 segundos.

### Tarea programada

El resumen de ventas del día se envía a los administradores a las **22:00** (ver `routes/console.php`).

```bash
php artisan schedule:work                          # en local: se queda revisando cada minuto
php artisan ventas:resumen-diario                  # mandarlo ahora
php artisan ventas:resumen-diario --fecha=2026-11-28   # de un día en particular
```

En un servidor se agrega al cron: `* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1`

### "Usar mi ubicación" en el mapa

El navegador solo da la ubicación en `https` o en `localhost`. Con Herd se activa con `herd secure <carpeta>`, cambiando también `APP_URL` a `https://...`. Sin eso, el cliente marca el punto en el mapa a mano.

## Pruebas

```bash
php artisan test        # o: vendor/bin/pest
```

Son 331 pruebas de Pest escritas en formato Dado / Cuando / Entonces. Usan SQLite en memoria y no tocan la base de datos local.

- `tests/Feature`: CRUD de categorías y productos, carrito, checkout, entrega a domicilio y flete, cuentas de cliente, Mis pedidos, panel de pedidos y clientes, correos en cola, ticket PDF, resumen diario, componentes Blade y mensajes en español.
- `tests/Unit`: calculadora de distancia (Haversine), calculadora de flete y `PedidoPolicy`.

## Configuración del negocio

| Qué | Dónde |
|---|---|
| Horario, máximo por producto, pedido mínimo a domicilio y rangos de flete | `config/tienda.php` |
| Nombre, dirección, teléfono, coordenadas y radio de entrega de la planta | Tabla `sucursales` (se llena con `SucursalSeeder`) |
| Productos, precios e imágenes | Panel admin → Productos |

## Estructura

```
app/
  Console/Commands/ResumenVentasDiario.php  Comando del resumen diario
  Http/Controllers/                         Tienda (Catalogo, Carrito, Checkout, MisPedidos, TicketPedido)
                                            y panel (Categoria, Producto, Pedido, Cliente)
  Http/Requests/                            Validación de cada formulario (Form Requests)
  Mail/                                     PedidoNuevo, PedidoConfirmado, ResumenVentas
  Models/                                   Categoria, Producto, Etiqueta, Pedido, DetallePedido, Sucursal, User
  Policies/PedidoPolicy.php                 Quién puede ver cada pedido
  Services/                                 CalculadoraDistancia, CalculadoraFlete, Carrito
lang/es/, lang/es.json                      Mensajes de validación, autenticación y correos en español
resources/views/
  components/                               Layouts, navbar, footer, tarjeta de producto, alertas, botón de borrar...
  tienda/  admin/  correos/  pdf/           Vistas públicas, del panel, de correo y del ticket
resources/js/pages/                         Login, registro y "Mi cuenta" (Vue + Inertia)
public/js/checkout.js                       Mapa, total con flete y cambio en el checkout
```

## Cómo cubre la rúbrica

| Requisito | Dónde |
|---|---|
| Migraciones, seeders y factories | 17 migraciones; `DatabaseSeeder`, `CatalogoSeeder`, `SucursalSeeder` y `EtiquetaSeeder`; factories de todos los modelos principales |
| Foreign keys | `constrained()` en productos, pedidos, detalle y pivotes (con `cascadeOnDelete`, `restrictOnDelete` o `nullOnDelete` según el caso) |
| Registro y `auth` | Registro con Fortify (rol cliente). Mis pedidos y el ticket piden sesión iniciada; "Mi cuenta" pide además el correo verificado (`verified`) |
| Gates, Policies y middleware | Gate `administrar` en las rutas del panel y `@can` en las vistas; `PedidoPolicy@view` en Mis pedidos y en el ticket |
| Validación en el servidor | Un Form Request por formulario, con mensajes propios y reglas compuestas en `after()` (radio de entrega, mínimo, pago y flete) |
| Validación en el cliente | Atributos HTML5 (`required`, `min`, `max`, `maxlength`, `pattern`, `accept`) y JS en el checkout |
| Layout y componentes | `x-layout-tienda` y `x-layout-admin`; componentes de navbar, footer, tarjeta, estado del pedido, errores, alertas, botón de borrar; partials `_formulario` y `_tabla` |
| Login/logout, errores y navegación | Navbar con menú de cuenta, alertas de errores por campo y en lista, menús de la tienda y del panel |
| Modelos y Eloquent | 7 modelos con relaciones, scopes (`pendientes()`, `realizados()`) y accessors |
| CRUD (resource controller) | `CategoriaController` y `ProductoController` con las 7 acciones |
| 1:N y M:N | Categoría–Productos, Usuario–Pedidos, Sucursal–Pedidos; Producto–Etiqueta y Pedido–Producto |
| Eager loading | `with()`, `load()` y `withCount()`/`withSum()` en todos los listados con relaciones |
| Soft deletes | Productos: los pedidos viejos los siguen mostrando con `withTrashed()` |
| Query Builder | Solo en `CorreosEnColaTest`, para leer la tabla `jobs`, que no tiene modelo (está justificado en un comentario) |
| Archivos | Imagen del producto: se sube, se muestra en el catálogo, se reemplaza al editar y se borra la anterior. Se valida contra archivos `.php` disfrazados |
| Correo | 3 Mailables Markdown personalizados y verificación de correo al registrarse |
| Testing | Las 4 situaciones de la rúbrica (GET 200 con texto, POST que crea y redirige, POST inválido, DELETE que borra y redirige), entre otras |
| Extras | Pivote con datos (cantidad, precio y subtotal del pedido), PDF (ticket), Task Scheduling (resumen diario), colas (todos los correos) |
