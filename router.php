<?php

/**
 * Router para el servidor embebido de PHP (`php -S ... -t public router.php`),
 * que es como corre la app en Wasmer.
 *
 * Sin router, el servidor embebido responde 404 por su cuenta a cualquier URL
 * con extensión que no exista en public/ (p. ej. /uploads/foto.jpg guardada en
 * el volumen) y Laravel nunca la ve. Con este router: si el archivo existe en
 * public/ se sirve como estático; si no, todo pasa a Laravel (igual que
 * `php artisan serve`).
 */
$public = __DIR__ . '/public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');

if ($uri !== '/' && is_file($public . $uri)) {
    return false;
}

require_once $public . '/index.php';
