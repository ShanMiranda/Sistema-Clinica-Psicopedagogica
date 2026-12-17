<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Base para pruebas unitarias que necesitan el contenedor de Laravel
 * (fachadas como Validator) pero no la base de datos.
 * A diferencia de Tests\TestCase, no migra ni siembra nada.
 */
abstract class AppTestCase extends BaseTestCase {}