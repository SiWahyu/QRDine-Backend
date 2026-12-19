<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

trait GuardsAgainstProduction
{
    protected function ensureNotProduction(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Seeder tidak boleh dijalankan saat APP_ENV=production.');
        }
    }
}
