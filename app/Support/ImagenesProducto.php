<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Fotos de productos.
 *
 * Las nuevas se guardan en `filesystems.uploads_path` (en Wasmer, un volumen
 * persistente montado en /data; en local, public/uploads) y en la base de
 * datos queda la ruta pública `/uploads/{archivo}`. Las fotos que vienen
 * dentro del paquete (public/uploads) se siguen sirviendo como estáticas.
 */
class ImagenesProducto
{
    public static function carpeta(): string
    {
        return rtrim(config('filesystems.uploads_path') ?: public_path('uploads'), '/\\');
    }

    /** Guarda la foto y devuelve la ruta pública para la columna `imagen`. */
    public static function guardar(UploadedFile $file): string
    {
        $carpeta = self::carpeta();
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0775, true);
        }
        $nombre = time() . '_' . self::limpiar($file->getClientOriginalName());
        $file->move($carpeta, $nombre);

        return '/uploads/' . $nombre;
    }

    /** Borra la foto anterior si es un archivo propio (no una URL externa). */
    public static function eliminar(?string $ruta): void
    {
        if (!$ruta || str_starts_with($ruta, 'http')) {
            return;
        }
        $archivo = self::buscar(basename($ruta));
        if ($archivo) {
            @unlink($archivo);
        }
    }

    /** Ruta absoluta del archivo (volumen primero, luego public/uploads) o null. */
    public static function buscar(string $nombre): ?string
    {
        if ($nombre === '' || $nombre !== basename($nombre) || str_starts_with($nombre, '.')) {
            return null;
        }
        foreach ([self::carpeta(), public_path('uploads')] as $carpeta) {
            $ruta = $carpeta . DIRECTORY_SEPARATOR . $nombre;
            if (is_file($ruta)) {
                return $ruta;
            }
        }

        return null;
    }

    private static function limpiar(string $nombre): string
    {
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($nombre)) ?: 'foto';

        return ltrim($nombre, '.') ?: 'foto';
    }
}
