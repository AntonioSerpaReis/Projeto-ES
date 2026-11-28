<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Os testes PHP não dependem do servidor do Vite nem de um build (public/build).
        $this->withoutVite();
    }
}
