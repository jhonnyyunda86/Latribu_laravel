<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * En Wasmer (MySQL sobre Linux) los nombres de tabla distinguen mayúsculas:
 * un modelo con 'Inventarios' falla aunque en Windows/SQLite funcione.
 */
class TablasEnMinusculaTest extends TestCase
{
    public function test_los_modelos_usan_nombres_de_tabla_en_minuscula(): void
    {
        $malos = [];
        foreach (glob(__DIR__ . '/../../app/Models/*.php') as $archivo) {
            $clase = 'App\\Models\\' . basename($archivo, '.php');
            if (!class_exists($clase)) {
                continue;
            }
            $tabla = (new \ReflectionClass($clase))->newInstanceWithoutConstructor()->getTable();
            if ($tabla !== strtolower($tabla)) {
                $malos[] = "$clase => $tabla";
            }
        }
        $this->assertSame([], $malos);
    }
}
