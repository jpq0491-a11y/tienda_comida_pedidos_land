<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\Etiqueta;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

/**
 * Catálogo de Construblock (productos y medidas de su página).
 * Cada medida es un producto con su propio precio. Los precios son DE EJEMPLO:
 * se corrigen desde el panel admin (Productos > Editar).
 */
class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        // Ids de las etiquetas (las crea EtiquetaSeeder, que corre antes)
        $colores = Etiqueta::where('descripcion', 'Diversos colores')->first()->id;
        $aparente = Etiqueta::where('descripcion', 'Acabado aparente')->first()->id;
        $carga = Etiqueta::where('descripcion', 'Muro de carga')->first()->id;
        $exterior = Etiqueta::where('descripcion', 'Para exteriores')->first()->id;

        $tabicon = 'Pieza sólida de concreto con acabado liso, para muros de carga, bardas y cimientos.';
        $tabiconColor = 'Pieza sólida de concreto con acabado liso, pintada en la mezcla: el color no se despinta.';
        $hueco = 'Block hueco con una cara de textura rústica que queda como acabado aparente, sin necesidad de enjarre.';
        $laja = 'Piedra laja para pisos, muros y fachadas. Grosor de 1.5 a 3 cm.';

        // Cada categoría con sus productos. 'imagen' es un archivo de database/seeders/imagenes
        $catalogo = [
            ['nombre' => 'Blocks y tabicones', 'productos' => [
                ['nombre' => 'Tabicón sólido liso 20×20×40 cm', 'descripcion' => $tabicon, 'precio' => 24, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => [$carga]],
                ['nombre' => 'Tabicón sólido liso 20×20×40 cm de color', 'descripcion' => $tabiconColor, 'precio' => 28, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => [$carga, $colores]],
                ['nombre' => 'Tabicón sólido liso 15×20×40 cm', 'descripcion' => $tabicon, 'precio' => 19, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => [$carga]],
                ['nombre' => 'Tabicón sólido liso 15×20×40 cm de color', 'descripcion' => $tabiconColor, 'precio' => 23, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => [$carga, $colores]],
                ['nombre' => 'Tabicón sólido liso 12×20×40 cm', 'descripcion' => $tabicon, 'precio' => 16, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => []],
                ['nombre' => 'Tabicón sólido liso 12×20×40 cm de color', 'descripcion' => $tabiconColor, 'precio' => 19, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => [$colores]],
                ['nombre' => 'Tabicón sólido liso 10×14×28 cm', 'descripcion' => $tabicon, 'precio' => 9, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => []],
                ['nombre' => 'Tabicón sólido liso 10×14×28 cm de color', 'descripcion' => $tabiconColor, 'precio' => 11, 'unidad' => 'pieza', 'imagen' => 'tabicon-solido.jpg', 'etiquetas' => [$colores]],
                ['nombre' => 'Block hueco cara rústica 20×20×40 cm', 'descripcion' => $hueco, 'precio' => 22, 'unidad' => 'pieza', 'imagen' => 'block-hueco-rustico-colores.jpg', 'etiquetas' => [$aparente, $colores]],
                ['nombre' => 'Block hueco cara rústica 15×20×40 cm', 'descripcion' => $hueco, 'precio' => 19, 'unidad' => 'pieza', 'imagen' => 'block-hueco-rustico-colores.jpg', 'etiquetas' => [$aparente, $colores]],
                ['nombre' => 'Block sólido cara rústica 20×20×40 cm', 'descripcion' => 'Block sólido con cara rústica para muros resistentes con acabado decorativo.', 'precio' => 30, 'unidad' => 'pieza', 'imagen' => 'block-solido-rustico.jpg', 'etiquetas' => [$carga, $aparente, $colores]],
            ]],
            ['nombre' => 'Concreto', 'productos' => [
                ['nombre' => 'Brocal completo de concreto', 'descripcion' => 'Brocal de concreto completo, listo para instalar.', 'precio' => 650, 'unidad' => 'pieza', 'imagen' => 'brocal.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Poste de concreto 5 hilos, 2 m', 'descripcion' => 'Poste de concreto para cercas de alambre, resistente a la intemperie.', 'precio' => 140, 'unidad' => 'pieza', 'imagen' => 'postes-concreto.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Poste de concreto 4 hilos, 1.8 m', 'descripcion' => 'Poste de concreto para cercas de alambre, resistente a la intemperie.', 'precio' => 115, 'unidad' => 'pieza', 'imagen' => 'postes-concreto.jpg', 'etiquetas' => [$exterior]],
            ]],
            ['nombre' => 'Piedra', 'productos' => [
                ['nombre' => 'Laja corte fino 6 cm de ancho', 'descripcion' => $laja.' Largo libre.', 'precio' => 420, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja corte fino 10 cm de ancho', 'descripcion' => $laja.' Largo libre.', 'precio' => 390, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja corte fino 20 cm de ancho', 'descripcion' => $laja.' Largo libre.', 'precio' => 360, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja piedrín y 1 corte', 'descripcion' => $laja, 'precio' => 290, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja irregular sin corte, grande', 'descripcion' => $laja, 'precio' => 230, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja irregular sin corte, chica', 'descripcion' => $laja, 'precio' => 210, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja irregular sin corte, 4 cm o más', 'descripcion' => 'Piedra laja gruesa (4 cm en adelante) para pisos de alto tránsito.', 'precio' => 260, 'unidad' => 'm2', 'imagen' => 'laja-cortada.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Laja irregular a granel', 'descripcion' => 'Laja de forma irregular, ideal para jardines, andadores y bardas.', 'precio' => 1800, 'unidad' => 'tonelada', 'imagen' => 'laja-irregular.jpg', 'etiquetas' => [$exterior]],
                ['nombre' => 'Piedra pórfido irregular', 'descripcion' => 'Piedra pórfido sin cortes, muy resistente, para pisos exteriores y cocheras.', 'precio' => 380, 'unidad' => 'm2', 'imagen' => 'porfido-irregular.jpg', 'etiquetas' => [$exterior]],
            ]],
        ];

        foreach ($catalogo as $orden => $datosCategoria) {
            $categoria = Categoria::create([
                'nombre' => $datosCategoria['nombre'],
                'orden' => $orden + 1,
            ]);

            foreach ($datosCategoria['productos'] as $datosProducto) {
                // Crea el producto ya ligado a la categoría (llena categoria_id solo)
                $producto = $categoria->productos()->create([
                    'nombre' => $datosProducto['nombre'],
                    'descripcion' => $datosProducto['descripcion'],
                    'precio' => $datosProducto['precio'],
                    'unidad' => $datosProducto['unidad'],
                    'imagen' => $this->copiarImagen($datosProducto['imagen']),
                    'disponible' => true,
                ]);

                $producto->etiquetas()->attach($datosProducto['etiquetas']);
            }
        }
    }

    /**
     * Copia la foto al disco public (storage/app/public/productos), igual que una imagen subida en el CRUD.
     * Cada producto recibe su propia copia: si el admin cambia o borra la foto de una medida,
     * las demás medidas no se quedan sin imagen.
     */
    private function copiarImagen(string $archivo): string
    {
        return Storage::disk('public')->putFile('productos', new File(database_path('seeders/imagenes/'.$archivo)));
    }
}
