<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Los tests usan RefreshDatabase, que borra y recrea todas las tablas.
     * Si la configuracion quedara cacheada (bootstrap/cache/config.php) los
     * tests tomarian la base real del .env y la vaciarian. Este candado
     * corta la ejecucion si la conexion no es SQLite en memoria.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $conexion = $app['config']->get('database.default');
        $base = $app['config']->get("database.connections.{$conexion}.database");

        if ($conexion !== 'sqlite' || $base !== ':memory:') {
            throw new RuntimeException(
                "Tests cancelados: la conexion es [{$conexion}] / [{$base}] y deberia ser "
                .'sqlite en memoria. Ejecuta "php artisan config:clear" y volve a intentar.'
            );
        }

        return $app;
    }
}
