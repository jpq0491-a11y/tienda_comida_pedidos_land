<?php

namespace App\Console\Commands;

use App\Mail\ResumenVentas;
use App\Models\Pedido;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Manda a los administradores un correo con los pedidos y el total vendido en un día.
 *
 * Se programa en routes/console.php para correr todos los días a las 22:00.
 * También se puede correr a mano:
 *   php artisan ventas:resumen-diario                    (el día de hoy)
 *   php artisan ventas:resumen-diario --fecha=2026-11-27 (otro día)
 */
class ResumenVentasDiario extends Command
{
    /**
     * Nombre del comando y sus opciones. {--fecha=} es opcional: sin ella se usa hoy.
     */
    protected $signature = 'ventas:resumen-diario
                            {--fecha= : Día del resumen en formato AAAA-MM-DD (por defecto, hoy)}';

    protected $description = 'Envía a los administradores el resumen de pedidos y ventas del día';

    public function handle(): int
    {
        $fecha = $this->fecha();
        if ($fecha === null) {
            $this->error('La fecha debe tener el formato AAAA-MM-DD, por ejemplo 2026-11-28.');

            return self::FAILURE;
        }

        $correos = User::where('rol', 'admin')->pluck('email');
        if ($correos->isEmpty()) {
            $this->warn('No hay administradores a quién mandar el resumen.');

            return self::SUCCESS;
        }

        // Todos los pedidos del día, también los cancelados: el correo los cuenta aparte.
        // whereDate compara solo la fecha de created_at (en la zona horaria de config/app.php)
        $pedidos = Pedido::whereDate('created_at', $fecha)->with('productos')->oldest('id')->get();

        // Se manda aunque no haya pedidos: así el admin sabe que el resumen sí corrió.
        // ResumenVentas va en cola, igual que los correos del pedido
        try {
            Mail::to($correos)->send(new ResumenVentas($fecha, $pedidos));
        } catch (Throwable $error) {
            report($error);
            $this->error('No se pudo poner el resumen en la cola de correos: '.$error->getMessage());

            return self::FAILURE;
        }

        $this->info("Resumen del {$fecha->format('d/m/Y')} enviado a {$correos->count()} administrador(es): "
            ."{$pedidos->count()} pedido(s), contando los cancelados.");

        return self::SUCCESS;
    }

    /**
     * La fecha de --fecha, o hoy si no se mandó. null si no tiene el formato AAAA-MM-DD.
     */
    // CarbonImmutable: la app usa fechas inmutables (Date::use en AppServiceProvider), today() devuelve una
    private function fecha(): ?CarbonImmutable
    {
        $texto = $this->option('fecha');
        if ($texto === null) {
            return today();
        }

        // El ! pone la hora en 00:00. Si el texto no tiene el formato, Carbon lanza una excepción.
        // Al volver a formatearla se detectan días que no existen: 2026-02-30 se convertiría en 2026-03-02
        try {
            $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $texto);
        } catch (InvalidFormatException) {
            return null;
        }

        return $fecha->format('Y-m-d') === $texto ? $fecha : null;
    }
}
