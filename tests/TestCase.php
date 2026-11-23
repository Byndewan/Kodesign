<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.debug' => true]); // error render section dilempar, bukan disembunyikan
    }

    protected function admin(): User
    {
        return User::factory()->create(['email' => 'admin@test.local']);
    }
}
