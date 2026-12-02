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
| Panel admin | Ventas de hoy, la semana y el mes en el inicio, CRUD de categorías y productos (con imagen y etiquetas), pedidos pendientes y realizados con cambio de estado, lista de clientes con su historial y botón para ir a la tienda. |
| Reportes | Reporte de ventas por día, semana o mes: total vendido, flete, ventas por día, material vendido y pedidos. Se ve en pantalla, se descarga en PDF y se manda a Telegram. |
| Correos | Aviso al admin por cada pedido nuevo, confirmación al cliente con cuenta y resumen diario de ventas. Todos se envían en cola. |
| Telegram | El bot del negocio avisa de cada pedido nuevo, manda el reporte del día en PDF a las 22:00 y los avisos que el admin escribe en el panel (con historial de enviados). |

## Tecnologías

- Laravel 13 y PHP 8.3 o mayor
- Blade + Bootstrap 5 para la tienda y el panel
- Starter kit de Vue (Inertia + Tailwind + Fortify) para login, registro y "Mi cuenta"
- SQLite
- Pest 4 para las pruebas
- Leaflet + OpenStreetMap para el mapa de entrega
- barryvdh/laravel-dompdf para el ticket y los reportes en PDF
- API de bots de Telegram (con el cliente HTTP de Laravel, sin paquetes extra)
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

### Telegram (opcional)

Si estas dos variables están vacías, la tienda funciona igual y simplemente no manda nada a Telegram.

1. En Telegram, abre **@BotFather**, escribe `/newbot` y sigue los pasos. Al final te da el **token** del bot.
2. Abre el chat con tu bot y presiona **Iniciar**. Si los avisos van a un grupo, agrega el bot al grupo y escribe `/start@nombre_del_bot`.
3. Consulta `https://api.telegram.org/bot<TOKEN>/getUpdates` en el navegador y copia el `chat.id` que aparece.
4. Ponlos en el `.env`:

```dotenv
TELEGRAM_BOT_TOKEN=123456789:AAH...
TELEGRAM_CHAT_ID=123456789
```

El enlace "Ver pedido en el panel" de cada aviso va en el texto y no como botón, porque Telegram no acepta botones que apunten a sitios locales (`.test` o `localhost`).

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

**La cola es necesaria para los correos y los mensajes de Telegram.** Se guardan en la tabla `jobs` y se mandan hasta que un worker los procesa. Cada envío se intenta 3 veces, con esperas de 10 y 30 segundos. Para ver los que fallaron: `php artisan queue:failed`; para reintentarlos: `php artisan queue:retry all`.

### Tarea programada

El resumen de ventas del día se envía a las **22:00** (ver `routes/console.php`): por correo a los administradores y, si está configurado, en PDF a Telegram.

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

Son 411 pruebas de Pest escritas en formato Dado / Cuando / Entonces. Usan SQLite en memoria y no tocan la base de datos local. Tampoco salen a internet: Telegram se simula con `Http::fake()` y `tests/Pest.php` hace fallar cualquier petición HTTP que no esté simulada.

- `tests/Feature`: CRUD de categorías y productos, carrito, checkout, entrega a domicilio y flete, cuentas de cliente, Mis pedidos, panel de pedidos y clientes, ventas del panel, reportes en PDF, Telegram, avisos, correos en cola, ticket PDF, resumen diario, componentes Blade y mensajes en español.
- `tests/Unit`: calculadora de distancia (Haversine), calculadora de flete y `PedidoPolicy`.

## Configuración del negocio

| Qué | Dónde |
|---|---|
| Horario, máximo por producto, pedido mínimo a domicilio y rangos de flete | `config/tienda.php` |
| Nombre, dirección, teléfono, coordenadas y radio de entrega de la planta | Tabla `sucursales` (se llena con `SucursalSeeder`) |
| Productos, precios e imágenes | Panel admin → Productos |
| Bot y chat de Telegram | `.env`: `TELEGRAM_BOT_TOKEN` y `TELEGRAM_CHAT_ID` (`config/services.php`) |

## Estructura

