<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Trava de segurança: a suíte só roda em SQLite em memória (fixado no phpunit.xml).
     * Se algo (ex.: config em cache) apontar para outro banco, aborta antes de qualquer query.
     */
    protected function refreshApplication()
    {
        parent::refreshApplication();

        $default = config('database.default');
        $database = config("database.connections.{$default}.database");

        if ($default !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Os testes devem rodar em SQLite em memória, mas a conexão ativa é [{$default}] / [{$database}]. "
                .'Rode `php artisan config:clear` e confira o phpunit.xml.'
            );
        }
    }
}