```
app/
  Console/Commands/ResumenVentasDiario.php  Comando del resumen diario (correo + Telegram)
  Http/Controllers/                         Tienda (Catalogo, Carrito, Checkout, MisPedidos, TicketPedido)
                                            y panel (InicioAdmin, Categoria, Producto, Pedido, Cliente,
                                            ReporteVentas, Aviso)
  Http/Requests/                            Validación de cada formulario (Form Requests)
  Jobs/                                     AvisarPedidoTelegram, EnviarReporteTelegram, EnviarAvisoTelegram
  Mail/                                     PedidoNuevo, PedidoConfirmado, ResumenVentas
  Models/                                   Categoria, Producto, Etiqueta, Pedido, DetallePedido, Sucursal,
                                            User, Aviso
  Policies/PedidoPolicy.php                 Quién puede ver cada pedido
  Services/                                 CalculadoraDistancia, CalculadoraFlete, Carrito,
                                            ReporteVentas (ventas de un periodo), Telegram (API del bot)
lang/es/, lang/es.json                      Mensajes de validación, autenticación y correos en español
resources/views/
  components/                               Layouts, navbar, footer, tarjeta de producto, alertas, botón de borrar...
  tienda/  admin/  correos/  pdf/           Vistas públicas, del panel, de correo y de los PDF (ticket y reporte)
resources/js/pages/                         Login, registro y "Mi cuenta" (Vue + Inertia)
public/js/checkout.js                       Mapa, total con flete y cambio en el checkout
```

## Cómo cubre la rúbrica

| Requisito | Dónde |
|---|---|
| Migraciones, seeders y factories | 18 migraciones; `DatabaseSeeder`, `CatalogoSeeder`, `SucursalSeeder` y `EtiquetaSeeder`; factories de todos los modelos principales (con estados como `domicilio()`, `conProductos()`, `enviado()`) |
| Foreign keys | `constrained()` en productos, pedidos, detalle, avisos y pivotes (con `cascadeOnDelete`, `restrictOnDelete` o `nullOnDelete` según el caso) |
| Registro y `auth` | Registro con Fortify (rol cliente). Mis pedidos y el ticket piden sesión iniciada; "Mi cuenta" pide además el correo verificado (`verified`) |
| Gates, Policies y middleware | Gate `administrar` en las rutas del panel (incluidos reportes y avisos) y `@can` en las vistas; `PedidoPolicy@view` en Mis pedidos y en el ticket |
| Validación en el servidor | Un Form Request por formulario, con mensajes propios y reglas compuestas en `after()` (radio de entrega, mínimo, pago y flete) |
| Validación en el cliente | Atributos HTML5 (`required`, `min`, `max`, `maxlength`, `pattern`, `accept`) y JS en el checkout |
| Layout y componentes | `x-layout-tienda` y `x-layout-admin`; componentes de navbar, footer, tarjeta, estado del pedido, errores, alertas, botón de borrar; partials `_formulario` y `_tabla` |
| Login/logout, errores y navegación | Navbar con menú de cuenta, alertas de errores por campo y en lista, menús de la tienda y del panel |
| Modelos y Eloquent | 8 modelos con relaciones, scopes (`pendientes()`, `realizados()`) y accessors |
| CRUD (resource controller) | `ProductoController` con las 7 acciones; `CategoriaController` con todas menos `show` |
| 1:N y M:N | Categoría–Productos, Usuario–Pedidos, Usuario–Avisos, Sucursal–Pedidos; Producto–Etiqueta y Pedido–Producto |
| Eager loading | `with()`, `load()` y `withCount()`/`withSum()` en todos los listados con relaciones; comprobado en pruebas con `Model::preventLazyLoading()` |
| Soft deletes | Productos: los pedidos viejos los siguen mostrando con `withTrashed()` |
| Query Builder | Solo en `CorreosEnColaTest`, para leer la tabla `jobs`, que no tiene modelo (está justificado en un comentario) |
| Archivos | Imagen del producto: se sube, se muestra en el catálogo, se reemplaza al editar y se borra la anterior. Se valida contra archivos `.php` disfrazados |
| Correo | 3 Mailables Markdown personalizados y verificación de correo al registrarse |
| Testing | Las 4 situaciones de la rúbrica (GET 200 con texto, POST que crea y redirige, POST inválido, DELETE que borra y redirige), entre otras |
| Extras | Pivote con datos (cantidad, precio y subtotal del pedido), PDF (ticket y reportes de ventas), Task Scheduling (resumen diario), colas (correos y mensajes de Telegram), integración con la API de Telegram |
